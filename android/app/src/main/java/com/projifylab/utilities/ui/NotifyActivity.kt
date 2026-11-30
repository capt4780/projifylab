package com.projifylab.utilities.ui

import android.os.Bundle
import android.view.View
import androidx.appcompat.app.AppCompatActivity
import androidx.appcompat.widget.SwitchCompat
import com.projifylab.utilities.R
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.Prefs
import com.projifylab.utilities.core.UpdateJob
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.appBar
import com.projifylab.utilities.core.barLine
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.iconBox
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.tr
import com.projifylab.utilities.core.vbox

/** Bật/tắt từng loại thông báo. */
class NotifyActivity : AppCompatActivity() {

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val page = vbox().apply { setBackgroundColor(C.BG) }
        page.addView(appBar(tr("Thông báo"), { finish() }, null, emptyList()), lp(MATCH, WRAP))
        page.addView(barLine(), lp(MATCH, 1))
        val body = vbox()
        val card = vbox().apply {
            background = roundRect(C.CARD, dpf(20f))
            setPadding(dp(16), dp(4), dp(16), dp(4))
        }
        val items = listOf(
            Triple(Prefs.N_UPDATE, R.drawable.ic_download, tr("Có bản cập nhật")),
            Triple(Prefs.N_DOWNLOAD, R.drawable.ic_check, tr("Tải xong")),
            Triple(Prefs.N_RECEIVE, R.drawable.ic_bell, tr("Nhận được file")),
        )
        items.forEachIndexed { i, (key, icon, label) ->
            if (i > 0) card.addView(View(this).apply { setBackgroundColor(0xFFEEF1F8.toInt()) }, lp(MATCH, 1))
            val sw = SwitchCompat(this).apply {
                isChecked = Prefs.notify(this@NotifyActivity, key)
                contentDescription = label
                setOnCheckedChangeListener { _, on ->
                    Prefs.setNotify(this@NotifyActivity, key, on)
                    if (key == Prefs.N_UPDATE) UpdateJob.schedule(this@NotifyActivity)
                }
            }
            card.addView(hbox(12).apply {
                minimumHeight = dp(64)
                isClickable = true
                isFocusable = true
                setOnClickListener { sw.toggle() }
                addView(iconBox(icon, C.BLUE, C.BLUE_SOFT, 40, 20, 12))
                addView(text(label, 15f, C.INK, bold = true), lp(0, WRAP, 1f))
                addView(sw)
            })
        }
        body.addView(card)
        page.addView(scrollPage(body), lp(MATCH, 0, 1f))
        setContentView(com.projifylab.utilities.core.Nav.wrap(this, page, "settings"))
    }
}
