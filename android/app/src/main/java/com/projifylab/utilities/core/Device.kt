package com.projifylab.utilities.core

import android.Manifest
import android.app.Activity
import android.app.UiModeManager
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.content.res.Configuration
import android.net.Uri
import android.os.Build
import android.os.Environment
import android.os.PowerManager
import android.provider.Settings
import androidx.core.content.ContextCompat
import java.text.DecimalFormat
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

object Device {

    fun isTv(ctx: Context): Boolean {
        val ui = ctx.getSystemService(Context.UI_MODE_SERVICE) as? UiModeManager
        if (ui?.currentModeType == Configuration.UI_MODE_TYPE_TELEVISION) return true
        val pm = ctx.packageManager
        return pm.hasSystemFeature(PackageManager.FEATURE_LEANBACK) ||
            pm.hasSystemFeature("android.software.leanback_only") ||
            !pm.hasSystemFeature(PackageManager.FEATURE_TOUCHSCREEN)
    }

    val brand: String get() = (Build.MANUFACTURER ?: "").replaceFirstChar { it.uppercase() }
    val model: String get() = Build.MODEL ?: ""

    fun androidName(): String = "Android ${Build.VERSION.RELEASE} (API ${Build.VERSION.SDK_INT})"

    /* ---------------- Quyền ---------------- */

    fun canInstall(ctx: Context): Boolean =
        if (Build.VERSION.SDK_INT >= 26) ctx.packageManager.canRequestPackageInstalls() else true

    fun installPermissionIntent(ctx: Context): Intent =
        if (Build.VERSION.SDK_INT >= 26) {
            Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:${ctx.packageName}"))
        } else {
            Intent(Settings.ACTION_SECURITY_SETTINGS)
        }

    fun hasAllFiles(ctx: Context): Boolean = when {
        Build.VERSION.SDK_INT >= 30 -> Environment.isExternalStorageManager()
        Build.VERSION.SDK_INT >= 23 -> ContextCompat.checkSelfPermission(ctx, Manifest.permission.READ_EXTERNAL_STORAGE) == PackageManager.PERMISSION_GRANTED &&
            ContextCompat.checkSelfPermission(ctx, Manifest.permission.WRITE_EXTERNAL_STORAGE) == PackageManager.PERMISSION_GRANTED
        else -> true
    }

    const val REQ_STORAGE = 4101
    const val REQ_NOTIFY = 4102
    const val REQ_CAMERA = 4103
    const val REQ_LOCATION = 4104

    fun hasCameraHw(ctx: Context): Boolean = ctx.packageManager.hasSystemFeature(PackageManager.FEATURE_CAMERA_ANY)

    fun hasCamera(ctx: Context): Boolean =
        ContextCompat.checkSelfPermission(ctx, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED

    fun requestCamera(activity: Activity) {
        if (Build.VERSION.SDK_INT >= 23) activity.requestPermissions(arrayOf(Manifest.permission.CAMERA), REQ_CAMERA)
    }

    fun hasLocation(ctx: Context): Boolean =
        ContextCompat.checkSelfPermission(ctx, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED ||
            ContextCompat.checkSelfPermission(ctx, Manifest.permission.ACCESS_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED

    fun requestLocation(activity: Activity) {
        if (Build.VERSION.SDK_INT >= 23) activity.requestPermissions(
            arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION), REQ_LOCATION
        )
    }

    /** Tên thiết bị người dùng đặt (nếu có), không thì hãng + model. */
    fun deviceName(ctx: Context): String {
        val n = try {
            if (Build.VERSION.SDK_INT >= 25) Settings.Global.getString(ctx.contentResolver, Settings.Global.DEVICE_NAME) else null
        } catch (_: Exception) { null }
        return (n?.takeIf { it.isNotBlank() } ?: "$brand $model").trim()
    }

    fun androidShort(): String = "Android ${Build.VERSION.RELEASE}"

    /** Mở màn hình cấp quyền truy cập file phù hợp phiên bản Android; luôn có đường lùi để nút không bao giờ "im lặng". */
    fun requestAllFiles(activity: Activity) {
        val pkg = Uri.parse("package:${activity.packageName}")
        if (Build.VERSION.SDK_INT >= 30) {
            val opened = safeStart(activity, Intent(Settings.ACTION_MANAGE_APP_ALL_FILES_ACCESS_PERMISSION, pkg)) ||
                safeStart(activity, Intent(Settings.ACTION_MANAGE_ALL_FILES_ACCESS_PERMISSION)) ||
                safeStart(activity, Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, pkg)) ||
                safeStart(activity, Intent(Settings.ACTION_SETTINGS))
            if (!opened) android.widget.Toast.makeText(activity, tr("Máy không có màn hình cấp quyền"), android.widget.Toast.LENGTH_LONG).show()
        } else if (Build.VERSION.SDK_INT >= 23) {
            try {
                activity.requestPermissions(
                    arrayOf(Manifest.permission.READ_EXTERNAL_STORAGE, Manifest.permission.WRITE_EXTERNAL_STORAGE),
                    REQ_STORAGE
                )
            } catch (_: Exception) {
                if (!safeStart(activity, Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, pkg)))
                    android.widget.Toast.makeText(activity, tr("Máy không có màn hình cấp quyền"), android.widget.Toast.LENGTH_LONG).show()
            }
        }
    }

