package com.projifylab.call

import android.Manifest
import android.annotation.SuppressLint
import android.content.Context
import android.content.pm.PackageManager
import android.os.Build
import android.telecom.PhoneAccountHandle
import android.telecom.TelecomManager
import android.telephony.SubscriptionManager
import android.telephony.TelephonyManager

data class SimOption(val handle: PhoneAccountHandle, val key: String, val title: String)

object Sims {
    fun key(h: PhoneAccountHandle): String = h.componentName.flattenToString() + "|" + h.id

    /** Đọc danh sách SIM có thể gọi. Trả về rỗng nếu chưa cấp quyền. */
    @SuppressLint("MissingPermission")
    fun load(ctx: Context): List<SimOption> {
        if (ctx.checkSelfPermission(Manifest.permission.READ_PHONE_STATE) != PackageManager.PERMISSION_GRANTED) {
            return emptyList()
        }
        return try {
            val tm = ctx.getSystemService(TelecomManager::class.java)
            val out = ArrayList<SimOption>()
            for (h in tm.callCapablePhoneAccounts) {
                var title = try {
                    tm.getPhoneAccount(h)?.label?.toString()
                } catch (_: Exception) {
                    null
                } ?: h.id
                try {
                    if (Build.VERSION.SDK_INT >= 30) {
                        val subId = ctx.getSystemService(TelephonyManager::class.java).getSubscriptionId(h)
                        val info = ctx.getSystemService(SubscriptionManager::class.java).getActiveSubscriptionInfo(subId)
                        if (info != null) title = "SIM ${info.simSlotIndex + 1} · ${info.carrierName}"
                    }
                } catch (_: Exception) {
                }
                out.add(SimOption(h, key(h), title))
            }
            out
        } catch (e: Exception) {
            Dbg.add("Không đọc được SIM: ${e.javaClass.simpleName} ${e.message}")
            emptyList()
        }
    }
}
