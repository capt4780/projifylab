package com.projifylab.utilities.core

import android.app.ActivityManager
import android.content.Context
import android.opengl.EGL14
import android.opengl.GLES20
import android.os.Build
import android.os.Environment
import android.os.StatFs
import android.util.DisplayMetrics
import android.view.WindowManager
import java.io.File

/** Thông tin cơ bản của máy, không cần quyền. */
object DeviceInfo {

    class Mem(val used: Long, val total: Long, val label: Long)

    @Volatile private var gpuCache: String? = null

    fun chip(): String {
        if (Build.VERSION.SDK_INT >= 31) {
            val model = Build.SOC_MODEL.orEmpty()
            if (model.isNotBlank() && !model.equals("unknown", true)) {
                socName(model)?.let { return it }
                val mf = Build.SOC_MANUFACTURER.orEmpty().takeIf { it.isNotBlank() && !it.equals("unknown", true) }
                return listOfNotNull(mf, model).joinToString(" ")
            }
        }
        val hw = cpuinfoHardware() ?: Build.HARDWARE.orEmpty()
        return socName(hw) ?: hw.ifBlank { Build.BOARD }
    }

    private fun cpuinfoHardware(): String? = try {
        File("/proc/cpuinfo").readLines().firstOrNull { it.startsWith("Hardware") }?.substringAfter(':')?.trim()?.takeIf { it.isNotBlank() }
    } catch (_: Exception) { null }

    private val SOC = mapOf(
        "S5E9955" to "Exynos 2500", "S5E9945" to "Exynos 2400", "S5E9935" to "Exynos 2300", "S5E9925" to "Exynos 2200",
        "S5E8855" to "Exynos 1580", "S5E8845" to "Exynos 1480", "S5E8835" to "Exynos 1380", "S5E8825" to "Exynos 1280",
        "SM8750" to "Snapdragon 8 Elite", "SM8650" to "Snapdragon 8 Gen 3", "SM8635" to "Snapdragon 8s Gen 3",
        "SM8550" to "Snapdragon 8 Gen 2", "SM8475" to "Snapdragon 8+ Gen 1", "SM8450" to "Snapdragon 8 Gen 1",
        "SM8350" to "Snapdragon 888", "SM8250" to "Snapdragon 865", "SM8150" to "Snapdragon 855",
        "SM7675" to "Snapdragon 7+ Gen 3", "SM7550" to "Snapdragon 7 Gen 3", "SM7475" to "Snapdragon 7+ Gen 2",
        "SM7450" to "Snapdragon 7 Gen 1", "SM7325" to "Snapdragon 778G", "SM7225" to "Snapdragon 750G",
        "SM6450" to "Snapdragon 6 Gen 1", "SM6375" to "Snapdragon 695", "SM6225" to "Snapdragon 680",
        "SM4375" to "Snapdragon 4 Gen 1", "SM4350" to "Snapdragon 480",
        "MT6991" to "Dimensity 9400", "MT6989" to "Dimensity 9300", "MT6985" to "Dimensity 9200", "MT6983" to "Dimensity 9000",
        "MT6897" to "Dimensity 8300", "MT6896" to "Dimensity 8200", "MT6895" to "Dimensity 8100",
        "MT6878" to "Dimensity 7300", "MT6886" to "Dimensity 7200", "MT6877" to "Dimensity 900",
        "MT6855" to "Dimensity 7020", "MT6833" to "Dimensity 700", "MT6835" to "Dimensity 6100+",
        "MT6789" to "Helio G99", "MT6785" to "Helio G95", "MT6781" to "Helio G96", "MT6769" to "Helio G85",
        "MT6768" to "Helio G85", "MT6765" to "Helio P35", "MT6762" to "Helio P22", "MT6761" to "Helio A22",
        "MT8183" to "MediaTek MT8183", "MT8768" to "MediaTek MT8768",
    )

    private fun socName(raw: String): String? {
        val u = raw.uppercase().replace(" ", "")
        SOC[u]?.let { return it }
        SOC.entries.firstOrNull { u.contains(it.key) }?.let { return it.value }
        if (raw.startsWith("Tensor", true)) return raw
        return null
    }

    fun cores(): Int = Runtime.getRuntime().availableProcessors()

    /** Xung nhịp tối đa (GHz), 0 khi không đọc được. */
    fun maxGhz(): Double {
        var max = 0L
        for (i in 0 until cores().coerceAtLeast(1) + 4) {
            try {
                val v = File("/sys/devices/system/cpu/cpu$i/cpufreq/cpuinfo_max_freq").readText().trim().toLong()
                if (v > max) max = v
            } catch (_: Exception) { }
        }
        return max / 1_000_000.0
    }

