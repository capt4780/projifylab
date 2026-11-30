package com.projifylab.utilities.ui

import com.projifylab.utilities.core.tr

import android.content.pm.ApplicationInfo
import android.os.Build
import android.os.Bundle
import android.view.View
import android.widget.ImageView
import android.widget.LinearLayout
import androidx.appcompat.app.AppCompatActivity
import com.projifylab.utilities.core.BtnKind
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.appBar
import com.projifylab.utilities.core.BarMenu
import com.projifylab.utilities.core.barButton
import com.projifylab.utilities.core.button
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox
import java.util.Locale

/** Danh sách ứng dụng người dùng đã cài, gỡ nhanh. */
class AppsUninstallActivity : AppCompatActivity() {

    private lateinit var body: LinearLayout

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val page = vbox().apply { setBackgroundColor(C.BG) }
        page.addView(appBar(tr("Gỡ ứng dụng"), { finish() },
            barButton(com.projifylab.utilities.R.drawable.ic_refresh, tr("Làm mới")) { render() },
            listOf(BarMenu(tr("Quản lý ứng dụng (hệ thống)")) {
                Device.safeStart(this, android.content.Intent(android.provider.Settings.ACTION_MANAGE_APPLICATIONS_SETTINGS))
            })), lp(MATCH, WRAP))
        page.addView(View(this).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
        body = vbox()
        page.addView(scrollPage(body), lp(MATCH, 0, 1f))
        setContentView(com.projifylab.utilities.core.Nav.wrap(this, page, "cleanup"))
    }

    override fun onResume() {
        super.onResume()
        render()
    }

    private fun render() {
        body.removeAllViews()
        val pm = packageManager
        @Suppress("DEPRECATION")
        val apps = pm.getInstalledApplications(0)
            .filter { it.flags and ApplicationInfo.FLAG_SYSTEM == 0 && it.packageName != packageName }
            .map { it to pm.getApplicationLabel(it).toString() }
            .sortedBy { it.second.lowercase(Locale.getDefault()) }

        body.addView(text(tr("${apps.size} ứng dụng"), 13f, C.MUTED), lp().apply { bottomMargin = dp(10) })
        val list = vbox().apply {
            background = roundRect(C.CARD, dpf(20f))
            setPadding(dp(12), dp(4), dp(12), dp(4))
        }
        apps.forEachIndexed { i, (info, label) ->
            if (i > 0) list.addView(View(this).apply { setBackgroundColor(0xFFEEF1F8.toInt()) }, lp(MATCH, 1))
            list.addView(hbox(12).apply {
                minimumHeight = dp(64)
                setPadding(0, dp(8), 0, dp(8))
                addView(ImageView(context).apply {
                    setImageDrawable(try { pm.getApplicationIcon(info) } catch (_: Exception) { null })
                }, LinearLayout.LayoutParams(dp(40), dp(40)))
                val col = vbox()
                col.addView(text(label, 14f, C.INK, bold = true))
                val ver = Device.installedVersion(context, info.packageName)
                col.addView(text(info.packageName + (ver?.let { " · $it" } ?: ""), 12f, C.MUTED))
                addView(col, lp(0, WRAP, 1f))
                addView(button(tr("Gỡ"), BtnKind.OUTLINE) { Device.uninstall(this@AppsUninstallActivity, info.packageName) }, lp(WRAP, dp(40)))
            })
        }
        body.addView(list)
    }

    @Suppress("unused")
    private val sdk = Build.VERSION.SDK_INT
}
