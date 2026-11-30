package com.projifylab.utilities.qr

import com.projifylab.utilities.core.tr

import android.content.Context
import android.net.wifi.WifiManager
import android.os.Bundle
import android.text.Editable
import android.text.InputType
import android.text.TextWatcher
import android.view.Gravity
import android.view.View
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.appcompat.widget.SwitchCompat
import androidx.core.content.ContextCompat
import com.projifylab.utilities.R
import com.projifylab.utilities.core.BtnKind
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.appBar
import com.projifylab.utilities.core.barButton
import com.projifylab.utilities.core.barLine
import com.projifylab.utilities.core.button
import com.projifylab.utilities.core.card
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.gridOf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.icon
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.screenWidthDp
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox

/** Nhập thông tin cho từng loại mã QR. */
class QrFormActivity : AppCompatActivity() {

    private lateinit var type: QrType
    private var editing: QrEntry? = null
    private val f = mutableMapOf<String, String>()
    private lateinit var form: LinearLayout
    private var ssidInput: EditText? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        editing = QrStore.get(this, intent.getStringExtra(EXTRA_ID))
        type = editing?.type ?: QrType.of(intent.getStringExtra(EXTRA_TYPE))
        editing?.let { f.putAll(it.fields) }
        if (type == QrType.WIFI && f["sec"] == null) f["sec"] = "WPA"
        if (type == QrType.SOCIAL && f["net"] == null) f["net"] = Social.ZALO.key

