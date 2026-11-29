package com.projifylab.utilities

import android.app.Application
import android.app.NotificationChannel
import android.app.NotificationManager
import android.os.Build
import com.projifylab.utilities.core.Net
import com.projifylab.utilities.core.Repo

class App : Application() {
    override fun onCreate() {
        super.onCreate()
        Net.installTls(this)
        Repo.loadCache(this)
        if (Build.VERSION.SDK_INT >= 26) {
            val nm = getSystemService(NotificationManager::class.java)
            nm?.createNotificationChannel(
                NotificationChannel(CHANNEL_DOWNLOAD, "Tải xuống", NotificationManager.IMPORTANCE_LOW)
            )
            nm?.createNotificationChannel(
                NotificationChannel(CHANNEL_INFO, "Thông báo", NotificationManager.IMPORTANCE_DEFAULT)
            )
        }
    }

    companion object {
        const val CHANNEL_DOWNLOAD = "download"
        const val CHANNEL_INFO = "info"
    }
}
