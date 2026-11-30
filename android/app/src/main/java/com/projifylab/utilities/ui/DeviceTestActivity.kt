package com.projifylab.utilities.ui

import android.Manifest
import android.annotation.SuppressLint
import android.content.Context
import android.content.pm.PackageManager
import android.graphics.Canvas
import android.graphics.Paint
import android.graphics.RectF
import android.media.AudioFormat
import android.media.AudioManager
import android.media.AudioRecord
import android.media.AudioTrack
import android.media.MediaRecorder
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.os.VibrationEffect
import android.os.Vibrator
import android.view.Gravity
import android.view.KeyEvent
import android.view.MotionEvent
import android.view.View
import android.view.WindowManager
import android.widget.FrameLayout
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.TextView
import androidx.activity.OnBackPressedCallback
import androidx.appcompat.app.AppCompatActivity
import androidx.camera.core.CameraSelector
import androidx.camera.core.Preview
import androidx.camera.lifecycle.ProcessCameraProvider
import androidx.camera.view.PreviewView
import androidx.core.content.ContextCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.WindowInsetsControllerCompat
import com.projifylab.utilities.R
import com.projifylab.utilities.core.BtnKind
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.appBar
import com.projifylab.utilities.core.barButton
import com.projifylab.utilities.core.barLine
import com.projifylab.utilities.core.button
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.icon
import com.projifylab.utilities.core.iconBox
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.pagePad
import com.projifylab.utilities.core.progress
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.tr
import com.projifylab.utilities.core.vbox
import kotlin.math.PI
import kotlin.math.abs
import kotlin.math.sin

/** Kiểm tra nhanh phần cứng: màn hình, cảm ứng, loa, micro, rung, camera, nút bấm. */
class DeviceTestActivity : AppCompatActivity() {

    enum class T(val icon: Int, private val vi: String) {
        SCREEN(R.drawable.ic_desktop, "Màn hình"),
        TOUCH(R.drawable.ic_touch, "Cảm ứng"),
        SPEAKER(R.drawable.ic_speaker, "Loa"),
        MIC(R.drawable.ic_mic, "Micro"),
        VIBRATE(R.drawable.ic_vibrate, "Rung"),
        CAMERA(R.drawable.ic_camera, "Camera"),
        KEYS(R.drawable.ic_remote, "Nút bấm");
        val label: String get() = tr(vi)
    }

