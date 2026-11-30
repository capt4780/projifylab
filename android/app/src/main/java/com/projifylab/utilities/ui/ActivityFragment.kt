package com.projifylab.utilities.ui

import com.projifylab.utilities.core.tr

import android.content.Intent
import android.os.Bundle
import android.text.TextUtils
import android.view.Gravity
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.HorizontalScrollView
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.TextView
import androidx.appcompat.app.AlertDialog
import androidx.core.content.ContextCompat
import androidx.fragment.app.Fragment
import com.projifylab.utilities.R
import com.projifylab.utilities.core.BarMenu
import com.projifylab.utilities.core.BtnKind
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Fmt
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.Repo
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
import com.projifylab.utilities.core.progress
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox
import com.projifylab.utilities.core.LayoutMode
import com.projifylab.utilities.core.isTwoPane
import com.projifylab.utilities.core.layoutMode
import com.projifylab.utilities.download.Downloader
import com.projifylab.utilities.download.Installer
import com.projifylab.utilities.transfer.Transfer
import com.projifylab.utilities.transfer.TransferActivity
import java.io.File

/** Hoạt động: tải xuống, gởi & nhận, bản cập nhật — dùng chung cho mọi tiện ích. */
class ActivityFragment : Fragment() {

    private enum class Filter(val icon: Int, private val vi: String) {
        ALL(R.drawable.ic_activity, "Tất cả"), DOWNLOAD(R.drawable.ic_download, "Tải xuống"),
        TRANSFER(R.drawable.ic_xfer, "Gởi & nhận"), UPDATE(R.drawable.ic_refresh, "Cập nhật");
        val label: String get() = tr(vi)
    }

    private class Row(
        val key: String,
        val running: Boolean,
        val icon: Int, val tint: Int, val bg: Int,
        val name: String,
        val source: String,
        val meta: String,
        val metaColor: Int,
        val fraction: Float,
        val time: Long,
        val action: String? = null,
        val onAction: (() -> Unit)? = null,
        val onClick: (() -> Unit)? = null,
        val ok: Boolean = false,
        val kind: String = "dl",
    )

    private var filter = Filter.ALL
    private lateinit var body: LinearLayout
    private var signature = ""
    private val bars = mutableMapOf<String, Pair<ProgressBar, TextView>>()

    private val dl: (Downloader.Job) -> Unit = { refresh() }
    private val trListener: () -> Unit = { refresh() }
    private val repo: () -> Unit = { render() }

    override fun onCreateView(inflater: LayoutInflater, container: ViewGroup?, savedInstanceState: Bundle?): View {
        val ctx = requireContext()
        val page = ctx.vbox().apply { setBackgroundColor(C.BG) }
        page.addView(ctx.appBar(tr("Hoạt động"), null,
            ctx.barButton(R.drawable.ic_trash, tr("Xoá lịch sử")) { confirmClear() },
            listOf(
                BarMenu(tr("Mở Kho APK")) { HostActivity.openStore(requireActivity()) },
                BarMenu(tr("Mở Gởi & nhận file")) { startActivity(Intent(ctx, TransferActivity::class.java)) },
                BarMenu(tr("Thư mục đã nhận")) { HostActivity.openFiles(requireActivity(), Transfer.saveDir.absolutePath) },
            )), lp(MATCH, WRAP))
        page.addView(ctx.barLine(), lp(MATCH, 1))
        body = ctx.vbox()
        page.addView(ctx.scrollPage(body), lp(MATCH, 0, 1f))
        render()
        return page
    }

    override fun onStart() {
        super.onStart()
        Downloader.addListener(dl)
        Transfer.addListener(trListener)
        Repo.addListener(repo)
        render()
    }

    override fun onStop() {
        Downloader.removeListener(dl)
        Transfer.removeListener(trListener)
        Repo.removeListener(repo)
        super.onStop()
    }

