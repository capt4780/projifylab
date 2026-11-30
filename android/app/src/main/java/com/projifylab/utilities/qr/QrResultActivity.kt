package com.projifylab.utilities.qr

import com.projifylab.utilities.core.tr

import android.Manifest
import android.content.ContentValues
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.os.Build
import android.os.Bundle
import android.os.Environment
import android.provider.MediaStore
import android.view.Gravity
import android.view.View
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import com.projifylab.utilities.R
import com.projifylab.utilities.core.BarMenu
import com.projifylab.utilities.core.BtnKind
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.appBar
import com.projifylab.utilities.core.barButton
import com.projifylab.utilities.core.barLine
import com.projifylab.utilities.core.button
import com.projifylab.utilities.core.card
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.gridOf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.isWide
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox
import java.io.File
import java.io.FileOutputStream

/** Mã QR đã tạo: đổi màu, logo, lưu ảnh, chia sẻ, toàn màn hình, ghim. */
class QrResultActivity : AppCompatActivity() {

    private lateinit var entry: QrEntry
    private lateinit var body: LinearLayout
    private lateinit var image: ImageView
    private var pinBtn: View? = null
    private lateinit var bar: LinearLayout
    private lateinit var page: LinearLayout

    private val logoPicker = registerForActivityResult(ActivityResultContracts.GetContent()) { uri ->
        if (uri == null) return@registerForActivityResult
        try {
            val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
            contentResolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, bounds) }
            var s = 1
            while (maxOf(bounds.outWidth, bounds.outHeight) / s > 512) s *= 2
            val b = contentResolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, BitmapFactory.Options().apply { inSampleSize = s }) }
            if (b != null) {
                FileOutputStream(QrStore.logoFile(this)).use { b.compress(Bitmap.CompressFormat.PNG, 100, it) }
                entry.logo = "custom"
                QrStore.save(this, entry)
                render()
            }
        } catch (_: Exception) {
            Toast.makeText(this, tr("Không đọc được ảnh"), Toast.LENGTH_SHORT).show()
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val e = QrStore.get(this, intent.getStringExtra(EXTRA_ID))
        if (e == null) { finish(); return }
        entry = e
        page = vbox().apply { setBackgroundColor(C.BG) }
        body = vbox()
        setContentView(com.projifylab.utilities.core.Nav.wrap(this, page, "qr"))
    }

    override fun onResume() {
        super.onResume()
        if (!::entry.isInitialized) return
        QrStore.get(this, entry.id)?.let { entry = it } ?: run { finish(); return }
        render()
    }

    private fun buildBar() {
        page.removeAllViews()
        pinBtn = barButton(R.drawable.ic_pin, if (entry.pinned) tr("Bỏ ghim") else "Ghim", active = entry.pinned) {
            entry.pinned = !entry.pinned
            QrStore.save(this, entry)
            Toast.makeText(this, if (entry.pinned) tr("Đã ghim") else tr("Đã bỏ ghim"), Toast.LENGTH_SHORT).show()
            render()
        }
        bar = appBar(entry.title, { finish() }, pinBtn, listOf(
            BarMenu(tr("Sửa")) { startActivity(Intent(this, QrFormActivity::class.java).putExtra(QrFormActivity.EXTRA_ID, entry.id)) },
            BarMenu(tr("Xoá")) { QrStore.delete(this, entry.id); finish() },
        ))
        page.addView(bar, lp(MATCH, WRAP))
        page.addView(barLine(), lp(MATCH, 1))
        (body.parent as? android.view.ViewGroup)?.removeView(body)
        body = vbox()
        page.addView(scrollPage(body), lp(MATCH, 0, 1f))
    }

    private fun render() {
        buildBar()
        val wide = isWide()
        val qrCard = card(20).apply { gravity = Gravity.CENTER_HORIZONTAL }
        image = ImageView(this).apply {
            adjustViewBounds = true
            scaleType = ImageView.ScaleType.FIT_CENTER
            contentDescription = entry.title
            isFocusable = true
            isClickable = true
            setOnClickListener { QrFullActivity.open(this@QrResultActivity, entry.id) }
        }
        val side = dp(if (wide) 360 else 280)
        qrCard.addView(FrameLayout(this).apply {
            background = roundRect(C.WHITE, dpf(16f))
            addView(image, FrameLayout.LayoutParams(side, side, Gravity.CENTER))
        }, lp(WRAP, WRAP))
        qrCard.addView(text(entry.title, 16f, C.INK, bold = true, lines = 2).apply { gravity = Gravity.CENTER },
            lp(MATCH, WRAP).margins(t = dp(12)))
        sub()?.let { qrCard.addView(text(it, 13f, C.MUTED, lines = 3).apply { gravity = Gravity.CENTER }, lp(MATCH, WRAP).margins(t = dp(2))) }
        draw(side)

        val tools = vbox()
        val colors = card(16)
        colors.addView(text(tr("Màu"), 13f, C.INK2, bold = true), lp(MATCH, WRAP).margins(b = dp(10)))
        val sw = hbox(10)
        QrStore.COLORS.forEach { c ->
            sw.addView(FrameLayout(this).apply {
                isFocusable = true
                isClickable = true
                contentDescription = tr("Màu")
                background = if (c == entry.color) roundRect(c, dpf(20f), C.WHITE, dp(3)) else roundRect(c, dpf(20f))
                foregroundRing(this, c == entry.color)
                setOnClickListener { entry.color = c; QrStore.save(this@QrResultActivity, entry); render() }
            }, lp(dp(40), dp(40)))
        }
        colors.addView(android.widget.HorizontalScrollView(this).apply {
            isHorizontalScrollBarEnabled = false
            addView(sw)
        }, lp(MATCH, WRAP))
        tools.addView(colors, lp(MATCH, WRAP))

        val logo = card(16)
        logo.addView(text("Logo", 13f, C.INK2, bold = true), lp(MATCH, WRAP).margins(b = dp(10)))
        logo.addView(gridOf(listOf(
            QrUi.chip(this, tr("Ứng dụng"), entry.logo == "app") { setLogo("app") },
            QrUi.chip(this, tr("Ảnh"), entry.logo == "custom") { logoPicker.launch("image/*") },
            QrUi.chip(this, tr("Tắt"), entry.logo == "none") { setLogo("none") },
        ), 3, dp(8)), lp(MATCH, WRAP))
        tools.addView(logo, lp(MATCH, WRAP).margins(t = dp(12)))

        val acts = gridOf(listOf(
            button(tr("Lưu ảnh"), BtnKind.PRIMARY) { saveImage() },
            button(tr("Chia sẻ"), BtnKind.OUTLINE) { shareImage() },
            button(tr("Toàn màn hình"), BtnKind.OUTLINE) { QrFullActivity.open(this, entry.id) },
        ), if (wide) 3 else 2, dp(10))
        tools.addView(acts, lp(MATCH, WRAP).margins(t = dp(16)))

        if (wide) {
            body.addView(hbox().apply {
                gravity = Gravity.TOP
                addView(qrCard, lp(0, WRAP, 1f))
                addView(tools, lp(0, WRAP, 1f).margins(l = dp(20)))
            }, lp(MATCH, WRAP))
        } else {
            body.addView(qrCard, lp(MATCH, WRAP))
            body.addView(tools, lp(MATCH, WRAP).margins(t = dp(12)))
        }
    }

    private fun foregroundRing(v: View, on: Boolean) {
        if (!on) return
        if (Build.VERSION.SDK_INT >= 23) v.foreground = roundRect(0, dpf(20f), C.BLUE, dp(3))
        else v.background = roundRect(entry.color, dpf(20f), C.BLUE, dp(3))
    }

    private fun sub(): String? = when (entry.type) {
        QrType.BANK -> listOfNotNull(
            entry.fields["name"],
            entry.fields["amount"]?.let { QrSheetHost.money(it) },
            entry.fields["note"],
        ).joinToString(" · ").ifBlank { null }
        QrType.WIFI -> entry.fields["pass"]
        QrType.VCARD -> listOfNotNull(entry.fields["phone"], entry.fields["org"]).joinToString(" · ").ifBlank { null }
        QrType.SOCIAL -> entry.payload
        else -> null
    }

    private fun setLogo(m: String) {
        entry.logo = m
        QrStore.save(this, entry)
        render()
    }

    private fun draw(side: Int) {
        val e = entry
        Thread {
            val b = try { QrCodec.encode(e.payload, side * 2, e.color, QrUi.logo(this, e.logo)) } catch (_: Throwable) { null }
            runOnUiThread { if (b != null && ::image.isInitialized) image.setImageBitmap(b) }
        }.start()
    }

    private fun bitmap(): Bitmap {
        val qr = QrCodec.encode(entry.payload, 1024, entry.color, QrUi.logo(this, entry.logo))
        return qr
    }

    private fun fileName() = "QR_" + QrPayload.ascii(entry.title).replace(' ', '_').take(40).ifBlank { entry.id } + ".png"

    private val storagePerm = registerForActivityResult(ActivityResultContracts.RequestPermission()) { ok ->
        if (ok) saveImage() else Toast.makeText(this, tr("Chưa có quyền lưu ảnh"), Toast.LENGTH_SHORT).show()
    }

    @Suppress("DEPRECATION")
    private fun saveImage() {
        if (Build.VERSION.SDK_INT in 23..28 &&
            ContextCompat.checkSelfPermission(this, Manifest.permission.WRITE_EXTERNAL_STORAGE) != PackageManager.PERMISSION_GRANTED) {
            storagePerm.launch(Manifest.permission.WRITE_EXTERNAL_STORAGE); return
        }
        Thread {
            val ok = try {
                val b = bitmap()
                if (Build.VERSION.SDK_INT >= 29) {
                    val v = ContentValues().apply {
                        put(MediaStore.Images.Media.DISPLAY_NAME, fileName())
                        put(MediaStore.Images.Media.MIME_TYPE, "image/png")
                        put(MediaStore.Images.Media.RELATIVE_PATH, Environment.DIRECTORY_PICTURES + "/Utilities")
                    }
                    val uri = contentResolver.insert(MediaStore.Images.Media.EXTERNAL_CONTENT_URI, v)
                    uri != null && contentResolver.openOutputStream(uri)?.use { b.compress(Bitmap.CompressFormat.PNG, 100, it) } == true
                } else {
                    val dir = File(Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_PICTURES), "Utilities").apply { mkdirs() }
                    val out = File(dir, fileName())
                    FileOutputStream(out).use { b.compress(Bitmap.CompressFormat.PNG, 100, it) }
                    android.media.MediaScannerConnection.scanFile(this, arrayOf(out.absolutePath), arrayOf("image/png"), null)
                    true
                }
            } catch (_: Throwable) { false }
            runOnUiThread { Toast.makeText(this, if (ok) tr("Đã lưu vào Ảnh") else tr("Không lưu được"), Toast.LENGTH_SHORT).show() }
        }.start()
    }

    private fun shareImage() {
        Thread {
            val uri = try {
                val dir = File(cacheDir, "share").apply { mkdirs() }
                val out = File(dir, fileName())
                FileOutputStream(out).use { bitmap().compress(Bitmap.CompressFormat.PNG, 100, it) }
                FileProvider.getUriForFile(this, "$packageName.files", out)
            } catch (_: Throwable) { null }
            runOnUiThread {
                if (uri == null) { Toast.makeText(this, tr("Không chia sẻ được"), Toast.LENGTH_SHORT).show(); return@runOnUiThread }
                val i = Intent(Intent.ACTION_SEND).setType("image/png").putExtra(Intent.EXTRA_STREAM, uri)
                    .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
                try { startActivity(Intent.createChooser(i, null)) } catch (_: Exception) { }
            }
        }.start()
    }

    companion object {
        const val EXTRA_ID = "id"
        fun open(ctx: Context, id: String) {
            ctx.startActivity(Intent(ctx, QrResultActivity::class.java).putExtra(EXTRA_ID, id))
        }
    }
}
