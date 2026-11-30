package com.projifylab.utilities.ui

import com.projifylab.utilities.core.tr

import android.content.Context
import android.content.Intent
import android.graphics.Canvas
import android.graphics.Paint
import android.graphics.RectF
import android.os.Bundle
import android.os.Environment
import android.provider.Settings
import android.view.Gravity
import android.view.View
import android.widget.CheckBox
import android.widget.LinearLayout
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import com.projifylab.utilities.R
import com.projifylab.utilities.core.BtnKind
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.Fmt
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.appBar
import com.projifylab.utilities.core.BarMenu
import com.projifylab.utilities.core.barButton
import com.projifylab.utilities.core.button
import com.projifylab.utilities.core.card
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.icon
import com.projifylab.utilities.core.iconBox
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox
import java.io.File

/** Dọn dẹp: bộ nhớ đệm của app, file APK đã tải, file tạm, thư mục trống, file lớn, gỡ ứng dụng. */
class CleanupActivity : AppCompatActivity() {

    private class Group(val key: String, val title: String, var files: List<File> = emptyList(), var checked: Boolean = true) {
        val bytes: Long get() = files.sumOf { if (it.isFile) it.length() else 0L }
    }

    private lateinit var body: LinearLayout
    private var scanning = false
    private var groups = listOf<Group>()
    private var large = listOf<File>()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val page = vbox().apply { setBackgroundColor(C.BG) }
        page.addView(appBar(tr("Dọn dẹp"), { finish() },
            barButton(R.drawable.ic_refresh, tr("Quét lại")) { scan() },
            listOf(
                BarMenu(tr("Gỡ ứng dụng")) { startActivity(Intent(this, AppsUninstallActivity::class.java)) },
                BarMenu(tr("Bộ nhớ hệ thống")) { if (!Device.safeStart(this, Intent(Settings.ACTION_INTERNAL_STORAGE_SETTINGS))) Device.safeStart(this, Intent(Settings.ACTION_SETTINGS)) },
            )), lp(MATCH, WRAP))
        page.addView(View(this).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
        body = vbox()
        page.addView(scrollPage(body), lp(MATCH, 0, 1f))
        setContentView(com.projifylab.utilities.core.Nav.wrap(this, page, "cleanup"))
    }

    override fun onResume() {
        super.onResume()
        scan()
    }

    private fun scan() {
        if (scanning) return
        scanning = true
        render()
        val ctx = applicationContext
        val hasFiles = Device.hasAllFiles(ctx)
        Thread {
            val cache = mutableListOf<File>()
            listOfNotNull(ctx.cacheDir, ctx.externalCacheDir).forEach { d -> d.walkTopDown().filter { it.isFile }.forEach { cache += it } }

            val apks = mutableListOf<File>()
            val temps = mutableListOf<File>()
            val empty = mutableListOf<File>()
            val big = mutableListOf<File>()
            // File APK app đã tải về
            ctx.getExternalFilesDir(Environment.DIRECTORY_DOWNLOADS)?.walkTopDown()?.filter { it.isFile && (it.name.endsWith(".apk") || it.name.endsWith(".part")) }?.forEach { apks += it }

            if (hasFiles) {
                val root = Environment.getExternalStorageDirectory()
                fun walk(d: File, depth: Int) {
                    if (depth > 8) return
                    val kids = d.listFiles() ?: return
                    if (kids.isEmpty() && depth > 0) { empty += d; return }
                    for (k in kids) {
                        if (k.isDirectory) {
                            if (depth == 0 && k.name == "Android") continue
                            if (k.name == ".thumbnails") { k.walkTopDown().filter { it.isFile }.forEach { temps += it }; continue }
                            walk(k, depth + 1)
                        } else {
                            val n = k.name.lowercase()
                            when {
                                n.endsWith(".apk") -> apks += k
                                n.endsWith(".tmp") || n.endsWith(".temp") || n.endsWith(".log") || n.endsWith(".part") || n.endsWith(".crdownload") -> temps += k
                            }
                            if (k.length() > 100L * 1024 * 1024) big += k
                        }
                    }
                }
                walk(root, 0)
            }
            big.sortByDescending { it.length() }
            runOnUiThread {
                val old = groups.associate { it.key to it.checked }
                groups = listOf(
                    Group("cache", tr("Bộ nhớ đệm của app"), cache),
                    Group("apk", "File APK", apks.distinctBy { it.absolutePath }),
                    Group("temp", tr("File tạm & log"), temps),
                    Group("empty", tr("Thư mục trống"), empty),
                ).onEach { g -> old[g.key]?.let { g.checked = it } }
                large = big
                scanning = false
                if (!isFinishing) render()
            }
        }.start()
    }

