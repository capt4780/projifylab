package com.projifylab.utilities.core

import android.content.Context

/** Cài đặt của người dùng trên máy này. */
object Prefs {
    private fun p(ctx: Context) = ctx.getSharedPreferences("settings", Context.MODE_PRIVATE)

    const val LANG_VI = "vi"
    const val LANG_EN = "en"

    fun lang(ctx: Context): String = p(ctx).getString("lang", LANG_VI) ?: LANG_VI
    fun setLang(ctx: Context, v: String) { p(ctx).edit().putString("lang", v).commit() }

    const val N_UPDATE = "n_update"
    const val N_DOWNLOAD = "n_download"
    const val N_RECEIVE = "n_receive"

    fun notify(ctx: Context, key: String): Boolean = p(ctx).getBoolean(key, true)
    fun setNotify(ctx: Context, key: String, on: Boolean) { p(ctx).edit().putBoolean(key, on).apply() }

    fun lastUpdateNotified(ctx: Context): Long = p(ctx).getLong("n_update_code", 0)
    fun setLastUpdateNotified(ctx: Context, code: Long) { p(ctx).edit().putLong("n_update_code", code).apply() }
}
