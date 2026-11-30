package vn.nhakhoathanhtrieu.dialertest

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.os.IBinder
import android.os.Process
import android.os.Build
import android.telecom.Call
import android.telecom.CallAudioState
import android.telecom.InCallService
import android.telecom.VideoProfile
import java.util.concurrent.CopyOnWriteArrayList

/**
 * Dịch vụ cuộc gọi: hệ thống gọi vào đây khi app là app Điện thoại mặc định.
 * Khi cuộc gọi được nhấc máy thì bắt đầu ghi thử, kết thúc cuộc gọi thì dừng.
 */
class CallService : InCallService() {

    companion object {
        @Volatile
        var instance: CallService? = null
        val calls = CopyOnWriteArrayList<Call>()
        @Volatile
        var onChange: (() -> Unit)? = null
        @Volatile
        var audioState: CallAudioState? = null
        @Volatile
        var recording = false
        @Volatile
        var lastAddedAt = 0L

        fun current(): Call? = calls.firstOrNull()

        @Suppress("DEPRECATION")
        fun stateOf(call: Call): Int = call.state

        fun stateName(state: Int): String = when (state) {
            Call.STATE_NEW -> "Mới"
            Call.STATE_DIALING -> "Đang quay số"
            Call.STATE_RINGING -> "Đang đổ chuông"
            Call.STATE_HOLDING -> "Đang giữ máy"
            Call.STATE_ACTIVE -> "Đang nói chuyện"
            Call.STATE_DISCONNECTED -> "Đã kết thúc"
            Call.STATE_CONNECTING -> "Đang kết nối"
            Call.STATE_DISCONNECTING -> "Đang ngắt"
            else -> "Trạng thái $state"
        }

        fun numberOf(call: Call): String = call.details?.handle?.schemeSpecificPart ?: "không rõ số"

        fun answer() {
            current()?.answer(VideoProfile.STATE_AUDIO_ONLY)
        }

        fun reject() {
            current()?.reject(false, null)
        }

        fun hangUp() {
            val c = current() ?: return
            if (stateOf(c) == Call.STATE_RINGING) c.reject(false, null) else c.disconnect()
        }

        fun toggleMute() {
            val s = instance ?: return
            s.setMuted(!(audioState?.isMuted ?: false))
        }

        @Suppress("DEPRECATION")
        fun toggleSpeaker() {
            val s = instance ?: return
            val onSpeaker = audioState?.route == CallAudioState.ROUTE_SPEAKER
            s.setAudioRoute(if (onSpeaker) CallAudioState.ROUTE_EARPIECE else CallAudioState.ROUTE_SPEAKER)
        }
    }

    private var recorder: CallRecorder? = null

    private val callback = object : Call.Callback() {
        override fun onStateChanged(call: Call, state: Int) {
            AppLog.add("Trạng thái: ${stateName(state)}")
            handleState(state)
            notifyUi()
        }
    }

    override fun onCreate() {
        super.onCreate()
        AppLog.init(this)
        AppLog.installCrashLogger()
        instance = this
        AppLog.add("Dịch vụ cuộc gọi đã chạy (pid ${Process.myPid()})")
    }

    override fun onBind(intent: Intent?): IBinder? {
        AppLog.add("Hệ thống kết nối vào dịch vụ cuộc gọi (onBind)")
        return super.onBind(intent)
    }

    override fun onUnbind(intent: Intent?): Boolean {
        AppLog.add("Hệ thống ngắt kết nối dịch vụ cuộc gọi (onUnbind)")
        return super.onUnbind(intent)
    }

    override fun onDestroy() {
        instance = null
        super.onDestroy()
    }

    override fun onCallAdded(call: Call) {
        AppLog.add("onCallAdded được gọi")
        try {
            handleAdded(call)
        } catch (e: Throwable) {
            AppLog.add("Lỗi trong onCallAdded: ${e.stackTraceToString().take(900)}")
        }
    }

