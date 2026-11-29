package com.projifylab.utilities.core

import android.app.PendingIntent
import android.app.job.JobInfo
import android.app.job.JobParameters
import android.app.job.JobScheduler
import android.app.job.JobService
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import com.projifylab.utilities.App
import com.projifylab.utilities.ui.UpdateActivity

/** Kiểm tra bản mới định kỳ khi app không mở, báo bằng thông báo. */
class UpdateJob : JobService() {

    override fun onStartJob(params: JobParameters): Boolean {
        Repo.refresh(applicationContext) { _ ->
            notifyIfNeeded(applicationContext)
            jobFinished(params, false)
        }
        return true
    }

    override fun onStopJob(params: JobParameters): Boolean = true

    companion object {
        private const val ID = 4201
        private const val NOTIF_ID = 4202

        fun schedule(ctx: Context) {
            val js = ctx.getSystemService(Context.JOB_SCHEDULER_SERVICE) as? JobScheduler ?: return
            if (!Prefs.notify(ctx, Prefs.N_UPDATE)) { js.cancel(ID); return }
            if (js.allPendingJobs.any { it.id == ID }) return
            try {
                js.schedule(JobInfo.Builder(ID, ComponentName(ctx, UpdateJob::class.java))
                    .setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY)
                    .setPeriodic(12L * 60 * 60 * 1000)
                    .setPersisted(false)
                    .build())
            } catch (_: Exception) { }
        }

        fun notifyIfNeeded(ctx: Context) {
            if (!Prefs.notify(ctx, Prefs.N_UPDATE) || App.foreground || !Device.hasNotify(ctx)) return
            val u = Repo.updateAvailable(ctx) ?: return
            if (Prefs.lastUpdateNotified(ctx) >= u.versionCode) return
            val pi = PendingIntent.getActivity(ctx, NOTIF_ID, Intent(ctx, UpdateActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK),
                PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
            val n = NotificationCompat.Builder(ctx, App.CHANNEL_INFO)
                .setSmallIcon(android.R.drawable.stat_sys_download)
                .setContentTitle(tr("Có bản cập nhật") + " " + u.versionName)
                .setContentText("Utilities")
                .setAutoCancel(true)
                .setContentIntent(pi)
                .build()
            try {
                NotificationManagerCompat.from(ctx).notify(NOTIF_ID, n)
                Prefs.setLastUpdateNotified(ctx, u.versionCode)
            } catch (_: SecurityException) { }
        }
    }
}
