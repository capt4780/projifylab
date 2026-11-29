package com.projifylab.utilities.ui

import android.content.Intent
import android.os.Bundle
import android.view.Gravity
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import androidx.core.content.ContextCompat
import androidx.fragment.app.Fragment
import com.projifylab.utilities.R
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.Fmt
import com.projifylab.utilities.core.ImageLoader
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.Repo
import com.projifylab.utilities.core.Utility
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.iconBox
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.pagePad
import com.projifylab.utilities.core.progress
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.screenWidthDp
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox
import com.projifylab.utilities.download.Downloader

class HomeFragment : Fragment() {

    private lateinit var body: LinearLayout
    private val repoListener: () -> Unit = { render() }
    private val lastStates = mutableMapOf<String, Downloader.State>()
    private val bars = mutableMapOf<String, android.widget.ProgressBar>()
    private val pcts = mutableMapOf<String, android.widget.TextView>()
    private val dlListener: (Downloader.Job) -> Unit = { j ->
        if (lastStates[j.id] != j.state) render() else {
            bars[j.id]?.progress = (j.fraction * 1000).toInt()
            pcts[j.id]?.text = "${(j.fraction * 100).toInt()}%"
        }
    }

    override fun onCreateView(inflater: LayoutInflater, container: ViewGroup?, savedInstanceState: Bundle?): View {
        val ctx = requireContext()
        body = ctx.vbox()
        val root = ctx.vbox().apply { setBackgroundColor(C.BG) }
        root.addView(header(), lp(MATCH, WRAP))
        root.addView(View(ctx).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
        root.addView(ctx.scrollPage(body), lp(MATCH, 0, 1f))
        render()
        return root
    }

    private fun header(): View {
        val ctx = requireContext()
        return ctx.hbox(10).apply {
            setBackgroundColor(C.CARD)
            val pad = ctx.pagePad()
            setPadding(pad - ctx.dp(6), ctx.dp(8), pad, ctx.dp(8))
            minimumHeight = ctx.dp(72)
            addView(ImageView(ctx).apply {
                setImageResource(R.drawable.logo_light)
                contentDescription = "Projify Lab"
                scaleType = ImageView.ScaleType.FIT_CENTER
            }, LinearLayout.LayoutParams(ctx.dp(56), ctx.dp(56)))
            addView(ctx.text(getString(R.string.app_name), if (ctx.screenWidthDp >= 840) 22f else 18f, C.INK, bold = true), lp(0, WRAP, 1f))
        }
    }

    override fun onStart() {
        super.onStart()
        Repo.addListener(repoListener)
        Downloader.addListener(dlListener)
        render()
    }

    override fun onStop() {
        Repo.removeListener(repoListener)
        Downloader.removeListener(dlListener)
        super.onStop()
    }

    override fun onResume() {
        super.onResume()
        render()
    }

    private fun span(): Int {
        val ctx = requireContext()
        val w = ctx.screenWidthDp
        return when {
            Device.isTv(ctx) -> 5
            w >= 1100 -> 6
            w >= 840 -> 5
            w >= 600 -> 4
            else -> 3
        }
    }

    private fun render() {
        if (!isAdded || !::body.isInitialized) return
        val ctx = requireContext()
        body.removeAllViews()
        lastStates.clear(); bars.clear(); pcts.clear()
        Downloader.all().forEach { lastStates[it.id] = it.state }

        Repo.updateAvailable(ctx)?.let { u ->
            body.addView(banner(
                R.drawable.ic_download, C.BLUE, C.BLUE_SOFT,
                "Có bản cập nhật ${u.versionName.ifBlank { u.versionCode.toString() }}", "Xem"
            ) { startActivity(Intent(ctx, UpdateActivity::class.java)) }, lp().margins(b = ctx.dp(16)))
        }

        if (!Device.canInstall(ctx)) {
            body.addView(banner(
                R.drawable.ic_shield, C.AMBER, C.AMBER_SOFT, "Cần quyền cài ứng dụng", "Bật"
            ) { Device.safeStart(ctx, Device.installPermissionIntent(ctx)) }, lp().margins(b = ctx.dp(16)))
        }

        body.addView(ctx.text("Tiện ích", 16f, C.INK, bold = true), lp().margins(b = ctx.dp(12)))
        body.addView(grid(Repo.manifest.utilities))

        val jobs = Downloader.all().filter { it.state != Downloader.State.FAILED || it.error != null }
        if (jobs.isNotEmpty()) {
            body.addView(ctx.text("Tải xuống", 16f, C.INK, bold = true), lp().margins(t = ctx.dp(24), b = ctx.dp(12)))
            val list = ctx.vbox(10)
            jobs.forEach { list.addView(jobRow(it)) }
            body.addView(list)
        }
    }

    private fun banner(iconRes: Int, tint: Int, bg: Int, title: String, action: String, onClick: () -> Unit): View {
        val ctx = requireContext()
        return ctx.hbox(14).apply {
            background = roundRect(bg, ctx.dpf(20f))
            foregroundCompat()
            setPadding(ctx.dp(16), ctx.dp(12), ctx.dp(16), ctx.dp(12))
            minimumHeight = ctx.dp(64)
            isFocusable = true
            isClickable = true
            setOnClickListener { onClick() }
            addView(ctx.iconBox(iconRes, C.WHITE, tint, 40, 20, 12))
            addView(ctx.text(title, 14f, C.INK, bold = true), lp(0, WRAP, 1f))
            addView(ctx.text(action, 14f, if (tint == C.BLUE) C.BLUE_DARK else C.AMBER, bold = true))
        }
    }

    private fun View.foregroundCompat() {
        if (android.os.Build.VERSION.SDK_INT >= 23) {
            foreground = ContextCompat.getDrawable(context, R.drawable.bg_focus_ring)
        }
    }

    private fun grid(items: List<Utility>): View {
        val ctx = requireContext()
        val n = span()
        val gap = ctx.dp(12)
        val wrap = ctx.vbox()
        items.chunked(n).forEachIndexed { r, row ->
            val line = ctx.hbox().apply { gravity = Gravity.TOP }
            for (i in 0 until n) {
                val cell: View = if (i < row.size) tile(row[i]) else View(ctx)
                val p = LinearLayout.LayoutParams(0, MATCH, 1f)
                if (i > 0) p.leftMargin = gap
                line.addView(cell, p)
            }
            wrap.addView(line, lp(MATCH, WRAP).margins(t = if (r > 0) gap else 0))
        }
        return wrap
    }

    private fun tile(u: Utility): View {
        val ctx = requireContext()
        val tv = Device.isTv(ctx)
        val (iconRes, tint, bg) = when (u.key) {
            "store" -> Triple(R.drawable.ic_store, C.BLUE, C.BLUE_SOFT)
            "files" -> Triple(R.drawable.ic_folder, C.BLUE, C.BLUE_SOFT)
            "browser" -> Triple(R.drawable.ic_globe, C.BLUE, C.BLUE_SOFT)
            "wifi" -> Triple(R.drawable.ic_wifi, C.PURPLE, C.PURPLE_SOFT)
            "cleanup" -> Triple(R.drawable.ic_cleanup, C.PURPLE, C.PURPLE_SOFT)
            else -> Triple(R.drawable.ic_globe, C.PURPLE, C.PURPLE_SOFT)
        }
        val box = if (tv) 64 else if (ctx.screenWidthDp >= 840) 60 else 52
        return ctx.vbox().apply {
            gravity = Gravity.CENTER_HORIZONTAL
            background = ContextCompat.getDrawable(ctx, R.drawable.bg_tile)
            setPadding(ctx.dp(6), ctx.dp(14), ctx.dp(6), ctx.dp(12))
            isFocusable = true
            isClickable = true
            contentDescription = u.name
            if (u.type == "web" && u.icon.isNotBlank()) {
                val img = ImageView(ctx).apply { scaleType = ImageView.ScaleType.CENTER_CROP }
                val frame = FrameLayout(ctx).apply {
                    background = roundRect(bg, ctx.dpf(16f))
                    clipToOutline = true
                    outlineProvider = android.view.ViewOutlineProvider.BACKGROUND
                    addView(img, FrameLayout.LayoutParams(MATCH, MATCH))
                }
                ImageLoader.load(img, u.icon, R.drawable.ic_globe)
                addView(frame, LinearLayout.LayoutParams(ctx.dp(box), ctx.dp(box)))
            } else {
                addView(ctx.iconBox(iconRes, tint, bg, box, if (tv) 30 else 26, 16))
            }
            addView(ctx.text(u.name, if (tv) 16f else if (ctx.screenWidthDp < 360) 12f else 13f, C.INK, bold = true, lines = 2).apply {
                gravity = Gravity.CENTER
                setLineSpacing(0f, 1.05f)
            }, lp(MATCH, WRAP).margins(t = ctx.dp(8)))
            setOnClickListener { open(u) }
        }
    }

    private fun open(u: Utility) {
        val ctx = requireContext()
        val main = activity as? MainActivity
        when (u.key) {
            "store" -> main?.selectTab(MainActivity.TAB_STORE)
            "files" -> main?.selectTab(MainActivity.TAB_FILES)
            "browser" -> startActivity(Intent(ctx, BrowserActivity::class.java))
            "wifi" -> startActivity(Intent(ctx, WifiSendActivity::class.java))
            "cleanup" -> startActivity(Intent(ctx, CleanupActivity::class.java))
            else -> if (u.url.isNotBlank()) {
                startActivity(
                    Intent(ctx, BrowserActivity::class.java)
                        .putExtra(BrowserActivity.EXTRA_URL, u.url)
                        .putExtra(BrowserActivity.EXTRA_APP_TITLE, u.name)
                )
            }
        }
    }

    private fun jobRow(j: Downloader.Job): View {
        val ctx = requireContext()
        return ctx.hbox(12).apply {
            background = roundRect(C.CARD, ctx.dpf(18f))
            setPadding(ctx.dp(14), ctx.dp(12), ctx.dp(14), ctx.dp(12))
            minimumHeight = ctx.dp(64)
            val done = j.state == Downloader.State.DONE
            addView(ctx.iconBox(
                if (done) R.drawable.ic_check else R.drawable.ic_download,
                if (done) C.GREEN else C.BLUE, if (done) C.GREEN_SOFT else C.BLUE_SOFT, 40, 20, 12
            ))
            val col = ctx.vbox()
            col.addView(ctx.text(j.title, 14f, C.INK, bold = true))
            when (j.state) {
                Downloader.State.RUNNING, Downloader.State.QUEUED -> {
                    val bar = ctx.progress().apply { progress = (j.fraction * 1000).toInt() }
                    bars[j.id] = bar
                    col.addView(bar, lp(MATCH, ctx.dp(6)).margins(t = ctx.dp(6)))
                }
                Downloader.State.PAUSED -> col.addView(ctx.text("Tạm dừng · ${Fmt.size(j.done)}", 12f, C.MUTED))
                Downloader.State.DONE -> col.addView(ctx.text("Đã tải · ${Fmt.size(j.total)}", 12f, C.MUTED))
                Downloader.State.FAILED -> col.addView(ctx.text(j.error ?: "Lỗi", 12f, C.RED, lines = 2))
            }
            addView(col, lp(0, WRAP, 1f))
            if (j.state == Downloader.State.RUNNING) {
                addView(ctx.text("${(j.fraction * 100).toInt()}%", 12f, C.BLUE_DARK, bold = true).also { pcts[j.id] = it })
            }
            isFocusable = true
            isClickable = true
            setOnClickListener { (activity as? MainActivity)?.selectTab(MainActivity.TAB_STORE) }
        }
    }
}
