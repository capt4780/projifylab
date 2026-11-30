@file:Suppress("DEPRECATION")

package com.projifylab.call

import android.Manifest
import android.app.Activity
import android.app.AlertDialog
import android.app.role.RoleManager
import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Color
import android.graphics.Typeface
import android.graphics.drawable.GradientDrawable
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.provider.Settings
import android.telecom.Call
import android.telecom.TelecomManager
import android.util.TypedValue
import android.view.Gravity
import android.view.MotionEvent
import android.view.View
import android.view.ViewGroup
import android.view.WindowInsets
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import android.widget.Toast

private val BG = Color.parseColor("#0A0A0A")
private val SURFACE = Color.parseColor("#171717")
private val SURFACE2 = Color.parseColor("#262626")
private val STROKE = Color.parseColor("#2E2E2E")
private val TEXT = Color.parseColor("#F5F5F5")
private val MUTED = Color.parseColor("#8C8C8C")
private val DANGER = Color.parseColor("#E5484D")

class MainActivity : Activity() {

    private val main = Handler(Looper.getMainLooper())
    private val number = StringBuilder()
    private var sims: List<SimOption> = emptyList()
    private var selectedKey: String? = null

    private lateinit var root: FrameLayout
    private lateinit var dialerView: ScrollView
    private lateinit var callView: LinearLayout

    // Màn hình bấm số
    private lateinit var numberText: TextView
    private lateinit var simRow: LinearLayout
    private lateinit var banner: LinearLayout

    // Màn hình cuộc gọi
    private lateinit var stateText: TextView
    private lateinit var nameText: TextView
    private lateinit var timerText: TextView
    private lateinit var dtmfText: TextView
    private lateinit var controls: LinearLayout
    private lateinit var dtmfPanel: LinearLayout
    private lateinit var muteBtn: ImageView
    private lateinit var speakerBtn: ImageView
    private lateinit var padBtn: ImageView
    private lateinit var answerBox: LinearLayout
    private val dtmf = StringBuilder()

    private val listener: () -> Unit = { refresh() }
    private val ticker = object : Runnable {
        override fun run() {
            tickTimer()
            main.postDelayed(this, 1000)
        }
    }

    // ---------- tiện ích dựng giao diện ----------

    private fun dp(v: Int): Int = (v * resources.displayMetrics.density + 0.5f).toInt()

    private fun round(color: Int, radiusDp: Int, stroke: Int = 0): GradientDrawable =
        GradientDrawable().apply {
            setColor(color)
            cornerRadius = dp(radiusDp).toFloat()
            if (stroke != 0) setStroke(dp(1), stroke)
        }

    private fun oval(color: Int): GradientDrawable = GradientDrawable().apply {
        shape = GradientDrawable.OVAL
        setColor(color)
    }

    private fun tv(text: String, sp: Float, color: Int, bold: Boolean = false): TextView =
        TextView(this).apply {
            this.text = text
            setTextSize(TypedValue.COMPLEX_UNIT_SP, sp)
            setTextColor(color)
            if (bold) typeface = Typeface.DEFAULT_BOLD
            includeFontPadding = false
        }

    private fun lp(w: Int, h: Int, weight: Float = 0f) = LinearLayout.LayoutParams(w, h, weight)

    private fun circle(icon: Int, bg: Int, tint: Int, sizeDp: Int): ImageView =
        ImageView(this).apply {
            setImageResource(icon)
            setColorFilter(tint)
            background = oval(bg)
            val p = dp(sizeDp / 4)
            setPadding(p, p, p, p)
            scaleType = ImageView.ScaleType.FIT_CENTER
            isClickable = true
            layoutParams = LinearLayout.LayoutParams(dp(sizeDp), dp(sizeDp))
        }

    // ---------- vòng đời ----------

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        Dbg.init(this)
        Dbg.installCrashLogger()
        window.statusBarColor = BG
        window.navigationBarColor = BG

