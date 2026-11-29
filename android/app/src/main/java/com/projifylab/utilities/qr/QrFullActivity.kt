package com.projifylab.utilities.qr

import android.content.Context
import android.content.Intent
import android.graphics.Color
import android.os.Build
import android.os.Bundle
import android.view.Gravity
import android.view.View
import android.view.WindowManager
import android.widget.FrameLayout
import android.widget.ImageView
import androidx.appcompat.app.AppCompatActivity
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.text

/** Mã QR toàn màn hình, nền trắng, sáng tối đa. Dùng tốt trên TV. */
class QrFullActivity : AppCompatActivity() {

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val e = QrStore.get(this, intent.getStringExtra(EXTRA_ID)) ?: run { finish(); return }
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        window.attributes = window.attributes.apply { screenBrightness = 1f }
        @Suppress("DEPRECATION")
        window.decorView.systemUiVisibility = View.SYSTEM_UI_FLAG_FULLSCREEN or View.SYSTEM_UI_FLAG_HIDE_NAVIGATION or
            View.SYSTEM_UI_FLAG_IMMERSIVE_STICKY or View.SYSTEM_UI_FLAG_LAYOUT_STABLE
        if (Build.VERSION.SDK_INT >= 21) window.statusBarColor = Color.WHITE

        val img = ImageView(this).apply {
            scaleType = ImageView.ScaleType.FIT_CENTER
            contentDescription = e.title
        }
        val root = FrameLayout(this).apply {
            setBackgroundColor(Color.WHITE)
            isFocusable = true
            isClickable = true
            setOnClickListener { finish() }
            addView(img, FrameLayout.LayoutParams(MATCH, MATCH, Gravity.CENTER))
            addView(text(e.title, 18f, C.INK, bold = true).apply { gravity = Gravity.CENTER },
                FrameLayout.LayoutParams(MATCH, WRAP, Gravity.BOTTOM).apply { bottomMargin = dp(20); leftMargin = dp(24); rightMargin = dp(24) })
        }
        setContentView(root)
        root.post {
            val side = (minOf(root.width, root.height) * 0.8f).toInt().coerceAtLeast(dp(200))
            (img.layoutParams as FrameLayout.LayoutParams).apply { width = side; height = side }
            img.requestLayout()
            Thread {
                val b = try { QrCodec.encode(e.payload, side, e.color, QrUi.logo(this, e.logo)) } catch (_: Throwable) { null }
                runOnUiThread { if (b != null) img.setImageBitmap(b) }
            }.start()
        }
    }

    companion object {
        const val EXTRA_ID = "id"
        fun open(ctx: Context, id: String) {
            ctx.startActivity(Intent(ctx, QrFullActivity::class.java).putExtra(EXTRA_ID, id))
        }
    }
}