    private fun handleAdded(call: Call) {
        lastAddedAt = System.currentTimeMillis()
        calls.add(call)
        call.registerCallback(callback)
        val state = stateOf(call)
        AppLog.add("Cuộc gọi mới: ${numberOf(call)} · ${stateName(state)}")
        showUi(state)
        handleState(state)
        notifyUi()
    }

    override fun onCallRemoved(call: Call) {
        call.unregisterCallback(callback)
        calls.remove(call)
        AppLog.add("Cuộc gọi đã kết thúc")
        stopRecording()
        notifyUi()
    }

    override fun onCallAudioStateChanged(state: CallAudioState) {
        audioState = state
        notifyUi()
    }

    private fun notifyUi() {
        val l = onChange
        if (l != null) l()
    }

    private fun handleState(state: Int) {
        if (state == Call.STATE_ACTIVE) startRecording()
        if (state == Call.STATE_DISCONNECTED || state == Call.STATE_DISCONNECTING) stopRecording()
    }

    private fun startRecording() {
        if (recorder != null) return
        val prefs = getSharedPreferences("dialertest", Context.MODE_PRIVATE)
        val mode = CallRecorder.modeById(prefs.getString("mode", "call"))
        ensureForeground()
        val r = CallRecorder(applicationContext, mode)
        recorder = r
        recording = true
        r.start()
    }

    private fun stopRecording() {
        val r = recorder ?: return
        recorder = null
        r.stop {
            recording = false
            try {
                stopForeground(Service.STOP_FOREGROUND_REMOVE)
            } catch (_: Exception) {
            }
            notifyUi()
        }
    }

    private fun ensureForeground() {
        try {
            val nm = getSystemService(NotificationManager::class.java)
            nm.createNotificationChannel(NotificationChannel("rec", "Ghi âm thử", NotificationManager.IMPORTANCE_LOW))
            val n = Notification.Builder(this, "rec")
                .setSmallIcon(android.R.drawable.ic_btn_speak_now)
                .setContentTitle("Đang thử ghi âm cuộc gọi")
                .build()
            if (Build.VERSION.SDK_INT >= 29) {
                startForeground(11, n, ServiceInfo.FOREGROUND_SERVICE_TYPE_MICROPHONE)
            } else {
                startForeground(11, n)
            }
        } catch (e: Exception) {
            AppLog.add("Chưa chạy được ở chế độ nền: ${e.javaClass.simpleName} ${e.message}")
        }
    }

    /** Cuộc gọi đi: mở thẳng giao diện. Cuộc gọi đến: hiện thông báo toàn màn hình. */
    private fun showUi(state: Int) {
        val intent = Intent(this, MainActivity::class.java)
            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP or Intent.FLAG_ACTIVITY_REORDER_TO_FRONT)
        if (state == Call.STATE_RINGING) {
            try {
                val nm = getSystemService(NotificationManager::class.java)
                nm.createNotificationChannel(NotificationChannel("incoming", "Cuộc gọi đến", NotificationManager.IMPORTANCE_HIGH))
                val pi = PendingIntent.getActivity(this, 0, intent, PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)
                val n = Notification.Builder(this, "incoming")
                    .setSmallIcon(android.R.drawable.sym_call_incoming)
                    .setContentTitle("Cuộc gọi đến")
                    .setContentText(current()?.let { numberOf(it) } ?: "")
                    .setCategory(Notification.CATEGORY_CALL)
                    .setContentIntent(pi)
                    .setFullScreenIntent(pi, true)
                    .setOngoing(true)
                    .build()
                nm.notify(12, n)
            } catch (e: Exception) {
                AppLog.add("Không hiện được thông báo cuộc gọi đến: ${e.message}")
            }
        }
        try {
            startActivity(intent)
        } catch (e: Exception) {
            AppLog.add("Không tự mở được giao diện: ${e.javaClass.simpleName}")
        }
    }
}
