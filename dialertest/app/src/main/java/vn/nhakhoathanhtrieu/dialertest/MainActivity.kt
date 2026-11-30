package vn.nhakhoathanhtrieu.dialertest

import android.Manifest
import android.annotation.SuppressLint
import android.app.Activity
import android.app.role.RoleManager
import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Color
import android.graphics.Typeface
import android.graphics.drawable.GradientDrawable
import android.media.MediaPlayer
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.provider.Settings
import android.telecom.Call
import android.telecom.PhoneAccountHandle
import android.telecom.TelecomManager
import android.telephony.SubscriptionManager
import android.telephony.TelephonyManager
import android.text.InputType
import android.view.Gravity
import android.view.View
import android.view.ViewGroup
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import android.widget.Toast
import java.util.Locale

/**
 * App thử: làm app Điện thoại mặc định, tự vẽ giao diện cuộc gọi và thử ghi tiếng cuộc gọi
 * bằng nhiều nguồn âm thanh để xem máy nào cho phép.
 */
class MainActivity : Activity() {

    private val cPrimary = Color.parseColor("#0A7A3D")
    private val cPrimaryDark = Color.parseColor("#0D5F36")
    private val cRed = Color.parseColor("#D7262D")
    private val cText = Color.parseColor("#10231A")
    private val cMuted = Color.parseColor("#5B6B62")
    private val cLight = Color.parseColor("#EAF4EE")
    private val cBorder = Color.parseColor("#D6E4DB")

    private val prefs by lazy { getSharedPreferences("dialertest", Context.MODE_PRIVATE) }

    private lateinit var statusBox: LinearLayout
    private lateinit var modeBox: LinearLayout
    private lateinit var callCard: LinearLayout
    private lateinit var callInfo: TextView
    private lateinit var answerBtn: TextView
    private lateinit var muteBtn: TextView
    private lateinit var speakerBtn: TextView
    private lateinit var hangBtn: TextView
    private lateinit var resultBox: LinearLayout
    private lateinit var phoneInput: EditText
    private lateinit var simBox: LinearLayout
    private var sims: List<SimOption> = emptyList()
    private lateinit var logText: TextView

    private var player: MediaPlayer? = null
    private var playingPath: String? = null
    private var pendingPermAction: (() -> Unit)? = null

