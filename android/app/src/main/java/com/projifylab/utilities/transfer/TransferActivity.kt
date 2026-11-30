package com.projifylab.utilities.transfer

import com.projifylab.utilities.core.tr

import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.Color
import android.os.Bundle
import android.text.InputFilter
import android.text.InputType
import android.text.TextUtils
import android.view.Gravity
import android.view.KeyEvent
import android.view.View
import android.view.WindowManager
import android.view.inputmethod.EditorInfo
import android.view.inputmethod.InputMethodManager
import android.widget.EditText
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import com.google.zxing.BarcodeFormat
import com.google.zxing.EncodeHintType
import com.google.zxing.qrcode.QRCodeWriter
import com.google.zxing.qrcode.decoder.ErrorCorrectionLevel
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
import com.projifylab.utilities.core.gridOf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.icon
import com.projifylab.utilities.core.iconBox
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.progress
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.screenWidthDp
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox
import java.io.File

/** Gởi & nhận file hai chiều giữa các máy cài Utilities. */
class TransferActivity : AppCompatActivity() {

    private lateinit var body: LinearLayout
    private var codeInput: EditText? = null
    private var shownState: Transfer.State? = null
    private val bars = mutableMapOf<Long, Pair<ProgressBar?, TextView?>>()
    private var shownItems = -1
    private val tv by lazy { Device.isTv(this) }

    private val listener: () -> Unit = { refresh() }

    private val scan = registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { res ->
        val text = res.data?.getStringExtra(ScanActivity.EXTRA_RESULT) ?: return@registerForActivityResult
        Transfer.connectByQr(text) { msg -> toast(msg) }
    }

    private val pick = registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { res ->
        val paths = res.data?.getStringArrayListExtra(PickActivity.EXTRA_PATHS) ?: return@registerForActivityResult
        Transfer.send(paths.map { Source.of(File(it)) })
    }

