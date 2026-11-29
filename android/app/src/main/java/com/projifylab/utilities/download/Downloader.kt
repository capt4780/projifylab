package com.projifylab.utilities.download

import com.projifylab.utilities.core.tr

import android.content.Context
import android.content.Intent
import android.os.Build
import android.os.Environment
import android.os.Handler
import android.os.Looper
import com.projifylab.utilities.core.Net
import java.io.File
import java.io.FileOutputStream
import java.io.IOException
import java.net.URL
import java.security.MessageDigest
import java.util.concurrent.ConcurrentHashMap
import java.util.concurrent.Executors

/**
 * Trình tải file: tải tiếp khi rớt mạng, tự vượt trang xác nhận của Google Drive,
 * chuyển sang link dự phòng khi lỗi, kiểm tra SHA-256.
 */
object Downloader {

    enum class State { QUEUED, RUNNING, PAUSED, DONE, FAILED }

    class Job(
        val id: String,
        val title: String,
        val urls: List<String>,
        val sha256: String,
        val expectedSize: Long,
        val file: File,
        val autoInstall: Boolean,
    ) {
        @Volatile var state: State = State.QUEUED
        @Volatile var done: Long = 0
        @Volatile var total: Long = expectedSize
        @Volatile var error: String? = null
        @Volatile internal var pauseRequested = false
        @Volatile internal var cancelRequested = false

        val fraction: Float get() = if (total > 0) (done.toFloat() / total).coerceIn(0f, 1f) else 0f
    }

    private class Stop : Exception()

    private val jobs = ConcurrentHashMap<String, Job>()
    private val pool = Executors.newFixedThreadPool(2)
    private val main = Handler(Looper.getMainLooper())
    private val listeners = mutableSetOf<(Job) -> Unit>()

    fun addListener(l: (Job) -> Unit) { synchronized(listeners) { listeners.add(l) } }
    fun removeListener(l: (Job) -> Unit) { synchronized(listeners) { listeners.remove(l) } }

    private fun emit(job: Job) {
        val copy = synchronized(listeners) { listeners.toList() }
        main.post { copy.forEach { it(job) } }
    }

    fun get(id: String): Job? = jobs[id]
    fun all(): List<Job> = jobs.values.toList()
    fun active(): List<Job> = jobs.values.filter { it.state == State.RUNNING || it.state == State.QUEUED }

    fun dir(ctx: Context): File {
        val base = ctx.getExternalFilesDir(Environment.DIRECTORY_DOWNLOADS) ?: File(ctx.filesDir, "downloads")
        return File(base, "apk").apply { mkdirs() }
    }

    fun fileFor(ctx: Context, id: String): File =
        File(dir(ctx), id.replace(Regex("[^A-Za-z0-9._-]"), "_") + ".apk")

    /** File đã tải xong từ trước (còn trên máy). */
    fun downloadedFile(ctx: Context, id: String): File? {
        val j = jobs[id]
        if (j != null && j.state != State.DONE) return null
        val f = fileFor(ctx, id)
        return if (f.exists() && f.length() > 0) f else null
    }

    fun start(
        ctx: Context,
        id: String,
        title: String,
        url: String,
        mirror: String = "",
        sha256: String = "",
        size: Long = 0,
        autoInstall: Boolean = true,
    ): Job {
        jobs[id]?.let { if (it.state == State.RUNNING || it.state == State.QUEUED) return it }
        val urls = listOf(url, mirror).filter { it.isNotBlank() }.distinct()
        val job = Job(id, title, urls, sha256.lowercase(), size, fileFor(ctx, id), autoInstall)
        // Giữ lại phần đã tải nếu đang tạm dừng.
        jobs[id]?.let { old -> job.done = old.done; job.total = old.total.coerceAtLeast(size) }
        jobs[id] = job
        if (job.file.exists()) job.file.delete()
        emit(job)
        DownloadService.ensureRunning(ctx)
        val app = ctx.applicationContext
        pool.execute { run(app, job) }
        return job
    }

