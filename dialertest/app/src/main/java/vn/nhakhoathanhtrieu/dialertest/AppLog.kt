package vn.nhakhoathanhtrieu.dialertest

import android.content.Context
import android.os.Handler
import android.os.Looper
import java.io.File
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

/** Nhật ký dùng chung cho giao diện và dịch vụ cuộc gọi, lưu thêm ra file để không mất khi app bị tắt. */
object AppLog {
    private val lines = ArrayList<String>()
    private var file: File? = null
    @Volatile
    var listener: (() -> Unit)? = null

    @Synchronized
    fun init(context: Context) {
        if (file != null) return
        val f = File(context.applicationContext.filesDir, "log.txt")
        file = f
        try {
            if (f.exists()) {
                val old = f.readLines()
                lines.addAll(old.takeLast(300))
            }
        } catch (_: Exception) {
        }
    }

    @Synchronized
    fun add(s: String) {
        val t = SimpleDateFormat("HH:mm:ss", Locale.US).format(Date())
        val line = "$t  $s"
        lines.add(line)
        while (lines.size > 300) lines.removeAt(0)
        try {
            file?.appendText(line + "\n")
        } catch (_: Exception) {
        }
        val l = listener
        if (l != null) Handler(Looper.getMainLooper()).post { l() }
    }

    /** Ghi lỗi làm app sập vào nhật ký để xem lại sau. */
    fun installCrashLogger() {
        val prev = Thread.getDefaultUncaughtExceptionHandler()
        if (prev is CrashLogger) return
        Thread.setDefaultUncaughtExceptionHandler(CrashLogger(prev))
    }

    private class CrashLogger(val prev: Thread.UncaughtExceptionHandler?) : Thread.UncaughtExceptionHandler {
        override fun uncaughtException(t: Thread, e: Throwable) {
            add("LỖI SẬP APP (${t.name}): ${e.stackTraceToString().take(1200)}")
            prev?.uncaughtException(t, e)
        }
    }

    @Synchronized
    fun text(): String = lines.joinToString("\n")

    @Synchronized
    fun clear() {
        lines.clear()
        try {
            file?.writeText("")
        } catch (_: Exception) {
        }
    }
}
