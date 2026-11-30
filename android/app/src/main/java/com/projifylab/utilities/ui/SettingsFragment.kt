package com.projifylab.utilities.ui

import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.os.Build
import android.os.Bundle
import android.view.Gravity
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.core.content.ContextCompat
import androidx.fragment.app.Fragment
import com.google.android.material.bottomsheet.BottomSheetDialog
import com.projifylab.utilities.R
import com.projifylab.utilities.core.BarMenu
import com.projifylab.utilities.core.BtnKind
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.DeviceInfo
import com.projifylab.utilities.core.Fmt
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.Prefs
import com.projifylab.utilities.core.Repo
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.appBar
import com.projifylab.utilities.core.appLogo
import com.projifylab.utilities.core.barButton
import com.projifylab.utilities.core.button
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.icon
import com.projifylab.utilities.core.iconBox
import com.projifylab.utilities.core.isWide
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.progress
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.tr
import com.projifylab.utilities.core.vbox
import com.projifylab.utilities.core.LayoutMode
import com.projifylab.utilities.core.isTwoPane
import com.projifylab.utilities.core.layoutMode
import com.projifylab.utilities.download.Downloader

class SettingsFragment : Fragment() {

    private lateinit var body: LinearLayout
    private var checking = false
    private val selfJob = "projifylab-utilities-self"

    private val repoListener: () -> Unit = { view?.post { render() } }
    private val dlListener: (Downloader.Job) -> Unit = { if (it.id == selfJob) view?.post { render() } }

