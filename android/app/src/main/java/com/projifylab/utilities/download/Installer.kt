package com.projifylab.utilities.download

import com.projifylab.utilities.core.tr

import android.app.Activity
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.widget.Toast
import androidx.core.content.FileProvider
import com.projifylab.utilities.core.Device
import java.io.File

/** Mở trình cài đặt của Android cho file APK. */
object Installer {

    /** File đang chờ cài sau khi người dùng bật quyền "Cài ứng dụng không rõ nguồn gốc". */
    @Volatile
    var pending: File? = null

    fun viewIntent(ctx: Context, file: File): Intent {
        val uri: Uri = if (Build.VERSION.SDK_INT >= 24) {
            FileProvider.getUriForFile(ctx, ctx.packageName + ".files", file)
        } else {
            Uri.fromFile(file)
        }
        return Intent(Intent.ACTION_VIEW).apply {
            setDataAndType(uri, "application/vnd.android.package-archive")
            addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION or Intent.FLAG_ACTIVITY_NEW_TASK)
            putExtra(Intent.EXTRA_NOT_UNKNOWN_SOURCE, true)
        }
    }

    fun install(ctx: Context, file: File) {
        if (!file.exists()) {
            Toast.makeText(ctx, tr("Không tìm thấy file cài đặt"), Toast.LENGTH_SHORT).show()
            return
        }
        if (!Device.canInstall(ctx)) {
            pending = file
            Toast.makeText(ctx, tr("Bật “Cho phép cài ứng dụng” cho Utilities rồi quay lại"), Toast.LENGTH_LONG).show()
            Device.safeStart(ctx, Device.installPermissionIntent(ctx))
            return
        }
        pending = null
        if (!Device.safeStart(ctx, viewIntent(ctx, file))) {
            Toast.makeText(ctx, tr("Máy không mở được trình cài đặt"), Toast.LENGTH_LONG).show()
        }
    }

    /** Gọi trong onResume của màn hình chính: cài tiếp file đang chờ khi đã có quyền. */
    fun resumePending(activity: Activity) {
        val f = pending ?: return
        if (Device.canInstall(activity)) {
            pending = null
            install(activity, f)
        }
    }
}