    override fun onHiddenChanged(hidden: Boolean) {
        super.onHiddenChanged(hidden)
        if (!hidden) render()
    }

    private fun confirmClear() {
        val ctx = requireContext()
        AlertDialog.Builder(ctx)
            .setTitle(tr("Xoá lịch sử hoạt động?"))
            .setMessage(tr("File APK đã tải trong app cũng bị xoá."))
            .setPositiveButton(tr("Xoá")) { _, _ ->
                Downloader.clearFinished(ctx)
                Transfer.clearFinished()
                render()
            }
            .setNegativeButton(tr("Huỷ"), null)
            .show()
    }

    /* ---------------- Dữ liệu ---------------- */

    private fun matches(r: Row, f: Filter) = when (f) {
        Filter.ALL -> true
        Filter.DOWNLOAD -> r.kind == "dl"
        Filter.TRANSFER -> r.kind == "tr"
        Filter.UPDATE -> r.kind == "update"
    }

    private fun rows(): List<Row> = allRows().filter { matches(it, filter) }

    private fun allRows(): List<Row> {
        val ctx = requireContext()
        val out = mutableListOf<Row>()
        run {
            Downloader.all().forEach { j ->
                val running = j.state == Downloader.State.RUNNING || j.state == Downloader.State.QUEUED
                val web = j.id.startsWith("web-")
                val src = if (j.id == "projifylab-utilities-self") tr("Cập nhật") else if (web) tr("Trình duyệt") else "Kho APK"
                val meta = when (j.state) {
                    Downloader.State.RUNNING, Downloader.State.QUEUED -> if (j.total > 0) "${Fmt.size(j.done)} / ${Fmt.size(j.total)}" else Fmt.size(j.done)
                    Downloader.State.PAUSED -> tr("Tạm dừng · ${Fmt.size(j.done)}")
                    Downloader.State.DONE -> tr("Đã tải · ${Fmt.size(j.total)}")
                    Downloader.State.FAILED -> j.error ?: tr("Không tải được")
                }
                val done = j.state == Downloader.State.DONE
                out += Row(
                    "dl:${j.id}", running || j.state == Downloader.State.PAUSED,
                    if (done) R.drawable.ic_store else R.drawable.ic_download, C.BLUE, C.BLUE_SOFT,
                    j.title, src, meta,
                    if (j.state == Downloader.State.FAILED) C.RED else C.MUTED,
                    j.fraction, j.file.lastModified(),
                    action = if (done) tr("Cài đặt") else null,
                    onAction = if (done) ({ Installer.install(ctx, j.file) }) else null,
                    onClick = { if (src == "Kho APK") HostActivity.openStore(requireActivity()) },
                    kind = if (j.id == "projifylab-utilities-self") "update" else "dl",
                )
            }
            Downloader.leftoverFiles(ctx).forEach { f ->
                out += Row(
                    "file:${f.absolutePath}", false, R.drawable.ic_store, C.BLUE, C.BLUE_SOFT,
                    f.name, tr("Đã tải"), "${Fmt.size(f.length())} · ${Fmt.date(f.lastModified())}", C.MUTED, 1f, f.lastModified(),
                    action = tr("Cài đặt"), onAction = { Installer.install(ctx, f) },
                )
            }
        }
        run {
            synchronized(Transfer.items) { Transfer.items.toList() }.forEach { t ->
                val up = !t.incoming
                val running = !t.finished && !t.failed
                val meta = when {
                    t.finished -> (if (up) tr("Đã gởi · ") else tr("Đã nhận · ")) + Fmt.size(t.size)
                    t.failed -> if (up) tr("Gởi không thành công") else tr("Nhận không thành công")
                    else -> "${Fmt.size(t.done)} / ${Fmt.size(t.size)}"
                }
                val f: File? = t.file
                out += Row(
                    "tr:${t.id}", running,
                    if (up) R.drawable.ic_up else R.drawable.ic_down, if (up) C.BLUE else C.PURPLE, if (up) C.BLUE_SOFT else C.PURPLE_SOFT,
                    t.name, tr("Gởi & nhận"), meta, if (t.failed) C.RED else C.MUTED, t.fraction, Long.MAX_VALUE - t.id,
                    ok = t.finished,
                    kind = "tr",
                    onClick = {
                        if (f != null) HostActivity.openFiles(requireActivity(), f.parent)
                        else startActivity(Intent(ctx, TransferActivity::class.java))
                    },
                )
            }
        }
        return out
    }

