package vn.nhakhoathanhtrieu.dialertest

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

/** Một nguồn âm thanh cần thử. */
data class SourceSpec(val tag: String, val label: String, val source: Int)

/** Một chế độ thử gồm một hoặc nhiều nguồn ghi song song. */
data class Mode(val id: String, val label: String, val note: String, val sources: List<SourceSpec>)

data class SourceResult(
    val tag: String,
    val label: String,
    val file: File?,
    val rate: Int,
    val seconds: Double,
    val avgRms: Double,
    val peak: Int,
    val silentPct: Int,
    val error: String?,
) {
    /** Nhận xét ngắn gọn để đọc nhanh trong app. */
    fun verdict(): String = when {
        error != null -> "Không ghi được: $error"
        seconds < 1.0 -> "Quá ngắn để đánh giá"
        silentPct >= 95 -> "Gần như im lặng, nguồn này không lấy được tiếng"
        silentPct >= 60 -> "Có tiếng nhưng nhiều đoạn trống, hãy nghe lại"
        else -> "Có tiếng, hãy nghe xem đủ hai bên không"
    }
}

class CallRecorder(private val context: Context, private val mode: Mode) {

    companion object {
        val MODES: List<Mode> = listOf(
            Mode(
                "call", "VOICE_CALL",
                "Một file chứa cả hai bên (cách ghi chuẩn của app hệ thống)",
                listOf(SourceSpec("call", "Cả hai bên", MediaRecorder.AudioSource.VOICE_CALL))
            ),
            Mode(
                "split", "UPLINK + DOWNLINK",
                "Hai file: tiếng mình nói và tiếng đầu dây bên kia",
                listOf(
                    SourceSpec("up", "Tiếng mình", MediaRecorder.AudioSource.VOICE_UPLINK),
                    SourceSpec("down", "Tiếng bên kia", MediaRecorder.AudioSource.VOICE_DOWNLINK),
                )
            ),
            Mode(
                "comm", "VOICE_COMMUNICATION",
                "Qua micro, nên bật loa ngoài để thu tiếng bên kia",
                listOf(SourceSpec("comm", "Micro (giao tiếp)", MediaRecorder.AudioSource.VOICE_COMMUNICATION))
            ),
            Mode(
                "recog", "VOICE_RECOGNITION",
                "Qua micro, nên bật loa ngoài để thu tiếng bên kia",
                listOf(SourceSpec("recog", "Micro (nhận dạng)", MediaRecorder.AudioSource.VOICE_RECOGNITION))
            ),
            Mode(
                "mic", "MIC",
                "Micro thường, nên bật loa ngoài để thu tiếng bên kia",
                listOf(SourceSpec("mic", "Micro", MediaRecorder.AudioSource.MIC))
            ),
        )

        fun modeById(id: String?): Mode = MODES.firstOrNull { it.id == id } ?: MODES[0]

        @Volatile
        var lastResults: List<SourceResult> = emptyList()
    }

    @Volatile
    private var running = false
    private val threads = ArrayList<Thread>()
    private val results = java.util.Collections.synchronizedList(ArrayList<SourceResult>())
    private val stamp = SimpleDateFormat("yyyyMMdd-HHmmss", Locale.US).format(Date())

    fun start() {
        if (running) return
        running = true
        results.clear()
        AppLog.add("Bắt đầu ghi thử, chế độ ${mode.label}")
        for (spec in mode.sources) {
            val t = Thread { runOne(spec) }
            t.name = "rec-${spec.tag}"
            threads.add(t)
            t.start()
        }
    }

    /** Dừng ghi, chờ các luồng ghi xong rồi báo kết quả. */
    fun stop(onDone: (List<SourceResult>) -> Unit) {
        running = false
        Thread {
            for (t in threads) {
                try {
                    t.join(5000)
                } catch (_: InterruptedException) {
                }
            }
            val list = ArrayList(results)
            lastResults = list
            AppLog.add("Kết thúc ghi thử")
            onDone(list)
        }.start()
    }

