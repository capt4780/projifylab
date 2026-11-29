package com.projifylab.utilities.qr

import com.projifylab.utilities.core.tr

import android.app.Activity
import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.net.wifi.WifiConfiguration
import android.net.wifi.WifiManager
import android.net.wifi.WifiNetworkSuggestion
import android.os.Build
import android.provider.ContactsContract
import android.provider.Settings
import android.view.View
import android.widget.LinearLayout
import android.widget.Toast
import com.google.android.material.bottomsheet.BottomSheetBehavior
import com.google.android.material.bottomsheet.BottomSheetDialog
import com.projifylab.utilities.R
import com.projifylab.utilities.core.BtnKind
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.button
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.iconBox
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.pagePad
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox
import com.projifylab.utilities.ui.BrowserActivity

/** Hiện kết quả quét ở bảng dưới, kèm thao tác phù hợp với từng loại mã. */
object QrSheetHost {

    private class Act(val label: String, val kind: BtnKind, val run: () -> Unit)

    fun show(a: Activity, raw: String, onDismiss: () -> Unit) {
        val s = Scanned.parse(raw)
        if (s is Scanned.Transfer) {
            a.startActivity(Intent(a, com.projifylab.utilities.transfer.TransferActivity::class.java)
                .putExtra(com.projifylab.utilities.transfer.TransferActivity.EXTRA_QR, s.raw)
                .addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP or Intent.FLAG_ACTIVITY_SINGLE_TOP))
            a.finish()
            return
        }
        val dlg = BottomSheetDialog(a)
        val pad = a.pagePad()
        val box = a.vbox().apply {
            setPadding(pad, a.dp(20), pad, a.dp(24))
            background = roundRect(C.CARD, a.dpf(24f))
        }
        val (icon, label) = when (s) {
            is Scanned.Url -> R.drawable.ic_link to "Link"
            is Scanned.Wifi -> R.drawable.ic_wifi to "Wi-Fi"
            is Scanned.Bank -> R.drawable.ic_bank to tr("Ngân hàng")
            is Scanned.Contact -> R.drawable.ic_contact to tr("Danh thiếp")
            is Scanned.Tel -> R.drawable.ic_phone to tr("Số điện thoại")
            is Scanned.Sms -> R.drawable.ic_send to tr("Tin nhắn")
            is Scanned.Mail -> R.drawable.ic_send to "Email"
            else -> R.drawable.ic_text to tr("Văn bản")
        }
        box.addView(a.hbox(12).apply {
            addView(a.iconBox(icon, C.BLUE, C.BLUE_SOFT, 44, 22, 14))
            addView(a.text(label, 18f, C.INK, bold = true), lp(0, WRAP, 1f))
        }, lp(MATCH, WRAP).margins(b = a.dp(16)))

