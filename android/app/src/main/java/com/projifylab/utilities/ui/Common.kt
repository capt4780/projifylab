package com.projifylab.utilities.ui

import android.app.Activity
import android.content.Intent
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.Repo

/** Thao tác dùng chung cho menu ⋮ trên các màn hình. */
object Common {

    fun checkUpdate(a: Activity) {
        Toast.makeText(a, "Đang kiểm tra…", Toast.LENGTH_SHORT).show()
        Repo.refresh(a) { ok ->
            if (a.isFinishing) return@refresh
            when {
                !ok -> Toast.makeText(a, "Không kết nối được máy chủ", Toast.LENGTH_LONG).show()
                Repo.updateAvailable(a) != null -> a.startActivity(Intent(a, UpdateActivity::class.java))
                else -> Toast.makeText(a, "Đang dùng bản mới nhất", Toast.LENGTH_SHORT).show()
            }
        }
    }

    fun about(a: Activity) {
        AlertDialog.Builder(a)
            .setTitle("Utilities")
            .setMessage("Phiên bản ${Device.appVersionName(a)} (${Device.appVersionCode(a)})\nprojifylab.com")
            .setPositiveButton("Đóng", null)
            .show()
    }
}