    private val results = linkedMapOf<T, Boolean>()
    private lateinit var tests: List<T>
    private lateinit var root: FrameLayout
    private lateinit var listPage: LinearLayout
    private lateinit var listBody: LinearLayout
    private var current: T? = null
    private val queue = ArrayDeque<T>()
    private val main = Handler(Looper.getMainLooper())
    private var cleanup: (() -> Unit)? = null
    private val keysSeen = linkedSetOf<String>()
    private var keysView: LinearLayout? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val pm = packageManager
        tests = T.values().filter {
            when (it) {
                T.TOUCH -> pm.hasSystemFeature(PackageManager.FEATURE_TOUCHSCREEN)
                T.MIC -> pm.hasSystemFeature(PackageManager.FEATURE_MICROPHONE)
                T.VIBRATE -> vibrator()?.hasVibrator() == true
                T.CAMERA -> Device.hasCameraHw(this)
                else -> true
            }
        }
        root = FrameLayout(this)
        listPage = vbox().apply { setBackgroundColor(C.BG) }
        listPage.addView(appBar(tr("Kiểm tra thiết bị"), { finish() },
            barButton(R.drawable.ic_refresh, tr("Kiểm tra lại")) { results.clear(); renderList() }, emptyList()), lp(MATCH, WRAP))
        listPage.addView(barLine(), lp(MATCH, 1))
        listBody = vbox()
        listPage.addView(scrollPage(listBody), lp(MATCH, 0, 1f))
        root.addView(listPage, FrameLayout.LayoutParams(MATCH, MATCH))
        setContentView(com.projifylab.utilities.core.Nav.wrap(this, root, "settings"))
        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                if (current != null) { queue.clear(); stop(null) } else finish()
            }
        })
        renderList()
    }

    override fun onDestroy() {
        cleanup?.invoke()
        super.onDestroy()
    }

    private fun vibrator(): Vibrator? = getSystemService(Context.VIBRATOR_SERVICE) as? Vibrator

    /* ---------------- Danh sách ---------------- */

    private fun renderList() {
        listBody.removeAllViews()
        val ok = results.values.count { it }
        val bad = results.values.count { !it }
        val left = tests.size - results.size

        listBody.addView(hbox(14).apply {
            background = roundRect(C.CARD, dpf(20f))
            setPadding(dp(16), dp(16), dp(16), dp(16))
            addView(Ring(context, ok, bad, tests.size), lp(dp(56), dp(56)))
            addView(vbox().apply {
                addView(text(tr("$ok Đạt · $bad Lỗi"), 15f, C.INK, bold = true))
                if (left > 0) addView(text(tr("$left chưa thử"), 13f, C.MUTED), lp(MATCH, WRAP).margins(t = dp(2)))
            }, lp(0, WRAP, 1f))
        })

        val card = vbox().apply {
            background = roundRect(C.CARD, dpf(20f))
            setPadding(dp(16), dp(4), dp(16), dp(4))
        }
        tests.forEachIndexed { i, t ->
            if (i > 0) card.addView(View(this).apply { setBackgroundColor(0xFFEEF1F8.toInt()) }, lp(MATCH, 1))
            val r = results[t]
            card.addView(hbox(12).apply {
                minimumHeight = dp(64)
                isFocusable = true
                isClickable = true
                background = ContextCompat.getDrawable(context, R.drawable.bg_row)
                contentDescription = t.label
                setOnClickListener { queue.clear(); start(t) }
                addView(iconBox(t.icon, C.BLUE, C.BLUE_SOFT, 40, 20, 12))
                addView(text(t.label, 15f, C.INK, bold = true), lp(0, WRAP, 1f))
                when (r) {
                    true -> addView(badge(R.drawable.ic_check, tr("Đạt"), C.GREEN))
                    false -> addView(badge(R.drawable.ic_close, tr("Lỗi"), C.RED))
                    null -> addView(iconBox(R.drawable.ic_play, C.BLUE, C.CARD, 40, 16, 12).apply {
                        background = roundRect(C.CARD, dpf(12f), 0xFFD5DBEE.toInt(), dp(1))
                    })
                }
            })
        }
        listBody.addView(card, lp(MATCH, WRAP).margins(t = dp(12)))
        listBody.addView(button(tr("Thử tất cả"), BtnKind.PRIMARY) {
            queue.clear()
            queue.addAll(tests.filter { results[it] == null }.ifEmpty { tests })
            queue.removeFirstOrNull()?.let { start(it) }
        }, lp(MATCH, dp(52)).margins(t = dp(16)))
    }

    private fun badge(icon: Int, label: String, color: Int): View = hbox(4).apply {
        addView(icon(icon, color, 16))
        addView(text(label, 13f, color, bold = true))
    }

    /* ---------------- Chạy một mục ---------------- */

    private fun start(t: T) {
        stopOverlay()
        current = t
        when (t) {
            T.SCREEN -> screenTest()
            T.TOUCH -> touchTest()
            T.SPEAKER -> speakerTest()
            T.MIC -> micTest()
            T.VIBRATE -> vibrateTest()
            T.CAMERA -> cameraTest()
            T.KEYS -> keysTest()
        }
    }

    private fun stopOverlay() {
        cleanup?.invoke()
        cleanup = null
        keysView = null
        while (root.childCount > 1) root.removeViewAt(1)
        showBars(true)
        window.clearFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
    }

    /** Kết thúc mục đang chạy; null = huỷ. */
    private fun stop(pass: Boolean?) {
        val t = current
        if (t != null && pass != null) results[t] = pass
        current = null
        stopOverlay()
        renderList()
        if (pass != null) queue.removeFirstOrNull()?.let { main.postDelayed({ start(it) }, 250) }
    }

    private fun resultBar(): LinearLayout = hbox(12).apply {
        val pad = pagePad()
        setPadding(pad, dp(12), pad, dp(16))
        setBackgroundColor(C.CARD)
        addView(button(tr("Lỗi"), BtnKind.DANGER) { stop(false) }, lp(0, dp(52), 1f))
        addView(button(tr("Đạt"), BtnKind.PRIMARY) { stop(true) }, lp(0, dp(52), 1f))
    }

    private fun frame(t: T, content: View, action: View? = null): View {
        val page = vbox().apply { setBackgroundColor(C.BG); isClickable = true }
        page.addView(appBar(t.label, { queue.clear(); stop(null) }, action, emptyList(), scan = false), lp(MATCH, WRAP))
        page.addView(barLine(), lp(MATCH, 1))
        page.addView(content, lp(MATCH, 0, 1f))
        page.addView(resultBar(), lp(MATCH, WRAP))
        root.addView(page, FrameLayout.LayoutParams(MATCH, MATCH))
        return page
    }

    private fun centerBox(icon: Int, extra: View? = null): LinearLayout = vbox().apply {
        gravity = Gravity.CENTER
        addView(iconBox(icon, C.BLUE, C.BLUE_SOFT, 120, 56, 36))
        if (extra != null) addView(extra, lp(WRAP, WRAP).margins(t = dp(28)))
    }

    private fun showBars(show: Boolean) {
        WindowCompat.setDecorFitsSystemWindows(window, true)
        val c = WindowInsetsControllerCompat(window, window.decorView)
        if (show) c.show(WindowInsetsCompat.Type.systemBars())
        else {
            c.systemBarsBehavior = WindowInsetsControllerCompat.BEHAVIOR_SHOW_TRANSIENT_BARS_BY_SWIPE
            c.hide(WindowInsetsCompat.Type.systemBars())
        }
    }

    /* Màn hình: chạm để đổi màu, hết màu thì hiện Đạt/Lỗi. */
    private fun screenTest() {
        val colors = intArrayOf(0xFFFF0000.toInt(), 0xFF00FF00.toInt(), 0xFF0000FF.toInt(), 0xFFFFFFFF.toInt(), 0xFF000000.toInt(), 0xFF808080.toInt())
        var idx = 0
        showBars(false)
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        val f = FrameLayout(this).apply { setBackgroundColor(colors[0]); isFocusable = true; isClickable = true }
        val step = text("1/${colors.size}", 14f, C.WHITE, bold = true).apply {
            background = roundRect(0x99000000.toInt(), dpf(14f))
            setPadding(dp(12), dp(6), dp(12), dp(6))
        }
        f.addView(step, FrameLayout.LayoutParams(WRAP, WRAP, Gravity.TOP or Gravity.CENTER_HORIZONTAL).apply { topMargin = dp(24) })
        val bar = resultBar().apply { visibility = View.GONE }
        f.addView(bar, FrameLayout.LayoutParams(MATCH, WRAP, Gravity.BOTTOM))
        f.setOnClickListener {
            if (idx < colors.size - 1) {
                idx++
                f.setBackgroundColor(colors[idx])
                step.text = "${idx + 1}/${colors.size}"
                if (idx == colors.size - 1) { bar.visibility = View.VISIBLE; showBars(true) }
            }
        }
        root.addView(f, FrameLayout.LayoutParams(MATCH, MATCH))
        f.requestFocus()
    }

    /* Cảm ứng: tô kín lưới. */
    private fun touchTest() {
        val v = TouchView(this) { main.postDelayed({ if (current == T.TOUCH) stop(true) }, 300) }
        frame(T.TOUCH, v)
    }

    /* Loa: phát âm thanh thử. */
    private fun speakerTest() {
        val play = button(tr("Phát lại"), BtnKind.OUTLINE) { playTone() }
        frame(T.SPEAKER, centerBox(R.drawable.ic_speaker, play))
        playTone()
    }

    private fun playTone() {
        Thread {
            try {
                val rate = 44100
                val notes = doubleArrayOf(523.25, 659.25, 783.99, 1046.5)
                val per = rate / 4
                val pcm = ShortArray(per * notes.size)
                notes.forEachIndexed { n, hz ->
                    for (i in 0 until per) {
                        val env = minOf(1.0, i / 600.0, (per - i) / 600.0)
                        pcm[n * per + i] = (sin(2 * PI * hz * i / rate) * 0.6 * env * Short.MAX_VALUE).toInt().toShort()
                    }
                }
                @Suppress("DEPRECATION")
                val track = AudioTrack(AudioManager.STREAM_MUSIC, rate, AudioFormat.CHANNEL_OUT_MONO, AudioFormat.ENCODING_PCM_16BIT, pcm.size * 2, AudioTrack.MODE_STATIC)
                track.write(pcm, 0, pcm.size)
                track.play()
                Thread.sleep(pcm.size * 1000L / rate + 200)
                track.release()
            } catch (_: Exception) { }
        }.start()
    }

    /* Micro: hiện mức âm thanh thu được. */
    private fun micTest() {
        if (Build.VERSION.SDK_INT >= 23 && ContextCompat.checkSelfPermission(this, Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(arrayOf(Manifest.permission.RECORD_AUDIO), REQ_MIC)
            current = T.MIC
            return
        }
        val level = progress().apply { max = 100 }
        val box = centerBox(R.drawable.ic_mic, level)
        (level.layoutParams as LinearLayout.LayoutParams).apply { width = dp(240); height = dp(12) }
        frame(T.MIC, box)
        var running = true
        cleanup = { running = false }
        Thread {
            var rec: AudioRecord? = null
            try {
                val rate = 16000
                val size = maxOf(AudioRecord.getMinBufferSize(rate, AudioFormat.CHANNEL_IN_MONO, AudioFormat.ENCODING_PCM_16BIT), 2048)
                @SuppressLint("MissingPermission")
                val r = AudioRecord(MediaRecorder.AudioSource.MIC, rate, AudioFormat.CHANNEL_IN_MONO, AudioFormat.ENCODING_PCM_16BIT, size)
                rec = r
                r.startRecording()
                val buf = ShortArray(size / 2)
                while (running) {
                    val n = r.read(buf, 0, buf.size)
                    var peak = 0
                    for (i in 0 until maxOf(n, 0)) peak = maxOf(peak, abs(buf[i].toInt()))
                    val pct = (peak * 100 / Short.MAX_VALUE).coerceIn(0, 100)
                    main.post { level.progress = pct }
                }
            } catch (_: Exception) {
            } finally {
                try { rec?.stop() } catch (_: Exception) { }
                rec?.release()
            }
        }.start()
    }

    /* Rung. */
    private fun vibrateTest() {
        val again = button(tr("Rung lại"), BtnKind.OUTLINE) { vibrate() }
        frame(T.VIBRATE, centerBox(R.drawable.ic_vibrate, again))
        vibrate()
    }

    @Suppress("DEPRECATION")
    private fun vibrate() {
        val v = vibrator() ?: return
        val pattern = longArrayOf(0, 400, 200, 400)
        if (Build.VERSION.SDK_INT >= 26) v.vibrate(VibrationEffect.createWaveform(pattern, -1)) else v.vibrate(pattern, -1)
    }

    /* Camera: xem hình, đổi camera trước/sau. */
    private var lensBack = true

    private fun cameraTest() {
        if (!Device.hasCamera(this)) {
            Device.requestCamera(this)
            current = T.CAMERA
            return
        }
        val pv = PreviewView(this).apply { scaleType = PreviewView.ScaleType.FILL_CENTER }
        val box = FrameLayout(this).apply { setBackgroundColor(0xFF0F1633.toInt()); addView(pv, FrameLayout.LayoutParams(MATCH, MATCH)) }
        val switch = barButton(R.drawable.ic_switchcam, tr("Đổi camera")) { lensBack = !lensBack; bindCamera(pv) }
        frame(T.CAMERA, box, switch)
        bindCamera(pv)
        cleanup = { try { ProcessCameraProvider.getInstance(this).get().unbindAll() } catch (_: Exception) { } }
    }

    private fun bindCamera(pv: PreviewView) {
        val future = ProcessCameraProvider.getInstance(this)
        future.addListener({
            try {
                val p = future.get()
                var sel = if (lensBack) CameraSelector.DEFAULT_BACK_CAMERA else CameraSelector.DEFAULT_FRONT_CAMERA
                if (!p.hasCamera(sel)) sel = if (lensBack) CameraSelector.DEFAULT_FRONT_CAMERA else CameraSelector.DEFAULT_BACK_CAMERA
                val preview = Preview.Builder().build().also { it.setSurfaceProvider(pv.surfaceProvider) }
                p.unbindAll()
                p.bindToLifecycle(this, sel, preview)
            } catch (_: Exception) { }
        }, ContextCompat.getMainExecutor(this))
    }

    /* Nút bấm: hiện các nút vừa nhấn. */
    private fun keysTest() {
        keysSeen.clear()
        val chips = vbox().apply { gravity = Gravity.CENTER_HORIZONTAL }
        keysView = chips
        val box = centerBox(R.drawable.ic_remote, chips)
        frame(T.KEYS, box)
    }

    private fun keyName(code: Int): String = when (code) {
        KeyEvent.KEYCODE_VOLUME_UP -> tr("Tăng âm lượng")
        KeyEvent.KEYCODE_VOLUME_DOWN -> tr("Giảm âm lượng")
        KeyEvent.KEYCODE_BACK -> tr("Quay lại")
        KeyEvent.KEYCODE_DPAD_UP -> tr("Lên")
        KeyEvent.KEYCODE_DPAD_DOWN -> tr("Xuống")
        KeyEvent.KEYCODE_DPAD_LEFT -> tr("Trái")
        KeyEvent.KEYCODE_DPAD_RIGHT -> tr("Phải")
        KeyEvent.KEYCODE_DPAD_CENTER, KeyEvent.KEYCODE_ENTER -> "OK"
        KeyEvent.KEYCODE_MENU -> "Menu"
        else -> KeyEvent.keyCodeToString(code).removePrefix("KEYCODE_").replace('_', ' ')
    }

    override fun dispatchKeyEvent(event: KeyEvent): Boolean {
        val v = keysView
        if (current == T.KEYS && v != null) {
            val code = event.keyCode
            if (event.action == KeyEvent.ACTION_DOWN && event.repeatCount == 0) {
                if (keysSeen.add(keyName(code))) {
                    v.removeAllViews()
                    keysSeen.toList().chunked(3).forEach { row ->
                        v.addView(hbox(8).apply {
                            gravity = Gravity.CENTER
                            row.forEach { k ->
                                addView(text(k, 14f, C.BLUE_DARK, bold = true).apply {
                                    background = roundRect(C.BLUE_SOFT, dpf(14f))
                                    setPadding(dp(14), dp(8), dp(14), dp(8))
                                })
                            }
                        }, lp(WRAP, WRAP).margins(t = dp(8)))
                    }
                }
            }
            if (code == KeyEvent.KEYCODE_VOLUME_UP || code == KeyEvent.KEYCODE_VOLUME_DOWN || code == KeyEvent.KEYCODE_BACK || code == KeyEvent.KEYCODE_MENU) return true
        }
        return super.dispatchKeyEvent(event)
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        val t = current ?: return
        if (grantResults.firstOrNull() == PackageManager.PERMISSION_GRANTED) start(t)
        else { current = null; renderList() }
    }

    /* ---------------- View phụ ---------------- */

    private class Ring(ctx: Context, val ok: Int, val bad: Int, val total: Int) : View(ctx) {
        private val p = Paint(Paint.ANTI_ALIAS_FLAG).apply { style = Paint.Style.STROKE; strokeCap = Paint.Cap.BUTT }
        private val tp = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = C.INK; textAlign = Paint.Align.CENTER; isFakeBoldText = true
            textSize = 14 * ctx.resources.displayMetrics.scaledDensity
        }
        override fun onDraw(c: Canvas) {
            val sw = 6 * resources.displayMetrics.density
            p.strokeWidth = sw
            val r = RectF(sw / 2, sw / 2, width - sw / 2, height - sw / 2)
            p.color = C.BLUE_SOFT; c.drawArc(r, 0f, 360f, false, p)
            if (total > 0) {
                val a = 360f * ok / total; val b = 360f * bad / total
                p.color = C.GREEN; c.drawArc(r, -90f, a, false, p)
                p.color = C.RED; c.drawArc(r, -90f + a, b, false, p)
            }
            c.drawText("${ok + bad}/$total", width / 2f, height / 2f - (tp.ascent() + tp.descent()) / 2, tp)
        }
    }

    private class TouchView(ctx: Context, val onDone: () -> Unit) : View(ctx) {
        private val cols = 6
        private var rows = 10
        private var filled = BooleanArray(0)
        private var done = false
        private val pts = HashMap<Int, Pair<Float, Float>>()
        private val fill = Paint().apply { color = C.BLUE_SOFT }
        private val line = Paint().apply { color = C.LINE; strokeWidth = 2f }
        private val dot = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = C.BLUE }
        private val num = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = C.BLUE_DARK; textAlign = Paint.Align.CENTER; isFakeBoldText = true
            textSize = 48 * ctx.resources.displayMetrics.scaledDensity
        }

        override fun onSizeChanged(w: Int, h: Int, ow: Int, oh: Int) {
            rows = maxOf(4, (h / (w / cols.toFloat())).toInt())
            filled = BooleanArray(cols * rows)
        }

        override fun onDraw(c: Canvas) {
            val cw = width / cols.toFloat(); val ch = height / rows.toFloat()
            for (i in filled.indices) if (filled[i]) {
                val x = i % cols; val y = i / cols
                c.drawRect(x * cw, y * ch, (x + 1) * cw, (y + 1) * ch, fill)
            }
            for (x in 1 until cols) c.drawLine(x * cw, 0f, x * cw, height.toFloat(), line)
            for (y in 1 until rows) c.drawLine(0f, y * ch, width.toFloat(), y * ch, line)
            pts.values.forEach { (x, y) -> c.drawCircle(x, y, 28 * resources.displayMetrics.density, dot) }
            if (pts.isNotEmpty()) c.drawText(pts.size.toString(), width / 2f, height / 2f, num)
        }

        @SuppressLint("ClickableViewAccessibility")
        override fun onTouchEvent(e: MotionEvent): Boolean {
            val cw = width / cols.toFloat(); val ch = height / rows.toFloat()
            when (e.actionMasked) {
                MotionEvent.ACTION_UP, MotionEvent.ACTION_CANCEL -> pts.clear()
                MotionEvent.ACTION_POINTER_UP -> pts.remove(e.getPointerId(e.actionIndex))
                else -> for (i in 0 until e.pointerCount) {
                    val x = e.getX(i); val y = e.getY(i)
                    pts[e.getPointerId(i)] = x to y
                    val cx = (x / cw).toInt().coerceIn(0, cols - 1); val cy = (y / ch).toInt().coerceIn(0, rows - 1)
                    if (cy * cols + cx < filled.size) filled[cy * cols + cx] = true
                }
            }
            invalidate()
            if (!done && filled.isNotEmpty() && filled.all { it }) { done = true; onDone() }
            return true
        }
    }

    companion object {
        private const val REQ_MIC = 4501
    }
}
