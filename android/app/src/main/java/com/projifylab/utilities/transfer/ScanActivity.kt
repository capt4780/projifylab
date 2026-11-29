package com.projifylab.utilities.transfer

import com.projifylab.utilities.core.tr

import android.Manifest
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Bundle
import android.view.Gravity
import android.view.View
import android.widget.FrameLayout
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import com.projifylab.utilities.qr.QrSheetHost
import com.projifylab.utilities.core.hbox
import androidx.camera.core.Camera
import androidx.camera.core.CameraSelector
import androidx.camera.core.ImageAnalysis
import androidx.camera.core.ImageProxy
import androidx.camera.core.Preview
import androidx.camera.lifecycle.ProcessCameraProvider
import androidx.camera.view.PreviewView
import androidx.core.content.ContextCompat
import com.google.zxing.BarcodeFormat
import com.google.zxing.BinaryBitmap
import com.google.zxing.DecodeHintType
import com.google.zxing.PlanarYUVLuminanceSource
import com.google.zxing.common.HybridBinarizer
import com.google.zxing.qrcode.QRCodeReader
import com.projifylab.utilities.R
import com.projifylab.utilities.core.BtnKind
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.appBar
import com.projifylab.utilities.core.BarMenu
import com.projifylab.utilities.core.barButton
import com.projifylab.utilities.core.button
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.iconButton
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.pagePad
import com.projifylab.utilities.core.vbox
import java.util.concurrent.Executors
import java.util.concurrent.atomic.AtomicBoolean

/** Quét mã QR bằng camera hoặc từ ảnh. */
class ScanActivity : AppCompatActivity() {