    fun pause(id: String) { jobs[id]?.pauseRequested = true }

    fun cancel(ctx: Context, id: String) {
        val j = jobs[id]
        if (j != null && (j.state == State.RUNNING || j.state == State.QUEUED)) {
            j.cancelRequested = true
        } else {
            jobs.remove(id)
            File(fileFor(ctx, id).path + ".part").delete()
            j?.let { it.state = State.FAILED; it.error = null; emit(it) }
        }
    }

    fun forget(id: String) { jobs.remove(id) }

    /** Xoá lịch sử: bỏ các việc đã xong/lỗi và file APK đã tải trong app. */
    fun clearFinished(ctx: Context) {
        jobs.values.filter { it.state == State.DONE || it.state == State.FAILED || it.state == State.PAUSED }.forEach { j ->
            jobs.remove(j.id)
            File(j.file.path + ".part").delete()
        }
        dir(ctx).listFiles()?.forEach { f -> if (jobs.values.none { it.file == f || File(it.file.path + ".part") == f }) f.delete() }
        main.post { synchronized(listeners) { listeners.toList() }.forEach { it(Job("", "", emptyList(), "", 0, File(""), false)) } }
    }

    /** File APK đã tải còn trên máy nhưng không còn trong danh sách việc. */
    fun leftoverFiles(ctx: Context): List<File> =
        dir(ctx).listFiles()?.filter { f -> f.isFile && f.name.endsWith(".apk") && jobs.values.none { it.file == f } }
            ?.sortedByDescending { it.lastModified() } ?: emptyList()

    private fun run(ctx: Context, job: Job) {
        job.state = State.RUNNING
        emit(job)
        var lastError: String? = null
        for (url in job.urls) {
            try {
                download(job, url, 0)
                verifyAndFinish(job)
                job.state = State.DONE
                job.error = null
                emit(job)
                main.post { onFinished(ctx, job) }
                return
            } catch (s: Stop) {
                if (job.cancelRequested) {
                    File(job.file.path + ".part").delete()
                    jobs.remove(job.id)
                    job.state = State.FAILED
                    job.error = null
                } else {
                    job.state = State.PAUSED
                }
                emit(job)
                main.post { DownloadService.refresh(ctx) }
                return
            } catch (e: Exception) {
                lastError = e.message ?: e.javaClass.simpleName
            }
        }
        job.state = State.FAILED
        job.error = lastError ?: tr("Không tải được")
        emit(job)
        main.post { DownloadService.refresh(ctx) }
    }

    private fun onFinished(ctx: Context, job: Job) {
        DownloadService.refresh(ctx)
        DownloadService.notifyDone(ctx, job)
        if (job.autoInstall) Installer.install(ctx, job.file)
    }

