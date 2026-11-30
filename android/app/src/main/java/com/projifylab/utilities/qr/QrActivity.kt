package com.projifylab.utilities.qr

import com.projifylab.utilities.core.tr

import android.content.Intent
import android.os.Bundle
import android.view.Gravity
import android.view.View
import android.widget.LinearLayout
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import com.projifylab.utilities.R
import com.projifylab.utilities.core.BarMenu
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.Fmt
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.appBar
import com.projifylab.utilities.core.barLine
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.gridOf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.iconBox
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.screenWidthDp
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox

/** Tạo mã QR: chọn loại, xem Đã ghim và Gần đây. */
class QrActivity : AppCompatActivity() {

    private lateinit var body: LinearLayout
    private val tv by lazy { Device.isTv(this) }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val page = vbox().apply { setBackgroundColor(C.BG) }
        page.addView(appBar(tr("Tạo mã QR"), { finish() }, null, listOf(
            BarMenu(tr("Xoá gần đây")) { QrStore.clearRecent(this); render() },
        )), lp(MATCH, WRAP))
        page.addView(barLine(), lp(MATCH, 1))
        body = vbox()
        page.addView(scrollPage(body), lp(MATCH, 0, 1f))
        setContentView(com.projifylab.utilities.core.Nav.wrap(this, page, "qr"))
    }

    override fun onResume() {
        super.onResume()
        render()
    }

    private fun render() {
        body.removeAllViews()
        val w = screenWidthDp
        val span = if (w >= 840 || tv) 6 else 3
        val tiles = QrType.values().map { tile(it) }
        body.addView(gridOf(tiles, span, dp(12)))

        val all = QrStore.all(this)
        val pinned = all.filter { it.pinned }
        val recent = all.filter { !it.pinned }
        if (pinned.isNotEmpty()) section(tr("Đã ghim"), pinned)
        if (recent.isNotEmpty()) section(tr("Gần đây"), recent)
    }

    private fun tile(t: QrType): View {
        val (tint, bg) = QrUi.typeColors(t)
        val box = if (tv) 60 else if (screenWidthDp >= 840) 56 else 48
        return vbox().apply {
            gravity = Gravity.CENTER_HORIZONTAL
            background = ContextCompat.getDrawable(context, R.drawable.bg_tile)
            setPadding(dp(6), dp(14), dp(6), dp(12))
            isFocusable = true
            isClickable = true
            contentDescription = t.label
            addView(iconBox(QrUi.typeIcon(t), tint, bg, box, if (tv) 28 else 24, 16))
            addView(text(t.label, if (tv) 16f else 13f, C.INK, bold = true, lines = 2).apply { gravity = Gravity.CENTER },
                lp(MATCH, WRAP).margins(t = dp(8)))
            setOnClickListener { startActivity(Intent(this@QrActivity, QrFormActivity::class.java).putExtra(QrFormActivity.EXTRA_TYPE, t.key)) }
        }
    }

    private fun section(title: String, list: List<QrEntry>) {
        body.addView(text(title, 16f, C.INK, bold = true), lp(MATCH, WRAP).margins(t = dp(24), b = dp(10)))
        val g = vbox().apply {
            background = roundRect(C.CARD, dpf(20f))
            setPadding(dp(8), dp(4), dp(8), dp(4))
        }
        list.forEachIndexed { i, e ->
            if (i > 0) g.addView(View(this).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1).margins(l = dp(8), r = dp(8)))
            g.addView(hbox(12).apply {
                minimumHeight = dp(68)
                setPadding(dp(8), dp(8), dp(8), dp(8))
                background = ContextCompat.getDrawable(context, R.drawable.bg_row)
                isFocusable = true
                isClickable = true
                addView(QrUi.thumb(context, e, 48))
                addView(vbox().apply {
                    addView(text(e.title, 15f, C.INK, bold = true))
                    addView(text(e.type.label + " · " + Fmt.date(e.time), 13f, C.MUTED), lp(MATCH, WRAP).margins(t = dp(2)))
                }, lp(0, WRAP, 1f))
                if (e.pinned) addView(QrUi.rowIcon(context, R.drawable.ic_pin))
                setOnClickListener { QrResultActivity.open(this@QrActivity, e.id) }
            })
        }
        body.addView(g)
    }
}
