package com.projifylab.call

import android.content.Context
import java.io.File
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

/** Nhật ký nhỏ, lưu ra file để vẫn xem được khi app bị tắt hoặc sập. Mở bằng cách nhấn giữ tên app. */
object Dbg {
    private val lines = ArrayList<String>()
    private var file: File? = null

    @Synchronized
    fun init(context: Context) {
        if (file != null) return
        val f = File(context.applicationContext.filesDir, "log.txt")
        file = f
        try {
            if (f.exists()) lines.addAll(f.readLines().takeLast(200))
        } catch (_: Exception) {
        }
    }

    @Synchronized
    fun add(s: String) {
        val line = SimpleDateFormat("HH:mm:ss", Locale.US).format(Date()) + "  " + s
        lines.add(line)
        while (lines.size > 200) lines.removeAt(0)
        try {
            file?.appendText(line + "\n")
        } catch (_: Exception) {
        }
    }

    @Synchronized
    fun text(): String = lines.joinToString("\n")

    @Synchronized
    fun clear() {
        lines.clear()
        try {
            file?.writeText("")
        } catch (_: Exception) {
        }
    }

    fun installCrashLogger() {
        val prev = Thread.getDefaultUncaughtExceptionHandler()
        if (prev is CrashLogger) return
        Thread.setDefaultUncaughtExceptionHandler(CrashLogger(prev))
    }

    private class CrashLogger(val prev: Thread.UncaughtExceptionHandler?) : Thread.UncaughtExceptionHandler {
        override fun uncaughtException(t: Thread, e: Throwable) {
            add("APP SẬP (${t.name}): ${e.stackTraceToString().take(1500)}")
            prev?.uncaughtException(t, e)
        }
    }
}