    private fun refresh() {
        if (!isAdded || !::body.isInitialized) return
        val list = rows()
        val sig = list.joinToString("|") { it.key + ":" + it.running + ":" + it.meta.substringBefore(" / ").takeIf { _ -> !it.running }.orEmpty() }
        if (sig != signature) { render(); return }
        list.filter { it.running }.forEach { r ->
            bars[r.key]?.let { (bar, meta) ->
                bar.progress = (r.fraction * 1000).toInt()
                meta.text = r.meta
            }
        }
    }

    /* ---------------- Giao diện ---------------- */

    private fun render() {
        if (!isAdded || !::body.isInitialized) return
        val ctx = requireContext()
        body.removeAllViews()
        bars.clear()
        val list = rows()
        signature = list.joinToString("|") { it.key + ":" + it.running + ":" + it.meta.substringBefore(" / ").takeIf { _ -> !it.running }.orEmpty() }

        if (ctx.isTwoPane()) { renderTwoPane(list); return }

        val chips = ctx.hbox(8)
        Filter.values().filter { it != Filter.UPDATE }.forEach { f ->
            val on = f == filter
            chips.addView(ctx.text(f.label, 13f, if (on) C.WHITE else C.INK, bold = on).apply {
                gravity = Gravity.CENTER
                background = roundRect(if (on) C.BLUE else C.CARD, ctx.dpf(20f))
                setPadding(ctx.dp(16), 0, ctx.dp(16), 0)
                minHeight = ctx.dp(40)
                isFocusable = true; isClickable = true
                if (android.os.Build.VERSION.SDK_INT >= 23) foreground = ContextCompat.getDrawable(ctx, R.drawable.bg_focus_ring)
                setOnClickListener { filter = f; render() }
            }, LinearLayout.LayoutParams(WRAP, ctx.dp(40)))
        }
        body.addView(HorizontalScrollView(ctx).apply { isHorizontalScrollBarEnabled = false; addView(chips) }, lp().margins(b = ctx.dp(14)))

        Repo.updateAvailable(ctx)?.let { u ->
            body.addView(ctx.hbox(14).apply {
                background = roundRect(C.BLUE_SOFT, ctx.dpf(20f))
                setPadding(ctx.dp(16), ctx.dp(12), ctx.dp(16), ctx.dp(12))
                minimumHeight = ctx.dp(64)
                isFocusable = true; isClickable = true
                addView(ctx.iconBox(R.drawable.ic_download, C.WHITE, C.BLUE, 40, 20, 12))
                addView(ctx.text(tr("Có bản cập nhật ${u.versionName.ifBlank { u.versionCode.toString() }}"), 14f, C.INK, bold = true), lp(0, WRAP, 1f))
                addView(ctx.text("Xem", 14f, C.BLUE_DARK, bold = true))
                setOnClickListener { startActivity(Intent(ctx, UpdateActivity::class.java)) }
            }, lp().margins(b = ctx.dp(14)))
        }

        if (list.isEmpty()) {
            body.addView(ctx.vbox().apply {
                gravity = Gravity.CENTER_HORIZONTAL
                background = roundRect(C.CARD, ctx.dpf(22f))
                setPadding(ctx.dp(20), ctx.dp(28), ctx.dp(20), ctx.dp(28))
                addView(ctx.iconBox(R.drawable.ic_activity, C.MUTED, C.BG, 48, 24, 14))
                addView(ctx.text(tr("Chưa có hoạt động"), 15f, C.INK2, bold = true).apply { gravity = Gravity.CENTER }, lp().margins(t = ctx.dp(10)))
            })
            return
        }

        val running = list.filter { it.running }
        val done = list.filter { !it.running }.sortedByDescending { it.time }
        if (running.isNotEmpty()) section(tr("Đang chạy"), running)
        if (done.isNotEmpty()) section(tr("Đã xong"), done)
    }

