package com.projifylab.utilities

import android.app.Activity
import android.app.Application
import android.app.NotificationChannel
import android.app.NotificationManager
import android.os.Build
import android.os.Bundle
import com.projifylab.utilities.core.L
import com.projifylab.utilities.core.Net
import com.projifylab.utilities.core.Prefs
import com.projifylab.utilities.core.Repo
import com.projifylab.utilities.core.UpdateJob
import com.projifylab.utilities.core.tr

class App : Application() {
    override fun onCreate() {
        super.onCreate()
        L.en = Prefs.lang(this) == Prefs.LANG_EN
        Net.installTls(this)
        Repo.loadCache(this)
        if (Build.VERSION.SDK_INT >= 26) {
            val nm = getSystemService(NotificationManager::class.java)
            nm?.createNotificationChannel(
                NotificationChannel(CHANNEL_DOWNLOAD, tr("Tải xuống"), NotificationManager.IMPORTANCE_LOW)
            )
            nm?.createNotificationChannel(
                NotificationChannel(CHANNEL_INFO, tr("Thông báo"), NotificationManager.IMPORTANCE_DEFAULT)
            )
        }
        registerActivityLifecycleCallbacks(object : ActivityLifecycleCallbacks {
            override fun onActivityStarted(a: Activity) { started++ }
            override fun onActivityStopped(a: Activity) { started = (started - 1).coerceAtLeast(0) }
            override fun onActivityCreated(a: Activity, b: Bundle?) {}
            override fun onActivityResumed(a: Activity) {}
            override fun onActivityPaused(a: Activity) {}
            override fun onActivitySaveInstanceState(a: Activity, b: Bundle) {}
            override fun onActivityDestroyed(a: Activity) {}
        })
        UpdateJob.schedule(this)
    }

    companion object {
        const val CHANNEL_DOWNLOAD = "download"
        const val CHANNEL_INFO = "info"

        @Volatile private var started = 0
        /** App đang hiện trên màn hình. */
        val foreground: Boolean get() = started > 0
    }
}
