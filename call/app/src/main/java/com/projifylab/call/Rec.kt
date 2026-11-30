package com.projifylab.call

import android.annotation.SuppressLint
import android.content.ContentValues
import android.content.Context
import android.media.AudioFormat
import android.media.AudioRecord
import android.media.MediaRecorder
import android.os.Build
import android.provider.MediaStore
import java.io.File
import java.io.RandomAccessFile
import java.nio.ByteBuffer
import java.nio.ByteOrder
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import kotlin.math.sqrt

/**
 * Ghi âm một cuộc gọi. Ghi song song hai nguồn để so sánh:
 * "call" = VOICE_CALL (cả hai bên, nếu máy cho phép) và "mic" = micro (nên bật loa ngoài).
 * Tên file: call-ngày-giờ-số-nguồn-r<tần số>-s<%im lặng>.wav
 */
class Rec(private val ctx: Context, number: String) {

    private data class Src(val tag: String, val source: Int)

    @Volatile
    private var running = false
    private val threads = ArrayList<Thread>()
    private val stamp = SimpleDateFormat("yyyyMMdd-HHmmss", Locale.US).format(Date())
    private val num = number.filter { it.isDigit() || it == '+' }.ifEmpty { "an" }

    @Volatile
    var okCount = 0
        private set

    fun start() {
        if (running) return
        running = true
        val list = listOf(
            Src("call", MediaRecorder.AudioSource.VOICE_CALL),
            Src("mic", MediaRecorder.AudioSource.VOICE_COMMUNICATION)
        )
        for (s in list) {
            val t = Thread { runOne(s) }
            t.name = "rec-${s.tag}"
            threads.add(t)
            t.start()
        }
    }

    fun stop() {
        running = false
        Thread {
            for (t in threads) {
                try {
                    t.join(5000)
                } catch (_: InterruptedException) {
                }
            }
        }.start()
    }

    @SuppressLint("MissingPermission")
    private fun runOne(s: Src) {
        var rec: AudioRecord? = null
        var rate = 0
        var err = ""
        for (r in intArrayOf(16000, 8000, 44100, 48000)) {
            val min = AudioRecord.getMinBufferSize(r, AudioFormat.CHANNEL_IN_MONO, AudioFormat.ENCODING_PCM_16BIT)
            if (min <= 0) continue
            try {
                val a = AudioRecord(s.source, r, AudioFormat.CHANNEL_IN_MONO, AudioFormat.ENCODING_PCM_16BIT, min * 4)
                if (a.state == AudioRecord.STATE_INITIALIZED) {
                    rec = a
                    rate = r
                    break
                }
                err = "không khởi tạo được ở $r Hz"
                a.release()
            } catch (e: Throwable) {
                err = "${e.javaClass.simpleName}: ${e.message}"
            }
        }
        if (rec == null) {
            Dbg.add("[${s.tag}] không ghi được: $err")
            return
        }
        try {
            rec.startRecording()
        } catch (e: Throwable) {
            Dbg.add("[${s.tag}] startRecording lỗi: ${e.javaClass.simpleName} ${e.message}")
            rec.release()
            return
        }
        if (rec.recordingState != AudioRecord.RECORDSTATE_RECORDING) {
            Dbg.add("[${s.tag}] hệ thống từ chối ghi")
            rec.release()
            return
        }
        okCount++
        Dbg.add("[${s.tag}] đang ghi ở $rate Hz")

        val dir = File(ctx.filesDir, "recordings")
        dir.mkdirs()
        val tmp = File(dir, "tmp-$stamp-${s.tag}.wav")
        val buf = ShortArray(rate / 10)
        var total = 0L
        var chunks = 0
        var silent = 0
        var peak = 0
        try {
            RandomAccessFile(tmp, "rw").use { raf ->
                raf.setLength(0)
                raf.write(ByteArray(44))
                while (running) {
                    val n = rec.read(buf, 0, buf.size)
                    if (n > 0) {
                        val bb = ByteBuffer.allocate(n * 2).order(ByteOrder.LITTLE_ENDIAN)
                        var sq = 0.0
                        for (i in 0 until n) {
                            val v = buf[i].toInt()
                            bb.putShort(buf[i])
                            sq += v.toDouble() * v
                            val a = if (v < 0) -v else v
                            if (a > peak) peak = a
                        }
                        raf.write(bb.array(), 0, n * 2)
                        total += n
                        chunks++
                        if (sqrt(sq / n) < 30.0) silent++
                    } else if (n < 0) {
                        Dbg.add("[${s.tag}] read lỗi $n")
                        break
                    }
                }
                header(raf, total * 2, rate)
            }
        } catch (e: Throwable) {
            Dbg.add("[${s.tag}] lỗi khi ghi: ${e.javaClass.simpleName} ${e.message}")
        } finally {
            try {
                rec.stop()
            } catch (_: Throwable) {
            }
            rec.release()
        }

        val pct = if (chunks > 0) silent * 100 / chunks else 100
        val secs = total.toDouble() / rate
        Dbg.add("[${s.tag}] ${"%.1f".format(Locale.US, secs)} giây, đỉnh $peak, im lặng $pct%")
        if (total <= 0) {
            tmp.delete()
            return
        }
        val out = File(dir, "call-$stamp-$num-${s.tag}-r$rate-s$pct.wav")
        if (!tmp.renameTo(out)) return
        publish(out)
    }

    private fun header(raf: RandomAccessFile, dataLen: Long, rate: Int) {
        val h = ByteBuffer.allocate(44).order(ByteOrder.LITTLE_ENDIAN)
        h.put("RIFF".toByteArray()); h.putInt((36 + dataLen).toInt())
        h.put("WAVE".toByteArray()); h.put("fmt ".toByteArray())
        h.putInt(16); h.putShort(1); h.putShort(1)
        h.putInt(rate); h.putInt(rate * 2); h.putShort(2); h.putShort(16)
        h.put("data".toByteArray()); h.putInt(dataLen.toInt())
        raf.seek(0)
        raf.write(h.array())
    }

    /** Chép thêm ra Recordings/Projifylab để mở bằng app Tệp của máy. */
    private fun publish(file: File) {
        try {
            val v = ContentValues().apply {
                put(MediaStore.MediaColumns.DISPLAY_NAME, file.name)
                put(MediaStore.MediaColumns.MIME_TYPE, "audio/wav")
                put(MediaStore.MediaColumns.RELATIVE_PATH, if (Build.VERSION.SDK_INT >= 31) "Recordings/Projifylab" else "Music/Projifylab")
                put(MediaStore.MediaColumns.IS_PENDING, 1)
            }
            val r = ctx.contentResolver
            val uri = r.insert(MediaStore.Audio.Media.EXTERNAL_CONTENT_URI, v) ?: return
            r.openOutputStream(uri)?.use { os -> file.inputStream().use { it.copyTo(os) } }
            r.update(uri, ContentValues().apply { put(MediaStore.MediaColumns.IS_PENDING, 0) }, null, null)
            Dbg.add("Đã lưu ${file.name}")
        } catch (e: Throwable) {
            Dbg.add("Không chép ra thư mục công khai: ${e.javaClass.simpleName}")
        }
    }

    companion object {
        fun files(ctx: Context): List<File> =
            File(ctx.filesDir, "recordings").listFiles { f -> f.name.startsWith("call-") && f.name.endsWith(".wav") }
                ?.sortedByDescending { it.name } ?: emptyList()
    }
}