    /* ---------------- Tablet / PC / TV: kiểu Quản lý file ---------------- */

    private fun card(): LinearLayout {
        val ctx = requireContext()
        return ctx.vbox().apply { background = roundRect(C.CARD, ctx.dpf(20f)) }
    }

    private fun renderTwoPane(list: List<Row>) {
        val ctx = requireContext()
        val wide = ctx.layoutMode() == LayoutMode.WIDE
        val all = allRows()

        val left = card().apply { setPadding(ctx.dp(8), ctx.dp(8), ctx.dp(8), ctx.dp(8)) }
        Filter.values().forEach { f ->
            val on = f == filter
            val n = all.count { matches(it, f) }
            left.addView(ctx.hbox(12).apply {
                minimumHeight = ctx.dp(52)
                setPadding(ctx.dp(12), 0, ctx.dp(12), 0)
                isFocusable = true; isClickable = true
                background = if (on) roundRect(C.BLUE_SOFT, ctx.dpf(14f)) else ContextCompat.getDrawable(ctx, R.drawable.bg_row)
                if (on && android.os.Build.VERSION.SDK_INT >= 23) foreground = ContextCompat.getDrawable(ctx, R.drawable.bg_focus_ring)
                addView(ctx.icon(f.icon, if (on) C.BLUE else C.MUTED, 20))
                addView(ctx.text(f.label, 14f, if (on) C.BLUE_DARK else C.INK, bold = on), lp(0, WRAP, 1f))
                addView(ctx.text(n.toString(), 13f, C.MUTED))
                setOnClickListener { filter = f; render() }
            }, lp(MATCH, WRAP).margins(b = ctx.dp(2)))
        }

        val right = card().apply { setPadding(ctx.dp(16), ctx.dp(4), ctx.dp(16), ctx.dp(8)) }
        right.addView(ctx.text(filter.label, 15f, C.INK, bold = true).apply {
            gravity = Gravity.CENTER_VERTICAL; minHeight = ctx.dp(52)
        }, lp(MATCH, WRAP))
        Repo.updateAvailable(ctx)?.let { u ->
            right.addView(ctx.hbox(12).apply {
                background = roundRect(C.BLUE_SOFT, ctx.dpf(14f))
                setPadding(ctx.dp(12), ctx.dp(8), ctx.dp(12), ctx.dp(8))
                minimumHeight = ctx.dp(56)
                isFocusable = true; isClickable = true
                addView(ctx.iconBox(R.drawable.ic_download, C.WHITE, C.BLUE, 36, 18, 10))
                addView(ctx.text(tr("Có bản cập nhật ${u.versionName.ifBlank { u.versionCode.toString() }}"), 14f, C.INK, bold = true), lp(0, WRAP, 1f))
                setOnClickListener { startActivity(Intent(ctx, UpdateActivity::class.java)) }
            }, lp(MATCH, WRAP).margins(b = ctx.dp(8)))
        }
        if (list.isEmpty()) {
            right.addView(ctx.text(tr("Chưa có hoạt động"), 14f, C.MUTED).apply {
                gravity = Gravity.CENTER; minHeight = ctx.dp(120)
            }, lp(MATCH, WRAP))
        } else {
            right.addView(headerRow(wide))
            val ordered = list.filter { it.running } + list.filter { !it.running }.sortedByDescending { it.time }
            ordered.take(300).forEach { r -> right.addView(tableRow(r, wide)) }
        }

        body.addView(ctx.hbox(20).apply {
            gravity = Gravity.TOP
            addView(left, lp(ctx.dp(if (wide) 240 else 200), WRAP))
            addView(right, lp(0, WRAP, 1f))
        })
    }

