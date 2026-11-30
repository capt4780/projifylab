package com.projifylab.utilities.core

import android.app.Activity
import android.content.Context
import android.content.Intent
import android.view.Gravity
import android.view.View
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ScrollView
import androidx.core.content.ContextCompat
import com.projifylab.utilities.R
import com.projifylab.utilities.ui.BrowserActivity
import com.projifylab.utilities.ui.CleanupActivity
import com.projifylab.utilities.ui.HostActivity
import com.projifylab.utilities.ui.MainActivity

/** Kiểu bố cục theo bề ngang màn hình. */
enum class LayoutMode { PHONE, MEDIUM, WIDE }

fun Context.layoutMode(): LayoutMode = when {
    Device.isTv(this) || screenWidthDp >= 840 -> LayoutMode.WIDE
    screenWidthDp >= 600 -> LayoutMode.MEDIUM
    else -> LayoutMode.PHONE
}

/** Đủ rộng để chia hai thẻ: danh sách bên trái, nội dung bên phải. */
fun Context.isTwoPane(): Boolean = layoutMode() != LayoutMode.PHONE

/** Điều hướng chung: icon/màu tiện ích, mở tiện ích, sidebar trên PC/TV. */
object Nav {
    const val HOME = "home"
    const val ACTIVITY = "activity"
    const val SETTINGS = "settings"

    class Style(val icon: Int, val tint: Int, val bg: Int)

    fun style(key: String): Style = when (key) {
        "store" -> Style(R.drawable.ic_store, C.GREEN, C.GREEN_SOFT)
        "files" -> Style(R.drawable.ic_folder, C.AMBER, C.AMBER_SOFT)
        "browser" -> Style(R.drawable.ic_globe, C.BLUE, C.BLUE_SOFT)
        "transfer" -> Style(R.drawable.ic_xfer, C.PURPLE, C.PURPLE_SOFT)
        "cleanup" -> Style(R.drawable.ic_cleanup, C.PURPLE, C.PURPLE_SOFT)
        "qr" -> Style(R.drawable.ic_qr, C.BLUE, C.BLUE_SOFT)
        else -> Style(R.drawable.ic_globe, C.PURPLE, C.PURPLE_SOFT)
    }

    fun openUtility(ctx: Context, u: Utility) {
        when (u.key) {
            "store" -> HostActivity.openStore(ctx)
            "files" -> HostActivity.openFiles(ctx)
            "browser" -> ctx.startActivity(Intent(ctx, BrowserActivity::class.java))
            "transfer" -> ctx.startActivity(Intent(ctx, com.projifylab.utilities.transfer.TransferActivity::class.java))
            "cleanup" -> ctx.startActivity(Intent(ctx, CleanupActivity::class.java))
            "qr" -> ctx.startActivity(Intent(ctx, com.projifylab.utilities.qr.QrActivity::class.java))
            else -> if (u.url.isNotBlank()) {
                ctx.startActivity(Intent(ctx, BrowserActivity::class.java)
                    .putExtra(BrowserActivity.EXTRA_URL, u.url)
                    .putExtra(BrowserActivity.EXTRA_APP_TITLE, u.name))
            }
        }
    }

    private fun tabOf(key: String) = when (key) {
        ACTIVITY -> MainActivity.TAB_ACTIVITY
        SETTINGS -> MainActivity.TAB_SETTINGS
        else -> MainActivity.TAB_HOME
    }

    /**
     * Sidebar trái trên PC, tablet ngang và TV.
     * [active] là HOME/ACTIVITY/SETTINGS hoặc khoá tiện ích; [onTab] khi đang ở MainActivity.
     */
    fun sidebar(a: Activity, active: String, onTab: ((String) -> Unit)? = null): View {
        val tv = Device.isTv(a)
        val col = a.vbox().apply { setPadding(a.dp(12), a.dp(16), a.dp(12), a.dp(16)) }
        col.addView(a.hbox(12).apply {
            minimumHeight = a.dp(56)
            setPadding(a.dp(8), 0, a.dp(8), 0)
            addView(a.appLogo(40))
            addView(a.text("Utilities", 20f, C.INK, bold = true), lp(0, WRAP, 1f))
        }, lp(MATCH, WRAP).margins(b = a.dp(8)))

        fun item(icon: Int, label: String, selected: Boolean, tint: Int, bg: Int?, onClick: () -> Unit): View =
            a.hbox(12).apply {
                minimumHeight = a.dp(if (tv) 52 else 48)
                setPadding(a.dp(12), 0, a.dp(12), 0)
                isFocusable = true
                isClickable = true
                contentDescription = label
                background = if (selected) roundRect(C.BLUE_SOFT, a.dpf(14f)).let {
                    android.graphics.drawable.StateListDrawable().apply {
                        addState(intArrayOf(android.R.attr.state_focused), roundRect(C.BLUE_SOFT, a.dpf(14f), C.FOCUS, a.dp(3)))
                        addState(intArrayOf(), it)
                    }
                } else ContextCompat.getDrawable(a, R.drawable.bg_row)
                val box = FrameLayout(a).apply {
                    if (bg != null) background = roundRect(bg, a.dpf(10f))
                    addView(a.icon(icon, if (selected) C.BLUE else tint, 20), FrameLayout.LayoutParams(a.dp(20), a.dp(20), Gravity.CENTER))
                }
                addView(box, lp(a.dp(32), a.dp(32)))
                addView(a.text(label, if (tv) 16f else 15f, if (selected) C.BLUE_DARK else C.INK, bold = selected), lp(0, WRAP, 1f))
                setOnClickListener { onClick() }
            }

        listOf(
            Triple(HOME, tr("Tiện ích"), R.drawable.ic_grid),
            Triple(ACTIVITY, tr("Hoạt động"), R.drawable.ic_activity),
            Triple(SETTINGS, tr("Cài đặt"), R.drawable.ic_settings),
        ).forEach { (key, label, icon) ->
            col.addView(item(icon, label, active == key, C.INK2, null) {
                if (onTab != null) onTab(tabOf(key))
                else {
                    MainActivity.openTab(a, tabOf(key))
                    a.finish()
                }
            }, lp(MATCH, WRAP).margins(b = a.dp(2)))
        }
        col.addView(View(a).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1).margins(l = a.dp(8), r = a.dp(8), t = a.dp(12), b = a.dp(12)))
        Repo.manifest.utilities.forEach { u ->
            val s = style(u.key)
            col.addView(item(s.icon, tr(u.name), active == u.key, s.tint, s.bg) {
                if (active == u.key) return@item
                openUtility(a, u)
                if (onTab == null) a.finish()
            }, lp(MATCH, WRAP).margins(b = a.dp(2)))
        }
        val scroll = ScrollView(a).apply {
            isVerticalScrollBarEnabled = false
            setBackgroundColor(C.CARD)
            addView(col, FrameLayout.LayoutParams(MATCH, WRAP))
        }
        return scroll
    }

    /** Bọc màn hình con bằng sidebar khi màn hình rộng; điện thoại giữ nguyên. */
    fun wrap(a: Activity, page: View, active: String): View {
        if (a.layoutMode() != LayoutMode.WIDE) return page
        return LinearLayout(a).apply {
            orientation = LinearLayout.HORIZONTAL
            setBackgroundColor(C.BG)
            addView(sidebar(a, active), LinearLayout.LayoutParams(a.dp(if (Device.isTv(a)) 272 else 256), MATCH))
            addView(View(a).apply { setBackgroundColor(C.LINE) }, LinearLayout.LayoutParams(1, MATCH))
            addView(page, LinearLayout.LayoutParams(0, MATCH, 1f))
        }
    }
}