    private fun total(): Long = groups.filter { it.checked }.sumOf { it.bytes }

    private fun render() {
        body.removeAllViews()
        body.gravity = Gravity.CENTER_HORIZONTAL

        val ring = RingView(this).apply {
            fraction = if (scanning) 0f else 0.38f
            label = if (scanning) "…" else Fmt.size(total())
            sub = if (scanning) tr("Đang quét") else tr("có thể dọn")
        }
        body.addView(ring, LinearLayout.LayoutParams(dp(188), dp(188)).margins(t = dp(8), b = dp(20)))

        if (!Device.hasAllFiles(this)) {
            body.addView(card(16).apply {
                val r = hbox(12)
                r.addView(iconBox(R.drawable.ic_folder, C.AMBER, C.AMBER_SOFT, 40, 20, 12))
                r.addView(text(tr("Cần quyền truy cập file"), 14f, C.INK, bold = true, lines = 2), lp(0, WRAP, 1f))
                addView(r)
                addView(button(tr("Cấp quyền"), BtnKind.PRIMARY) { Device.requestAllFiles(this@CleanupActivity) }, lp(WRAP, WRAP).margins(t = dp(12)))
            }, lp().margins(b = dp(14)))
        }

        val list = vbox().apply {
            background = roundRect(C.CARD, dpf(20f))
            setPadding(dp(16), dp(4), dp(16), dp(4))
        }
        groups.forEachIndexed { i, g ->
            if (i > 0) list.addView(View(this).apply { setBackgroundColor(0xFFEEF1F8.toInt()) }, lp(MATCH, 1))
            list.addView(hbox(12).apply {
                minimumHeight = dp(56)
                isFocusable = true; isClickable = true
                background = ContextCompat.getDrawable(context, R.drawable.bg_row)
                val cb = CheckBox(context).apply {
                    isChecked = g.checked
                    buttonTintList = android.content.res.ColorStateList.valueOf(C.PURPLE)
                    isClickable = false; isFocusable = false
                }
                addView(cb)
                addView(text(g.title, 14f, C.INK, bold = true), lp(0, WRAP, 1f))
                addView(text(if (g.key == "empty") g.files.size.toString() else Fmt.size(g.bytes), 13f, C.INK2))
                setOnClickListener { g.checked = !g.checked; render() }
            })
        }
        if (large.isNotEmpty()) {
            list.addView(View(this).apply { setBackgroundColor(0xFFEEF1F8.toInt()) }, lp(MATCH, 1))
            list.addView(linkRow(R.drawable.ic_file, tr("File lớn (> 100 MB)"), large.size.toString()) { chooseLarge() })
        }
        if (groups.isNotEmpty()) body.addView(list, lp())

        val more = vbox().apply {
            background = roundRect(C.CARD, dpf(20f))
            setPadding(dp(16), dp(4), dp(16), dp(4))
        }
        more.addView(linkRow(R.drawable.ic_store, tr("Gỡ ứng dụng"), "") {
            startActivity(Intent(this, AppsUninstallActivity::class.java))
        })
        more.addView(View(this).apply { setBackgroundColor(0xFFEEF1F8.toInt()) }, lp(MATCH, 1))
        more.addView(linkRow(R.drawable.ic_settings, tr("Bộ nhớ hệ thống"), "") {
            if (!Device.safeStart(this, Intent(Settings.ACTION_INTERNAL_STORAGE_SETTINGS))) Device.safeStart(this, Intent(Settings.ACTION_SETTINGS))
        })
        body.addView(more, lp().margins(t = dp(14)))

        val t = total()
        body.addView(button(if (scanning) tr("Đang quét…") else if (t > 0) tr("Dọn ${Fmt.size(t)}") else tr("Dọn"), BtnKind.PURPLE) {
            if (!scanning) clean()
        }.apply { isEnabled = !scanning && groups.any { it.checked && it.files.isNotEmpty() } }, lp(MATCH, dp(54)).margins(t = dp(20)))
    }

