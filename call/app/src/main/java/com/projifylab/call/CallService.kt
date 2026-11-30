@file:Suppress("DEPRECATION")

package com.projifylab.call

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.graphics.drawable.Icon
import android.os.IBinder
import android.os.Process
import android.telecom.Call
import android.telecom.CallAudioState
import android.telecom.InCallService
import android.telecom.TelecomManager

/**
 * Dịch vụ cuộc gọi: hệ thống gọi vào đây khi app là app Điện thoại mặc định.
 * Mọi hàm đều bọc try/catch để một lỗi nhỏ không làm sập dịch vụ.
 */
class CallService : InCallService() {

    private val callback = object : Call.Callback() {
        override fun onStateChanged(call: Call, state: Int) {
            try {
                Dbg.add("Trạng thái: ${stateName(state)}")
                pickSimIfNeeded(call)
                Hub.changed()
                Notifier.update(this@CallService)
            } catch (e: Throwable) {
                Dbg.add("Lỗi onStateChanged: ${e.stackTraceToString().take(600)}")
            }
        }

        override fun onDetailsChanged(call: Call, details: Call.Details) {
            Hub.changed()
        }
    }

    override fun onCreate() {
        super.onCreate()
        Dbg.init(this)
        Dbg.installCrashLogger()
        Hub.service = this
        Dbg.add("Dịch vụ cuộc gọi chạy (pid ${Process.myPid()})")
    }

    override fun onDestroy() {
        if (Hub.service === this) Hub.service = null
        Dbg.add("Dịch vụ cuộc gọi dừng")
        super.onDestroy()
    }

    override fun onBind(intent: Intent?): IBinder? {
        Dbg.add("Hệ thống kết nối dịch vụ (onBind)")
        return super.onBind(intent)
    }

    override fun onUnbind(intent: Intent?): Boolean {
        Dbg.add("Hệ thống ngắt dịch vụ (onUnbind)")
        return super.onUnbind(intent)
    }

    override fun onCallAdded(call: Call) {
        Dbg.add("onCallAdded")
        try {
            Hub.calls.add(call)
            call.registerCallback(callback)
            Dbg.add("Cuộc gọi mới ${Hub.numberOf(call)} · ${stateName(Hub.stateOf(call))}")
            pickSimIfNeeded(call)
            openUi()
            Hub.changed()
            Notifier.update(this)
        } catch (e: Throwable) {
            Dbg.add("Lỗi onCallAdded: ${e.stackTraceToString().take(900)}")
        }
    }

    override fun onCallRemoved(call: Call) {
        try {
            call.unregisterCallback(callback)
            Hub.calls.remove(call)
            Dbg.add("Cuộc gọi kết thúc")
            Hub.changed()
            Notifier.update(this)
        } catch (e: Throwable) {
            Dbg.add("Lỗi onCallRemoved: ${e.stackTraceToString().take(600)}")
        }
    }

    override fun onCallAudioStateChanged(audioState: CallAudioState) {
        Hub.audio = audioState
        Hub.changed()
    }

    /** Khi máy hai SIM chưa biết gọi bằng SIM nào, tự chọn SIM đã lưu. */
    private fun pickSimIfNeeded(call: Call) {
        if (Hub.stateOf(call) != Call.STATE_SELECT_PHONE_ACCOUNT) return
        try {
            val tm = getSystemService(TelecomManager::class.java)
            val saved = getSharedPreferences("call", Context.MODE_PRIVATE).getString("sim", null)
            val accounts = Sims.load(this)
            val pick = accounts.firstOrNull { it.key == saved } ?: accounts.firstOrNull()
            if (pick != null) {
                Dbg.add("Tự chọn SIM: ${pick.title}")
                call.phoneAccountSelected(pick.handle, false)
            } else {
                Dbg.add("Chưa có SIM nào để chọn (tm=${tm != null})")
            }
        } catch (e: Throwable) {
            Dbg.add("Lỗi chọn SIM: ${e.message}")
        }
    }

    private fun openUi() {
        try {
            val i = Intent(this, MainActivity::class.java)
                .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP or Intent.FLAG_ACTIVITY_REORDER_TO_FRONT)
            startActivity(i)
        } catch (e: Throwable) {
            Dbg.add("Không tự mở được giao diện: ${e.javaClass.simpleName}")
        }
    }

    private fun stateName(state: Int): String = when (state) {
        Call.STATE_NEW -> "mới"
        Call.STATE_DIALING -> "đang quay số"
        Call.STATE_RINGING -> "đổ chuông"
        Call.STATE_HOLDING -> "giữ máy"
        Call.STATE_ACTIVE -> "đang nói chuyện"
        Call.STATE_DISCONNECTED -> "kết thúc"
        Call.STATE_SELECT_PHONE_ACCOUNT -> "chọn SIM"
        Call.STATE_CONNECTING -> "đang kết nối"
        Call.STATE_DISCONNECTING -> "đang ngắt"
        else -> "mã $state"
    }
}

/** Thông báo cuộc gọi đến và cuộc gọi đang diễn ra. */
object Notifier {
    private const val CH_IN = "incoming"
    private const val CH_ON = "ongoing"
    private const val ID = 21

    fun update(ctx: Context) {
        try {
            val nm = ctx.getSystemService(NotificationManager::class.java)
            val call = Hub.current()
            if (call == null) {
                nm.cancel(ID)
                return
            }
            nm.createNotificationChannel(NotificationChannel(CH_IN, "Cuộc gọi đến", NotificationManager.IMPORTANCE_HIGH))
            nm.createNotificationChannel(NotificationChannel(CH_ON, "Đang gọi", NotificationManager.IMPORTANCE_LOW))

            val ringing = Hub.stateOf(call) == Call.STATE_RINGING
            val open = PendingIntent.getActivity(
                ctx, 0,
                Intent(ctx, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP),
                PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT
            )
            val icon = Icon.createWithResource(ctx, R.drawable.ic_call)
            val b = Notification.Builder(ctx, if (ringing) CH_IN else CH_ON)
                .setSmallIcon(R.drawable.ic_call)
                .setContentTitle(if (ringing) "Cuộc gọi đến" else "Đang trong cuộc gọi")
                .setContentText(Hub.numberOf(call))
                .setCategory(Notification.CATEGORY_CALL)
                .setContentIntent(open)
                .setOngoing(true)
            if (ringing) {
                b.setFullScreenIntent(open, true)
                b.addAction(Notification.Action.Builder(icon, "Nghe", action(ctx, "answer", 1)).build())
                b.addAction(Notification.Action.Builder(icon, "Từ chối", action(ctx, "hangup", 2)).build())
            } else {
                b.addAction(Notification.Action.Builder(icon, "Cúp máy", action(ctx, "hangup", 2)).build())
            }
            nm.notify(ID, b.build())
        } catch (e: Throwable) {
            Dbg.add("Lỗi thông báo: ${e.javaClass.simpleName} ${e.message}")
        }
    }

    private fun action(ctx: Context, name: String, code: Int): PendingIntent =
        PendingIntent.getBroadcast(
            ctx, code,
            Intent(ctx, CallActionReceiver::class.java).setAction(name),
            PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT
        )
}
