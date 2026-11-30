package com.projifylab.utilities.ui

import com.projifylab.utilities.core.tr
import com.projifylab.utilities.core.Nav
import com.projifylab.utilities.core.Fmt
import com.projifylab.utilities.core.isTwoPane
import com.projifylab.utilities.core.layoutMode
import com.projifylab.utilities.core.progress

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
import com.projifylab.utilities.core.ImageLoader
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.Repo
import com.projifylab.utilities.core.Utility
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.appBar
import com.projifylab.utilities.core.barButton
import com.projifylab.utilities.core.BarMenu
import android.widget.Toast
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.iconBox
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.pagePad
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
        return ctx.appBar("Utilities", null,
            ctx.barButton(R.drawable.ic_refresh, tr("Làm mới")) {
                Repo.refresh(ctx) { ok -> if (isAdded && !ok) Toast.makeText(ctx, tr("Không kết nối được máy chủ"), Toast.LENGTH_SHORT).show() }
            },
            listOf(
                BarMenu(tr("Kiểm tra cập nhật")) { Common.checkUpdate(requireActivity()) },
                BarMenu(tr("Giới thiệu")) { Common.about(requireActivity()) },
            ))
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

    private fun span(): Int = 3

    private val big: Boolean get() = requireContext().isTwoPane()

    private fun render() {
        if (!isAdded || !::body.isInitialized) return
        val ctx = requireContext()
        body.removeAllViews()
        lastStates.clear(); bars.clear(); pcts.clear()
        Downloader.all().forEach { lastStates[it.id] = it.state }

        Repo.updateAvailable(ctx)?.let { u ->
            body.addView(banner(
                R.drawable.ic_download, C.BLUE, C.BLUE_SOFT,
                tr("Có bản cập nhật ${u.versionName.ifBlank { u.versionCode.toString() }}"), "Xem"
            ) { startActivity(Intent(ctx, UpdateActivity::class.java)) }, lp().margins(b = ctx.dp(16)))
        }

        if (!Device.canInstall(ctx)) {
            body.addView(banner(
                R.drawable.ic_shield, C.AMBER, C.AMBER_SOFT, tr("Cần quyền cài ứng dụng"), tr("Bật")
            ) { Device.safeStart(ctx, Device.installPermissionIntent(ctx)) }, lp().margins(b = ctx.dp(16)))
        }

        if (!big) body.addView(ctx.text(tr("Tiện ích"), 16f, C.INK, bold = true), lp().margins(b = ctx.dp(12)))
        body.addView(grid(Repo.manifest.utilities))
        if (ctx.layoutMode() == com.projifylab.utilities.core.LayoutMode.WIDE) running()?.let { body.addView(it) }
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
            val line = com.projifylab.utilities.core.EqualRow(ctx)
            for (i in 0 until n) {
                val cell: View = if (i < row.size) tile(row[i]) else View(ctx)
                line.addView(cell, com.projifylab.utilities.core.cellLp(if (i > 0) gap else 0))
            }
            wrap.addView(line, lp(MATCH, WRAP).margins(t = if (r > 0) gap else 0))
        }
        return wrap
    }

    private fun tile(u: Utility): View {
        val ctx = requireContext()
        val tv = Device.isTv(ctx)
        val st = Nav.style(u.key)
        val box = if (big) 64 else 52
        return ctx.vbox().apply {
            gravity = Gravity.CENTER
            background = ContextCompat.getDrawable(ctx, R.drawable.bg_tile)
            setPadding(ctx.dp(6), ctx.dp(if (big) 20 else 14), ctx.dp(6), ctx.dp(if (big) 18 else 12))
            if (big) minimumHeight = ctx.dp(148)
            isFocusable = true
            isClickable = true
            contentDescription = tr(u.name)
            if (u.type == "web" && u.icon.isNotBlank()) {
                val img = ImageView(ctx).apply { scaleType = ImageView.ScaleType.CENTER_CROP }
                val frame = FrameLayout(ctx).apply {
                    background = roundRect(st.bg, ctx.dpf(16f))
                    clipToOutline = true
                    outlineProvider = android.view.ViewOutlineProvider.BACKGROUND
                    addView(img, FrameLayout.LayoutParams(MATCH, MATCH))
                }
                ImageLoader.load(img, u.icon, R.drawable.ic_globe)
                addView(frame, LinearLayout.LayoutParams(ctx.dp(box), ctx.dp(box)))
            } else {
                addView(ctx.iconBox(st.icon, st.tint, st.bg, box, if (big) 30 else 26, if (big) 18 else 16))
            }
            addView(ctx.text(tr(u.name), if (tv) 16f else if (big) 15f else if (ctx.screenWidthDp < 360) 12f else 13f, C.INK, bold = true, lines = 2).apply {
                gravity = Gravity.CENTER
                setLineSpacing(0f, 1.05f)
            }, lp(MATCH, WRAP).margins(t = ctx.dp(if (big) 12 else 8)))
            setOnClickListener { open(u) }
        }
    }

    /** Mục "Đang chạy" trên PC/TV: các lượt tải đang diễn ra. */
    private fun running(): View? {
        val ctx = requireContext()
        val list = Downloader.active()
        if (list.isEmpty()) return null
        val box = ctx.vbox()
        box.addView(ctx.text(tr("Đang chạy"), 16f, C.INK, bold = true), lp().margins(t = ctx.dp(24), b = ctx.dp(12)))
        val card = ctx.vbox().apply {
            background = roundRect(C.CARD, ctx.dpf(20f))
            setPadding(ctx.dp(16), ctx.dp(4), ctx.dp(16), ctx.dp(4))
        }
        list.forEachIndexed { i, j ->
            if (i > 0) card.addView(View(ctx).apply { setBackgroundColor(0xFFEEF1F8.toInt()) }, lp(MATCH, 1))
            card.addView(ctx.hbox(14).apply {
                minimumHeight = ctx.dp(72)
                isFocusable = true
                isClickable = true
                background = ContextCompat.getDrawable(ctx, R.drawable.bg_row)
                setOnClickListener { (activity as? MainActivity)?.selectTab(MainActivity.TAB_ACTIVITY) }
                val s = Nav.style("store")
                addView(ctx.iconBox(s.icon, s.tint, s.bg, 44, 22, 12))
                addView(ctx.vbox().apply {
                    addView(ctx.hbox(12).apply {
                        addView(ctx.text(j.title, 15f, C.INK, bold = true), lp(0, WRAP, 1f))
                        addView(ctx.text(Fmt.size(j.done) + " / " + Fmt.size(j.total), 13f, C.MUTED))
                    })
                    addView(ctx.progress().apply { max = 1000; progress = (j.fraction * 1000).toInt() }, lp(MATCH, ctx.dp(6)).margins(t = ctx.dp(8)))
                }, lp(0, WRAP, 1f))
            })
        }
        box.addView(card)
        return box
    }

    private fun open(u: Utility) {
        Nav.openUtility(requireContext(), u)
    }
}
