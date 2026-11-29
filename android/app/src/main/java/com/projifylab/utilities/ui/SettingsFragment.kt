package com.projifylab.utilities.ui

import android.content.Intent
import android.os.Build
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.LinearLayout
import android.widget.Toast
import androidx.fragment.app.Fragment
import com.projifylab.utilities.R
import com.projifylab.utilities.core.BtnKind
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.Repo
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.appBar
import com.projifylab.utilities.core.BarMenu
import com.projifylab.utilities.core.barButton
import com.projifylab.utilities.core.button
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.icon
import com.projifylab.utilities.core.iconBox
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.screenWidthDp
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox

class SettingsFragment : Fragment() {

    private lateinit var body: LinearLayout

    override fun onCreateView(inflater: LayoutInflater, container: ViewGroup?, savedInstanceState: Bundle?): View {
        val ctx = requireContext()
        val page = ctx.vbox().apply { setBackgroundColor(C.BG) }
        page.addView(ctx.appBar("Cài đặt", null,
            ctx.barButton(R.drawable.ic_download, "Kiểm tra cập nhật") { Common.checkUpdate(requireActivity()) },
            listOf(
                BarMenu("Giới thiệu") { Common.about(requireActivity()) },
                BarMenu("Thông tin ứng dụng (hệ thống)") { Device.openAppDetails(requireActivity()) },
            )), lp(MATCH, WRAP))
        page.addView(View(ctx).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
        body = ctx.vbox()
        page.addView(ctx.scrollPage(body), lp(MATCH, 0, 1f))
        render()
        return page
    }

    override fun onResume() {
        super.onResume()
        render()
    }

    override fun onHiddenChanged(hidden: Boolean) {
        super.onHiddenChanged(hidden)
        if (!hidden) render()
    }

    private fun group(): LinearLayout {
        val ctx = requireContext()
        return ctx.vbox().apply {
            background = roundRect(C.CARD, ctx.dpf(20f))
            setPadding(ctx.dp(16), ctx.dp(4), ctx.dp(16), ctx.dp(4))
        }
    }

    private fun divider(): View = View(requireContext()).apply { setBackgroundColor(0xFFEEF1F8.toInt()) }

    private fun permRow(icon: Int, title: String, ok: Boolean, action: String, onClick: () -> Unit): View {
        val ctx = requireContext()
        return ctx.hbox(12).apply {
            minimumHeight = ctx.dp(68)
            setPadding(0, ctx.dp(10), 0, ctx.dp(10))
            addView(ctx.iconBox(icon, if (ok) C.BLUE else C.AMBER, if (ok) C.BLUE_SOFT else C.AMBER_SOFT, 40, 20, 12))
            addView(ctx.text(title, 14f, C.INK, bold = true, lines = 2), lp(0, WRAP, 1f))
            if (ok) {
                val r = ctx.hbox(4)
                r.addView(ctx.icon(R.drawable.ic_check, C.GREEN, 16))
                r.addView(ctx.text("Đã bật", 13f, C.GREEN, bold = true))
                addView(r)
            } else {
                addView(ctx.button(action, BtnKind.PRIMARY, onClick).apply { minHeight = ctx.dp(40); minimumHeight = ctx.dp(40) }, lp(WRAP, ctx.dp(40)))
            }
        }
    }

    private fun infoRow(title: String, value: String): View {
        val ctx = requireContext()
        return ctx.hbox(12).apply {
            minimumHeight = ctx.dp(52)
            addView(ctx.text(title, 14f, C.INK2), lp(WRAP, WRAP))
            addView(ctx.text(value, 14f, C.INK, bold = true).apply { gravity = android.view.Gravity.END }, lp(0, WRAP, 1f))
        }
    }

    private fun render() {
        if (!isAdded || !::body.isInitialized) return
        val ctx = requireContext()
        val act = requireActivity()
        body.removeAllViews()

        val wide = ctx.screenWidthDp >= 840
        val columns = ctx.hbox().apply { gravity = android.view.Gravity.TOP }
        val left = ctx.vbox()
        val right = if (wide) ctx.vbox() else left

        left.addView(ctx.text("Quyền", 16f, C.INK, bold = true), lp().margins(b = ctx.dp(10)))
        val perms = group()
        val rows = mutableListOf<View>()
        rows += permRow(R.drawable.ic_store, "Cài ứng dụng", Device.canInstall(ctx), "Bật") {
            Device.safeStart(act, Device.installPermissionIntent(ctx))
        }
        rows += permRow(R.drawable.ic_folder, "Truy cập mọi tệp", Device.hasAllFiles(ctx), "Bật") {
            Device.requestAllFiles(act)
        }
        if (Build.VERSION.SDK_INT >= 33) {
            rows += permRow(R.drawable.ic_bell, "Thông báo", Device.hasNotify(ctx), "Bật") { Device.requestNotify(act) }
        }
        rows += permRow(R.drawable.ic_battery, "Chạy nền & pin", Device.ignoresBattery(ctx), "Hướng dẫn") {
            Device.openBatteryGuide(act)
        }
        rows.forEachIndexed { i, v ->
            if (i > 0) perms.addView(divider(), lp(MATCH, 1))
            perms.addView(v)
        }
        left.addView(perms)

        right.addView(ctx.text("Thiết bị", 16f, C.INK, bold = true), lp().margins(t = if (wide) 0 else ctx.dp(24), b = ctx.dp(10)))
        val dev = group()
        listOf(
            "Máy" to "${Device.brand} ${Device.model}".trim(),
            "Hệ điều hành" to Device.androidName(),
            "Loại" to if (Device.isTv(ctx)) "TV / máy chiếu" else if (ctx.screenWidthDp >= 600) "Máy tính bảng" else "Điện thoại",
            "Phiên bản app" to "${Device.appVersionName(ctx)} (${Device.appVersionCode(ctx)})",
        ).forEachIndexed { i, (k, v) ->
            if (i > 0) dev.addView(divider(), lp(MATCH, 1))
            dev.addView(infoRow(k, v))
        }
        right.addView(dev)

        right.addView(ctx.button("Kiểm tra cập nhật", BtnKind.SOFT) {
            Toast.makeText(ctx, "Đang kiểm tra…", Toast.LENGTH_SHORT).show()
            Repo.refresh(ctx) { ok ->
                if (!isAdded) return@refresh
                when {
                    !ok -> Toast.makeText(ctx, "Không kết nối được máy chủ", Toast.LENGTH_LONG).show()
                    Repo.updateAvailable(ctx) != null -> startActivity(Intent(ctx, UpdateActivity::class.java))
                    else -> Toast.makeText(ctx, "Đang dùng bản mới nhất", Toast.LENGTH_SHORT).show()
                }
            }
        }, lp().margins(t = ctx.dp(16)))

        if (wide) {
            columns.addView(left, lp(0, WRAP, 1f))
            columns.addView(right, lp(0, WRAP, 1f).margins(l = ctx.dp(20)))
            body.addView(columns)
        } else {
            body.addView(left)
        }
    }
}