    override fun onCreateView(inflater: LayoutInflater, container: ViewGroup?, savedInstanceState: Bundle?): View {
        val ctx = requireContext()
        val page = ctx.vbox().apply { setBackgroundColor(C.BG) }
        page.addView(ctx.appBar(tr("Cài đặt"), null,
            ctx.barButton(R.drawable.ic_copy, tr("Sao chép")) { copyInfo() },
            listOf(
                BarMenu(tr("Giới thiệu")) { Common.about(requireActivity()) },
                BarMenu(tr("Thông tin ứng dụng (hệ thống)")) { Device.openAppDetails(requireActivity()) },
            )), lp(MATCH, WRAP))
        page.addView(View(ctx).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
        body = ctx.vbox()
        page.addView(ctx.scrollPage(body), lp(MATCH, 0, 1f))
        render()
        return page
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

    /* ------------------------------------------------------------ */

    private fun group(): LinearLayout {
        val ctx = requireContext()
        return ctx.vbox().apply {
            background = roundRect(C.CARD, ctx.dpf(20f))
            setPadding(ctx.dp(16), ctx.dp(4), ctx.dp(16), ctx.dp(4))
        }
    }

    private fun divider(): View = View(requireContext()).apply { setBackgroundColor(0xFFEEF1F8.toInt()) }

    private fun section(title: String, top: Boolean): TextView {
        val ctx = requireContext()
        return ctx.text(title, 16f, C.INK, bold = true).apply {
            layoutParams = lp(MATCH, WRAP).margins(t = if (top) 0 else ctx.dp(20), b = ctx.dp(10))
        }
    }

    private fun permRow(icon: Int, title: String, onClick: () -> Unit): View {
        val ctx = requireContext()
        return ctx.hbox(12).apply {
            minimumHeight = ctx.dp(64)
            setPadding(0, ctx.dp(10), 0, ctx.dp(10))
            addView(ctx.iconBox(icon, C.AMBER, C.AMBER_SOFT, 40, 20, 12))
            addView(ctx.text(title, 15f, C.INK, bold = true, lines = 2), lp(0, WRAP, 1f))
            addView(ctx.button(tr("Bật"), BtnKind.PRIMARY, onClick).apply { minHeight = ctx.dp(40); minimumHeight = ctx.dp(40) }, lp(WRAP, ctx.dp(40)))
        }
    }

    private fun kv(title: String, value: String): View {
        val ctx = requireContext()
        return ctx.hbox(12).apply {
            minimumHeight = ctx.dp(48)
            addView(ctx.text(title, 14f, C.INK2), lp(WRAP, WRAP))
            addView(ctx.text(value, 14f, C.INK, bold = true).apply { gravity = Gravity.END }, lp(0, WRAP, 1f))
        }
    }

    private fun bar(title: String, m: DeviceInfo.Mem): View {
        val ctx = requireContext()
        val pct = if (m.total > 0) (m.used * 100 / m.total).toInt() else 0
        return ctx.vbox().apply {
            setPadding(0, ctx.dp(12), 0, ctx.dp(12))
            addView(ctx.hbox(12).apply {
                addView(ctx.text(title, 14f, C.INK2), lp(WRAP, WRAP))
                addView(ctx.text(DeviceInfo.gbText(m.used) + " / " + m.label + " GB", 14f, C.INK, bold = true).apply { gravity = Gravity.END }, lp(0, WRAP, 1f))
            })
            addView(ctx.progress().apply {
                max = 100
                progress = pct
                if (Build.VERSION.SDK_INT >= 21) progressTintList = android.content.res.ColorStateList.valueOf(if (pct >= 85) C.AMBER else C.BLUE)
            }, lp(MATCH, ctx.dp(8)).margins(t = ctx.dp(8)))
        }
    }

    private fun devGroup(icon: Int, title: String, rows: List<View>): View {
        val ctx = requireContext()
        val g = group()
        g.addView(ctx.hbox(10).apply {
            setPadding(0, ctx.dp(12), 0, ctx.dp(8))
            addView(ctx.iconBox(icon, C.BLUE, C.BLUE_SOFT, 32, 18, 10))
            addView(ctx.text(title, 15f, C.INK, bold = true), lp(0, WRAP, 1f))
        })
        rows.forEach { r ->
            g.addView(divider(), lp(MATCH, 1))
            g.addView(r)
        }
        return g
    }

    private fun navRow(icon: Int, title: String, value: String?, onClick: () -> Unit): View {
        val ctx = requireContext()
        return ctx.hbox(12).apply {
            minimumHeight = ctx.dp(64)
            isFocusable = true
            isClickable = true
            background = ContextCompat.getDrawable(ctx, R.drawable.bg_row)
            addView(ctx.iconBox(icon, C.BLUE, C.BLUE_SOFT, 40, 20, 12))
            addView(ctx.text(title, 15f, C.INK, bold = true), lp(0, WRAP, 1f))
            if (value != null) addView(ctx.text(value, 14f, C.INK2))
            addView(ctx.icon(R.drawable.ic_forward, C.MUTED, 18))
            setOnClickListener { onClick() }
        }
    }

    /* ------------------------------------------------------------ */

    private fun updateCard(): View {
        val ctx = requireContext()
        val act = requireActivity()
        val card = ctx.vbox().apply {
            background = roundRect(C.CARD, ctx.dpf(20f))
            setPadding(ctx.dp(16), ctx.dp(16), ctx.dp(16), ctx.dp(16))
        }
        val job = Downloader.get(selfJob)
        val running = job != null && (job.state == Downloader.State.RUNNING || job.state == Downloader.State.QUEUED)
        val u = Repo.updateAvailable(ctx)
        val cur = Device.appVersionName(ctx)

        val row = ctx.hbox(14)
        row.addView(ctx.appLogo(52))
        val info = ctx.vbox()
        info.addView(ctx.text("Utilities", 16f, C.INK, bold = true))
        info.addView(ctx.text(if (running && u != null) "$cur → ${u.versionName}" else cur, 13f, C.MUTED), lp(MATCH, WRAP).margins(t = ctx.dp(2)))
        row.addView(info, lp(0, WRAP, 1f))

        when {
            running -> {
                row.addView(ctx.text("${(job!!.fraction * 100).toInt()}%", 15f, C.BLUE, bold = true))
                card.addView(row)
                card.addView(ctx.progress().apply { max = 1000; progress = (job.fraction * 1000).toInt() }, lp(MATCH, ctx.dp(8)).margins(t = ctx.dp(12)))
                card.addView(ctx.text(Fmt.size(job.done) + " / " + Fmt.size(job.total), 13f, C.MUTED), lp(MATCH, WRAP).margins(t = ctx.dp(6)))
                card.isClickable = true
                card.setOnClickListener { startActivity(Intent(ctx, UpdateActivity::class.java)) }
            }
            u != null -> {
                info.addView(status(tr("Có bản") + " " + u.versionName + (if (u.size > 0) " · " + Fmt.size(u.size) else ""), C.BLUE_DARK, C.BLUE))
                row.addView(ctx.button(tr("Cập nhật"), BtnKind.PRIMARY) { startActivity(Intent(ctx, UpdateActivity::class.java)) }, lp(WRAP, ctx.dp(44)))
                card.addView(row)
            }
            else -> {
                val failed = Repo.lastError != null && !checking
                info.addView(if (checking) status(tr("Đang kiểm tra…"), C.MUTED, C.MUTED)
                    else if (failed) status(tr("Không kết nối được máy chủ"), C.RED, C.RED)
                    else status(tr("Đã mới nhất"), C.GREEN, C.GREEN))
                row.addView(ctx.button(tr("Kiểm tra"), BtnKind.OUTLINE) {
                    if (checking) return@button
                    checking = true
                    render()
                    Repo.refresh(act) { _ -> checking = false; if (isAdded) render() }
                }.apply { isEnabled = !checking }, lp(WRAP, ctx.dp(44)))
                card.addView(row)
            }
        }
        return card
    }

    private fun status(s: String, color: Int, dot: Int): View {
        val ctx = requireContext()
        return ctx.hbox(6).apply {
            addView(View(ctx).apply { background = roundRect(dot, ctx.dpf(4f)) }, lp(ctx.dp(8), ctx.dp(8)))
            addView(ctx.text(s, 13f, color, bold = true), lp(0, WRAP, 1f))
            layoutParams = lp(MATCH, WRAP).margins(t = ctx.dp(4))
        }
    }

    private fun permissions(): View? {
        val ctx = requireContext()
        val act = requireActivity()
        val rows = mutableListOf<View>()
        if (!Device.canInstall(ctx)) rows += permRow(R.drawable.ic_store, tr("Cài ứng dụng")) { Device.safeStart(act, Device.installPermissionIntent(ctx)) }
        if (!Device.hasAllFiles(ctx)) rows += permRow(R.drawable.ic_folder, tr("Truy cập mọi tệp")) { Device.requestAllFiles(act) }
        if (Device.hasCameraHw(ctx) && !Device.hasCamera(ctx)) rows += permRow(R.drawable.ic_camera, "Camera") { Device.requestCamera(act) }
        if (!Device.hasLocation(ctx)) rows += permRow(R.drawable.ic_location, tr("Vị trí")) { Device.requestLocation(act) }
        if (Build.VERSION.SDK_INT >= 33 && !Device.hasNotify(ctx)) rows += permRow(R.drawable.ic_bell, tr("Thông báo")) { Device.requestNotify(act) }
        if (rows.isEmpty()) return null
        val g = group()
        rows.forEachIndexed { i, v ->
            if (i > 0) g.addView(divider(), lp(MATCH, 1))
            g.addView(v)
        }
        return g
    }

    private fun others(): View {
        val ctx = requireContext()
        val g = group()
        g.addView(navRow(R.drawable.ic_test, tr("Kiểm tra thiết bị"), null) { startActivity(Intent(ctx, DeviceTestActivity::class.java)) })
        g.addView(divider(), lp(MATCH, 1))
        g.addView(navRow(R.drawable.ic_lang, tr("Ngôn ngữ"), if (Prefs.lang(ctx) == Prefs.LANG_EN) "English" else tr("Tiếng Việt")) { pickLanguage() })
        g.addView(divider(), lp(MATCH, 1))
        g.addView(navRow(R.drawable.ic_bell, tr("Thông báo"), null) { startActivity(Intent(ctx, NotifyActivity::class.java)) })
        return g
    }

    private fun deviceGroups(): List<View> {
        val ctx = requireContext()
        val chipRows = listOf(kv(tr("Tên chip"), DeviceInfo.chip()), kv(tr("Số nhân"), DeviceInfo.cpuText()))
        return listOf(
            devGroup(R.drawable.ic_phone, tr("Máy"), listOf(kv(tr("Tên thiết bị"), android.os.Build.MODEL), kv(tr("Hệ điều hành"), Device.androidShort()))),
            devGroup(R.drawable.ic_chip, "Chip", chipRows),
            devGroup(R.drawable.ic_disk, tr("Bộ nhớ"), listOf(bar(tr("Dung lượng"), DeviceInfo.storage()), bar("RAM", DeviceInfo.ram(ctx)))),
            devGroup(R.drawable.ic_desktop, tr("Màn hình"), listOf(kv(tr("Độ phân giải"), DeviceInfo.resolution(ctx)), kv(tr("Tần số quét"), "${DeviceInfo.maxHz(ctx)} Hz"))),
        )
    }

    private fun render() {
        if (!isAdded || !::body.isInitialized) return
        val ctx = requireContext()
        body.removeAllViews()
        val gap = ctx.dp(12)
        val perms = permissions()
        val devs = deviceGroups()

        if (ctx.isTwoPane()) { renderTwoPane(perms); return }
        if (false) {
            val cols = ctx.hbox().apply { gravity = Gravity.TOP }
            val c1 = ctx.vbox(); val c2 = ctx.vbox(); val c3 = ctx.vbox()
            c1.addView(updateCard())
            if (perms != null) { c1.addView(section(tr("Quyền"), false)); c1.addView(perms) }
            c1.addView(section(tr("Khác"), false)); c1.addView(others())
            c2.addView(section(tr("Thiết bị"), true))
            devs.take(2).forEachIndexed { i, v -> c2.addView(v, lp(MATCH, WRAP).margins(t = if (i > 0) gap else 0)) }
            c3.addView(section(" ", true))
            devs.drop(2).forEachIndexed { i, v -> c3.addView(v, lp(MATCH, WRAP).margins(t = if (i > 0) gap else 0)) }
            cols.addView(c1, lp(0, WRAP, 1f))
            cols.addView(c2, lp(0, WRAP, 1f).margins(l = ctx.dp(20)))
            cols.addView(c3, lp(0, WRAP, 1f).margins(l = ctx.dp(20)))
            body.addView(cols)
        } else {
            body.addView(updateCard())
            if (perms != null) { body.addView(section(tr("Quyền"), false)); body.addView(perms) }
            body.addView(section(tr("Thiết bị"), false))
            devs.forEachIndexed { i, v -> body.addView(v, lp(MATCH, WRAP).margins(t = if (i > 0) gap else 0)) }
            body.addView(section(tr("Khác"), false))
            body.addView(others())
        }
    }

    /* ---------------- Tablet / PC / TV: kiểu Quản lý file ---------------- */

    private var cat = "update"

    private fun permCount(): Int {
        val ctx = requireContext()
        var n = 0
        if (!Device.canInstall(ctx)) n++
        if (!Device.hasAllFiles(ctx)) n++
        if (Device.hasCameraHw(ctx) && !Device.hasCamera(ctx)) n++
        if (!Device.hasLocation(ctx)) n++
        if (Build.VERSION.SDK_INT >= 33 && !Device.hasNotify(ctx)) n++
        return n
    }

    private fun updateStatus(): Pair<String, Int> {
        val ctx = requireContext()
        val job = Downloader.get(selfJob)
        if (job != null && (job.state == Downloader.State.RUNNING || job.state == Downloader.State.QUEUED))
            return tr("Đang tải ${(job.fraction * 100).toInt()}%") to C.BLUE_DARK
        val u = Repo.updateAvailable(ctx)
        if (u != null) return (tr("Có bản") + " " + u.versionName) to C.BLUE_DARK
        if (Repo.lastError != null) return tr("Không kết nối được máy chủ") to C.RED
        return tr("Đã mới nhất") to C.GREEN
    }

    private fun sectionHead(icon: Int, title: String): View {
        val ctx = requireContext()
        return ctx.vbox().apply {
            addView(ctx.hbox(10).apply {
                minimumHeight = ctx.dp(44)
                addView(ctx.icon(icon, C.BLUE, 18))
                addView(ctx.text(title.uppercase(), 12f, C.MUTED, bold = true), lp(0, WRAP, 1f))
            })
            addView(View(ctx).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
            layoutParams = lp(MATCH, WRAP).margins(t = ctx.dp(8))
        }
    }

    private fun renderTwoPane(perms: View?) {
        val ctx = requireContext()
        val wide = ctx.layoutMode() == LayoutMode.WIDE
        val pc = permCount()
        if (cat == "perms" && pc == 0) cat = "update"

        val left = ctx.vbox().apply {
            background = roundRect(C.CARD, ctx.dpf(20f))
            setPadding(ctx.dp(8), ctx.dp(8), ctx.dp(8), ctx.dp(8))
        }
        fun item(key: String?, icon: Int, title: String, sub: String?, subColor: Int, onClick: () -> Unit) {
            val on = key != null && key == cat
            left.addView(ctx.hbox(12).apply {
                minimumHeight = ctx.dp(56)
                setPadding(ctx.dp(12), ctx.dp(6), ctx.dp(12), ctx.dp(6))
                isFocusable = true; isClickable = true
                background = if (on) roundRect(C.BLUE_SOFT, ctx.dpf(14f)) else ContextCompat.getDrawable(ctx, R.drawable.bg_row)
                if (on && Build.VERSION.SDK_INT >= 23) foreground = ContextCompat.getDrawable(ctx, R.drawable.bg_focus_ring)
                addView(ctx.icon(icon, if (on) C.BLUE else C.MUTED, 20))
                addView(ctx.vbox().apply {
                    addView(ctx.text(title, 14f, if (on) C.BLUE_DARK else C.INK, bold = on))
                    if (!sub.isNullOrBlank()) addView(ctx.text(sub, 12f, subColor, bold = subColor != C.MUTED))
                }, lp(0, WRAP, 1f))
                setOnClickListener { onClick() }
            }, lp(MATCH, WRAP).margins(b = ctx.dp(2)))
        }
        val (us, uc) = updateStatus()
        item("update", R.drawable.ic_download, tr("Cập nhật"), us, uc) { cat = "update"; render() }
        if (pc > 0) item("perms", R.drawable.ic_shield, tr("Quyền"), tr("$pc chưa cấp"), C.AMBER) { cat = "perms"; render() }
        item("device", R.drawable.ic_phone, tr("Thiết bị"), android.os.Build.MODEL, C.MUTED) { cat = "device"; render() }
        item(null, R.drawable.ic_test, tr("Kiểm tra thiết bị"), null, C.MUTED) { startActivity(Intent(ctx, DeviceTestActivity::class.java)) }
        item(null, R.drawable.ic_lang, tr("Ngôn ngữ"), if (Prefs.lang(ctx) == Prefs.LANG_EN) "English" else tr("Tiếng Việt"), C.MUTED) { pickLanguage() }
        item(null, R.drawable.ic_bell, tr("Thông báo"), null, C.MUTED) { startActivity(Intent(ctx, NotifyActivity::class.java)) }

        val right = ctx.vbox().apply {
            background = roundRect(C.CARD, ctx.dpf(20f))
            setPadding(ctx.dp(16), ctx.dp(4), ctx.dp(16), ctx.dp(12))
        }
        val title = when (cat) { "perms" -> tr("Quyền"); "device" -> tr("Thiết bị"); else -> tr("Cập nhật") }
        right.addView(ctx.text(title, 15f, C.INK, bold = true).apply { gravity = Gravity.CENTER_VERTICAL; minHeight = ctx.dp(52) }, lp(MATCH, WRAP))
        when (cat) {
            "perms" -> perms?.let {
                it.background = null
                it.setPadding(0, 0, 0, 0)
                right.addView(View(ctx).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
                right.addView(it)
            }
            "device" -> {
                val ram = DeviceInfo.ram(ctx); val st = DeviceInfo.storage()
                right.addView(sectionHead(R.drawable.ic_phone, tr("Máy")))
                right.addView(kv(tr("Tên thiết bị"), android.os.Build.MODEL)); right.addView(divider(), lp(MATCH, 1))
                right.addView(kv(tr("Hệ điều hành"), Device.androidShort()))
                right.addView(sectionHead(R.drawable.ic_chip, "Chip"))
                right.addView(kv(tr("Tên chip"), DeviceInfo.chip())); right.addView(divider(), lp(MATCH, 1))
                right.addView(kv(tr("Số nhân"), DeviceInfo.cpuText()))
                right.addView(sectionHead(R.drawable.ic_disk, tr("Bộ nhớ")))
                right.addView(bar(tr("Dung lượng"), st)); right.addView(divider(), lp(MATCH, 1))
                right.addView(bar("RAM", ram))
                right.addView(sectionHead(R.drawable.ic_desktop, tr("Màn hình")))
                right.addView(kv(tr("Độ phân giải"), DeviceInfo.resolution(ctx))); right.addView(divider(), lp(MATCH, 1))
                right.addView(kv(tr("Tần số quét"), "${DeviceInfo.maxHz(ctx)} Hz"))
            }
            else -> {
                right.addView(View(ctx).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
                right.addView(updateCard().apply { background = null; setPadding(0, ctx.dp(16), 0, ctx.dp(4)) })
            }
        }

        body.addView(ctx.hbox(20).apply {
            gravity = Gravity.TOP
            addView(left, lp(ctx.dp(if (wide) 240 else 200), WRAP))
            addView(right, lp(0, WRAP, 1f))
        })
    }

    /* ------------------------------------------------------------ */

    private fun infoText(): String {
        val ctx = requireContext()
        val ram = DeviceInfo.ram(ctx); val st = DeviceInfo.storage()
        return listOfNotNull(
            tr("Tên thiết bị") + ": " + android.os.Build.MODEL,
            tr("Hệ điều hành") + ": " + Device.androidShort(),
            tr("Tên chip") + ": " + DeviceInfo.chip(),
            tr("Số nhân") + ": " + DeviceInfo.cpuText(),
            tr("Dung lượng") + ": " + DeviceInfo.gbText(st.used) + " / " + st.label + " GB",
            "RAM: " + DeviceInfo.gbText(ram.used) + " / " + ram.label + " GB",
            tr("Độ phân giải") + ": " + DeviceInfo.resolution(ctx),
            tr("Tần số quét") + ": " + DeviceInfo.maxHz(ctx) + " Hz",
            "Utilities: " + Device.appVersionName(ctx),
        ).joinToString("\n")
    }

    private fun copyInfo() {
        val ctx = requireContext()
        val cm = ctx.getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager
        cm.setPrimaryClip(ClipData.newPlainText("Utilities", infoText()))
        Toast.makeText(ctx, tr("Đã sao chép"), Toast.LENGTH_SHORT).show()
    }

    private fun pickLanguage() {
        val ctx = requireContext()
        val dlg = BottomSheetDialog(ctx)
        val box = ctx.vbox().apply {
            setPadding(ctx.dp(20), ctx.dp(20), ctx.dp(20), ctx.dp(24))
            background = roundRect(C.CARD, ctx.dpf(24f))
        }
        box.addView(ctx.hbox(12).apply {
            addView(ctx.iconBox(R.drawable.ic_lang, C.BLUE, C.BLUE_SOFT, 40, 20, 12))
            addView(ctx.text(tr("Ngôn ngữ"), 18f, C.INK, bold = true), lp(0, WRAP, 1f))
        }, lp(MATCH, WRAP).margins(b = ctx.dp(8)))
        val cur = Prefs.lang(ctx)
        listOf(Prefs.LANG_VI to tr("Tiếng Việt"), Prefs.LANG_EN to "English").forEachIndexed { i, (k, label) ->
            if (i > 0) box.addView(divider(), lp(MATCH, 1))
            box.addView(ctx.hbox(12).apply {
                minimumHeight = ctx.dp(56)
                isFocusable = true
                isClickable = true
                background = ContextCompat.getDrawable(ctx, R.drawable.bg_row)
                setPadding(ctx.dp(4), 0, ctx.dp(4), 0)
                addView(ctx.text(label, 16f, C.INK, bold = true), lp(0, WRAP, 1f))
                if (k == cur) addView(ctx.icon(R.drawable.ic_check, C.BLUE, 22))
                setOnClickListener {
                    dlg.dismiss()
                    if (k != cur) applyLanguage(k)
                }
            })
        }
        dlg.setContentView(box)
        dlg.setOnShowListener { dlg.findViewById<View>(com.google.android.material.R.id.design_bottom_sheet)?.setBackgroundColor(0) }
        dlg.show()
    }

    private fun applyLanguage(lang: String) {
        val act = requireActivity()
        Prefs.setLang(act, lang)
        com.projifylab.utilities.core.L.en = lang == Prefs.LANG_EN
        // Mở lại toàn bộ màn hình để mọi chữ đổi theo ngôn ngữ mới.
        act.startActivity(Intent(act, MainActivity::class.java)
            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK)
            .putExtra(MainActivity.EXTRA_TAB, MainActivity.TAB_SETTINGS))
        act.overridePendingTransition(0, 0)
    }
}