        val page = vbox().apply { setBackgroundColor(C.BG) }
        page.addView(appBar(type.label, { finish() }, null, emptyList()), lp(MATCH, WRAP))
        page.addView(barLine(), lp(MATCH, 1))
        val body = vbox()
        form = card(20).apply { }
        body.addView(form, lp(MATCH, WRAP))
        body.addView(button(if (editing != null) tr("Lưu") else tr("Tạo mã"), BtnKind.PRIMARY) { submit() },
            lp(MATCH, dp(if (Device.isTv(this)) 56 else 52)).margins(t = dp(16)))
        page.addView(scrollPage(body), lp(MATCH, 0, 1f))
        setContentView(com.projifylab.utilities.core.Nav.wrap(this, page, "qr"))
        build()
    }

    override fun onResume() {
        super.onResume()
        if (type == QrType.WIFI && ssidInput?.text.isNullOrEmpty()) currentSsid()?.let { ssidInput?.setText(it) }
    }

    private fun bind(et: EditText, key: String) {
        et.addTextChangedListener(object : TextWatcher {
            override fun beforeTextChanged(s: CharSequence?, a: Int, b: Int, c: Int) {}
            override fun onTextChanged(s: CharSequence?, a: Int, b: Int, c: Int) {}
            override fun afterTextChanged(s: Editable?) { f[key] = s?.toString().orEmpty() }
        })
    }

    private fun add(label: String, key: String, t: Int = InputType.TYPE_CLASS_TEXT, lines: Int = 1, trailing: View? = null): EditText {
        val (v, et) = QrUi.field(this, label, f[key], t, lines, trailing)
        bind(et, key)
        form.addView(v, lp(MATCH, WRAP).margins(b = dp(16)))
        return et
    }

    private fun build() {
        form.removeAllViews()
        ssidInput = null
        val cap = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_FLAG_CAP_WORDS
        when (type) {
            QrType.LINK -> add("Link", "url", InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_URI)
            QrType.TEXT -> add(tr("Nội dung"), "text", InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_FLAG_CAP_SENTENCES, 5)
            QrType.WIFI -> {
                val fill = barButton(R.drawable.ic_location, tr("Wi-Fi đang dùng")) { fillSsid() }
                ssidInput = add(tr("Tên Wi-Fi"), "ssid", trailing = fill)
                if (ssidInput?.text.isNullOrEmpty()) currentSsid()?.let { ssidInput?.setText(it) }
                if (f["sec"] != "nopass") add(tr("Mật khẩu"), "pass", InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_VISIBLE_PASSWORD)
                label(tr("Bảo mật"))
                val opts = listOf("WPA" to "WPA/WPA2", "WEP" to "WEP", "nopass" to tr("Không"))
                form.addView(gridOf(opts.map { (k, l) -> QrUi.chip(this, l, f["sec"] == k) { f["sec"] = k; build() } }, 3, dp(8)),
                    lp(MATCH, WRAP).margins(b = dp(16)))
                form.addView(hbox(12).apply {
                    minimumHeight = dp(48)
                    addView(text(tr("Mạng ẩn"), 15f, C.INK, bold = true), lp(0, WRAP, 1f))
                    addView(SwitchCompat(context).apply {
                        isChecked = f["hidden"] == "1"
                        setOnCheckedChangeListener { _, c -> f["hidden"] = if (c) "1" else "0" }
                    })
                })
            }
            QrType.BANK -> {
                label(tr("Ngân hàng"))
                val b = Banks.byBin(f["bin"])
                form.addView(hbox(12).apply {
                    minimumHeight = dp(52)
                    setPadding(dp(14), dp(8), dp(12), dp(8))
                    background = roundRect(C.BG, dpf(14f))
                    isFocusable = true
                    isClickable = true
                    addView(vbox().apply {
                        addView(text(b?.short ?: "—", 16f, C.INK, bold = true))
                        if (b != null) addView(text(b.name, 13f, C.MUTED))
                    }, lp(0, WRAP, 1f))
                    addView(icon(R.drawable.ic_down, C.MUTED, 20))
                    setOnClickListener { pickBank() }
                }, lp(MATCH, WRAP).margins(b = dp(16)))
                add(tr("Số tài khoản"), "acc", InputType.TYPE_CLASS_NUMBER)
                add(tr("Chủ tài khoản"), "name", cap or InputType.TYPE_TEXT_FLAG_CAP_CHARACTERS)
                add(tr("Số tiền"), "amount", InputType.TYPE_CLASS_NUMBER)
                add(tr("Nội dung"), "note")
            }
            QrType.VCARD -> {
                add(tr("Họ tên"), "name", cap)
                add(tr("Điện thoại"), "phone", InputType.TYPE_CLASS_PHONE)
                add("Email", "email", InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS)
                add(tr("Công ty"), "org", cap)
                add(tr("Chức vụ"), "job", cap)
                add("Website", "web", InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_URI)
                add(tr("Địa chỉ"), "addr", cap, 2)
            }
            QrType.SOCIAL -> {
                val cur = Social.of(f["net"])
                val span = if (screenWidthDp >= 600 || Device.isTv(this)) 4 else 2
                form.addView(gridOf(Social.values().map { s ->
                    QrUi.chip(this, s.label, s == cur, s.color) { f["net"] = s.key; build() }
                }, span, dp(8)), lp(MATCH, WRAP).margins(b = dp(16)))
                add(cur.field, "id", if (cur == Social.ZALO) InputType.TYPE_CLASS_PHONE else InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_URI)
            }
        }
        // bỏ khoảng trống thừa ở phần tử cuối
        (form.getChildAt(form.childCount - 1)?.layoutParams as? LinearLayout.LayoutParams)?.bottomMargin = 0
    }

    private fun label(s: String) {
        form.addView(text(s, 13f, C.INK2, bold = true), lp(MATCH, WRAP).margins(b = dp(6)))
    }

    @Suppress("DEPRECATION")
    private fun currentSsid(): String? {
        if (!Device.hasLocation(this)) return null
        return try {
            val wm = applicationContext.getSystemService(Context.WIFI_SERVICE) as WifiManager
            wm.connectionInfo?.ssid?.trim('"')?.takeIf { it.isNotBlank() && it != "<unknown ssid>" && it != "0x" }
        } catch (_: Exception) { null }
    }

    private fun fillSsid() {
        if (!Device.hasLocation(this)) { Device.requestLocation(this); return }
        val s = currentSsid()
        if (s == null) Toast.makeText(this, tr("Chưa kết nối Wi-Fi"), Toast.LENGTH_SHORT).show()
        else ssidInput?.setText(s)
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        if (requestCode == Device.REQ_LOCATION) currentSsid()?.let { ssidInput?.setText(it) }
    }

    private fun pickBank() {
        val box = vbox().apply { setPadding(dp(16), dp(12), dp(16), 0) }
        val search = EditText(this).apply {
            hint = ""
            setSingleLine()
            setCompoundDrawablesWithIntrinsicBounds(R.drawable.ic_search, 0, 0, 0)
            compoundDrawablePadding = dp(10)
            if (android.os.Build.VERSION.SDK_INT >= 23) compoundDrawableTintList = android.content.res.ColorStateList.valueOf(C.MUTED)
            background = roundRect(C.BG, dpf(14f))
            setPadding(dp(14), 0, dp(14), 0)
            setTextColor(C.INK)
        }
        box.addView(search, lp(MATCH, dp(48)))
        val list = vbox()
        val scroll = android.widget.ScrollView(this).apply { addView(list) }
        box.addView(scroll, lp(MATCH, dp(380)).margins(t = dp(8)))
        val dlg = AlertDialog.Builder(this).setView(box).create()
        fun fill(q: String) {
            list.removeAllViews()
            val k = QrPayload.ascii(q).lowercase()
            Banks.all.filter { k.isBlank() || QrPayload.ascii(it.short + " " + it.name).lowercase().contains(k) || it.bin.startsWith(k) }
                .forEach { b ->
                    list.addView(vbox().apply {
                        setPadding(dp(12), dp(10), dp(12), dp(10))
                        background = ContextCompat.getDrawable(context, R.drawable.bg_row)
                        isFocusable = true
                        isClickable = true
                        addView(text(b.short, 15f, if (b.bin == f["bin"]) C.BLUE else C.INK, bold = true))
                        addView(text(b.name, 13f, C.MUTED))
                        setOnClickListener { f["bin"] = b.bin; dlg.dismiss(); build() }
                    })
                }
        }
        search.addTextChangedListener(object : TextWatcher {
            override fun beforeTextChanged(s: CharSequence?, a: Int, b: Int, c: Int) {}
            override fun onTextChanged(s: CharSequence?, a: Int, b: Int, c: Int) {}
            override fun afterTextChanged(s: Editable?) { fill(s?.toString().orEmpty()) }
        })
        fill("")
        dlg.show()
    }

    private fun submit() {
        val clean = f.mapValues { it.value.trim() }.filterValues { it.isNotEmpty() }.toMutableMap()
        if (type == QrType.WIFI && clean["sec"] == "nopass") clean.remove("pass")
        if (!QrPayload.valid(type, clean)) { Toast.makeText(this, tr("Thiếu thông tin"), Toast.LENGTH_SHORT).show(); return }
        val payload = try { QrPayload.build(type, clean) } catch (_: Exception) { "" }
        if (payload.isEmpty() || payload.length > 2000) { Toast.makeText(this, tr("Nội dung quá dài"), Toast.LENGTH_SHORT).show(); return }
        val e = editing?.let { QrEntry(it.id, type, clean, it.color, it.logo, it.pinned, System.currentTimeMillis()) }
            ?: QrEntry(System.currentTimeMillis().toString(36), type, clean, QrStore.COLORS[0], "app", false, System.currentTimeMillis())
        QrStore.save(this, e)
        if (editing == null) QrResultActivity.open(this, e.id)
        finish()
    }

    companion object {
        const val EXTRA_TYPE = "type"
        const val EXTRA_ID = "id"
    }
}
