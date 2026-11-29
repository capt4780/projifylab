package com.projifylab.utilities.download

import com.projifylab.utilities.core.tr

import android.app.Notification
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.IBinder
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import com.projifylab.utilities.App
import com.projifylab.utilities.R
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.ui.MainActivity

/**
 * Giữ app chạy khi đang tải (nhiều máy Trung Quốc tự tắt app chạy nền).
 */
class DownloadService : Service() {

    private val listener: (Downloader.Job) -> Unit = { update() }

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onCreate() {
        super.onCreate()
        Downloader.addListener(listener)
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        val n = build()
        try {
            if (Build.VERSION.SDK_INT >= 29) {
                startForeground(NOTIF_ID, n, ServiceInfo.FOREGROUND_SERVICE_TYPE_DATA_SYNC)
            } else {
                startForeground(NOTIF_ID, n)
            }
        } catch (e: Exception) {
            // Một số máy chặn dịch vụ nền: vẫn tải bình thường khi app đang mở.
        }
        update()
        return START_NOT_STICKY
    }

    override fun onDestroy() {
        Downloader.removeListener(listener)
        super.onDestroy()
    }

    private fun build(): Notification {
        val active = Downloader.active()
        val title = when (active.size) {
            0 -> tr("Đang chuẩn bị tải")
            1 -> active[0].title
            else -> tr("Đang tải ${active.size} file")
        }
        val total = active.sumOf { it.total.coerceAtLeast(0) }
        val done = active.sumOf { it.done }
        val pct = if (total > 0) ((done * 100) / total).toInt() else 0
        val pi = PendingIntent.getActivity(
            this, 0, Intent(this, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP),
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )
        return NotificationCompat.Builder(this, App.CHANNEL_DOWNLOAD)
            .setSmallIcon(android.R.drawable.stat_sys_download)
            .setContentTitle(title)
            .setContentText(if (total > 0) "$pct%" else "")
            .setProgress(100, pct, total <= 0)
            .setOngoing(true)
            .setOnlyAlertOnce(true)
            .setContentIntent(pi)
            .build()
    }

    private fun update() {
        if (Downloader.active().isEmpty()) {
            if (Build.VERSION.SDK_INT >= 24) stopForeground(STOP_FOREGROUND_REMOVE) else {
                @Suppress("DEPRECATION")
                stopForeground(true)
            }
            stopSelf()
            return
        }
        if (Device.hasNotify(this)) {
            try {
                NotificationManagerCompat.from(this).notify(NOTIF_ID, build())
            } catch (_: SecurityException) {
            }
        }
    }

    companion object {
        private const val NOTIF_ID = 7001

        fun ensureRunning(ctx: Context) {
            try {
                ContextCompat.startForegroundService(ctx, Intent(ctx, DownloadService::class.java))
            } catch (_: Exception) {
            }
        }

        fun refresh(ctx: Context) {
            if (Downloader.active().isEmpty()) {
                try { ctx.stopService(Intent(ctx, DownloadService::class.java)) } catch (_: Exception) {}
            }
        }

        fun notifyDone(ctx: Context, job: Downloader.Job) {
            if (!Device.hasNotify(ctx) || !com.projifylab.utilities.core.Prefs.notify(ctx, com.projifylab.utilities.core.Prefs.N_DOWNLOAD)) return
            val pi = PendingIntent.getActivity(
                ctx, job.id.hashCode(), Installer.viewIntent(ctx, job.file),
                PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
            )
            val n = NotificationCompat.Builder(ctx, App.CHANNEL_INFO)
                .setSmallIcon(android.R.drawable.stat_sys_download_done)
                .setContentTitle(job.title)
                .setContentText(tr("Đã tải xong · Chạm để cài đặt"))
                .setAutoCancel(true)
                .setContentIntent(pi)
                .build()
            try {
                NotificationManagerCompat.from(ctx).notify(job.id.hashCode(), n)
            } catch (_: SecurityException) {
            }
        }
    }
}