    // ---------------------------------------------------------------- vòng đời

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        AppLog.init(this)
        AppLog.installCrashLogger()
        setContentView(buildUi())
        AppLog.add("Máy: ${Build.MANUFACTURER} ${Build.MODEL} · Android ${Build.VERSION.RELEASE} (API ${Build.VERSION.SDK_INT})")
        handleDialIntent(intent)
        requestBasicPermissions()
        refresh()
    }

    override fun onNewIntent(intent: Intent?) {
        super.onNewIntent(intent)
        setIntent(intent)
        handleDialIntent(intent)
    }

    override fun onResume() {
        super.onResume()
        CallService.onChange = { runOnUiThread { refresh() } }
        AppLog.listener = { refreshLog() }
        refresh()
    }

    override fun onPause() {
        CallService.onChange = null
        AppLog.listener = null
        super.onPause()
    }

    override fun onDestroy() {
        stopPlayer()
        super.onDestroy()
    }

    private fun handleDialIntent(i: Intent?) {
        val data = i?.data ?: return
        if (data.scheme == "tel") {
            phoneInput.setText(data.schemeSpecificPart ?: "")
        }
    }

    // ---------------------------------------------------------------- giao diện

    private fun dp(v: Int): Int = (v * resources.displayMetrics.density).toInt()

    private fun buildUi(): View {
        val scroll = ScrollView(this).apply { isFillViewport = true }
        val root = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(dp(16), dp(16), dp(16), dp(24))
        }
        scroll.addView(root, ViewGroup.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT))

        root.addView(text("Thử gọi và ghi âm", 22f, cPrimaryDark, bold = true))
        root.addView(text("App gọi thử làm app Điện thoại mặc định, để xem máy có cho app tự ghi tiếng cuộc gọi không.", 14f, cMuted).apply {
            setPadding(0, dp(4), 0, dp(16))
        })

        // Tình trạng
        val st = card(root, "1. Tình trạng máy")
        statusBox = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL }
        st.addView(statusBox)
        st.addView(button("Đặt làm app Điện thoại mặc định", primary = true) { requestDialerRole() })
        st.addView(button("Trả lại app Điện thoại gốc", primary = false) { openDefaultAppsSettings() })

        // Chế độ ghi
        val md = card(root, "2. Cách thử ghi âm")
        md.addView(text("Chọn một cách rồi gọi. Nên thử lần lượt từng cách, mỗi cách một cuộc gọi.", 14f, cMuted))
        modeBox = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL }
        md.addView(modeBox)

        // Gọi
        val call = card(root, "3. Gọi thử")
        call.addView(text("Gọi bằng SIM nào", 14f, cMuted))
        simBox = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL }
        call.addView(simBox)
        phoneInput = input("Số điện thoại cần gọi", InputType.TYPE_CLASS_PHONE)
        call.addView(phoneInput)
        call.addView(button("Gọi", primary = true) { startCall() })

        // Cuộc gọi đang diễn ra
        callCard = card(root, "Cuộc gọi hiện tại")
        callInfo = text("", 16f, cText, bold = true)
        callCard.addView(callInfo)
        answerBtn = button("Nghe máy", primary = true) { CallService.answer() }
        callCard.addView(answerBtn)
        val ctrl = LinearLayout(this).apply { orientation = LinearLayout.HORIZONTAL }
        muteBtn = button("Tắt mic", primary = false) { CallService.toggleMute() }
        speakerBtn = button("Loa ngoài", primary = false) { CallService.toggleSpeaker() }
        ctrl.addView(muteBtn, weightParams(end = 6))
        ctrl.addView(speakerBtn, weightParams(start = 6))
        callCard.addView(ctrl)
        hangBtn = button("Cúp máy", primary = true) { CallService.hangUp() }
        (hangBtn.background as GradientDrawable).setColor(cRed)
        callCard.addView(hangBtn)

        // Kết quả
        val rs = card(root, "4. Kết quả ghi thử")
        resultBox = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL }
        rs.addView(resultBox)

        // Nhật ký
        val lg = card(root, "Nhật ký kiểm tra")
        logText = text("", 12f, cText).apply {
            typeface = Typeface.MONOSPACE
            setTextIsSelectable(true)
        }
        lg.addView(logText)
        lg.addView(button("Sao chép nhật ký", primary = false) {
            val cm = getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager
            cm.setPrimaryClip(ClipData.newPlainText("nhat-ky", AppLog.text()))
            toast("Đã sao chép nhật ký")
        })
        lg.addView(button("Xóa nhật ký", primary = false) {
            AppLog.clear()
            refreshLog()
        })
        return scroll
    }

    private fun text(s: String, sizeSp: Float, color: Int, bold: Boolean = false) = TextView(this).apply {
        text = s
        textSize = sizeSp
        setTextColor(color)
        setLineSpacing(0f, 1.25f)
        if (bold) setTypeface(typeface, Typeface.BOLD)
    }

    private fun card(parent: LinearLayout, title: String): LinearLayout {
        val c = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(dp(16), dp(16), dp(16), dp(16))
            background = GradientDrawable().apply {
                setColor(Color.WHITE)
                cornerRadius = dp(14).toFloat()
                setStroke(dp(1), cBorder)
            }
        }
        c.addView(text(title, 16f, cPrimaryDark, bold = true).apply { setPadding(0, 0, 0, dp(8)) })
        parent.addView(c, LinearLayout.LayoutParams(
            ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT
        ).apply { bottomMargin = dp(12) })
        return c
    }

    private fun button(label: String, primary: Boolean, onClick: () -> Unit) = TextView(this).apply {
        text = label
        textSize = 15f
        gravity = Gravity.CENTER
        setTypeface(typeface, Typeface.BOLD)
        minHeight = dp(48)
        setPadding(dp(12), dp(10), dp(12), dp(10))
        setTextColor(if (primary) Color.WHITE else cPrimaryDark)
        background = GradientDrawable().apply {
            setColor(if (primary) cPrimary else cLight)
            cornerRadius = dp(10).toFloat()
        }
        isClickable = true
        isFocusable = true
        setOnClickListener { onClick() }
        layoutParams = LinearLayout.LayoutParams(
            ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT
        ).apply { topMargin = dp(12) }
    }

    private fun weightParams(start: Int = 0, end: Int = 0) =
        LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f).apply {
            topMargin = dp(12)
            marginStart = dp(start)
            marginEnd = dp(end)
        }

    private fun input(hint: String, type: Int) = EditText(this).apply {
        this.hint = hint
        inputType = type
        textSize = 16f
        setTextColor(cText)
        setSingleLine(true)
        minHeight = dp(48)
        setPadding(dp(12), dp(10), dp(12), dp(10))
        background = GradientDrawable().apply {
            setColor(Color.WHITE)
            cornerRadius = dp(10).toFloat()
            setStroke(dp(1), cBorder)
        }
        layoutParams = LinearLayout.LayoutParams(
            ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT
        ).apply { topMargin = dp(4) }
    }

    private fun toast(s: String) = Toast.makeText(this, s, Toast.LENGTH_SHORT).show()

    // ---------------------------------------------------------------- cập nhật màn hình

    private fun isDefaultDialer(): Boolean {
        val tm = getSystemService(TelecomManager::class.java)
        return tm?.defaultDialerPackage == packageName
    }

    private fun has(perm: String) = checkSelfPermission(perm) == PackageManager.PERMISSION_GRANTED

    private fun refresh() {
        refreshStatus()
        refreshSims()
        refreshModes()
        refreshCall()
        refreshResults()
        refreshLog()
    }

    private fun statusRow(label: String, ok: Boolean?, detail: String): View {
        val color = when (ok) {
            true -> cPrimary
            false -> cRed
            null -> cMuted
        }
        val mark = when (ok) {
            true -> "✓ "
            false -> "✗ "
            null -> "• "
        }
        return text("$mark$label: $detail", 14f, color).apply { setPadding(0, dp(2), 0, dp(2)) }
    }

    private fun refreshStatus() {
        statusBox.removeAllViews()
        val def = isDefaultDialer()
        statusBox.addView(statusRow("App Điện thoại mặc định", def, if (def) "đã bật" else "chưa, bấm nút bên dưới"))
        statusBox.addView(statusRow("Quyền micro", has(Manifest.permission.RECORD_AUDIO),
            if (has(Manifest.permission.RECORD_AUDIO)) "đã cấp" else "chưa cấp"))
        statusBox.addView(statusRow("Quyền gọi điện", has(Manifest.permission.CALL_PHONE),
            if (has(Manifest.permission.CALL_PHONE)) "đã cấp" else "chưa cấp"))
        val callAudio = has("android.permission.ACCESS_CALL_AUDIO")
        statusBox.addView(statusRow("Quyền âm thanh cuộc gọi", if (callAudio) true else null,
            if (callAudio) "đã cấp" else "chưa cấp (có thể bình thường, cứ thử ghi)"))
    }

    private fun refreshModes() {
        modeBox.removeAllViews()
        val selected = prefs.getString("mode", "call")
        for (m in CallRecorder.MODES) {
            val on = m.id == selected
            val box = LinearLayout(this).apply {
                orientation = LinearLayout.VERTICAL
                setPadding(dp(12), dp(10), dp(12), dp(10))
                background = GradientDrawable().apply {
                    setColor(if (on) cLight else Color.WHITE)
                    cornerRadius = dp(10).toFloat()
                    setStroke(dp(if (on) 2 else 1), if (on) cPrimary else cBorder)
                }
                isClickable = true
                setOnClickListener {
                    prefs.edit().putString("mode", m.id).apply()
                    refreshModes()
                }
                layoutParams = LinearLayout.LayoutParams(
                    ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT
                ).apply { topMargin = dp(8) }
            }
            box.addView(text((if (on) "● " else "○ ") + m.label, 14f, cText, bold = true))
            box.addView(text(m.note, 13f, cMuted))
            modeBox.addView(box)
        }
    }

    private fun refreshCall() {
        val call = CallService.current()
        if (call == null) {
            callCard.visibility = View.GONE
            return
        }
        callCard.visibility = View.VISIBLE
        val state = CallService.stateOf(call)
        callInfo.text = "${CallService.numberOf(call)}\n${CallService.stateName(state)}" +
            if (CallService.recording) "\nĐang ghi thử…" else ""
        answerBtn.visibility = if (state == Call.STATE_RINGING) View.VISIBLE else View.GONE
        val muted = CallService.audioState?.isMuted ?: false
        @Suppress("DEPRECATION")
        val speaker = CallService.audioState?.route == android.telecom.CallAudioState.ROUTE_SPEAKER
        muteBtn.text = if (muted) "Bật mic" else "Tắt mic"
        speakerBtn.text = if (speaker) "Dùng tai nghe" else "Loa ngoài"
        hangBtn.text = if (state == Call.STATE_RINGING) "Từ chối" else "Cúp máy"
    }

    private fun refreshResults() {
        resultBox.removeAllViews()
        val list = CallRecorder.lastResults
        if (list.isEmpty()) {
            resultBox.addView(text("Chưa có. Gọi một cuộc, nói vài câu, cúp máy rồi quay lại đây.", 14f, cMuted))
            return
        }
        for (r in list) {
            val good = r.error == null && r.silentPct < 60
            val box = LinearLayout(this).apply {
                orientation = LinearLayout.VERTICAL
                setPadding(dp(12), dp(10), dp(12), dp(10))
                background = GradientDrawable().apply {
                    setColor(Color.WHITE)
                    cornerRadius = dp(10).toFloat()
                    setStroke(dp(1), if (good) cPrimary else cBorder)
                }
                layoutParams = LinearLayout.LayoutParams(
                    ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT
                ).apply { topMargin = dp(8) }
            }
            box.addView(text(r.label, 14f, cText, bold = true))
            if (r.error == null) {
                box.addView(text(
                    String.format(Locale.US, "%.1f giây · mức TB %d · đỉnh %d · im lặng %d%%",
                        r.seconds, r.avgRms.toInt(), r.peak, r.silentPct),
                    13f, cMuted
                ))
            }
            box.addView(text(r.verdict(), 13f, if (good) cPrimary else cRed, bold = true))
            val f = r.file
            if (f != null && f.exists() && r.seconds >= 0.5) {
                val playing = playingPath == f.absolutePath
                box.addView(button(if (playing) "Dừng" else "Nghe lại", primary = !playing) { togglePlay(f.absolutePath) })
            }
            resultBox.addView(box)
        }
        resultBox.addView(text(
            "File cũng được lưu ở thư mục Recordings/TT-Test trong app Tệp của máy.", 12f, cMuted
        ).apply { setPadding(0, dp(8), 0, 0) })
    }

    private fun refreshLog() {
        if (::logText.isInitialized) logText.text = AppLog.text()
    }

    // ---------------------------------------------------------------- quyền và vai trò

    private fun requestBasicPermissions() {
        val need = ArrayList<String>()
        for (p in listOf(
            Manifest.permission.RECORD_AUDIO,
            Manifest.permission.CALL_PHONE,
            Manifest.permission.READ_PHONE_STATE,
            Manifest.permission.ANSWER_PHONE_CALLS,
        )) if (!has(p)) need.add(p)
        if (Build.VERSION.SDK_INT >= 33 && !has(Manifest.permission.POST_NOTIFICATIONS)) {
            need.add(Manifest.permission.POST_NOTIFICATIONS)
        }
        if (need.isNotEmpty()) requestPermissions(need.toTypedArray(), 20)
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        for (i in permissions.indices) {
            val ok = i < grantResults.size && grantResults[i] == PackageManager.PERMISSION_GRANTED
            AppLog.add("Quyền ${permissions[i].substringAfterLast('.')}: ${if (ok) "đã cấp" else "bị từ chối"}")
        }
        val action = pendingPermAction
        pendingPermAction = null
        action?.invoke()
        refresh()
    }

    private fun requestDialerRole() {
        try {
            if (Build.VERSION.SDK_INT >= 29) {
                val rm = getSystemService(RoleManager::class.java)
                if (!rm.isRoleAvailable(RoleManager.ROLE_DIALER)) {
                    AppLog.add("Máy không cho phép đổi app Điện thoại mặc định")
                    toast("Máy không hỗ trợ đổi app Điện thoại")
                    return
                }
                if (rm.isRoleHeld(RoleManager.ROLE_DIALER)) {
                    toast("Đã là app Điện thoại mặc định")
                    return
                }
                startActivityForResult(rm.createRequestRoleIntent(RoleManager.ROLE_DIALER), 77)
            } else {
                val i = Intent(TelecomManager.ACTION_CHANGE_DEFAULT_DIALER)
                    .putExtra(TelecomManager.EXTRA_CHANGE_DEFAULT_DIALER_PACKAGE_NAME, packageName)
                startActivityForResult(i, 77)
            }
        } catch (e: Exception) {
            AppLog.add("Không mở được hộp thoại chọn app mặc định: ${e.javaClass.simpleName} ${e.message}")
        }
    }

    @Deprecated("Deprecated in Java")
    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        super.onActivityResult(requestCode, resultCode, data)
        if (requestCode == 77) {
            AppLog.add(if (isDefaultDialer()) "Đã trở thành app Điện thoại mặc định" else "Chưa trở thành app mặc định")
            requestBasicPermissions()
            refresh()
        }
    }

    private fun openDefaultAppsSettings() {
        try {
            startActivity(Intent(Settings.ACTION_MANAGE_DEFAULT_APPS_SETTINGS))
        } catch (e: Exception) {
            toast("Vào Cài đặt › Ứng dụng › Ứng dụng mặc định › Ứng dụng Điện thoại")
        }
    }

    // ---------------------------------------------------------------- gọi

    data class SimOption(val handle: PhoneAccountHandle, val key: String, val title: String)

    @SuppressLint("MissingPermission")
    private fun loadSims(): List<SimOption> {
        if (!has(Manifest.permission.READ_PHONE_STATE)) return emptyList()
        return try {
            val tm = getSystemService(TelecomManager::class.java)
            val list = ArrayList<SimOption>()
            for (h in tm.callCapablePhoneAccounts) {
                val acc = tm.getPhoneAccount(h)
                var title = acc?.label?.toString() ?: h.id
                try {
                    if (Build.VERSION.SDK_INT >= 30) {
                        val tel = getSystemService(TelephonyManager::class.java)
                        val subId = tel.getSubscriptionId(h)
                        val info = getSystemService(SubscriptionManager::class.java).getActiveSubscriptionInfo(subId)
                        if (info != null) title = "SIM ${info.simSlotIndex + 1} · ${info.carrierName}"
                    }
                } catch (_: Exception) {
                }
                list.add(SimOption(h, h.componentName.flattenToString() + "|" + h.id, title))
            }
            list
        } catch (e: Exception) {
            AppLog.add("Không đọc được danh sách SIM: ${e.javaClass.simpleName} ${e.message}")
            emptyList()
        }
    }

    private fun refreshSims() {
        simBox.removeAllViews()
        sims = loadSims()
        if (sims.isEmpty()) {
            simBox.addView(text("Chưa đọc được SIM. Hãy cấp quyền gọi điện và quyền trạng thái điện thoại.", 13f, cMuted))
            return
        }
        val saved = prefs.getString("sim_key", null)
        val chosen = sims.firstOrNull { it.key == saved } ?: sims[0]
        if (saved != chosen.key) prefs.edit().putString("sim_key", chosen.key).apply()
        for (sim in sims) {
            val on = sim.key == chosen.key
            val box = LinearLayout(this).apply {
                orientation = LinearLayout.VERTICAL
                setPadding(dp(12), dp(12), dp(12), dp(12))
                background = GradientDrawable().apply {
                    setColor(if (on) cLight else Color.WHITE)
                    cornerRadius = dp(10).toFloat()
                    setStroke(dp(if (on) 2 else 1), if (on) cPrimary else cBorder)
                }
                isClickable = true
                setOnClickListener {
                    prefs.edit().putString("sim_key", sim.key).apply()
                    refreshSims()
                }
                layoutParams = LinearLayout.LayoutParams(
                    ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT
                ).apply { topMargin = dp(8) }
            }
            box.addView(text((if (on) "● " else "○ ") + sim.title, 15f, cText, bold = true))
            simBox.addView(box)
        }
    }

    @SuppressLint("MissingPermission")
    private fun startCall() {
        val number = phoneInput.text.toString().trim()
        if (number.count { it.isDigit() } < 3) {
            toast("Nhập số điện thoại")
            return
        }
        if (!has(Manifest.permission.CALL_PHONE)) {
            pendingPermAction = { startCall() }
            requestPermissions(arrayOf(Manifest.permission.CALL_PHONE), 21)
            return
        }
        val tm = getSystemService(TelecomManager::class.java)
        AppLog.add("App Điện thoại mặc định hiện tại: ${tm.defaultDialerPackage}")
        if (!isDefaultDialer()) {
            AppLog.add("Chưa là app Điện thoại mặc định nên không gọi, tránh nhảy sang màn hình gọi của máy")
            toast("Hãy đặt app này làm app Điện thoại mặc định trước")
            requestDialerRole()
            return
        }
        val extras = Bundle()
        val key = prefs.getString("sim_key", null)
        val sim = sims.firstOrNull { it.key == key }
        if (sim != null) extras.putParcelable(TelecomManager.EXTRA_PHONE_ACCOUNT_HANDLE, sim.handle)
        AppLog.add("Gọi $number bằng ${sim?.title ?: "SIM mặc định"}, cách ghi: ${CallRecorder.modeById(prefs.getString("mode", "call")).label}")
        val startedAt = System.currentTimeMillis()
        try {
            tm.placeCall(Uri.fromParts("tel", number, null), extras)
            AppLog.add("Đã gửi lệnh gọi cho hệ thống (pid ${android.os.Process.myPid()})")
        } catch (e: Exception) {
            AppLog.add("Không gọi được: ${e.javaClass.simpleName} ${e.message}")
            toast("Không gọi được, xem nhật ký")
            return
        }
        Handler(Looper.getMainLooper()).postDelayed({
            if (CallService.lastAddedAt < startedAt) {
                AppLog.add(
                    "Sau 4 giây dịch vụ cuộc gọi của app chưa nhận được cuộc gọi, hệ thống có thể đã chuyển sang app Điện thoại gốc. " +
                        "Hãy gửi nhật ký này cho người hỗ trợ."
                )
            }
        }, 4000)
    }

    // ---------------------------------------------------------------- nghe lại

    private fun togglePlay(path: String) {
        val wasThis = playingPath == path
        stopPlayer()
        if (wasThis) {
            refreshResults()
            return
        }
        try {
            player = MediaPlayer().apply {
                setDataSource(path)
                setOnCompletionListener {
                    stopPlayer()
                    refreshResults()
                }
                prepare()
                start()
            }
            playingPath = path
        } catch (e: Exception) {
            stopPlayer()
            AppLog.add("Không phát được: ${e.javaClass.simpleName} ${e.message}")
            toast("Không phát được file này")
        }
        refreshResults()
    }

    private fun stopPlayer() {
        player?.let {
            try {
                it.stop()
            } catch (_: Exception) {
            }
            it.release()
        }
        player = null
        playingPath = null
    }
}