    private fun download(job: Job, url: String, depth: Int) {
        if (depth > 3) throw IOException(tr("Không lấy được link tải"))
        val part = File(job.file.path + ".part")
        part.parentFile?.mkdirs()
        var existing = if (part.exists()) part.length() else 0L
        val headers = mutableMapOf("Accept" to "*/*")
        if (existing > 0) headers["Range"] = "bytes=$existing-"
        val c = Net.openFollow(url, headers, 30000)
        try {
            val code = c.responseCode
            if (code == 416 && existing > 0) {
                job.done = existing; job.total = existing
                return
            }
            if (code !in 200..299) throw IOException(tr("Máy chủ trả lỗi HTTP $code"))

            val type = c.contentType ?: ""
            if (type.startsWith("text/html")) {
                val html = c.inputStream.bufferedReader().use { r ->
                    val buf = CharArray(512 * 1024)
                    val n = r.read(buf)
                    if (n > 0) String(buf, 0, n) else ""
                }
                val next = driveConfirmUrl(html, c.url.toString())
                    ?: throw IOException(
                        if (html.contains("quota", true) || html.contains("Too many users", true))
                            tr("Google Drive đang giới hạn lượt tải, thử lại sau")
                        else tr("Link tải không trả về file. Kiểm tra quyền chia sẻ trên Google Drive")
                    )
                c.disconnect()
                download(job, next, depth + 1)
                return
            }

            val append = code == 206 && existing > 0
            if (!append) existing = 0
            val len = c.getHeaderField("Content-Length")?.toLongOrNull() ?: -1L
            job.total = if (len > 0) existing + len else job.expectedSize
            job.done = existing

            var lastEmit = 0L
            c.inputStream.use { input ->
                FileOutputStream(part, append).use { out ->
                    val buf = ByteArray(64 * 1024)
                    while (true) {
                        if (job.pauseRequested || job.cancelRequested) throw Stop()
                        val n = input.read(buf)
                        if (n < 0) break
                        out.write(buf, 0, n)
                        job.done += n
                        val now = System.currentTimeMillis()
                        if (now - lastEmit > 350) {
                            lastEmit = now
                            emit(job)
                        }
                    }
                }
            }
            if (len > 0 && job.done < existing + len) throw IOException(tr("Kết nối bị ngắt, bấm Tiếp tục để tải tiếp"))
        } finally {
            c.disconnect()
        }
    }

    /** Lấy link tải thật từ trang cảnh báo virus của Google Drive. */
    private fun driveConfirmUrl(html: String, base: String): String? {
        val form = Regex("<form[^>]*id=\"download-form\"[^>]*action=\"([^\"]+)\"[^>]*>(.*?)</form>", RegexOption.DOT_MATCHES_ALL)
            .find(html)
            ?: Regex("<form[^>]*action=\"([^\"]+)\"[^>]*>(.*?)</form>", RegexOption.DOT_MATCHES_ALL).find(html)
        if (form != null && form.groupValues[1].contains("download")) {
            val action = form.groupValues[1].replace("&amp;", "&")
            val params = Regex("<input[^>]*name=\"([^\"]+)\"[^>]*value=\"([^\"]*)\"").findAll(form.groupValues[2])
                .joinToString("&") { m ->
                    java.net.URLEncoder.encode(m.groupValues[1], "UTF-8") + "=" +
                        java.net.URLEncoder.encode(m.groupValues[2].replace("&amp;", "&"), "UTF-8")
                }
            val abs = URL(URL(base), action).toString()
            return if (params.isEmpty()) abs else abs + (if (abs.contains('?')) "&" else "?") + params
        }
        Regex("href=\"(/uc\\?export=download[^\"]*confirm=[^\"]+)\"").find(html)?.let {
            return URL(URL(base), it.groupValues[1].replace("&amp;", "&")).toString()
        }
        return null
    }

    private fun verifyAndFinish(job: Job) {
        val part = File(job.file.path + ".part")
        if (!part.exists() || part.length() == 0L) throw IOException(tr("File tải về bị trống"))
        if (job.sha256.length == 64) {
            val md = MessageDigest.getInstance("SHA-256")
            part.inputStream().use { input ->
                val buf = ByteArray(64 * 1024)
                while (true) {
                    val n = input.read(buf)
                    if (n < 0) break
                    md.update(buf, 0, n)
                }
            }
            val hex = md.digest().joinToString("") { "%02x".format(it) }
            if (hex != job.sha256) {
                part.delete()
                throw IOException(tr("File tải về không khớp SHA-256"))
            }
        }
        if (job.file.exists()) job.file.delete()
        if (!part.renameTo(job.file)) {
            part.copyTo(job.file, overwrite = true)
            part.delete()
        }
        job.file.setReadable(true, false)
        job.done = job.file.length()
        job.total = job.done
    }

    /** Mở trang cài từ thông báo hoặc nút "Cài đặt". */
    fun installIntentFor(ctx: Context, file: File): Intent = Installer.viewIntent(ctx, file)

    @Suppress("unused")
    private val sdk = Build.VERSION.SDK_INT
}
