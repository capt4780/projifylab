package com.projifylab.utilities.ui

import com.projifylab.utilities.core.tr
import com.projifylab.utilities.core.layoutMode

import android.os.Bundle
import android.view.Gravity
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.HorizontalScrollView
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.TextView
import android.widget.Toast
import androidx.core.content.ContextCompat
import androidx.fragment.app.Fragment
import com.projifylab.utilities.R
import com.projifylab.utilities.core.BtnKind
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.Fmt
import com.projifylab.utilities.core.ImageLoader
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.Repo
import com.projifylab.utilities.core.StoreApp
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.appBar
import com.projifylab.utilities.core.BarMenu
import com.projifylab.utilities.core.barButton
import com.projifylab.utilities.core.button
import com.projifylab.utilities.core.card
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.iconButton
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
import com.projifylab.utilities.download.Installer

class StoreFragment : Fragment() {

    private enum class Filter { ALL, INSTALLED, UPDATES }

    private var filter = Filter.ALL
    private lateinit var chips: LinearLayout
    private lateinit var list: LinearLayout
    private val lastStates = mutableMapOf<String, Downloader.State>()
    private val bars = mutableMapOf<String, ProgressBar>()
    private val metas = mutableMapOf<String, TextView>()

    private val repoListener: () -> Unit = { render() }
    private val dlListener: (Downloader.Job) -> Unit = { j ->
        if (lastStates[j.id] != j.state) render() else {
            bars[j.id]?.progress = (j.fraction * 1000).toInt()
            metas[j.id]?.text = progressText(j)
        }
    }

    override fun onCreateView(inflater: LayoutInflater, container: ViewGroup?, savedInstanceState: Bundle?): View {
        val ctx = requireContext()
        val root = ctx.vbox().apply { setBackgroundColor(C.BG) }
        val reload = {
            Repo.refresh(ctx) { ok -> if (!ok && isAdded) Toast.makeText(ctx, tr("Không tải được danh sách: ${Repo.lastError ?: ""}"), Toast.LENGTH_LONG).show() }
        }
        root.addView(ctx.appBar("Kho APK", { requireActivity().finish() },
            ctx.barButton(R.drawable.ic_refresh, tr("Làm mới")) { reload() },
            listOf(
                BarMenu(tr("Xem hoạt động tải xuống")) { MainActivity.openTab(requireActivity(), MainActivity.TAB_ACTIVITY) },
                BarMenu(tr("Quyền cài ứng dụng")) { Device.safeStart(ctx, Device.installPermissionIntent(ctx)) },
            )), lp(MATCH, WRAP))
        root.addView(View(ctx).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))