    private val systemPick = registerForActivityResult(ActivityResultContracts.GetMultipleContents()) { uris ->
        if (uris.isNotEmpty()) Transfer.send(uris.map { Source.of(this, it) })
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        val page = vbox().apply { setBackgroundColor(C.BG) }
        page.addView(appBar(tr("Gởi & nhận file"), { finish() },
            barButton(R.drawable.ic_folder, tr("Thư mục đã nhận")) { com.projifylab.utilities.ui.HostActivity.openFiles(this, Transfer.saveDir.absolutePath) },
            listOf(
                BarMenu(tr("Ngắt kết nối")) { Transfer.disconnect() },
                BarMenu(tr("Xem hoạt động")) { com.projifylab.utilities.ui.MainActivity.openTab(this, com.projifylab.utilities.ui.MainActivity.TAB_ACTIVITY) },
            )), lp(MATCH, WRAP))
        page.addView(View(this).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
        body = vbox()
        page.addView(scrollPage(body), lp(MATCH, 0, 1f))
        setContentView(com.projifylab.utilities.core.Nav.wrap(this, page, "transfer"))
        Transfer.start(this)
        handleQr(intent)
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        handleQr(intent)
    }

    private fun handleQr(i: Intent?) {
        val qr = i?.getStringExtra(EXTRA_QR) ?: return
        i.removeExtra(EXTRA_QR)
        Transfer.connectByQr(qr) { msg -> toast(msg) }
    }

    override fun onStart() {
        super.onStart()
        Transfer.addListener(listener)
        render()
    }

    override fun onStop() {
        Transfer.removeListener(listener)
        super.onStop()
    }

    override fun onDestroy() {
        if (isFinishing) Transfer.stop()
        super.onDestroy()
    }

    private fun toast(msg: String) = Toast.makeText(this, msg, Toast.LENGTH_LONG).show()

    private val wide: Boolean get() = tv || screenWidthDp >= 840 ||
        (screenWidthDp >= 600 && resources.configuration.orientation == android.content.res.Configuration.ORIENTATION_LANDSCAPE)

    /** Cập nhật nhẹ khi chỉ tiến trình thay đổi; vẽ lại khi trạng thái đổi. */
    private fun refresh() {
        val count = synchronized(Transfer.items) { Transfer.items.size }
        val states = synchronized(Transfer.items) { Transfer.items.count { it.finished || it.failed } }
        if (Transfer.state != shownState || count != shownItems || states != finishedShown) {
            render()
            return
        }
        synchronized(Transfer.items) { Transfer.items.toList() }.forEach { it ->
            bars[it.id]?.let { (bar, meta) ->
                bar?.progress = (it.fraction * 1000).toInt()
                meta?.text = "${Fmt.size(it.done)} / ${Fmt.size(it.size)}"
            }
        }
    }

    private var finishedShown = -1

    private fun render() {
        body.removeAllViews()
        bars.clear()
        val st = Transfer.state
        shownState = st
        val list = synchronized(Transfer.items) { Transfer.items.toList() }
        shownItems = list.size
        finishedShown = list.count { it.finished || it.failed }
        when (st) {
            Transfer.State.CONNECTED -> renderSession(list)
            Transfer.State.NO_NETWORK, Transfer.State.OFF -> renderNoNetwork()
            else -> renderConnect(st == Transfer.State.CONNECTING)
        }
    }

    /* ---------------- Chưa có mạng ---------------- */

    private fun renderNoNetwork() {
        body.addView(card(24).apply {
            addView(iconBox(R.drawable.ic_xfer, C.AMBER, C.AMBER_SOFT, 48, 24, 14))
            addView(text(tr("Chưa kết nối mạng"), 16f, C.INK, bold = true), lp().margins(t = dp(12)))
            addView(button(tr("Thử lại"), BtnKind.PRIMARY) { Transfer.retry(this@TransferActivity) }, lp(WRAP, WRAP).margins(t = dp(14)))
        })
    }

    /* ---------------- Kết nối ---------------- */

    private fun qrBitmap(text: String, sizePx: Int): Bitmap {
        val m = QRCodeWriter().encode(text, BarcodeFormat.QR_CODE, sizePx, sizePx,
            mapOf(EncodeHintType.MARGIN to 1, EncodeHintType.ERROR_CORRECTION to ErrorCorrectionLevel.M))
        val px = IntArray(sizePx * sizePx)
        for (y in 0 until sizePx) for (x in 0 until sizePx) px[y * sizePx + x] = if (m.get(x, y)) C.INK else Color.WHITE
        return Bitmap.createBitmap(px, sizePx, sizePx, Bitmap.Config.RGB_565)
    }

    private fun renderConnect(connecting: Boolean) {
        val code = Transfer.code
        val mine = vbox().apply {
            gravity = Gravity.CENTER_HORIZONTAL
            background = roundRect(C.CARD, dpf(24f))
            setPadding(dp(20), dp(20), dp(20), dp(20))
            addView(text(tr("Mã của máy này"), if (tv) 20f else 15f, C.INK, bold = true), lp())
            val size = dp(if (tv) 240 else if (wide) 220 else 184)
            Transfer.qrText()?.let { q ->
                addView(ImageView(context).apply {
                    setImageBitmap(qrBitmap(q, size))
                    contentDescription = tr("Mã QR kết nối")
                }, LinearLayout.LayoutParams(size, size).margins(t = dp(12)))
            }
            addView(text(code.chunked(3).joinToString(" "), if (tv) 44f else 32f, C.INK, bold = true).apply {
                letterSpacing = 0.18f
                gravity = Gravity.CENTER
            }, lp().margins(t = dp(10)))
            val ready = hbox(6).apply { gravity = Gravity.CENTER }
            ready.addView(View(context).apply { background = roundRect(C.GREEN, dpf(5f)) }, LinearLayout.LayoutParams(dp(9), dp(9)))
            ready.addView(text(tr("Sẵn sàng nhận kết nối"), if (tv) 15f else 12f, C.GREEN, bold = true))
            addView(ready, lp().margins(t = dp(6)))
        }

        val other = vbox().apply {
            background = roundRect(C.CARD, dpf(24f))
            setPadding(dp(20), dp(20), dp(20), dp(20))
            addView(text(tr("Kết nối tới máy khác"), if (tv) 20f else 15f, C.INK, bold = true))
            val hasCam = packageManager.hasSystemFeature(PackageManager.FEATURE_CAMERA_ANY)
            if (hasCam && !tv) {
                addView(button(tr("Quét mã QR"), BtnKind.SOFT) {
                    scan.launch(ScanActivity.pickIntent(this@TransferActivity))
                }.apply { setIconResource(R.drawable.ic_qr); iconTint = android.content.res.ColorStateList.valueOf(C.BLUE_DARK); iconGravity = com.google.android.material.button.MaterialButton.ICON_GRAVITY_TEXT_START },
                    lp(MATCH, dp(52)).margins(t = dp(14)))
            }
            val prev = codeInput?.text?.toString() ?: ""
            val input = EditText(context).apply {
                hint = "••••••"
                contentDescription = tr("Mã kết nối")
                setText(prev)
                setSelection(prev.length)
                inputType = InputType.TYPE_CLASS_NUMBER
                filters = arrayOf(InputFilter.LengthFilter(6))
                gravity = Gravity.CENTER
                textSize = if (tv) 30f else 24f
                letterSpacing = 0.3f
                setTextColor(C.INK)
                setHintTextColor(C.MUTED)
                isSingleLine = true
                imeOptions = EditorInfo.IME_ACTION_GO
                background = roundRect(C.BG, dpf(14f), C.LINE, dp(2))
                setOnFocusChangeListener { v, f -> v.background = roundRect(C.BG, dpf(14f), if (f) C.BLUE else C.LINE, dp(2)) }
                setOnEditorActionListener { _, id, ev ->
                    if (id == EditorInfo.IME_ACTION_GO || ev?.keyCode == KeyEvent.KEYCODE_ENTER) { doConnect(); true } else false
                }
                if (tv) showSoftInputOnFocus = false
            }
            codeInput = input
            addView(input, lp(MATCH, dp(if (tv) 72 else 56)).margins(t = dp(14)))
            if (tv) addView(keypad(input), lp().margins(t = dp(14)))
            addView(button(if (connecting) tr("Đang kết nối…") else tr("Kết nối"), BtnKind.PRIMARY) { doConnect() }.apply { isEnabled = !connecting },
                lp(MATCH, dp(if (tv) 60 else 52)).margins(t = dp(14)))
        }

        if (wide) {
            val row = hbox().apply { gravity = Gravity.TOP }
            row.addView(mine, lp(0, WRAP, 1f))
            row.addView(other, lp(0, WRAP, 1f).margins(l = dp(if (tv) 32 else 20)))
            body.addView(row)
        } else {
            body.addView(mine)
            body.addView(other, lp().margins(t = dp(16)))
        }
    }

    private fun keypad(input: EditText): View {
        val keys = listOf("1", "2", "3", "4", "5", "6", "7", "8", "9", "⌫", "0", "C")
        val cells = keys.map { k ->
            text(k, 24f, if (k == "C") C.RED else C.INK, bold = true).apply {
                gravity = Gravity.CENTER
                minHeight = dp(60)
                isFocusable = true; isClickable = true
                background = ContextCompat.getDrawable(context, R.drawable.bg_tile)
                contentDescription = when (k) { "⌫" -> tr("Xoá một số"); "C" -> tr("Xoá hết"); else -> k }
                setOnClickListener {
                    val t = input.text.toString()
                    when (k) {
                        "⌫" -> input.setText(t.dropLast(1))
                        "C" -> input.setText("")
                        else -> if (t.length < 6) input.setText(t + k)
                    }
                    input.setSelection(input.text.length)
                    if (input.text.length == 6 && k != "⌫" && k != "C") doConnect()
                }
            }
        }
        return gridOf(cells, 3, dp(12))
    }

    private fun doConnect() {
        val c = codeInput?.text?.toString()?.trim() ?: ""
        if (c.length != 6) { toast(tr("Nhập đủ 6 số")); return }
        (getSystemService(INPUT_METHOD_SERVICE) as? InputMethodManager)?.hideSoftInputFromWindow(codeInput?.windowToken, 0)
        Transfer.connectByCode(c) { msg -> toast(msg) }
    }

    /* ---------------- Đã kết nối ---------------- */

    private fun deviceIcon(type: String) = when (type) {
        "tv" -> R.drawable.ic_tv
        "tablet" -> R.drawable.ic_tablet
        else -> R.drawable.ic_phone
    }

    private fun renderSession(list: List<Transfer.Item>) {
        val peers = hbox(10).apply {
            background = roundRect(C.CARD, dpf(22f))
            setPadding(dp(16), dp(16), dp(16), dp(16))
            fun dev(icon: Int, tint: Int, bg: Int, label: String) = vbox().apply {
                gravity = Gravity.CENTER_HORIZONTAL
                addView(iconBox(icon, tint, bg, if (tv) 64 else 48, if (tv) 30 else 24, 14))
                addView(text(label, if (tv) 15f else 12f, C.INK, bold = true).apply { gravity = Gravity.CENTER }, lp().margins(t = dp(6)))
            }
            addView(dev(deviceIcon(Transfer.deviceType(context)), C.BLUE, C.BLUE_SOFT, tr("Máy này")), lp(0, WRAP, 1f))
            val mid = vbox().apply { gravity = Gravity.CENTER_HORIZONTAL }
            mid.addView(icon(R.drawable.ic_xfer, C.GREEN, if (tv) 28 else 22))
            mid.addView(text(tr("Đã kết nối"), if (tv) 13f else 11f, C.GREEN, bold = true), lp(WRAP, WRAP).margins(t = dp(4)))
            addView(mid)
            addView(dev(deviceIcon(Transfer.peerType), C.PURPLE, C.PURPLE_SOFT, Transfer.peerName), lp(0, WRAP, 1f))
        }

        val actions = vbox()
        actions.addView(button(tr("Chọn file để gởi"), BtnKind.PRIMARY) { chooseFiles() }.apply {
            setIconResource(R.drawable.ic_plus); iconTint = android.content.res.ColorStateList.valueOf(C.WHITE)
            iconGravity = com.google.android.material.button.MaterialButton.ICON_GRAVITY_TEXT_START
        }, lp(MATCH, dp(if (tv) 60 else 54)))
        val two = hbox(10)
        two.addView(button(tr("Thư mục đã nhận"), BtnKind.SOFT) {
            com.projifylab.utilities.ui.HostActivity.openFiles(this, Transfer.saveDir.absolutePath)
        }, lp(0, dp(48), 1f))
        two.addView(button(tr("Ngắt kết nối"), BtnKind.DANGER) { Transfer.disconnect() }, lp(0, dp(48), 1f))
        actions.addView(two, lp().margins(t = dp(10)))

        val files = vbox()
        val head = hbox(8)
        head.addView(text(tr("Đã gởi & nhận"), if (tv) 20f else 15f, C.INK, bold = true), lp(0, WRAP, 1f))
        head.addView(text(if (list.isEmpty()) "" else "${list.size} file", if (tv) 16f else 12f, C.MUTED))
        files.addView(head, lp().margins(b = dp(10)))
        val box = vbox().apply { background = roundRect(C.CARD, dpf(22f)); setPadding(dp(4), dp(4), dp(4), dp(4)) }
        if (list.isEmpty()) {
            box.addView(text(tr("Chưa có file nào"), 14f, C.MUTED).apply { gravity = Gravity.CENTER }, lp(MATCH, dp(64)))
        } else {
            list.take(200).forEachIndexed { i, it ->
                if (i > 0) box.addView(View(this).apply { setBackgroundColor(0xFFEEF1F8.toInt()) }, lp(MATCH, 1).margins(l = dp(12), r = dp(12)))
                box.addView(itemRow(it))
            }
        }
        files.addView(box)

        if (wide) {
            val left = vbox()
            left.addView(peers)
            left.addView(actions, lp().margins(t = dp(16)))
            val row = hbox().apply { gravity = Gravity.TOP }
            row.addView(left, lp(0, WRAP, 2f))
            row.addView(files, lp(0, WRAP, 3f).margins(l = dp(if (tv) 32 else 20)))
            body.addView(row)
        } else {
            body.addView(peers)
            body.addView(actions, lp().margins(t = dp(14)))
            body.addView(files, lp().margins(t = dp(18)))
        }
    }

    private fun itemRow(it: Transfer.Item): View {
        val up = !it.incoming
        val tint = if (up) C.BLUE else C.PURPLE
        return hbox(12).apply {
            setPadding(dp(12), dp(10), dp(12), dp(10))
            minimumHeight = dp(if (tv) 76 else 64)
            addView(iconBox(if (up) R.drawable.ic_up else R.drawable.ic_down, tint, if (up) C.BLUE_SOFT else C.PURPLE_SOFT, if (tv) 48 else 40, if (tv) 24 else 20, 12))
            val col = vbox()
            col.addView(text(it.name, if (tv) 17f else 14f, C.INK, bold = true).apply { ellipsize = TextUtils.TruncateAt.MIDDLE })
            var bar: ProgressBar? = null
            val metaText: String
            val metaColor: Int
            when {
                it.finished -> { metaText = (if (up) tr("Đã gởi · ") else tr("Đã nhận · ")) + Fmt.size(it.size); metaColor = C.MUTED }
                it.failed -> { metaText = if (up) tr("Gởi không thành công") else tr("Nhận không thành công"); metaColor = C.RED }
                else -> {
                    bar = progress().apply { progress = (it.fraction * 1000).toInt() }
                    col.addView(bar, lp(MATCH, dp(6)).margins(t = dp(6), b = dp(2)))
                    metaText = "${Fmt.size(it.done)} / ${Fmt.size(it.size)}"; metaColor = C.MUTED
                }
            }
            val meta = text(metaText, if (tv) 14f else 12f, metaColor)
            col.addView(meta)
            addView(col, lp(0, WRAP, 1f))
            if (it.finished) addView(icon(R.drawable.ic_check, C.GREEN, 20))
            if (!it.finished && !it.failed) bars[it.id] = bar to meta
            val f = it.file
            if (it.finished && it.incoming && f != null) {
                isFocusable = true; isClickable = true
                background = ContextCompat.getDrawable(context, R.drawable.bg_row)
                setOnClickListener { com.projifylab.utilities.ui.HostActivity.openFiles(this@TransferActivity, f.parent ?: Transfer.saveDir.absolutePath) }
            }
        }
    }

    private fun chooseFiles() {
        if (Device.hasAllFiles(this)) {
            pick.launch(Intent(this, PickActivity::class.java))
        } else if (tv) {
            toast(tr("Cấp quyền truy cập file để chọn file"))
            Device.requestAllFiles(this)
        } else {
            try { systemPick.launch("*/*") } catch (_: Exception) { Device.requestAllFiles(this) }
        }
    }

    @Suppress("unused")
    private fun frame() = FrameLayout(this)

    companion object {
        const val EXTRA_QR = "qr"
    }
}