    @SuppressLint("MissingPermission")
    private fun runOne(spec: SourceSpec) {
        val dir = File(context.filesDir, "recordings")
        dir.mkdirs()
        val out = File(dir, "tt-$stamp-${spec.tag}.wav")

        var rec: AudioRecord? = null
        var rate = 0
        var lastError = ""
        for (r in intArrayOf(16000, 8000, 44100, 48000)) {
            val min = AudioRecord.getMinBufferSize(r, AudioFormat.CHANNEL_IN_MONO, AudioFormat.ENCODING_PCM_16BIT)
            if (min <= 0) continue
            try {
                val a = AudioRecord(
                    spec.source, r, AudioFormat.CHANNEL_IN_MONO,
                    AudioFormat.ENCODING_PCM_16BIT, min * 4
                )
                if (a.state == AudioRecord.STATE_INITIALIZED) {
                    rec = a
                    rate = r
                    break
                } else {
                    lastError = "AudioRecord không khởi tạo được ở $r Hz"
                    a.release()
                }
            } catch (e: Exception) {
                lastError = "${e.javaClass.simpleName}: ${e.message}"
            }
        }
        if (rec == null) {
            AppLog.add("[${spec.tag}] không tạo được AudioRecord. $lastError")
            results.add(SourceResult(spec.tag, spec.label, null, 0, 0.0, 0.0, 0, 100, lastError.ifEmpty { "không khởi tạo được" }))
            return
        }

        val ar: AudioRecord = rec

        try {
            ar.startRecording()
        } catch (e: Exception) {
            AppLog.add("[${spec.tag}] startRecording lỗi: ${e.javaClass.simpleName} ${e.message}")
            ar.release()
            results.add(SourceResult(spec.tag, spec.label, null, rate, 0.0, 0.0, 0, 100, "${e.javaClass.simpleName}: ${e.message}"))
            return
        }
        if (ar.recordingState != AudioRecord.RECORDSTATE_RECORDING) {
            AppLog.add("[${spec.tag}] hệ thống không cho bắt đầu ghi (recordingState=${ar.recordingState})")
            ar.release()
            results.add(SourceResult(spec.tag, spec.label, null, rate, 0.0, 0.0, 0, 100, "hệ thống từ chối bắt đầu ghi"))
            return
        }
        AppLog.add("[${spec.tag}] đang ghi ở $rate Hz")

        val buf = ShortArray(rate / 10)
        var totalSamples = 0L
        var sumSq = 0.0
        var peak = 0
        var chunks = 0
        var silent = 0
        var error: String? = null

        try {
            RandomAccessFile(out, "rw").use { raf ->
                raf.setLength(0)
                raf.write(ByteArray(44))
                while (running) {
                    val n = ar.read(buf, 0, buf.size)
                    if (n > 0) {
                        val bb = ByteBuffer.allocate(n * 2).order(ByteOrder.LITTLE_ENDIAN)
                        var chunkSq = 0.0
                        for (i in 0 until n) {
                            val v = buf[i].toInt()
                            bb.putShort(buf[i])
                            chunkSq += v.toDouble() * v
                            val a = if (v < 0) -v else v
                            if (a > peak) peak = a
                        }
                        raf.write(bb.array(), 0, n * 2)
                        totalSamples += n
                        sumSq += chunkSq
                        chunks++
                        if (sqrt(chunkSq / n) < 30.0) silent++
                    } else if (n < 0) {
                        error = "read trả về mã lỗi $n"
                        AppLog.add("[${spec.tag}] $error")
                        break
                    }
                }
                writeWavHeader(raf, totalSamples * 2, rate)
            }
        } catch (e: Exception) {
            error = "${e.javaClass.simpleName}: ${e.message}"
            AppLog.add("[${spec.tag}] lỗi khi ghi: $error")
        } finally {
            try {
                ar.stop()
            } catch (_: Exception) {
            }
            ar.release()
        }

        val seconds = totalSamples.toDouble() / rate
        val avg = if (totalSamples > 0) sqrt(sumSq / totalSamples) else 0.0
        val silentPct = if (chunks > 0) silent * 100 / chunks else 100
        val result = SourceResult(spec.tag, spec.label, out, rate, seconds, avg, peak, silentPct, error)
        results.add(result)
        AppLog.add(
            "[${spec.tag}] ${"%.1f".format(Locale.US, seconds)} giây, mức trung bình ${avg.toInt()}, đỉnh $peak, " +
                "im lặng $silentPct%. ${result.verdict()}"
        )
        if (totalSamples > 0) publish(out)
    }

    private fun writeWavHeader(raf: RandomAccessFile, dataLen: Long, rate: Int) {
        val h = ByteBuffer.allocate(44).order(ByteOrder.LITTLE_ENDIAN)
        h.put("RIFF".toByteArray())
        h.putInt((36 + dataLen).toInt())
        h.put("WAVE".toByteArray())
        h.put("fmt ".toByteArray())
        h.putInt(16)
        h.putShort(1)
        h.putShort(1)
        h.putInt(rate)
        h.putInt(rate * 2)
        h.putShort(2)
        h.putShort(16)
        h.put("data".toByteArray())
        h.putInt(dataLen.toInt())
        raf.seek(0)
        raf.write(h.array())
    }

    /** Chép thêm ra thư mục công khai để mở bằng app Tệp của máy (Recordings/TT-Test). */
    private fun publish(file: File) {
        try {
            val values = ContentValues().apply {
                put(MediaStore.MediaColumns.DISPLAY_NAME, file.name)
                put(MediaStore.MediaColumns.MIME_TYPE, "audio/wav")
                if (Build.VERSION.SDK_INT >= 29) {
                    val folder = if (Build.VERSION.SDK_INT >= 31) "Recordings/TT-Test" else "Music/TT-Test"
                    put(MediaStore.MediaColumns.RELATIVE_PATH, folder)
                    put(MediaStore.MediaColumns.IS_PENDING, 1)
                }
            }
            val resolver = context.contentResolver
            val uri = resolver.insert(MediaStore.Audio.Media.EXTERNAL_CONTENT_URI, values) ?: return
            resolver.openOutputStream(uri)?.use { os -> file.inputStream().use { it.copyTo(os) } }
            if (Build.VERSION.SDK_INT >= 29) {
                val done = ContentValues().apply { put(MediaStore.MediaColumns.IS_PENDING, 0) }
                resolver.update(uri, done, null, null)
            }
            AppLog.add("Đã lưu ${file.name} vào thư mục Recordings/TT-Test")
        } catch (e: Exception) {
            AppLog.add("Không chép được ra thư mục công khai: ${e.javaClass.simpleName} ${e.message}")
        }
    }
}