        val rows = mutableListOf<Pair<String, String>>()
        var main: String? = null
        val acts = mutableListOf<Act>()
        fun close() { dlg.dismiss() }
        when (s) {
            is Scanned.Url -> {
                main = s.raw
                acts += Act(tr("Mở"), BtnKind.PRIMARY) { close(); a.startActivity(Intent(a, BrowserActivity::class.java).putExtra(BrowserActivity.EXTRA_URL, s.raw)) }
                acts += Act(tr("Sao chép"), BtnKind.OUTLINE) { copy(a, s.raw) }
            }
            is Scanned.Wifi -> {
                rows += tr("Tên") to s.ssid
                if (s.pass.isNotEmpty()) rows += tr("Mật khẩu") to s.pass
                rows += tr("Bảo mật") to if (s.sec.equals("nopass", true)) tr("Không") else s.sec.uppercase()
                acts += Act(tr("Kết nối"), BtnKind.PRIMARY) { close(); connectWifi(a, s) }
                if (s.pass.isNotEmpty()) acts += Act(tr("Chép mật khẩu"), BtnKind.OUTLINE) { copy(a, s.pass) }
            }
            is Scanned.Bank -> {
                val b = Banks.byBin(s.bin)
                rows += tr("Ngân hàng") to (b?.short ?: s.bin)
                rows += tr("Số tài khoản") to s.acc
                if (s.name.isNotBlank()) rows += tr("Chủ tài khoản") to s.name
                if (s.amount.isNotBlank()) rows += tr("Số tiền") to money(s.amount)
                if (s.note.isNotBlank()) rows += tr("Nội dung") to s.note
                acts += Act(tr("Chép số tài khoản"), BtnKind.PRIMARY) { copy(a, s.acc) }
                acts += Act(tr("Chép mã"), BtnKind.OUTLINE) { copy(a, s.raw) }
            }
            is Scanned.Contact -> {
                if (s.name.isNotBlank()) rows += tr("Họ tên") to s.name
                if (s.phone.isNotBlank()) rows += tr("Điện thoại") to s.phone
                if (s.email.isNotBlank()) rows += "Email" to s.email
                if (s.org.isNotBlank()) rows += tr("Công ty") to s.org
                if (s.job.isNotBlank()) rows += tr("Chức vụ") to s.job
                if (s.web.isNotBlank()) rows += "Website" to s.web
                if (s.addr.isNotBlank()) rows += tr("Địa chỉ") to s.addr
                acts += Act(tr("Lưu danh bạ"), BtnKind.PRIMARY) { close(); addContact(a, s) }
                if (s.phone.isNotBlank()) acts += Act(tr("Gọi"), BtnKind.OUTLINE) { close(); open(a, Intent(Intent.ACTION_DIAL, Uri.parse("tel:" + s.phone))) }
            }
            is Scanned.Tel -> {
                main = s.number
                acts += Act(tr("Gọi"), BtnKind.PRIMARY) { close(); open(a, Intent(Intent.ACTION_DIAL, Uri.parse("tel:" + s.number))) }
                acts += Act(tr("Sao chép"), BtnKind.OUTLINE) { copy(a, s.number) }
            }
            is Scanned.Sms -> {
                main = s.number
                if (s.body.isNotBlank()) rows += tr("Nội dung") to s.body
                acts += Act(tr("Nhắn tin"), BtnKind.PRIMARY) { close(); open(a, Intent(Intent.ACTION_SENDTO, Uri.parse("smsto:" + s.number)).putExtra("sms_body", s.body)) }
                acts += Act(tr("Sao chép"), BtnKind.OUTLINE) { copy(a, s.number) }
            }
            is Scanned.Mail -> {
                main = s.to
                acts += Act(tr("Gởi email"), BtnKind.PRIMARY) { close(); open(a, Intent(Intent.ACTION_SENDTO, Uri.parse(s.raw))) }
                acts += Act(tr("Sao chép"), BtnKind.OUTLINE) { copy(a, s.to) }
            }
            else -> {
                main = s.raw
                acts += Act(tr("Sao chép"), BtnKind.PRIMARY) { copy(a, s.raw) }
                acts += Act(tr("Chia sẻ"), BtnKind.OUTLINE) { close(); share(a, s.raw) }
            }
        }
        main?.let {
            box.addView(a.text(it, 16f, C.INK, lines = 8).apply { setTextIsSelectable(true) },
                lp(MATCH, WRAP).margins(b = a.dp(16)))
        }
        if (rows.isNotEmpty()) {
            val g = a.vbox().apply {
                background = roundRect(C.BG, a.dpf(16f))
                setPadding(a.dp(14), a.dp(4), a.dp(14), a.dp(4))
            }
            rows.forEachIndexed { i, (k, v) ->
                if (i > 0) g.addView(View(a).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
                g.addView(a.hbox(12).apply {
                    minimumHeight = a.dp(48)
                    addView(a.text(k, 14f, C.INK2), lp(WRAP, WRAP))
                    addView(a.text(v, 14f, C.INK, bold = true, lines = 3).apply {
                        gravity = android.view.Gravity.END; setTextIsSelectable(true)
                    }, lp(0, WRAP, 1f))
                })
            }
            box.addView(g, lp(MATCH, WRAP).margins(b = a.dp(16)))
        }
        val btns = a.hbox(12)
        acts.forEach { act -> btns.addView(a.button(act.label, act.kind) { act.run() }, lp(0, a.dp(52), 1f)) }
        box.addView(btns, lp(MATCH, WRAP))

        dlg.setContentView(box)
        dlg.setOnDismissListener { onDismiss() }
        dlg.setOnShowListener {
            val sheet = dlg.findViewById<View>(com.google.android.material.R.id.design_bottom_sheet)
            sheet?.setBackgroundColor(0)
            sheet?.let { BottomSheetBehavior.from(it).state = BottomSheetBehavior.STATE_EXPANDED }
        }
        dlg.show()
    }

    fun money(v: String): String {
        val n = v.filter { it.isDigit() }.toLongOrNull() ?: return v
        return String.format(java.util.Locale.US, "%,d", n).replace(',', '.') + tr(" đ")
    }

    fun copy(ctx: Context, s: String) {
        val cm = ctx.getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager
        cm.setPrimaryClip(ClipData.newPlainText("QR", s))
        Toast.makeText(ctx, tr("Đã sao chép"), Toast.LENGTH_SHORT).show()
    }

