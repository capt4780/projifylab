package com.projifylab.utilities.transfer

import android.content.Intent
import android.os.Bundle
import android.os.Environment
import android.text.TextUtils
import android.view.Gravity
import android.view.View
import android.widget.FrameLayout
import android.widget.HorizontalScrollView
import android.widget.LinearLayout
import android.widget.TextView
import androidx.activity.OnBackPressedCallback
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import com.google.android.material.button.MaterialButton
import com.projifylab.utilities.R
import com.projifylab.utilities.core.BtnKind
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Fmt
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.button
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.icon
import com.projifylab.utilities.core.iconBox
import com.projifylab.utilities.core.iconButton
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.pagePad
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.screenWidthDp
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox
import java.io.File
import java.util.Locale

/** Chọn một hoặc nhiều file trong máy để gởi. */
class PickActivity : AppCompatActivity() {

    private enum class Kind(val label: String) { ALL("Tất cả"), IMAGE("Ảnh"), VIDEO("Video"), APK("APK"), DOC("Tài liệu") }

    private val root = Environment.getExternalStorageDirectory()
    private var dir: File = root
    private var kind = Kind.ALL
    private val selected = linkedSetOf<String>()
    private lateinit var body: LinearLayout
    private lateinit var sendBtn: MaterialButton
    private lateinit var selectAll: TextView

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val page = vbox().apply { setBackgroundColor(C.BG) }

