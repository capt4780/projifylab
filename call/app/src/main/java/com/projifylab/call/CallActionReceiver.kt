package com.projifylab.call

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent

/** Nhận các nút Nghe, Từ chối, Cúp máy bấm từ thông báo. */
class CallActionReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        when (intent.action) {
            "answer" -> Hub.answer()
            "hangup" -> Hub.hangUp()
        }
    }
}
