package com.projifylab.utilities.ui

import com.projifylab.utilities.core.tr
import com.projifylab.utilities.core.LayoutMode
import com.projifylab.utilities.core.isTwoPane
import com.projifylab.utilities.core.layoutMode

import android.content.Intent
import android.os.Bundle
import android.os.Environment
import android.os.StatFs
import android.text.TextUtils
import android.view.Gravity
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.webkit.MimeTypeMap
import android.widget.EditText
import android.widget.FrameLayout
import android.widget.LinearLayout
import android.widget.PopupMenu
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import androidx.fragment.app.Fragment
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
import com.projifylab.utilities.core.iconButton
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.progress
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.screenWidthDp
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox
import com.projifylab.utilities.download.Installer
import java.io.File
import java.util.Locale

class FilesFragment : Fragment(), BackHandler {

    private lateinit var body: LinearLayout
    private var root: File = Environment.getExternalStorageDirectory()
    private var dir: File = root
    private var apkResults: List<File>? = null
    private var scanning = false
    private var showHidden = false

    override fun onCreateView(inflater: LayoutInflater, container: ViewGroup?, savedInstanceState: Bundle?): View {
        val ctx = requireContext()
        arguments?.getString(ARG_PATH)?.let { p -> File(p).takeIf { it.isDirectory }?.let { dir = it } }
        savedInstanceState?.getString("dir")?.let { p -> File(p).takeIf { it.isDirectory }?.let { dir = it } }
        root = volumeRootOf(dir) ?: Environment.getExternalStorageDirectory()

        val page = ctx.vbox().apply { setBackgroundColor(C.BG) }
        page.addView(ctx.appBar(tr("Quản lý file"), { requireActivity().finish() },
            ctx.barButton(R.drawable.ic_up, tr("Lên thư mục cha")) { onBack() },
            listOf(
                BarMenu(tr("Làm mới")) { render() },
                BarMenu(tr("Hiện / ẩn file ẩn")) { showHidden = !showHidden; render() },
                BarMenu(tr("Về bộ nhớ trong")) { openPath(Environment.getExternalStorageDirectory().absolutePath) },
            )), lp(MATCH, WRAP))
        page.addView(View(ctx).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
        body = ctx.vbox()
        page.addView(ctx.scrollPage(body), lp(MATCH, 0, 1f))
        render()
        return page
    }

    override fun onSaveInstanceState(outState: Bundle) {
        super.onSaveInstanceState(outState)
        outState.putString("dir", dir.absolutePath)
    }

    override fun onResume() {
        super.onResume()
        render()
    }

    override fun onHiddenChanged(hidden: Boolean) {
        super.onHiddenChanged(hidden)
        if (!hidden) render()
    }

    fun openPath(path: String) {
        val f = File(path)
        if (!f.isDirectory) return
        apkResults = null
        dir = f
        root = volumeRootOf(f) ?: root
        render()
    }

    override fun onBack(): Boolean {
        if (apkResults != null) {
            apkResults = null
            render()
            return true
        }
        val parent = dir.parentFile
        if (dir.absolutePath != root.absolutePath && parent != null && parent.canRead()) {
            dir = parent
            render()
            return true
        }
        return false
    }

    /* ---------------- Ổ lưu trữ ---------------- */

    private fun volumes(): List<Pair<String, File>> {
        val out = mutableListOf(tr("Bộ nhớ trong") to Environment.getExternalStorageDirectory())
        val ctx = context ?: return out
        ctx.getExternalFilesDirs(null).filterNotNull().forEach { f ->
            val p = f.absolutePath
            val idx = p.indexOf("/Android/")
            if (idx > 0) {
                val r = File(p.substring(0, idx))
                if (out.none { it.second.absolutePath == r.absolutePath }) out += (tr("Thẻ nhớ / USB") to r)
            }
        }
        return out
    }

    private fun volumeRootOf(f: File): File? =
        volumes().map { it.second }.filter { f.absolutePath.startsWith(it.absolutePath) }.maxByOrNull { it.absolutePath.length }

    /* ---------------- Giao diện ---------------- */

    private fun render() {
        if (!isAdded || !::body.isInitialized) return
        val ctx = requireContext()
        body.removeAllViews()

        if (!Device.hasAllFiles(ctx)) {
            body.addView(ctx.card(20).apply {
                addView(ctx.iconBox(R.drawable.ic_folder, C.AMBER, C.AMBER_SOFT, 48, 24, 14))
                addView(ctx.text(tr("Cần quyền truy cập file"), 16f, C.INK, bold = true), lp().margins(t = ctx.dp(12)))
                addView(ctx.button(tr("Cấp quyền"), BtnKind.PRIMARY) { Device.requestAllFiles(requireActivity()) }, lp(WRAP, WRAP).margins(t = ctx.dp(14)))
            })
            return
        }

        if (ctx.isTwoPane()) { renderTwoPane(); return }

        // Dung lượng
        try {
            val st = StatFs(root.absolutePath)
            val total = st.blockCountLong * st.blockSizeLong
            val free = st.availableBlocksLong * st.blockSizeLong
            val used = total - free
            body.addView(ctx.card(16).apply {
                val row = ctx.hbox(8)
                row.addView(ctx.text(volumes().firstOrNull { it.second.absolutePath == root.absolutePath }?.first ?: tr("Bộ nhớ"), 14f, C.INK, bold = true), lp(0, WRAP, 1f))
                row.addView(ctx.text("${Fmt.size(used)} / ${Fmt.size(total)}", 12f, C.MUTED))
                addView(row)
                addView(ctx.progress().apply { progress = if (total > 0) ((used * 1000) / total).toInt() else 0 }, lp(MATCH, ctx.dp(8)).margins(t = ctx.dp(10)))
            }, lp().margins(b = ctx.dp(12)))
        } catch (_: Exception) {
        }

        // Ổ lưu trữ khác
        val vols = volumes()
        if (vols.size > 1) {
            val row = ctx.hbox(8)
            vols.forEach { (name, f) ->
                row.addView(ctx.button(name, if (f.absolutePath == root.absolutePath) BtnKind.SOFT else BtnKind.OUTLINE) {
                    root = f; dir = f; apkResults = null; render()
                }, lp(0, WRAP, 1f))
            }
            body.addView(row, lp().margins(b = ctx.dp(12)))
        }

        // Lối tắt
        val quick = com.projifylab.utilities.core.EqualRow(ctx)
        val q = listOf(
            Triple("APK", R.drawable.ic_store, C.BLUE) to { scanApk() },
            Triple(tr("Ảnh"), R.drawable.ic_image, C.PURPLE) to { go(File(root, Environment.DIRECTORY_DCIM)) },
            Triple(tr("Tài liệu"), R.drawable.ic_doc, 0xFF0E7E99.toInt()) to { go(File(root, "Documents")) },
            Triple(tr("Tải xuống"), R.drawable.ic_download, C.BLUE) to { go(File(root, Environment.DIRECTORY_DOWNLOADS)) },
        )
        q.forEachIndexed { i, (meta, action) ->
            val (label, icon, tint) = meta
            val cell = ctx.vbox().apply {
                gravity = Gravity.CENTER_HORIZONTAL
                background = ContextCompat.getDrawable(ctx, R.drawable.bg_tile)
                setPadding(ctx.dp(4), ctx.dp(12), ctx.dp(4), ctx.dp(10))
                isFocusable = true; isClickable = true
                contentDescription = label
                addView(ctx.icon(icon, tint, 24))
                addView(ctx.text(label, 12f, C.INK, bold = true).apply { gravity = Gravity.CENTER }, lp().margins(t = ctx.dp(6)))
                setOnClickListener { action() }
            }
            quick.addView(cell, com.projifylab.utilities.core.cellLp(if (i > 0) ctx.dp(10) else 0))
        }
        body.addView(quick, lp().margins(b = ctx.dp(16)))

        // Đường dẫn
        val results = apkResults
        val crumb = if (results != null) tr("Tất cả file APK") else {
            val rel = dir.absolutePath.removePrefix(root.absolutePath).trim('/')
            (vols.firstOrNull { it.second.absolutePath == root.absolutePath }?.first ?: tr("Bộ nhớ")) + if (rel.isNotEmpty()) " › " + rel.replace("/", " › ") else ""
        }
        body.addView(ctx.text(crumb, 13f, C.INK2, bold = true).apply { ellipsize = TextUtils.TruncateAt.START }, lp().margins(b = ctx.dp(10)))

        val listCard = ctx.vbox().apply { background = roundRect(C.CARD, ctx.dpf(20f)); setPadding(ctx.dp(6), ctx.dp(6), ctx.dp(6), ctx.dp(6)) }
        val entries: List<File> = when {
            results != null -> results
            else -> (dir.listFiles()?.toList() ?: emptyList())
                .filter { showHidden || !it.name.startsWith(".") }
                .sortedWith(compareBy<File>({ !it.isDirectory }, { it.name.lowercase(Locale.getDefault()) }))
        }
        if (scanning) {
            listCard.addView(ctx.text(tr("Đang tìm file APK…"), 14f, C.MUTED).apply { gravity = Gravity.CENTER }, lp(MATCH, ctx.dp(64)))
        } else if (entries.isEmpty()) {
            listCard.addView(ctx.text(tr("Thư mục trống"), 14f, C.MUTED).apply { gravity = Gravity.CENTER }, lp(MATCH, ctx.dp(64)))
        } else {
            entries.take(800).forEach { listCard.addView(row(it)) }
        }
        body.addView(listCard)
    }

    /* ---------------- Tablet / PC / TV: danh sách nơi lưu + bảng file ---------------- */

    private fun usage(f: File): String = try {
        val st = StatFs(f.absolutePath)
        val total = st.blockCountLong * st.blockSizeLong
        val free = st.availableBlocksLong * st.blockSizeLong
        "${Fmt.size(total - free)} / ${Fmt.size(total)}"
    } catch (_: Exception) { "" }

    private fun renderTwoPane() {
        val ctx = requireContext()
        val wide = ctx.layoutMode() == LayoutMode.WIDE
        val results = apkResults
        val left = ctx.vbox().apply {
            background = roundRect(C.CARD, ctx.dpf(20f))
            setPadding(ctx.dp(8), ctx.dp(8), ctx.dp(8), ctx.dp(8))
        }
        fun item(icon: Int, title: String, sub: String?, on: Boolean, onClick: () -> Unit) {
            left.addView(ctx.hbox(12).apply {
                minimumHeight = ctx.dp(52)
                setPadding(ctx.dp(12), ctx.dp(6), ctx.dp(12), ctx.dp(6))
                isFocusable = true; isClickable = true
                background = if (on) roundRect(C.BLUE_SOFT, ctx.dpf(14f)) else ContextCompat.getDrawable(ctx, R.drawable.bg_row)
                if (on && android.os.Build.VERSION.SDK_INT >= 23) foreground = ContextCompat.getDrawable(ctx, R.drawable.bg_focus_ring)
                addView(ctx.icon(icon, if (on) C.BLUE else C.MUTED, 20))
                addView(ctx.vbox().apply {
                    addView(ctx.text(title, 14f, if (on) C.BLUE_DARK else C.INK, bold = on))
                    if (!sub.isNullOrBlank()) addView(ctx.text(sub, 12f, C.MUTED))
                }, lp(0, WRAP, 1f))
                setOnClickListener { onClick() }
            }, lp(MATCH, WRAP).margins(b = ctx.dp(2)))
        }
        val vols = volumes()
        vols.forEachIndexed { i, (name, f) ->
            val on = results == null && f.absolutePath == root.absolutePath && dir.absolutePath == f.absolutePath
            item(if (i == 0) R.drawable.ic_phone else R.drawable.ic_folder, name, usage(f), on) { root = f; dir = f; apkResults = null; render() }
        }
        left.addView(View(ctx).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1).margins(l = ctx.dp(8), r = ctx.dp(8), t = ctx.dp(6), b = ctx.dp(6)))
        val shortcuts = listOf(
            Triple(tr("Tải xuống"), R.drawable.ic_download, File(root, Environment.DIRECTORY_DOWNLOADS)),
            Triple(tr("Ảnh"), R.drawable.ic_image, File(root, Environment.DIRECTORY_DCIM)),
            Triple(tr("Tài liệu"), R.drawable.ic_doc, File(root, "Documents")),
            Triple(tr("Thư mục đã nhận"), R.drawable.ic_xfer, com.projifylab.utilities.transfer.Transfer.saveDir),
        )
        shortcuts.forEach { (label, icon, f) ->
            item(icon, label, null, results == null && dir.absolutePath == f.absolutePath) { go(f) }
        }
        item(R.drawable.ic_store, "APK", null, results != null) { scanApk() }

        val right = ctx.vbox().apply {
            background = roundRect(C.CARD, ctx.dpf(20f))
            setPadding(ctx.dp(16), ctx.dp(4), ctx.dp(16), ctx.dp(8))
        }
        val crumb = if (results != null) tr("Tất cả file APK") else {
            val rel = dir.absolutePath.removePrefix(root.absolutePath).trim('/')
            (vols.firstOrNull { it.second.absolutePath == root.absolutePath }?.first ?: tr("Bộ nhớ")) + if (rel.isNotEmpty()) " › " + rel.replace("/", " › ") else ""
        }
        right.addView(ctx.hbox(6).apply {
            minimumHeight = ctx.dp(52)
            if (results == null && dir.absolutePath != root.absolutePath) {
                addView(ctx.iconButton(R.drawable.ic_up, tr("Lên thư mục cha")) { dir.parentFile?.let { go(it) } }.apply {
                    background = ContextCompat.getDrawable(ctx, R.drawable.bg_row)
                })
            }
            addView(ctx.text(crumb, 15f, C.INK, bold = true).apply { ellipsize = TextUtils.TruncateAt.START }, lp(0, WRAP, 1f))
        })
        if (wide) {
            right.addView(ctx.hbox(12).apply {
                minimumHeight = ctx.dp(36)
                setPadding(ctx.dp(10), 0, ctx.dp(4), 0)
                addView(ctx.text(tr("Tên"), 12f, C.MUTED, bold = true), lp(0, WRAP, 1f))
                addView(ctx.text(tr("Kích thước"), 12f, C.MUTED, bold = true), lp(ctx.dp(110), WRAP))
                addView(ctx.text(tr("Ngày"), 12f, C.MUTED, bold = true), lp(ctx.dp(140), WRAP))
                addView(View(ctx), lp(ctx.dp(48), 1))
            })
        }
        right.addView(View(ctx).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
        val entries: List<File> = when {
            results != null -> results
            else -> (dir.listFiles()?.toList() ?: emptyList())
                .filter { showHidden || !it.name.startsWith(".") }
                .sortedWith(compareBy<File>({ !it.isDirectory }, { it.name.lowercase(Locale.getDefault()) }))
        }
        when {
            scanning -> right.addView(ctx.text(tr("Đang tìm file APK…"), 14f, C.MUTED).apply { gravity = Gravity.CENTER }, lp(MATCH, ctx.dp(96)))
            entries.isEmpty() -> right.addView(ctx.text(tr("Thư mục trống"), 14f, C.MUTED).apply { gravity = Gravity.CENTER }, lp(MATCH, ctx.dp(96)))
            else -> entries.take(800).forEach { f ->
                right.addView(if (wide) tableRow(f) else row(f))
                right.addView(View(ctx).apply { setBackgroundColor(0xFFEEF1F8.toInt()) }, lp(MATCH, 1))
            }
        }

        body.addView(ctx.hbox(20).apply {
            gravity = Gravity.TOP
            addView(left, lp(ctx.dp(if (wide) 240 else 200), WRAP))
            addView(right, lp(0, WRAP, 1f))
        })
    }

    private fun tableRow(f: File): View {
        val ctx = requireContext()
        val ext = f.extension.lowercase(Locale.US)
        val (icon, tint, bg) = when {
            f.isDirectory -> Triple(R.drawable.ic_folder, C.AMBER, C.AMBER_SOFT)
            ext == "apk" -> Triple(R.drawable.ic_store, C.BLUE, C.BLUE_SOFT)
            ext in setOf("jpg", "jpeg", "png", "gif", "webp", "heic", "mp4", "mkv", "mov", "avi", "3gp") -> Triple(R.drawable.ic_image, C.PURPLE, C.PURPLE_SOFT)
            else -> Triple(R.drawable.ic_file, C.BLUE, C.BLUE_SOFT)
        }
        return ctx.hbox(12).apply {
            background = ContextCompat.getDrawable(ctx, R.drawable.bg_row)
            setPadding(ctx.dp(10), ctx.dp(6), ctx.dp(4), ctx.dp(6))
            minimumHeight = ctx.dp(56)
            isFocusable = true; isClickable = true
            addView(ctx.hbox(12).apply {
                addView(ctx.iconBox(icon, tint, bg, 36, 18, 10))
                addView(ctx.text(f.name, 14f, C.INK, bold = true).apply { ellipsize = TextUtils.TruncateAt.MIDDLE }, lp(0, WRAP, 1f))
            }, lp(0, WRAP, 1f))
            val size = if (f.isDirectory) tr("${f.list()?.count { !it.startsWith(".") } ?: 0} mục") else Fmt.size(f.length())
            addView(ctx.text(size, 13f, C.MUTED), lp(ctx.dp(110), WRAP))
            addView(ctx.text(Fmt.date(f.lastModified()), 13f, C.MUTED), lp(ctx.dp(140), WRAP))
            val more = ctx.iconButton(R.drawable.ic_more, tr("Thao tác")) {}
            more.background = ContextCompat.getDrawable(ctx, R.drawable.bg_row)
            more.setOnClickListener { menu(it, f) }
            addView(more, lp(ctx.dp(48), ctx.dp(48)))
            setOnClickListener { open(f) }
            setOnLongClickListener { menu(more, f); true }
        }
    }

    private fun go(f: File) {
        apkResults = null
        dir = if (f.isDirectory) f else root
        render()
    }

    private fun row(f: File): View {
        val ctx = requireContext()
        val ext = f.extension.lowercase(Locale.US)
        val (icon, tint, bg) = when {
            f.isDirectory -> Triple(R.drawable.ic_folder, C.AMBER, C.AMBER_SOFT)
            ext == "apk" -> Triple(R.drawable.ic_store, C.BLUE, C.BLUE_SOFT)
            ext in setOf("jpg", "jpeg", "png", "gif", "webp", "heic", "mp4", "mkv", "mov", "avi", "3gp") -> Triple(R.drawable.ic_image, C.PURPLE, C.PURPLE_SOFT)
            else -> Triple(R.drawable.ic_file, C.BLUE, C.BLUE_SOFT)
        }
        return ctx.hbox(12).apply {
            background = ContextCompat.getDrawable(ctx, R.drawable.bg_row)
            setPadding(ctx.dp(10), ctx.dp(8), ctx.dp(4), ctx.dp(8))
            minimumHeight = ctx.dp(60)
            isFocusable = true; isClickable = true
            addView(ctx.iconBox(icon, tint, bg, 40, 20, 12))
            val col = ctx.vbox()
            col.addView(ctx.text(f.name, 14f, C.INK, bold = true).apply { ellipsize = TextUtils.TruncateAt.MIDDLE })
            val meta = if (f.isDirectory) {
                val n = f.list()?.count { !it.startsWith(".") } ?: 0
                tr("$n mục")
            } else "${Fmt.size(f.length())} · ${Fmt.date(f.lastModified())}"
            col.addView(ctx.text(meta, 12f, C.MUTED))
            addView(col, lp(0, WRAP, 1f))
            val more = ctx.iconButton(R.drawable.ic_more, tr("Thao tác")) {}
            more.background = ContextCompat.getDrawable(ctx, R.drawable.bg_row)
            more.setOnClickListener { menu(it, f) }
            addView(more)
            setOnClickListener { open(f) }
            setOnLongClickListener { menu(more, f); true }
        }
    }

    private fun open(f: File) {
        if (f.isDirectory) {
            apkResults = null
            dir = f
            render()
            return
        }
        if (f.extension.equals("apk", true)) {
            Installer.install(requireContext(), f)
            return
        }
        val ctx = requireContext()
        try {
            val uri = FileProvider.getUriForFile(ctx, ctx.packageName + ".files", f)
            val mime = MimeTypeMap.getSingleton().getMimeTypeFromExtension(f.extension.lowercase(Locale.US)) ?: "*/*"
            val i = Intent(Intent.ACTION_VIEW).setDataAndType(uri, mime).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
            startActivity(Intent.createChooser(i, tr("Mở bằng")))
        } catch (e: Exception) {
            Toast.makeText(ctx, tr("Không có ứng dụng mở được file này"), Toast.LENGTH_SHORT).show()
        }
    }

    private fun share(f: File) {
        val ctx = requireContext()
        try {
            val uri = FileProvider.getUriForFile(ctx, ctx.packageName + ".files", f)
            val mime = MimeTypeMap.getSingleton().getMimeTypeFromExtension(f.extension.lowercase(Locale.US)) ?: "*/*"
            val i = Intent(Intent.ACTION_SEND).setType(mime).putExtra(Intent.EXTRA_STREAM, uri).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
            startActivity(Intent.createChooser(i, tr("Chia sẻ")))
        } catch (e: Exception) {
            Toast.makeText(ctx, tr("Không chia sẻ được"), Toast.LENGTH_SHORT).show()
        }
    }

    private fun menu(anchor: View, f: File) {
        val pm = PopupMenu(requireContext(), anchor, Gravity.END)
        pm.menu.add(0, 1, 0, if (f.isDirectory) tr("Mở thư mục") else tr("Mở"))
        if (f.extension.equals("apk", true)) pm.menu.add(0, 2, 1, tr("Cài đặt"))
        if (f.isFile) pm.menu.add(0, 3, 2, tr("Chia sẻ"))
        pm.menu.add(0, 4, 3, tr("Đổi tên"))
        pm.menu.add(0, 5, 4, tr("Xoá"))
        pm.setOnMenuItemClickListener { item ->
            when (item.itemId) {
                1 -> open(f)
                2 -> Installer.install(requireContext(), f)
                3 -> share(f)
                4 -> rename(f)
                5 -> delete(f)
            }
            true
        }
        pm.show()
    }

    private fun rename(f: File) {
        val ctx = requireContext()
        val input = EditText(ctx).apply {
            setText(f.name)
            setSingleLine()
            setSelection(0, f.nameWithoutExtension.length.coerceAtMost(f.name.length))
        }
        val box = FrameLayout(ctx).apply {
            setPadding(ctx.dp(20), ctx.dp(8), ctx.dp(20), 0)
            addView(input)
        }
        AlertDialog.Builder(ctx)
            .setTitle(tr("Đổi tên"))
            .setView(box)
            .setPositiveButton(tr("Lưu")) { _, _ ->
                val name = input.text.toString().trim()
                if (name.isEmpty() || name.contains('/')) return@setPositiveButton
                val target = File(f.parentFile, name)
                if (target.exists()) {
                    Toast.makeText(ctx, tr("Tên này đã có"), Toast.LENGTH_SHORT).show()
                } else if (!f.renameTo(target)) {
                    Toast.makeText(ctx, tr("Không đổi tên được"), Toast.LENGTH_SHORT).show()
                }
                apkResults = apkResults?.map { if (it == f) target else it }
                render()
            }
            .setNegativeButton(tr("Huỷ"), null)
            .show()
    }

    private fun delete(f: File) {
        val ctx = requireContext()
        AlertDialog.Builder(ctx)
            .setTitle(tr("Xoá ${f.name}?"))
            .apply { if (f.isDirectory) setMessage(tr("Xoá cả nội dung bên trong.")) }
            .setPositiveButton(tr("Xoá")) { _, _ ->
                val ok = if (f.isDirectory) f.deleteRecursively() else f.delete()
                if (!ok) Toast.makeText(ctx, tr("Không xoá được"), Toast.LENGTH_SHORT).show()
                apkResults = apkResults?.filter { it.exists() }
                render()
            }
            .setNegativeButton(tr("Huỷ"), null)
            .show()
    }

    private fun scanApk() {
        if (scanning) return
        scanning = true
        apkResults = emptyList()
        render()
        val base = root
        Thread {
            val out = mutableListOf<File>()
            fun walk(d: File, depth: Int) {
                if (depth > 7 || out.size > 2000) return
                val kids = d.listFiles() ?: return
                for (k in kids) {
                    if (k.name.startsWith(".")) continue
                    if (k.isDirectory) {
                        if (depth == 0 && k.name == "Android") continue
                        walk(k, depth + 1)
                    } else if (k.name.endsWith(".apk", true)) out += k
                }
            }
            walk(base, 0)
            out.sortByDescending { it.lastModified() }
            view?.post {
                scanning = false
                apkResults = out
                render()
            }
        }.start()
    }

    @Suppress("unused")
    private fun narrow() = requireContext().screenWidthDp < 360

    companion object {
        const val ARG_PATH = "path"
    }
}