    /** Tên GPU qua OpenGL ES, gọi ở luồng nền. */
    fun gpu(): String {
        gpuCache?.let { return it }
        val r = try { readGpu() } catch (_: Throwable) { null }
        val v = r?.takeIf { it.isNotBlank() } ?: ""
        gpuCache = v
        return v
    }

    private fun readGpu(): String? {
        val dpy = EGL14.eglGetDisplay(EGL14.EGL_DEFAULT_DISPLAY)
        val ver = IntArray(2)
        if (!EGL14.eglInitialize(dpy, ver, 0, ver, 1)) return null
        try {
            val attrs = intArrayOf(EGL14.EGL_RENDERABLE_TYPE, EGL14.EGL_OPENGL_ES2_BIT, EGL14.EGL_SURFACE_TYPE, EGL14.EGL_PBUFFER_BIT, EGL14.EGL_NONE)
            val cfgs = arrayOfNulls<android.opengl.EGLConfig>(1)
            val n = IntArray(1)
            if (!EGL14.eglChooseConfig(dpy, attrs, 0, cfgs, 0, 1, n, 0) || n[0] == 0) return null
            val ctx = EGL14.eglCreateContext(dpy, cfgs[0], EGL14.EGL_NO_CONTEXT, intArrayOf(EGL14.EGL_CONTEXT_CLIENT_VERSION, 2, EGL14.EGL_NONE), 0)
            val surf = EGL14.eglCreatePbufferSurface(dpy, cfgs[0], intArrayOf(EGL14.EGL_WIDTH, 1, EGL14.EGL_HEIGHT, 1, EGL14.EGL_NONE), 0)
            EGL14.eglMakeCurrent(dpy, surf, surf, ctx)
            val name = GLES20.glGetString(GLES20.GL_RENDERER)
            EGL14.eglMakeCurrent(dpy, EGL14.EGL_NO_SURFACE, EGL14.EGL_NO_SURFACE, EGL14.EGL_NO_CONTEXT)
            EGL14.eglDestroySurface(dpy, surf)
            EGL14.eglDestroyContext(dpy, ctx)
            return name
        } finally {
            EGL14.eglTerminate(dpy)
        }
    }

    private val RAM_STEPS = longArrayOf(1, 2, 3, 4, 6, 8, 10, 12, 16, 18, 20, 24, 32)
    private val DISK_STEPS = longArrayOf(4, 8, 16, 32, 64, 128, 256, 512, 1024, 2048)
    private const val GB = 1024L * 1024 * 1024

    private fun label(bytes: Long, steps: LongArray): Long {
        val gb = bytes.toDouble() / 1_000_000_000.0
        return steps.firstOrNull { it >= gb * 0.98 } ?: Math.ceil(gb).toLong()
    }

    fun ram(ctx: Context): Mem {
        val am = ctx.getSystemService(Context.ACTIVITY_SERVICE) as ActivityManager
        val mi = ActivityManager.MemoryInfo()
        am.getMemoryInfo(mi)
        return Mem(mi.totalMem - mi.availMem, mi.totalMem, label(mi.totalMem, RAM_STEPS))
    }

    fun storage(): Mem {
        val st = StatFs(Environment.getDataDirectory().path)
        val total = st.blockCountLong * st.blockSizeLong
        val free = st.availableBlocksLong * st.blockSizeLong
        return Mem(total - free, total, label(total, DISK_STEPS))
    }

    @Suppress("DEPRECATION")
    fun resolution(ctx: Context): String {
        val wm = ctx.getSystemService(Context.WINDOW_SERVICE) as WindowManager
        val m = DisplayMetrics()
        wm.defaultDisplay.getRealMetrics(m)
        val a = minOf(m.widthPixels, m.heightPixels); val b = maxOf(m.widthPixels, m.heightPixels)
        return if (Device.isTv(ctx)) tr("$b × $a") else tr("$a × $b")
    }

    @Suppress("DEPRECATION")
    fun maxHz(ctx: Context): Int {
        val d = (ctx.getSystemService(Context.WINDOW_SERVICE) as WindowManager).defaultDisplay
        var hz = d.refreshRate
        if (Build.VERSION.SDK_INT >= 23) d.supportedModes.forEach { if (it.refreshRate > hz) hz = it.refreshRate }
        return Math.round(hz)
    }

    fun gbText(bytes: Long): String {
        val v = bytes.toDouble() / GB
        return if (v >= 100) String.format(java.util.Locale.US, "%.0f GB", v)
        else String.format(java.util.Locale.US, "%.1f GB", v).replace('.', ',')
    }

    fun cpuText(): String {
        val ghz = maxGhz()
        val c = cores()
        val n = tr("$c nhân")
        return if (ghz > 0) n + " · " + String.format(java.util.Locale.US, "%.1f GHz", ghz).replace('.', ',') else n
    }
}