    private fun cols(wide: Boolean): IntArray = if (wide) intArrayOf(0, 110, 190, 130, 48) else intArrayOf(0, 150, 48)

    private fun headerRow(wide: Boolean): View {
        val ctx = requireContext()
        val labels = if (wide) listOf(tr("Tên"), tr("Nguồn"), tr("Trạng thái"), tr("Thời gian"), "") else listOf(tr("Tên"), tr("Trạng thái"), "")
        return ctx.hbox(12).apply {
            minimumHeight = ctx.dp(36)
            labels.forEachIndexed { i, l ->
                val w = cols(wide)[i]
                addView(ctx.text(l, 12f, C.MUTED, bold = true), if (w == 0) lp(0, WRAP, 1f) else lp(ctx.dp(w), WRAP))
            }
        }.also { h ->
            h.post { }
        }.let { h ->
            ctx.vbox().apply {
                addView(h)
                addView(View(ctx).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
            }
        }
    }

    private fun timeText(t: Long): String = if (t in 1 until 32503680000000L) Fmt.date(t) else ""

    private fun statusView(r: Row): View {
        val ctx = requireContext()
        return ctx.vbox().apply {
            val meta = ctx.text(r.meta, 13f, if (r.running) C.BLUE_DARK else if (r.metaColor == C.RED) C.RED else if (r.ok || r.action != null) C.GREEN else C.MUTED, bold = true, lines = 2)
            addView(meta)
            if (r.running) {
                val bar = ctx.progress().apply { progress = (r.fraction * 1000).toInt() }
                addView(bar, lp(MATCH, ctx.dp(6)).margins(t = ctx.dp(6)))
                bars[r.key] = bar to meta
            }
        }
    }

    private fun tableRow(r: Row, wide: Boolean): View {
        val ctx = requireContext()
        val c = cols(wide)
        val row = ctx.hbox(12).apply {
            minimumHeight = ctx.dp(60)
            setPadding(0, ctx.dp(8), 0, ctx.dp(8))
            if (r.onClick != null) {
                isFocusable = true; isClickable = true
                background = ContextCompat.getDrawable(ctx, R.drawable.bg_row)
                setOnClickListener { r.onClick.invoke() }
            }
            val name = ctx.hbox(10).apply {
                addView(ctx.iconBox(r.icon, r.tint, r.bg, 36, 18, 10))
                addView(ctx.vbox().apply {
                    addView(ctx.text(r.name, 14f, C.INK, bold = true).apply { ellipsize = TextUtils.TruncateAt.MIDDLE })
                    if (!wide) addView(ctx.text(listOf(r.source, timeText(r.time)).filter { it.isNotBlank() }.joinToString(" · "), 12f, C.MUTED))
                }, lp(0, WRAP, 1f))
            }
            addView(name, lp(0, WRAP, 1f))
            if (wide) addView(ctx.text(r.source, 13f, C.MUTED), lp(ctx.dp(c[1]), WRAP))
            addView(statusView(r), lp(ctx.dp(if (wide) c[2] else c[1]), WRAP))
            if (wide) addView(ctx.text(timeText(r.time), 13f, C.MUTED), lp(ctx.dp(c[3]), WRAP))
            val actW = ctx.dp(c.last())
            when {
                r.action != null -> addView(ctx.button(r.action, BtnKind.PRIMARY) { r.onAction?.invoke() }.apply {
                    minHeight = ctx.dp(40); minimumHeight = ctx.dp(40)
                }, lp(WRAP, ctx.dp(40)))
                r.ok -> addView(android.widget.FrameLayout(ctx).apply {
                    addView(ctx.icon(R.drawable.ic_check, C.GREEN, 20), android.widget.FrameLayout.LayoutParams(ctx.dp(20), ctx.dp(20), Gravity.CENTER))
                }, lp(actW, ctx.dp(40)))
                else -> addView(View(ctx), lp(actW, 1))
            }
        }
        return ctx.vbox().apply {
            addView(row)
            addView(View(ctx).apply { setBackgroundColor(0xFFEEF1F8.toInt()) }, lp(MATCH, 1))
        }
    }

    private fun section(title: String, items: List<Row>) {
        val ctx = requireContext()
        body.addView(ctx.text(title, 15f, C.INK, bold = true), lp().margins(t = ctx.dp(6), b = ctx.dp(10)))
        val card = ctx.vbox().apply { background = roundRect(C.CARD, ctx.dpf(22f)); setPadding(ctx.dp(4), ctx.dp(4), ctx.dp(4), ctx.dp(4)) }
        items.take(200).forEachIndexed { i, r ->
            if (i > 0) card.addView(View(ctx).apply { setBackgroundColor(0xFFEEF1F8.toInt()) }, lp(MATCH, 1).margins(l = ctx.dp(12), r = ctx.dp(12)))
            card.addView(row(r))
        }
        body.addView(card, lp().margins(b = ctx.dp(16)))
    }

    private fun sourceTag(s: String): TextView {
        val ctx = requireContext()
        val (fg, bg) = when (s) {
            tr("Gởi & nhận") -> C.PURPLE to C.PURPLE_SOFT
            tr("Trình duyệt") -> 0xFF0E7E99.toInt() to 0xFFE3F4F8.toInt()
            else -> C.BLUE_DARK to C.BLUE_SOFT
        }
        return ctx.text(s, 11f, fg, bold = true).apply {
            background = roundRect(bg, ctx.dpf(6f))
            setPadding(ctx.dp(7), ctx.dp(1), ctx.dp(7), ctx.dp(1))
        }
    }

    private fun row(r: Row): View {
        val ctx = requireContext()
        return ctx.hbox(12).apply {
            setPadding(ctx.dp(12), ctx.dp(10), ctx.dp(12), ctx.dp(10))
            minimumHeight = ctx.dp(66)
            if (r.onClick != null) {
                isFocusable = true; isClickable = true
                background = ContextCompat.getDrawable(ctx, R.drawable.bg_row)
                setOnClickListener { r.onClick.invoke() }
            }
            addView(ctx.iconBox(r.icon, r.tint, r.bg, 40, 20, 12))
            val col = ctx.vbox()
            col.addView(ctx.text(r.name, 14f, C.INK, bold = true).apply { ellipsize = TextUtils.TruncateAt.MIDDLE })
            var bar: ProgressBar? = null
            if (r.running) {
                bar = ctx.progress().apply { progress = (r.fraction * 1000).toInt() }
                col.addView(bar, lp(MATCH, ctx.dp(6)).margins(t = ctx.dp(6), b = ctx.dp(4)))
            }
            val line = ctx.hbox(6)
            line.addView(sourceTag(r.source))
            val meta = ctx.text(r.meta, 12f, r.metaColor)
            line.addView(meta, lp(0, WRAP, 1f))
            col.addView(line, lp().margins(t = ctx.dp(2)))
            addView(col, lp(0, WRAP, 1f))
            if (bar != null) bars[r.key] = bar to meta
            when {
                r.running -> addView(ctx.text("${(r.fraction * 100).toInt()}%", 12f, C.BLUE_DARK, bold = true))
                r.action != null -> addView(ctx.button(r.action, BtnKind.PRIMARY) { r.onAction?.invoke() }.apply {
                    minHeight = ctx.dp(40); minimumHeight = ctx.dp(40)
                }, lp(WRAP, ctx.dp(40)))
                r.ok -> addView(ctx.icon(R.drawable.ic_check, C.GREEN, 20))
            }
        }
    }
}