        val body = ctx.vbox()
        chips = ctx.hbox(8)
        body.addView(HorizontalScrollView(ctx).apply {
            isHorizontalScrollBarEnabled = false
            clipToPadding = false
            addView(chips)
        }, lp(MATCH, WRAP).margins(b = ctx.dp(14)))
        list = ctx.vbox()
        body.addView(list, lp(MATCH, WRAP))
        root.addView(ctx.scrollPage(body), lp(MATCH, 0, 1f))
        render()
        return root
    }

    override fun onStart() {
        super.onStart()
        Repo.addListener(repoListener)
        Downloader.addListener(dlListener)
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

    override fun onHiddenChanged(hidden: Boolean) {
        super.onHiddenChanged(hidden)
        if (!hidden) render()
    }

    private fun installed(a: StoreApp): Long? = Device.installedVersion(requireContext(), a.pkg)
    private fun hasUpdate(a: StoreApp): Boolean = installed(a)?.let { a.versionCode > 0 && a.versionCode > it } ?: false

    private fun render() {
        if (!isAdded || !::list.isInitialized) return
        val ctx = requireContext()
        val apps = Repo.manifest.apps
        val updates = apps.count { hasUpdate(it) }

        chips.removeAllViews()
        chips.addView(chip(tr("Tất cả"), Filter.ALL, 0))
        chips.addView(chip(tr("Đã cài"), Filter.INSTALLED, 0))
        chips.addView(chip(tr("Có cập nhật"), Filter.UPDATES, updates))

        list.removeAllViews()
        lastStates.clear(); bars.clear(); metas.clear()
        Downloader.all().forEach { lastStates[it.id] = it.state }

        val shown = when (filter) {
            Filter.ALL -> apps
            Filter.INSTALLED -> apps.filter { installed(it) != null }
            Filter.UPDATES -> apps.filter { hasUpdate(it) }
        }
        if (shown.isEmpty()) {
            val msg = when {
                Repo.loading && apps.isEmpty() -> tr("Đang tải danh sách…")
                apps.isEmpty() && Repo.lastError != null -> tr("Không kết nối được máy chủ")
                apps.isEmpty() -> tr("Chưa có ứng dụng")
                else -> tr("Không có ứng dụng nào")
            }
            list.addView(ctx.card(24).apply {
                gravity = Gravity.CENTER
                addView(ctx.text(msg, 15f, C.INK2).apply { gravity = Gravity.CENTER }, lp(MATCH, WRAP))
            })
            return
        }

        val span = when { big() -> 2; ctx.screenWidthDp >= 600 -> 2; else -> 1 }
        val gap = ctx.dp(12)
        shown.chunked(span).forEachIndexed { r, row ->
            val line = com.projifylab.utilities.core.EqualRow(ctx)
            for (i in 0 until span) {
                val v = if (i < row.size) item(row[i]) else View(ctx)
                line.addView(v, com.projifylab.utilities.core.cellLp(if (i > 0) gap else 0))
            }
            list.addView(line, lp(MATCH, WRAP).margins(t = if (r > 0) gap else 0))
        }
    }

    private fun chip(label: String, f: Filter, badge: Int): View {
        val ctx = requireContext()
        val selected = filter == f
        return ctx.hbox(6).apply {
            background = roundRect(if (selected) C.BLUE else C.CARD, ctx.dpf(20f))
            setPadding(ctx.dp(16), 0, ctx.dp(if (badge > 0) 10 else 16), 0)
            minimumHeight = ctx.dp(40)
            isFocusable = true
            isClickable = true
            if (android.os.Build.VERSION.SDK_INT >= 23) foreground = ContextCompat.getDrawable(ctx, R.drawable.bg_focus_ring)
            addView(ctx.text(label, 13f, if (selected) C.WHITE else C.INK, bold = selected))
            if (badge > 0) {
                addView(ctx.text(badge.toString(), 11f, if (selected) C.BLUE else C.WHITE, bold = true).apply {
                    gravity = Gravity.CENTER
                    background = roundRect(if (selected) C.WHITE else C.BLUE, ctx.dpf(9f))
                    minWidth = ctx.dp(18)
                    setPadding(ctx.dp(5), 0, ctx.dp(5), 0)
                }, LinearLayout.LayoutParams(WRAP, ctx.dp(18)))
            }
            setOnClickListener { filter = f; render() }
        }
    }

    private fun progressText(j: Downloader.Job): String =
        if (j.total > 0) "${Fmt.size(j.done)} / ${Fmt.size(j.total)}" else Fmt.size(j.done)

    private fun big() = requireContext().layoutMode() == com.projifylab.utilities.core.LayoutMode.WIDE

    private fun item(a: StoreApp): View {
        val ctx = requireContext()
        val big = big()
        val inst = installed(a)
        val update = hasUpdate(a)
        val job = Downloader.get(a.id)
        val ready = Downloader.downloadedFile(ctx, a.id)

        val c = ctx.card(if (big) 20 else 16)
        val head = ctx.hbox(if (big) 16 else 12)
        val img = ImageView(ctx).apply {
            scaleType = ImageView.ScaleType.CENTER_CROP
            background = roundRect(C.BLUE_SOFT, ctx.dpf(16f))
            clipToOutline = true
            outlineProvider = android.view.ViewOutlineProvider.BACKGROUND
        }
        ImageLoader.load(img, a.icon, R.drawable.ic_store)
        if (a.icon.isBlank()) {
            img.scaleType = ImageView.ScaleType.CENTER
            img.imageTintList = android.content.res.ColorStateList.valueOf(C.BLUE)
        }
        head.addView(img, LinearLayout.LayoutParams(ctx.dp(if (big) 64 else 56), ctx.dp(if (big) 64 else 56)))

        val col = ctx.vbox()
        col.addView(ctx.text(a.name, if (big) 18f else 15f, C.INK, bold = true, lines = 2))
        val metaText = when {
            job != null && (job.state == Downloader.State.RUNNING || job.state == Downloader.State.QUEUED) -> progressText(job)
            job != null && job.state == Downloader.State.PAUSED -> tr("Tạm dừng · ${progressText(job)}")
            job != null && job.state == Downloader.State.FAILED && job.error != null -> job.error ?: ""
            ready != null -> tr("Đã tải · ${Fmt.size(ready.length())}")
            update -> listOfNotNull("v" + (a.versionName.ifBlank { a.versionCode.toString() }), a.size.takeIf { it > 0 }?.let { Fmt.size(it) }).joinToString(" · ")
            else -> listOfNotNull(a.versionName.takeIf { it.isNotBlank() }?.let { "v$it" }, a.size.takeIf { it > 0 }?.let { Fmt.size(it) }).joinToString(" · ")
        }
        val metaColor = when {
            job != null && job.state == Downloader.State.FAILED -> C.RED
            ready != null -> C.GREEN
            else -> C.MUTED
        }
        val meta = ctx.text(metaText, if (big) 14f else 12f, metaColor, lines = 2)
        if (job != null && (job.state == Downloader.State.RUNNING || job.state == Downloader.State.QUEUED)) {
            val bar = ctx.progress().apply { progress = (job.fraction * 1000).toInt() }
            bars[a.id] = bar
            col.addView(bar, lp(MATCH, ctx.dp(6)).margins(t = ctx.dp(6), b = ctx.dp(4)))
            metas[a.id] = meta
        }
        col.addView(meta)
        head.addView(col, lp(0, WRAP, 1f))
        c.addView(head)

        if (update && a.changelog.isNotBlank()) {
            c.addView(ctx.text(a.changelog, 13f, C.INK2, lines = 2).apply { setLineSpacing(0f, 1.15f) }, lp().margins(t = ctx.dp(10)))
        }

        val actions = ctx.hbox(8)
        fun add(label: String, kind: BtnKind, weight: Boolean = true, cb: () -> Unit) {
            actions.addView(ctx.button(label, kind, cb), if (weight && !big) lp(0, WRAP, 1f) else lp(WRAP, WRAP))
        }
        when {
            job != null && (job.state == Downloader.State.RUNNING || job.state == Downloader.State.QUEUED) -> {
                add(tr("Tạm dừng"), BtnKind.OUTLINE) { Downloader.pause(a.id) }
                add(tr("Huỷ"), BtnKind.DANGER) { Downloader.cancel(ctx, a.id) }
            }
            job != null && job.state == Downloader.State.PAUSED -> {
                add(tr("Tiếp tục"), BtnKind.PRIMARY) { startDownload(a) }
                add(tr("Huỷ"), BtnKind.DANGER) { Downloader.cancel(ctx, a.id) }
            }
            ready != null && (inst == null || update) -> {
                add(tr("Cài đặt"), BtnKind.PRIMARY) { Installer.install(ctx, ready) }
                if (inst != null) add(tr("Mở"), BtnKind.OUTLINE, false) { Device.launch(ctx, a.pkg) }
            }
            update -> {
                add(tr("Cập nhật"), BtnKind.PRIMARY) { startDownload(a) }
                add(tr("Mở"), BtnKind.OUTLINE, false) { Device.launch(ctx, a.pkg) }
            }
            inst != null -> {
                add(tr("Mở"), BtnKind.PRIMARY) { if (!Device.launch(ctx, a.pkg)) Toast.makeText(ctx, tr("Ứng dụng không có màn hình mở"), Toast.LENGTH_SHORT).show() }
                add(tr("Gỡ"), BtnKind.OUTLINE, false) { Device.uninstall(ctx, a.pkg) }
            }
            else -> add(tr("Tải & cài"), BtnKind.PRIMARY) { startDownload(a) }
        }
        c.addView(actions, lp().margins(t = ctx.dp(if (big) 16 else 14)))
        return c
    }

    private fun startDownload(a: StoreApp) {
        val act = activity ?: return
        Device.requestNotify(act)
        Downloader.start(act, a.id, a.name, a.url, a.mirror, a.sha256, a.size, autoInstall = true)
    }

    @Suppress("unused")
    private fun pad() = requireContext().pagePad()
}