        root = FrameLayout(this)
        root.setBackgroundColor(BG)
        root.setOnApplyWindowInsetsListener { v, ins ->
            if (Build.VERSION.SDK_INT >= 30) {
                val i = ins.getInsets(WindowInsets.Type.systemBars() or WindowInsets.Type.displayCutout())
                v.setPadding(i.left, i.top, i.right, i.bottom)
            } else {
                v.setPadding(ins.systemWindowInsetLeft, ins.systemWindowInsetTop, ins.systemWindowInsetRight, ins.systemWindowInsetBottom)
            }
            ins
        }
        setContentView(root)

        buildDialer()
        buildCall()
        root.addView(dialerView, FrameLayout.LayoutParams(-1, -1))
        root.addView(callView, FrameLayout.LayoutParams(-1, -1))

        handleIntent(intent)
        requestPerms()
        Dbg.add("Mở app · mặc định=${isDefault()}")
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        handleIntent(intent)
    }

    override fun onResume() {
        super.onResume()
        loadSims()
        Hub.listen(listener)
        main.post(ticker)
        refresh()
    }

    override fun onPause() {
        Hub.unlisten(listener)
        main.removeCallbacks(ticker)
        super.onPause()
    }

    private fun handleIntent(i: Intent?) {
        val data = i?.data ?: return
        if (data.scheme == "tel") {
            number.setLength(0)
            number.append(Uri.decode(data.schemeSpecificPart ?: ""))
            numberText.text = number.toString()
        }
    }

    // ---------- màn hình bấm số ----------

    private fun buildDialer() {
        val col = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(dp(20), dp(12), dp(20), dp(16))
        }

        val title = tv("Projifylab Call", 18f, TEXT, true).apply {
            letterSpacing = 0.04f
            setOnLongClickListener { showLog(); true }
        }
        val head = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER_VERTICAL
        }
        head.addView(title, lp(0, -2, 1f))
        head.addView(pill("Bản ghi", false) { showRecordings() }, lp(dp(96), dp(40)))
        col.addView(head, lp(-1, -2).apply { topMargin = dp(8); bottomMargin = dp(12) })

        banner = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            background = round(SURFACE, 16, STROKE)
            setPadding(dp(16), dp(14), dp(16), dp(14))
        }
        banner.addView(tv("Chưa là ứng dụng Điện thoại mặc định", 15f, TEXT, true))
        banner.addView(
            tv("Đặt làm mặc định để cuộc gọi hiện trên màn hình của Projifylab Call.", 13f, MUTED),
            lp(-1, -2).apply { topMargin = dp(6) }
        )
        banner.addView(
            tv("Nếu bị từ chối: Cài đặt › Ứng dụng › Projifylab Call › ⋮ › Cho phép cài đặt bị hạn chế.", 12f, MUTED),
            lp(-1, -2).apply { topMargin = dp(6) }
        )
        val row = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        row.addView(pill("Thiết lập", true) { requestDefault() }, lp(0, dp(44), 1f).apply { marginEnd = dp(8) })
        row.addView(pill("Cài đặt app", false) {
            startActivity(Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:$packageName")))
        }, lp(0, dp(44), 1f))
        banner.addView(row, lp(-1, -2).apply { topMargin = dp(12) })
        col.addView(banner, lp(-1, -2).apply { bottomMargin = dp(8) })

        val numberBox = FrameLayout(this)
        numberText = tv("", 36f, TEXT).apply {
            gravity = Gravity.CENTER
            maxLines = 1
            ellipsize = android.text.TextUtils.TruncateAt.START
            setAutoSizeTextTypeUniformWithConfiguration(20, 40, 2, TypedValue.COMPLEX_UNIT_SP)
        }
        numberBox.addView(numberText, FrameLayout.LayoutParams(-1, -2, Gravity.CENTER))
        col.addView(numberBox, lp(-1, 0, 1f).apply { }.also { it.height = 0 })
        numberBox.minimumHeight = dp(96)

        simRow = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER
        }
        col.addView(simRow, lp(-1, -2).apply { bottomMargin = dp(12) })

        val pad = keypad(
            onDown = { },
            onUp = { c, longPress -> if (!longPress) appendNumber(c) },
            onLong = { c -> if (c == '0') appendNumber('+') }
        )
        col.addView(pad, lp(minOf(dp(340), resources.displayMetrics.widthPixels - dp(40)), -2).apply { gravity = Gravity.CENTER_HORIZONTAL })

        val bottom = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER_VERTICAL
        }
        bottom.addView(View(this), lp(0, dp(1), 1f))
        val callBtn = circle(R.drawable.ic_call, TEXT, BG, 72).apply { setOnClickListener { dial() } }
        bottom.addView(callBtn)
        val del = ImageView(this).apply {
            setImageResource(R.drawable.ic_backspace)
            setColorFilter(MUTED)
            val p = dp(16)
            setPadding(p, p, p, p)
            isClickable = true
            setOnClickListener {
                if (number.isNotEmpty()) number.deleteCharAt(number.length - 1)
                numberText.text = number.toString()
            }
            setOnLongClickListener {
                number.setLength(0)
                numberText.text = ""
                true
            }
        }
        val delBox = FrameLayout(this)
        delBox.addView(del, FrameLayout.LayoutParams(dp(56), dp(56), Gravity.CENTER))
        bottom.addView(delBox, lp(0, dp(72), 1f))
        col.addView(bottom, lp(minOf(dp(340), resources.displayMetrics.widthPixels - dp(40)), -2).apply {
            gravity = Gravity.CENTER_HORIZONTAL
            topMargin = dp(8)
        })

        dialerView = ScrollView(this).apply {
            isFillViewport = true
            isVerticalScrollBarEnabled = false
            addView(col, ViewGroup.LayoutParams(-1, -2))
        }
    }

    private fun pill(label: String, primary: Boolean, onClick: () -> Unit): TextView =
        tv(label, 14f, if (primary) BG else TEXT, true).apply {
            gravity = Gravity.CENTER
            background = if (primary) round(TEXT, 22) else round(SURFACE2, 22, STROKE)
            isClickable = true
            setOnClickListener { onClick() }
        }

    private fun appendNumber(c: Char) {
        if (number.length >= 32) return
        number.append(c)
        numberText.text = number.toString()
    }

    private fun renderSims() {
        simRow.removeAllViews()
        if (sims.isEmpty()) {
            val hint = tv("Cấp quyền điện thoại để chọn SIM", 13f, MUTED).apply {
                gravity = Gravity.CENTER
                setPadding(dp(12), dp(10), dp(12), dp(10))
                setOnClickListener { requestPerms() }
            }
            simRow.addView(hint)
            return
        }
        for (s in sims) {
            val on = s.key == selectedKey
            val chip = tv(s.title, 13f, if (on) BG else MUTED, on).apply {
                gravity = Gravity.CENTER
                maxLines = 1
                ellipsize = android.text.TextUtils.TruncateAt.END
                background = if (on) round(TEXT, 20) else round(SURFACE, 20, STROKE)
                setPadding(dp(12), dp(10), dp(12), dp(10))
                isClickable = true
                setOnClickListener {
                    selectedKey = s.key
                    getSharedPreferences("call", Context.MODE_PRIVATE).edit().putString("sim", s.key).apply()
                    renderSims()
                }
            }
            simRow.addView(chip, lp(0, -2, 1f).apply {
                marginStart = dp(4)
                marginEnd = dp(4)
            })
        }
    }

    private fun loadSims() {
        sims = Sims.load(this)
        val saved = getSharedPreferences("call", Context.MODE_PRIVATE).getString("sim", null)
        selectedKey = sims.firstOrNull { it.key == saved }?.key ?: sims.firstOrNull()?.key
        renderSims()
    }

    private fun dial() {
        val n = number.toString().trim()
        if (n.isEmpty()) {
            val last = getSharedPreferences("call", Context.MODE_PRIVATE).getString("last", "") ?: ""
            if (last.isNotEmpty()) {
                number.append(last)
                numberText.text = last
            }
            return
        }
        if (checkSelfPermission(Manifest.permission.CALL_PHONE) != PackageManager.PERMISSION_GRANTED) {
            Toast.makeText(this, "Cần cấp quyền gọi điện", Toast.LENGTH_SHORT).show()
            requestPerms()
            return
        }
        try {
            val tm = getSystemService(TelecomManager::class.java)
            val extras = Bundle()
            sims.firstOrNull { it.key == selectedKey }?.let {
                extras.putParcelable(TelecomManager.EXTRA_PHONE_ACCOUNT_HANDLE, it.handle)
            }
            getSharedPreferences("call", Context.MODE_PRIVATE).edit().putString("last", n).apply()
            Dbg.add("Gọi $n bằng ${sims.firstOrNull { it.key == selectedKey }?.title ?: "SIM mặc định"}")
            tm.placeCall(Uri.fromParts("tel", n, null), extras)
        } catch (e: Throwable) {
            Dbg.add("Lỗi gọi: ${e.javaClass.simpleName} ${e.message}")
            Toast.makeText(this, "Không gọi được: ${e.message}", Toast.LENGTH_LONG).show()
        }
    }

    // ---------- bàn phím số dùng chung ----------

    private fun keypad(
        onDown: (Char) -> Unit,
        onUp: (Char, Boolean) -> Unit,
        onLong: ((Char) -> Unit)? = null
    ): LinearLayout {
        val keys = listOf(
            listOf('1' to "", '2' to "ABC", '3' to "DEF"),
            listOf('4' to "GHI", '5' to "JKL", '6' to "MNO"),
            listOf('7' to "PQRS", '8' to "TUV", '9' to "WXYZ"),
            listOf('*' to "", '0' to "+", '#' to "")
        )
        val box = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL }
        for (r in keys) {
            val row = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
            for ((c, sub) in r) {
                row.addView(key(c, sub, onDown, onUp, onLong), lp(0, dp(64), 1f).apply {
                    setMargins(dp(6), dp(5), dp(6), dp(5))
                })
            }
            box.addView(row, lp(-1, -2))
        }
        return box
    }

    private fun key(
        c: Char,
        sub: String,
        onDown: (Char) -> Unit,
        onUp: (Char, Boolean) -> Unit,
        onLong: ((Char) -> Unit)?
    ): View {
        val v = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER
            background = round(SURFACE, 32)
            isClickable = true
        }
        v.addView(tv(c.toString(), 26f, TEXT).apply { gravity = Gravity.CENTER }, lp(-1, -2))
        if (sub.isNotEmpty()) {
            v.addView(tv(sub, 9f, MUTED).apply { letterSpacing = 0.15f; gravity = Gravity.CENTER }, lp(-1, -2).apply { topMargin = dp(2) })
        }
        var fired = false
        val longRun = Runnable {
            fired = true
            onLong?.invoke(c)
        }
        v.setOnTouchListener { view, e ->
            when (e.actionMasked) {
                MotionEvent.ACTION_DOWN -> {
                    fired = false
                    view.background = round(SURFACE2, 32)
                    onDown(c)
                    if (onLong != null) main.postDelayed(longRun, 500)
                }
                MotionEvent.ACTION_UP, MotionEvent.ACTION_CANCEL -> {
                    main.removeCallbacks(longRun)
                    view.background = round(SURFACE, 32)
                    onUp(c, fired)
                }
            }
            true
        }
        return v
    }

    // ---------- màn hình cuộc gọi ----------

    private fun buildCall() {
        callView = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER_HORIZONTAL
            setPadding(dp(24), dp(32), dp(24), dp(24))
            setBackgroundColor(BG)
            visibility = View.GONE
            isClickable = true
        }
        stateText = tv("", 13f, MUTED).apply { letterSpacing = 0.12f; gravity = Gravity.CENTER }
        callView.addView(stateText, lp(-1, -2))

        nameText = tv("", 32f, TEXT, true).apply {
            gravity = Gravity.CENTER
            maxLines = 1
            setAutoSizeTextTypeUniformWithConfiguration(18, 34, 2, TypedValue.COMPLEX_UNIT_SP)
        }
        callView.addView(nameText, lp(-1, -2).apply { topMargin = dp(16) })

        timerText = tv("", 16f, MUTED).apply { gravity = Gravity.CENTER }
        callView.addView(timerText, lp(-1, -2).apply { topMargin = dp(8) })

        callView.addView(View(this), lp(1, 0, 1f))

        dtmfText = tv("", 22f, TEXT).apply {
            gravity = Gravity.CENTER
            maxLines = 1
            ellipsize = android.text.TextUtils.TruncateAt.START
        }
        dtmfPanel = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER_HORIZONTAL
            visibility = View.GONE
        }
        dtmfPanel.addView(dtmfText, lp(-1, dp(36)))
        dtmfPanel.addView(
            keypad(
                onDown = { c -> Hub.dtmfDown(c); if (dtmf.length < 24) dtmf.append(c); dtmfText.text = dtmf.toString() },
                onUp = { _, _ -> Hub.dtmfUp() }
            ),
            lp(minOf(dp(320), resources.displayMetrics.widthPixels - dp(48)), -2)
        )
        callView.addView(dtmfPanel, lp(-1, -2).apply { bottomMargin = dp(16) })

        controls = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER
        }
        muteBtn = circle(R.drawable.ic_mic_off, SURFACE, TEXT, 64).apply { setOnClickListener { Hub.toggleMute() } }
        speakerBtn = circle(R.drawable.ic_volume_up, SURFACE, TEXT, 64).apply { setOnClickListener { Hub.toggleSpeaker() } }
        padBtn = circle(R.drawable.ic_dialpad, SURFACE, TEXT, 64).apply {
            setOnClickListener {
                val show = dtmfPanel.visibility != View.VISIBLE
                dtmfPanel.visibility = if (show) View.VISIBLE else View.GONE
                if (!show) {
                    dtmf.setLength(0)
                    dtmfText.text = ""
                }
                refresh()
            }
        }
        controls.addView(labeled(muteBtn, "Tắt mic"), lp(0, -2, 1f))
        controls.addView(labeled(padBtn, "Bàn phím"), lp(0, -2, 1f))
        controls.addView(labeled(speakerBtn, "Loa ngoài"), lp(0, -2, 1f))
        callView.addView(controls, lp(-1, -2).apply { bottomMargin = dp(28) })

        answerBox = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER
        }
        val hang = circle(R.drawable.ic_call_end, DANGER, Color.WHITE, 72).apply { setOnClickListener { Hub.hangUp() } }
        val answer = circle(R.drawable.ic_call, TEXT, BG, 72).apply { setOnClickListener { Hub.answer() } }
        answerBox.addView(hang)
        answerBox.addView(View(this), lp(dp(72), 1))
        answerBox.addView(answer)
        callView.addView(answerBox, lp(-1, -2))

        // Nút cúp máy khi đang gọi: dùng cùng hàng, nút Nghe bị ẩn
        answer.tag = "answer"
    }

    private fun labeled(btn: ImageView, label: String): LinearLayout {
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER_HORIZONTAL
        }
        box.addView(btn)
        box.addView(tv(label, 12f, MUTED).apply { gravity = Gravity.CENTER }, lp(-2, -2).apply { topMargin = dp(8) })
        return box
    }

    private fun refresh() {
        updateBanner()
        val c = Hub.current()
        if (c == null) {
            callView.visibility = View.GONE
            dialerView.visibility = View.VISIBLE
            dtmf.setLength(0)
            dtmfText.text = ""
            dtmfPanel.visibility = View.GONE
            return
        }
        dialerView.visibility = View.GONE
        callView.visibility = View.VISIBLE

        val st = Hub.stateOf(c)
        val ringing = st == Call.STATE_RINGING
        stateText.text = when (st) {
            Call.STATE_RINGING -> "CUỘC GỌI ĐẾN"
            Call.STATE_DIALING, Call.STATE_CONNECTING, Call.STATE_NEW, Call.STATE_SELECT_PHONE_ACCOUNT -> "ĐANG GỌI…"
            Call.STATE_ACTIVE -> "ĐANG NÓI CHUYỆN"
            Call.STATE_HOLDING -> "ĐANG GIỮ MÁY"
            Call.STATE_DISCONNECTING, Call.STATE_DISCONNECTED -> "KẾT THÚC"
            else -> ""
        }
        val n = Hub.numberOf(c)
        nameText.text = if (n.isEmpty()) "Số ẩn" else n

        controls.visibility = if (ringing) View.GONE else View.VISIBLE
        if (ringing) dtmfPanel.visibility = View.GONE
        // Khi đổ chuông hiện cả Từ chối và Nghe; khi đã kết nối chỉ còn nút cúp máy.
        for (i in 0 until answerBox.childCount) {
            val child = answerBox.getChildAt(i)
            if (child.tag == "answer" || (child !is ImageView && i == 1)) {
                child.visibility = if (ringing) View.VISIBLE else View.GONE
            }
        }
        styleToggle(muteBtn, Hub.isMuted())
        styleToggle(speakerBtn, Hub.isSpeaker())
        styleToggle(padBtn, dtmfPanel.visibility == View.VISIBLE)
        tickTimer()
    }

    private fun styleToggle(b: ImageView, on: Boolean) {
        b.background = oval(if (on) TEXT else SURFACE)
        b.setColorFilter(if (on) BG else TEXT)
    }

    private fun tickTimer() {
        val c = Hub.current() ?: return
        val start = try {
            c.details.connectTimeMillis
        } catch (_: Throwable) {
            0L
        }
        if (Hub.stateOf(c) == Call.STATE_ACTIVE && start > 0) {
            val s = ((System.currentTimeMillis() - start) / 1000).coerceAtLeast(0)
            val t = String.format("%02d:%02d", s / 60, s % 60)
            timerText.text = if (Hub.recStatus.isNotEmpty()) "$t · ● ${Hub.recStatus}" else t
        } else {
            timerText.text = Hub.recStatus
        }
    }

    // ---------- quyền, ứng dụng mặc định ----------

    private fun isDefault(): Boolean =
        try {
            getSystemService(TelecomManager::class.java).defaultDialerPackage == packageName
        } catch (_: Throwable) {
            false
        }

    private fun updateBanner() {
        banner.visibility = if (isDefault()) View.GONE else View.VISIBLE
    }

    private fun requestPerms() {
        val need = ArrayList<String>()
        need.add(Manifest.permission.CALL_PHONE)
        need.add(Manifest.permission.READ_PHONE_STATE)
        need.add(Manifest.permission.READ_PHONE_NUMBERS)
        need.add(Manifest.permission.RECORD_AUDIO)
        if (Build.VERSION.SDK_INT >= 33) need.add(Manifest.permission.POST_NOTIFICATIONS)
        val missing = need.filter { checkSelfPermission(it) != PackageManager.PERMISSION_GRANTED }
        if (missing.isNotEmpty()) requestPermissions(missing.toTypedArray(), 1)
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        loadSims()
    }

    private fun requestDefault() {
        try {
            if (Build.VERSION.SDK_INT >= 29) {
                val rm = getSystemService(RoleManager::class.java)
                if (rm.isRoleAvailable(RoleManager.ROLE_DIALER)) {
                    if (!rm.isRoleHeld(RoleManager.ROLE_DIALER)) {
                        startActivityForResult(rm.createRequestRoleIntent(RoleManager.ROLE_DIALER), 77)
                    }
                    return
                }
            }
            startActivityForResult(
                Intent(TelecomManager.ACTION_CHANGE_DEFAULT_DIALER)
                    .putExtra(TelecomManager.EXTRA_CHANGE_DEFAULT_DIALER_PACKAGE_NAME, packageName),
                77
            )
        } catch (e: Throwable) {
            Dbg.add("Lỗi đặt mặc định: ${e.javaClass.simpleName} ${e.message}")
            Toast.makeText(this, "Không mở được hộp thoại đặt mặc định", Toast.LENGTH_LONG).show()
        }
    }

    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        super.onActivityResult(requestCode, resultCode, data)
        if (requestCode == 77) {
            Dbg.add("Kết quả đặt mặc định: ${if (resultCode == RESULT_OK) "đã đặt" else "bị từ chối"} · mặc định=${isDefault()}")
            refresh()
        }
    }

    // ---------- danh sách bản ghi ----------

    private var player: android.media.MediaPlayer? = null

    private fun showRecordings() {
        val files = Rec.files(this)
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(dp(12), dp(8), dp(12), dp(8))
        }
        if (files.isEmpty()) {
            box.addView(tv("Chưa có bản ghi nào.", 14f, MUTED).apply { setPadding(dp(8), dp(16), dp(8), dp(16)) })
        }
        for (f in files.take(40)) {
            val p = f.name.removeSuffix(".wav").split("-")
            if (p.size < 7) continue
            val d = p[1]
            val tm = p[2]
            val whenTxt = "${tm.substring(0, 2)}:${tm.substring(2, 4)} · ${d.substring(6, 8)}/${d.substring(4, 6)}"
            val rate = p[5].drop(1).toIntOrNull() ?: 16000
            val secs = ((f.length() - 44) / (rate * 2L)).coerceAtLeast(0)
            val pct = p[6].drop(1).toIntOrNull() ?: 100
            val src = if (p[4] == "call") "Cả hai bên (VOICE_CALL)" else "Micro"
            val verdict = if (pct >= 95) "Im lặng $pct% · không có tiếng" else "Im lặng $pct% · có tiếng"
            val row = LinearLayout(this).apply {
                orientation = LinearLayout.VERTICAL
                background = round(SURFACE, 14, STROKE)
                setPadding(dp(14), dp(12), dp(14), dp(12))
                isClickable = true
            }
            row.addView(tv("${p[3]} · $whenTxt", 15f, TEXT, true))
            row.addView(tv("$src · ${secs / 60}:${String.format("%02d", secs % 60)}", 12f, MUTED), lp(-1, -2).apply { topMargin = dp(4) })
            row.addView(tv(verdict, 12f, if (pct >= 95) DANGER else MUTED), lp(-1, -2).apply { topMargin = dp(2) })
            row.setOnClickListener { playFile(f) }
            box.addView(row, lp(-1, -2).apply { bottomMargin = dp(8) })
        }
        val sv = ScrollView(this)
        sv.addView(box)
        AlertDialog.Builder(this, android.R.style.Theme_DeviceDefault_Dialog_Alert)
            .setTitle("Bản ghi (chạm để nghe)")
            .setView(sv)
            .setPositiveButton("Đóng", null)
            .setOnDismissListener { stopPlayer() }
            .show()
    }

    private fun stopPlayer() {
        try {
            player?.release()
        } catch (_: Throwable) {
        }
        player = null
    }

    private fun playFile(f: java.io.File) {
        stopPlayer()
        try {
            player = android.media.MediaPlayer().apply {
                setDataSource(f.absolutePath)
                prepare()
                start()
                setOnCompletionListener { stopPlayer() }
            }
        } catch (e: Throwable) {
            Toast.makeText(this, "Không phát được: ${e.message}", Toast.LENGTH_SHORT).show()
        }
    }

    // ---------- nhật ký (nhấn giữ tên app) ----------

    private fun showLog() {
        val t = TextView(this).apply {
            text = Dbg.text().ifEmpty { "(trống)" }
            setTextSize(TypedValue.COMPLEX_UNIT_SP, 11f)
            typeface = Typeface.MONOSPACE
            setTextColor(TEXT)
            setTextIsSelectable(true)
            setPadding(dp(16), dp(12), dp(16), dp(12))
        }
        val sv = ScrollView(this)
        sv.addView(t)
        AlertDialog.Builder(this, android.R.style.Theme_DeviceDefault_Dialog_Alert)
            .setTitle("Nhật ký")
            .setView(sv)
            .setPositiveButton("Đóng", null)
            .setNeutralButton("Sao chép") { _, _ ->
                val cm = getSystemService(ClipboardManager::class.java)
                cm.setPrimaryClip(ClipData.newPlainText("log", Dbg.text()))
                Toast.makeText(this, "Đã sao chép", Toast.LENGTH_SHORT).show()
            }
            .setNegativeButton("Xoá") { _, _ -> Dbg.clear() }
            .show()
    }
}