    private lateinit var preview: PreviewView
    private var camera: Camera? = null
    private var torch = false
    private val done = AtomicBoolean(false)
    private var pick = false
    private val worker = Executors.newSingleThreadExecutor()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        preview = PreviewView(this).apply { scaleType = PreviewView.ScaleType.FILL_CENTER }
        val frame = FrameLayout(this).apply {
            setBackgroundColor(0xFF5E6684.toInt())
            addView(preview, FrameLayout.LayoutParams(MATCH, MATCH))
            addView(ScanFrame(context), FrameLayout.LayoutParams(dp(248), dp(248), Gravity.CENTER))
        }
        pick = intent.getBooleanExtra(EXTRA_PICK, false)
        val bottom = hbox(12).apply {
            setBackgroundColor(C.CARD)
            val pad = pagePad()
            setPadding(pad, dp(16), pad, dp(20))
            addView(button(tr("Từ ảnh"), BtnKind.OUTLINE) { pickImage() }.apply {
                setCompoundDrawablesRelativeWithIntrinsicBounds(tinted(R.drawable.ic_image), null, null, null)
                compoundDrawablePadding = dp(8)
            }, lp(0, dp(52), 1f))
            if (pick) addView(button(tr("Nhập mã"), BtnKind.OUTLINE) { finish() }, lp(0, dp(52), 1f))
        }
        val menu = if (pick) listOf(BarMenu(tr("Nhập mã")) { finish() }, BarMenu(tr("Quét từ ảnh")) { pickImage() })
            else listOf(BarMenu(tr("Quét từ ảnh")) { pickImage() }, BarMenu(tr("Tạo mã QR")) { startActivity(Intent(this, com.projifylab.utilities.qr.QrActivity::class.java)) })
        val page = vbox().apply { setBackgroundColor(C.BG) }
        page.addView(appBar(tr("Quét mã QR"), { finish() },
            barButton(R.drawable.ic_flash, tr("Đèn flash")) { toggleTorch() },
            menu, scan = false), lp(MATCH, WRAP))
        page.addView(View(this).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
        page.addView(frame, lp(MATCH, 0, 1f))
        page.addView(bottom, lp(MATCH, WRAP))
        setContentView(page)

        if (ContextCompat.checkSelfPermission(this, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) startCamera()
        else requestPermissions(arrayOf(Manifest.permission.CAMERA), 501)
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        if (grantResults.firstOrNull() == PackageManager.PERMISSION_GRANTED) startCamera()
        else {
            Toast.makeText(this, tr("Chưa có quyền camera"), Toast.LENGTH_SHORT).show()
            if (pick) finish()
        }
    }

    override fun onDestroy() {
        worker.shutdown()
        super.onDestroy()
    }

    private fun toggleTorch() {
        torch = !torch
        camera?.cameraControl?.enableTorch(torch)
    }

    private fun startCamera() {
        val future = ProcessCameraProvider.getInstance(this)
        future.addListener({
            try {
                val provider = future.get()
                val selector = when {
                    provider.hasCamera(CameraSelector.DEFAULT_BACK_CAMERA) -> CameraSelector.DEFAULT_BACK_CAMERA
                    provider.hasCamera(CameraSelector.DEFAULT_FRONT_CAMERA) -> CameraSelector.DEFAULT_FRONT_CAMERA
                    else -> { Toast.makeText(this, tr("Máy không có camera"), Toast.LENGTH_LONG).show(); finish(); return@addListener }
                }
                val pv = Preview.Builder().build().also { it.setSurfaceProvider(preview.surfaceProvider) }
                val analysis = ImageAnalysis.Builder()
                    .setBackpressureStrategy(ImageAnalysis.STRATEGY_KEEP_ONLY_LATEST)
                    .build()
                analysis.setAnalyzer(worker) { img -> analyze(img) }
                provider.unbindAll()
                camera = provider.bindToLifecycle(this, selector, pv, analysis)
            } catch (e: Exception) {
                Toast.makeText(this, tr("Không mở được camera"), Toast.LENGTH_LONG).show()
                finish()
            }
        }, ContextCompat.getMainExecutor(this))
    }

    private val reader = QRCodeReader()
    private val hints = mapOf(DecodeHintType.POSSIBLE_FORMATS to listOf(BarcodeFormat.QR_CODE), DecodeHintType.TRY_HARDER to true)

    private fun analyze(img: ImageProxy) {
        try {
            if (done.get()) return
            val plane = img.planes[0]
            val w = img.width
            val h = img.height
            val rowStride = plane.rowStride
            val buf = plane.buffer
            val data = ByteArray(w * h)
            buf.rewind()
            if (rowStride == w) {
                buf.get(data, 0, minOf(data.size, buf.remaining()))
            } else {
                val row = ByteArray(rowStride)
                for (y in 0 until h) {
                    buf.position(y * rowStride)
                    val len = minOf(rowStride, buf.remaining())
                    buf.get(row, 0, len)
                    System.arraycopy(row, 0, data, y * w, minOf(w, len))
                }
            }
            val src = PlanarYUVLuminanceSource(data, w, h, 0, 0, w, h, false)
            val result = try {
                reader.decode(BinaryBitmap(HybridBinarizer(src)), hints)
            } catch (_: Exception) {
                null
            } finally {
                reader.reset()
            }
            val text = result?.text
            if (text != null && done.compareAndSet(false, true)) runOnUiThread { deliver(text) }
        } catch (_: Exception) {
        } finally {
            img.close()
        }
    }

    private fun deliver(text: String) {
        if (pick) {
            setResult(RESULT_OK, Intent().putExtra(EXTRA_RESULT, text))
            finish()
            return
        }
        QrSheetHost.show(this, text) { done.set(false) }
    }

    private fun tinted(res: Int) = ContextCompat.getDrawable(this, res)?.mutate()?.apply {
        setTint(C.INK); setBounds(0, 0, dp(20), dp(20))
    }

    private val imagePicker = registerForActivityResult(ActivityResultContracts.GetContent()) { uri ->
        if (uri == null) return@registerForActivityResult
        Thread {
            val text = try { com.projifylab.utilities.qr.QrCodec.decodeImage(this, uri) } catch (_: Throwable) { null }
            runOnUiThread {
                if (isFinishing) return@runOnUiThread
                if (text == null) Toast.makeText(this, tr("Không tìm thấy mã QR"), Toast.LENGTH_SHORT).show()
                else if (done.compareAndSet(false, true)) deliver(text)
            }
        }.start()
    }

    private fun pickImage() {
        try { imagePicker.launch("image/*") } catch (_: Exception) {
            Toast.makeText(this, tr("Không mở được ảnh"), Toast.LENGTH_SHORT).show()
        }
    }

    /** Khung quét 4 góc. */
    private class ScanFrame(ctx: android.content.Context) : View(ctx) {
        private val p = android.graphics.Paint(android.graphics.Paint.ANTI_ALIAS_FLAG).apply {
            color = C.WHITE; style = android.graphics.Paint.Style.STROKE
            strokeWidth = ctx.resources.displayMetrics.density * 5; strokeCap = android.graphics.Paint.Cap.ROUND
        }
        private val line = android.graphics.Paint().apply { color = 0xFFA9BCFF.toInt() }

        override fun onDraw(c: android.graphics.Canvas) {
            val d = resources.displayMetrics.density
            val len = 40 * d
            val i = p.strokeWidth / 2
            val w = width.toFloat(); val h = height.toFloat()
            c.drawLine(i, i, len, i, p); c.drawLine(i, i, i, len, p)
            c.drawLine(w - i, i, w - len, i, p); c.drawLine(w - i, i, w - i, len, p)
            c.drawLine(i, h - i, len, h - i, p); c.drawLine(i, h - i, i, h - len, p)
            c.drawLine(w - i, h - i, w - len, h - i, p); c.drawLine(w - i, h - i, w - i, h - len, p)
            c.drawRect(18 * d, h / 2 - 1.5f * d, w - 18 * d, h / 2 + 1.5f * d, line)
        }
    }

    companion object {
        const val EXTRA_RESULT = "result"
        const val EXTRA_PICK = "pick"

        /** Quét chung toàn app: kết quả hiện ngay trong màn quét. */
        fun open(ctx: android.content.Context) {
            ctx.startActivity(Intent(ctx, ScanActivity::class.java).apply {
                if (ctx !is android.app.Activity) addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            })
        }

        fun pickIntent(ctx: android.content.Context) = Intent(ctx, ScanActivity::class.java).putExtra(EXTRA_PICK, true)
    }
}