    private fun linkRow(iconRes: Int, title: String, value: String, onClick: () -> Unit): View = hbox(12).apply {
        minimumHeight = dp(56)
        isFocusable = true; isClickable = true
        background = ContextCompat.getDrawable(context, R.drawable.bg_row)
        addView(icon(iconRes, C.BLUE, 20).apply { (layoutParams as LinearLayout.LayoutParams).leftMargin = dp(8) })
        addView(text(title, 14f, C.INK, bold = true), lp(0, WRAP, 1f).margins(l = dp(6)))
        if (value.isNotEmpty()) addView(text(value, 13f, C.INK2))
        addView(icon(R.drawable.ic_forward, C.MUTED, 18))
        setOnClickListener { onClick() }
    }

    private fun chooseLarge() {
        val names = large.map { "${it.name} · ${Fmt.size(it.length())}" }.toTypedArray()
        val picked = BooleanArray(large.size)
        AlertDialog.Builder(this)
            .setTitle(tr("File lớn"))
            .setMultiChoiceItems(names, picked) { _, i, on -> picked[i] = on }
            .setPositiveButton(tr("Xoá đã chọn")) { _, _ ->
                var n = 0
                large.forEachIndexed { i, f -> if (picked[i] && f.delete()) n++ }
                Toast.makeText(this, tr("Đã xoá $n file"), Toast.LENGTH_SHORT).show()
                scan()
            }
            .setNegativeButton(tr("Huỷ"), null)
            .show()
    }

    private fun clean() {
        val sel = groups.filter { it.checked }
        val bytes = total()
        Thread {
            sel.forEach { g ->
                if (g.key == "empty") g.files.sortedByDescending { it.absolutePath.length }.forEach { it.delete() }
                else g.files.forEach { it.delete() }
            }
            runOnUiThread {
                Toast.makeText(this, tr("Đã dọn ${Fmt.size(bytes)}"), Toast.LENGTH_SHORT).show()
                scan()
            }
        }.start()
    }

    /** Vòng tròn tổng dung lượng. */
    class RingView(ctx: Context) : View(ctx) {
        var fraction = 0f
        var label = ""
        var sub = ""
        private val track = Paint(Paint.ANTI_ALIAS_FLAG).apply { style = Paint.Style.STROKE; color = 0xFFE4DCFF.toInt(); strokeWidth = ctx.dpf(16f) }
        private val arc = Paint(Paint.ANTI_ALIAS_FLAG).apply { style = Paint.Style.STROKE; color = C.PURPLE; strokeWidth = ctx.dpf(16f); strokeCap = Paint.Cap.ROUND }
        private val big = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = C.INK; textSize = ctx.dpf(30f); textAlign = Paint.Align.CENTER; isFakeBoldText = true }
        private val small = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = C.MUTED; textSize = ctx.dpf(13f); textAlign = Paint.Align.CENTER }
        private val rect = RectF()

        override fun onDraw(canvas: Canvas) {
            val sw = track.strokeWidth
            rect.set(sw / 2, sw / 2, width - sw / 2, height - sw / 2)
            canvas.drawArc(rect, 0f, 360f, false, track)
            if (fraction > 0) canvas.drawArc(rect, -90f, 360f * fraction, false, arc)
            var size = context.dpf(30f)
            big.textSize = size
            while (big.measureText(label) > width - sw * 3 && size > context.dpf(14f)) { size -= 1f; big.textSize = size }
            canvas.drawText(label, width / 2f, height / 2f + context.dpf(4f), big)
            canvas.drawText(sub, width / 2f, height / 2f + context.dpf(26f), small)
        }
    }
}