    fun hasNotify(ctx: Context): Boolean =
        if (Build.VERSION.SDK_INT >= 33)
            ContextCompat.checkSelfPermission(ctx, Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED
        else true

    fun requestNotify(activity: Activity) {
        if (Build.VERSION.SDK_INT >= 33 && !hasNotify(activity)) {
            activity.requestPermissions(arrayOf(Manifest.permission.POST_NOTIFICATIONS), REQ_NOTIFY)
        }
    }

    fun ignoresBattery(ctx: Context): Boolean {
        if (Build.VERSION.SDK_INT < 23) return true
        val pm = ctx.getSystemService(Context.POWER_SERVICE) as? PowerManager ?: return true
        return pm.isIgnoringBatteryOptimizations(ctx.packageName)
    }

    /** Xin bỏ tối ưu pin, rồi mở trang tự khởi động riêng của hãng (nếu có). */
    fun openBatteryGuide(activity: Activity) {
        if (Build.VERSION.SDK_INT >= 23 && !ignoresBattery(activity)) {
            @Suppress("BatteryLife")
            val i = Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:${activity.packageName}"))
            if (safeStart(activity, i)) return
        }
        for (c in autostartComponents()) {
            if (safeStart(activity, Intent().setComponent(c))) return
        }
        openAppDetails(activity)
    }

    private fun autostartComponents(): List<ComponentName> = listOf(
        ComponentName("com.miui.securitycenter", "com.miui.permcenter.autostart.AutoStartManagementActivity"),
        ComponentName("com.coloros.safecenter", "com.coloros.safecenter.permission.startup.StartupAppListActivity"),
        ComponentName("com.oppo.safe", "com.oppo.safe.permission.startup.StartupAppListActivity"),
        ComponentName("com.vivo.permissionmanager", "com.vivo.permissionmanager.activity.BgStartUpManagerActivity"),
        ComponentName("com.iqoo.secure", "com.iqoo.secure.ui.phoneoptimize.AddWhiteListActivity"),
        ComponentName("com.huawei.systemmanager", "com.huawei.systemmanager.startupmgr.ui.StartupNormalAppListActivity"),
        ComponentName("com.huawei.systemmanager", "com.huawei.systemmanager.optimize.process.ProtectActivity"),
        ComponentName("com.letv.android.letvsafe", "com.letv.android.letvsafe.AutobootManageActivity"),
        ComponentName("com.asus.mobilemanager", "com.asus.mobilemanager.MainActivity"),
    )

    fun openAppDetails(ctx: Context) {
        safeStart(ctx, Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:${ctx.packageName}")))
    }

    fun safeStart(ctx: Context, intent: Intent): Boolean = try {
        if (ctx !is Activity) intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
        ctx.startActivity(intent)
        true
    } catch (e: Exception) {
        false
    }

    /* ---------------- Ứng dụng đã cài ---------------- */

    fun installedVersion(ctx: Context, pkg: String): Long? {
        if (pkg.isBlank()) return null
        return try {
            val info = ctx.packageManager.getPackageInfo(pkg, 0)
            if (Build.VERSION.SDK_INT >= 28) info.longVersionCode else {
                @Suppress("DEPRECATION")
                info.versionCode.toLong()
            }
        } catch (e: Exception) {
            null
        }
    }

    fun launch(ctx: Context, pkg: String): Boolean {
        val pm = ctx.packageManager
        val i = pm.getLaunchIntentForPackage(pkg)
            ?: (if (Build.VERSION.SDK_INT >= 21) pm.getLeanbackLaunchIntentForPackage(pkg) else null)
            ?: return false
        return safeStart(ctx, i)
    }

    fun uninstall(ctx: Context, pkg: String) {
        @Suppress("DEPRECATION")
        val i = Intent(Intent.ACTION_DELETE, Uri.parse("package:$pkg"))
        safeStart(ctx, i)
    }

    fun appVersionCode(ctx: Context): Long = installedVersion(ctx, ctx.packageName) ?: 0L

    fun appVersionName(ctx: Context): String = try {
        ctx.packageManager.getPackageInfo(ctx.packageName, 0).versionName ?: ""
    } catch (e: Exception) {
        ""
    }
}

object Fmt {
    private val one = DecimalFormat("0.#", java.text.DecimalFormatSymbols(Locale.US))

    fun size(bytes: Long): String {
        if (bytes <= 0) return "0 B"
        val kb = bytes / 1024.0
        val mb = kb / 1024.0
        val gb = mb / 1024.0
        return when {
            gb >= 1 -> one.format(gb).replace('.', ',') + " GB"
            mb >= 1 -> one.format(mb).replace('.', ',') + " MB"
            kb >= 1 -> one.format(kb).replace('.', ',') + " KB"
            else -> "$bytes B"
        }
    }

    fun date(ms: Long): String = SimpleDateFormat("dd/MM/yyyy HH:mm", Locale.getDefault()).format(Date(ms))
}
