@file:Suppress("DEPRECATION")

package com.projifylab.call

import android.os.Build
import android.os.Handler
import android.os.Looper
import android.telecom.Call
import android.telecom.CallAudioState
import android.telecom.InCallService
import android.telecom.VideoProfile
import java.util.concurrent.CopyOnWriteArrayList

/** Nơi giữ trạng thái cuộc gọi dùng chung giữa dịch vụ cuộc gọi và giao diện. */
object Hub {
    val calls = CopyOnWriteArrayList<Call>()

    @Volatile
    var audio: CallAudioState? = null

    @Volatile
    var service: InCallService? = null

    @Volatile
    var recStatus: String = ""

    private val listeners = CopyOnWriteArrayList<() -> Unit>()
    private val main = Handler(Looper.getMainLooper())

    fun listen(l: () -> Unit) {
        if (!listeners.contains(l)) listeners.add(l)
    }

    fun unlisten(l: () -> Unit) {
        listeners.remove(l)
    }

    fun changed() {
        main.post {
            for (l in listeners) {
                try {
                    l()
                } catch (e: Throwable) {
                    Dbg.add("Lỗi cập nhật giao diện: ${e.javaClass.simpleName} ${e.message}")
                }
            }
        }
    }

    fun current(): Call? = calls.firstOrNull { stateOf(it) == Call.STATE_RINGING } ?: calls.firstOrNull()

    fun stateOf(call: Call): Int =
        if (Build.VERSION.SDK_INT >= 31) call.details.state else call.state

    fun numberOf(call: Call): String = call.details?.handle?.schemeSpecificPart ?: ""

    fun answer() {
        try {
            current()?.answer(VideoProfile.STATE_AUDIO_ONLY)
        } catch (e: Throwable) {
            Dbg.add("Lỗi nghe máy: ${e.message}")
        }
    }

    fun hangUp() {
        try {
            val c = current() ?: return
            if (stateOf(c) == Call.STATE_RINGING) c.reject(false, null) else c.disconnect()
        } catch (e: Throwable) {
            Dbg.add("Lỗi cúp máy: ${e.message}")
        }
    }

    fun isMuted(): Boolean = audio?.isMuted ?: false

    fun isSpeaker(): Boolean = audio?.route == CallAudioState.ROUTE_SPEAKER

    fun toggleMute() {
        try {
            service?.setMuted(!isMuted())
        } catch (e: Throwable) {
            Dbg.add("Lỗi tắt mic: ${e.message}")
        }
    }

    fun toggleSpeaker() {
        try {
            service?.setAudioRoute(
                if (isSpeaker()) CallAudioState.ROUTE_WIRED_OR_EARPIECE else CallAudioState.ROUTE_SPEAKER
            )
        } catch (e: Throwable) {
            Dbg.add("Lỗi đổi loa: ${e.message}")
        }
    }

    fun dtmfDown(c: Char) {
        try {
            current()?.playDtmfTone(c)
        } catch (_: Throwable) {
        }
    }

    fun dtmfUp() {
        try {
            current()?.stopDtmfTone()
        } catch (_: Throwable) {
        }
    }
}