        val bar = hbox(8).apply {
            setBackgroundColor(C.CARD)
            val pad = pagePad()
            setPadding(pad - dp(8), dp(10), pad, dp(10))
            minimumHeight = dp(68)
            addView(iconButton(R.drawable.ic_close, "Đóng") { finish() })
            addView(text("Chọn file", if (screenWidthDp >= 840) 24f else 20f, C.INK, bold = true), lp(0, WRAP, 1f))
            selectAll = text("Chọn tất cả", 14f, C.BLUE, bold = true).apply {
                gravity = Gravity.CENTER
                minHeight = dp(48)
                setPadding(dp(10), 0, dp(10), 0)
                isFocusable = true; isClickable = true
                background = ContextCompat.getDrawable(context, R.drawable.bg_row)
                setOnClickListener { toggleAll() }
            }
            addView(selectAll)
        }
        page.addView(bar, lp(MATCH, WRAP))
        page.addView(View(this).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))

        body = vbox()
        page.addView(scrollPage(body), lp(MATCH, 0, 1f))

        val bottom = FrameLayout(this).apply {
            setBackgroundColor(C.CARD)
            val pad = pagePad()
            setPadding(pad, dp(12), pad, dp(16))
        }
        sendBtn = button("Gởi", BtnKind.PRIMARY) { finishWithResult() }
        bottom.addView(sendBtn, FrameLayout.LayoutParams(MATCH, dp(54)))
        page.addView(View(this).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
        page.addView(bottom, lp(MATCH, WRAP))
        setContentView(page)

        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                val parent = dir.parentFile
                if (dir.absolutePath != root.absolutePath && parent != null) { dir = parent; render() } else finish()
            }
        })
        render()
    }

    private fun matches(f: File): Boolean {
        val e = f.extension.lowercase(Locale.US)
        return when (kind) {
            Kind.ALL -> true
            Kind.IMAGE -> e in setOf("jpg", "jpeg", "png", "gif", "webp", "heic", "bmp")
            Kind.VIDEO -> e in setOf("mp4", "mkv", "mov", "avi", "3gp", "webm", "m4v")
            Kind.APK -> e == "apk"
            Kind.DOC -> e in setOf("pdf", "doc", "docx", "xls", "xlsx", "ppt", "pptx", "txt", "csv", "zip", "rar")
        }
    }

    private fun entries(): Pair<List<File>, List<File>> {
        val all = (dir.listFiles()?.toList() ?: emptyList()).filter { !it.name.startsWith(".") }
        val folders = all.filter { it.isDirectory }.sortedBy { it.name.lowercase(Locale.getDefault()) }
        val files = all.filter { it.isFile && matches(it) }.sortedByDescending { it.lastModified() }
        return folders to files
    }

    private fun toggleAll() {
        val files = entries().second
        val allOn = files.isNotEmpty() && files.all { it.absolutePath in selected }
        if (allOn) files.forEach { selected.remove(it.absolutePath) } else files.forEach { selected.add(it.absolutePath) }
        render()
    }

    private fun updateBottom() {
        val total = selected.sumOf { File(it).length() }
        sendBtn.text = if (selected.isEmpty()) "Gởi" else "Gởi ${selected.size} file · ${Fmt.size(total)}"
        sendBtn.isEnabled = selected.isNotEmpty()
        sendBtn.alpha = if (selected.isEmpty()) 0.5f else 1f
    }

    private fun render() {
        body.removeAllViews()

        val chips = hbox(8)
        Kind.values().forEach { k ->
            val on = k == kind
            chips.addView(text(k.label, 13f, if (on) C.WHITE else C.INK, bold = on).apply {
                gravity = Gravity.CENTER
                background = roundRect(if (on) C.BLUE else C.CARD, dpf(20f))
                setPadding(dp(16), 0, dp(16), 0)
                minHeight = dp(40)
                isFocusable = true; isClickable = true
                if (android.os.Build.VERSION.SDK_INT >= 23) foreground = ContextCompat.getDrawable(context, R.drawable.bg_focus_ring)
                setOnClickListener { kind = k; render() }
            }, LinearLayout.LayoutParams(WRAP, dp(40)))
        }
        body.addView(HorizontalScrollView(this).apply { isHorizontalScrollBarEnabled = false; addView(chips) }, lp().margins(b = dp(12)))

        val rel = dir.absolutePath.removePrefix(root.absolutePath).trim('/')
        body.addView(text("Bộ nhớ trong" + if (rel.isNotEmpty()) " › " + rel.replace("/", " › ") else "", 13f, C.INK2, bold = true).apply {
            ellipsize = TextUtils.TruncateAt.START
        }, lp().margins(b = dp(10)))

        val (folders, files) = entries()
        val list = vbox().apply { background = roundRect(C.CARD, dpf(20f)); setPadding(dp(6), dp(6), dp(6), dp(6)) }
        folders.take(500).forEach { f ->
            list.addView(hbox(12).apply {
                background = ContextCompat.getDrawable(context, R.drawable.bg_row)
                setPadding(dp(10), dp(8), dp(10), dp(8))
                minimumHeight = dp(60)
                isFocusable = true; isClickable = true
                addView(View(context), LinearLayout.LayoutParams(dp(24), 1))
                addView(iconBox(R.drawable.ic_folder, C.AMBER, C.AMBER_SOFT, 40, 20, 12))
                val col = vbox()
                col.addView(text(f.name, 14f, C.INK, bold = true))
                col.addView(text("${f.list()?.count { !it.startsWith(".") } ?: 0} mục", 12f, C.MUTED))
                addView(col, lp(0, WRAP, 1f))
                addView(icon(R.drawable.ic_forward, C.MUTED, 18))
                setOnClickListener { dir = f; render() }
            })
        }
        files.take(1500).forEach { f ->
            val on = f.absolutePath in selected
            list.addView(hbox(12).apply {
                background = if (on) roundRect(0xFFF5F7FF.toInt(), dpf(16f)) else ContextCompat.getDrawable(context, R.drawable.bg_row)
                setPadding(dp(10), dp(8), dp(10), dp(8))
                minimumHeight = dp(60)
                isFocusable = true; isClickable = true
                addView(FrameLayout(context).apply {
                    background = if (on) roundRect(C.BLUE, dpf(7f)) else roundRect(C.CARD, dpf(7f), 0xFFC3CBE3.toInt(), dp(2))
                    if (on) addView(icon(R.drawable.ic_check, C.WHITE, 16).apply {
                        layoutParams = FrameLayout.LayoutParams(dp(16), dp(16), Gravity.CENTER)
                    })
                }, LinearLayout.LayoutParams(dp(24), dp(24)))
                val e = f.extension.uppercase(Locale.US).take(4).ifBlank { "FILE" }
                addView(text(e, 10f, C.BLUE_DARK, bold = true).apply {
                    gravity = Gravity.CENTER
                    background = roundRect(C.BLUE_SOFT, dpf(12f))
                }, LinearLayout.LayoutParams(dp(40), dp(40)))
                val col = vbox()
                col.addView(text(f.name, 14f, C.INK, bold = true).apply { ellipsize = TextUtils.TruncateAt.MIDDLE })
                col.addView(text("${Fmt.size(f.length())} · ${Fmt.date(f.lastModified())}", 12f, C.MUTED))
                addView(col, lp(0, WRAP, 1f))
                setOnClickListener {
                    if (on) selected.remove(f.absolutePath) else selected.add(f.absolutePath)
                    render()
                }
            })
        }
        if (folders.isEmpty() && files.isEmpty()) {
            list.addView(text("Không có file", 14f, C.MUTED).apply { gravity = Gravity.CENTER }, lp(MATCH, dp(64)))
        }
        body.addView(list)
        val allOn = files.isNotEmpty() && files.all { it.absolutePath in selected }
        selectAll.text = if (allOn) "Bỏ chọn" else "Chọn tất cả"
        selectAll.visibility = if (files.isEmpty()) View.INVISIBLE else View.VISIBLE
        updateBottom()
    }

    private fun finishWithResult() {
        if (selected.isEmpty()) return
        setResult(RESULT_OK, Intent().putStringArrayListExtra(EXTRA_PATHS, ArrayList(selected)))
        finish()
    }

    companion object {
        const val EXTRA_PATHS = "paths"
    }
}