    fun share(ctx: Context, s: String) {
        open(ctx, Intent.createChooser(Intent(Intent.ACTION_SEND).setType("text/plain").putExtra(Intent.EXTRA_TEXT, s), null))
    }

    private fun open(ctx: Context, i: Intent) {
        try { ctx.startActivity(i) } catch (_: Exception) {
            Toast.makeText(ctx, tr("Không có ứng dụng phù hợp"), Toast.LENGTH_SHORT).show()
        }
    }

    private fun addContact(a: Activity, c: Scanned.Contact) {
        val i = Intent(ContactsContract.Intents.Insert.ACTION).setType(ContactsContract.RawContacts.CONTENT_TYPE)
        if (c.name.isNotBlank()) i.putExtra(ContactsContract.Intents.Insert.NAME, c.name)
        if (c.phone.isNotBlank()) i.putExtra(ContactsContract.Intents.Insert.PHONE, c.phone)
        if (c.email.isNotBlank()) i.putExtra(ContactsContract.Intents.Insert.EMAIL, c.email)
        if (c.org.isNotBlank()) i.putExtra(ContactsContract.Intents.Insert.COMPANY, c.org)
        if (c.job.isNotBlank()) i.putExtra(ContactsContract.Intents.Insert.JOB_TITLE, c.job)
        if (c.addr.isNotBlank()) i.putExtra(ContactsContract.Intents.Insert.POSTAL, c.addr)
        open(a, i)
    }

    @Suppress("DEPRECATION")
    private fun connectWifi(a: Activity, w: Scanned.Wifi) {
        val open = w.sec.equals("nopass", true) || w.pass.isEmpty()
        val wep = w.sec.equals("WEP", true)
        if (Build.VERSION.SDK_INT >= 30 && !wep) {
            try {
                val b = WifiNetworkSuggestion.Builder().setSsid(w.ssid).setIsHiddenSsid(w.hidden)
                if (!open) {
                    if (w.sec.equals("SAE", true) || w.sec.equals("WPA3", true)) b.setWpa3Passphrase(w.pass) else b.setWpa2Passphrase(w.pass)
                }
                val i = Intent(Settings.ACTION_WIFI_ADD_NETWORKS)
                    .putParcelableArrayListExtra(Settings.EXTRA_WIFI_NETWORK_LIST, arrayListOf(b.build()))
                a.startActivity(i)
                return
            } catch (_: Exception) { }
        }
        if (Build.VERSION.SDK_INT < 29) {
            try {
                val wm = a.applicationContext.getSystemService(Context.WIFI_SERVICE) as WifiManager
                if (!wm.isWifiEnabled) wm.isWifiEnabled = true
                val cfg = WifiConfiguration().apply {
                    SSID = "\"" + w.ssid + "\""
                    hiddenSSID = w.hidden
                    when {
                        open -> allowedKeyManagement.set(WifiConfiguration.KeyMgmt.NONE)
                        wep -> {
                            allowedKeyManagement.set(WifiConfiguration.KeyMgmt.NONE)
                            allowedAuthAlgorithms.set(WifiConfiguration.AuthAlgorithm.OPEN)
                            allowedAuthAlgorithms.set(WifiConfiguration.AuthAlgorithm.SHARED)
                            wepKeys[0] = if (w.pass.matches(Regex("^[0-9A-Fa-f]+$")) && (w.pass.length == 10 || w.pass.length == 26)) w.pass else "\"" + w.pass + "\""
                            wepTxKeyIndex = 0
                        }
                        else -> preSharedKey = "\"" + w.pass + "\""
                    }
                }
                val id = wm.addNetwork(cfg)
                if (id >= 0) {
                    wm.disconnect(); wm.enableNetwork(id, true); wm.reconnect()
                    Toast.makeText(a, tr("Đang kết nối ") + w.ssid, Toast.LENGTH_SHORT).show()
                    return
                }
            } catch (_: Exception) { }
        }
        // Không tự thêm được: chép mật khẩu và mở cài đặt Wi-Fi.
        if (w.pass.isNotEmpty()) copy(a, w.pass)
        val panel = if (Build.VERSION.SDK_INT >= 29) Intent(Settings.Panel.ACTION_WIFI) else Intent(Settings.ACTION_WIFI_SETTINGS)
        try { a.startActivity(panel) } catch (_: Exception) { open(a, Intent(Settings.ACTION_WIFI_SETTINGS)) }
    }
}
