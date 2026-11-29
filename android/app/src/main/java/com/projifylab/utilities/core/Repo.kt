package com.projifylab.utilities.core

import android.content.Context
import android.os.Handler
import android.os.Looper
import com.projifylab.utilities.BuildConfig
import org.json.JSONArray
import org.json.JSONObject

data class UpdateInfo(
    val versionCode: Long,
    val versionName: String,
    val url: String,
    val mirror: String,
    val size: Long,
    val sha256: String,
    val changelog: String,
    val force: Boolean,
)

data class Utility(val key: String, val type: String, val name: String, val url: String, val icon: String)

data class StoreApp(
    val id: String,
    val name: String,
    val pkg: String,
    val icon: String,
    val versionCode: Long,
    val versionName: String,
    val size: Long,
    val url: String,
    val mirror: String,
    val sha256: String,
    val changelog: String,
)

data class Bookmark(val title: String, val url: String)

data class AppManifest(
    val update: UpdateInfo?,
    val utilities: List<Utility>,
    val apps: List<StoreApp>,
    val bookmarks: List<Bookmark>,
)

/**
 * Dữ liệu lấy từ WordPress tại BuildConfig.API_URL, có lưu bản sao để dùng khi không có mạng.
 */
object Repo {

    private const val PREFS = "repo"
    private const val KEY_JSON = "manifest"
    private const val KEY_TIME = "manifest_time"

    val defaultUtilities = listOf(
        Utility("store", "native", "Kho APK", "", ""),
        Utility("files", "native", "Quản lý file", "", ""),
        Utility("browser", "native", "Trình duyệt", "", ""),
        Utility("transfer", "native", "Gởi & nhận file", "", ""),
        Utility("cleanup", "native", "Dọn dẹp", "", ""),
        Utility("qr", "native", "Tạo mã QR", "", ""),
    )

    @Volatile
    var manifest: AppManifest = AppManifest(null, defaultUtilities, emptyList(), emptyList())
        private set

    @Volatile
    var lastError: String? = null
        private set

    @Volatile
    var loading = false
        private set

    private val listeners = mutableSetOf<() -> Unit>()
    private val main = Handler(Looper.getMainLooper())

    fun addListener(l: () -> Unit) { synchronized(listeners) { listeners.add(l) } }
    fun removeListener(l: () -> Unit) { synchronized(listeners) { listeners.remove(l) } }
    private fun notifyChanged() {
        val copy = synchronized(listeners) { listeners.toList() }
        main.post { copy.forEach { it() } }
    }

    fun loadCache(ctx: Context) {
        val json = ctx.getSharedPreferences(PREFS, Context.MODE_PRIVATE).getString(KEY_JSON, null) ?: return
        try {
            manifest = parse(JSONObject(json))
        } catch (_: Exception) {
        }
    }

    /** Tải mới (chạy nền). Gọi lại listener khi xong. */
    private val waiting = mutableListOf<(Boolean) -> Unit>()

    fun refresh(ctx: Context, onDone: ((Boolean) -> Unit)? = null) {
        synchronized(waiting) {
            onDone?.let { waiting.add(it) }
            if (loading) return
            loading = true
        }
        val app = ctx.applicationContext
        Thread {
            var ok = false
            try {
                // Đường dẫn chính /apps/utilities; nếu lỗi thì dùng đường dẫn cũ.
                val text = try {
                    Net.getText(BuildConfig.API_URL).also { if (!it.trimStart().startsWith("{")) throw java.io.IOException(tr("Không phải dữ liệu app")) }
                } catch (e: Exception) {
                    Net.getText(BuildConfig.API_URL_FALLBACK)
                }
                val obj = JSONObject(text)
                manifest = parse(obj)
                app.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit()
                    .putString(KEY_JSON, text)
                    .putLong(KEY_TIME, System.currentTimeMillis())
                    .apply()
                lastError = null
                ok = true
            } catch (e: Exception) {
                lastError = e.message ?: e.javaClass.simpleName
            } finally {
                synchronized(waiting) { loading = false }
            }
            notifyChanged()
            val cbs = synchronized(waiting) { waiting.toList().also { waiting.clear() } }
            main.post { cbs.forEach { it(ok) } }
        }.start()
    }

    fun updateAvailable(ctx: Context): UpdateInfo? {
        val u = manifest.update ?: return null
        return if (u.versionCode > Device.appVersionCode(ctx) && u.url.isNotBlank()) u else null
    }

    private fun JSONObject.str(k: String) = optString(k, "").let { if (it == "null") "" else it }

    private fun parse(o: JSONObject): AppManifest {
        val update = o.optJSONObject("update")?.let {
            UpdateInfo(
                versionCode = it.optLong("versionCode", 0),
                versionName = it.str("versionName"),
                url = it.str("url"),
                mirror = it.str("mirror"),
                size = it.optLong("size", 0),
                sha256 = it.str("sha256"),
                changelog = it.str("changelog"),
                force = it.optBoolean("force", false),
            )
        }
        val utilities = mutableListOf<Utility>()
        o.optJSONArray("utilities")?.forEachObj {
            val rawKey = it.str("key")
            val key = if (rawKey == "wifi") "transfer" else rawKey
            val type = it.str("type").ifBlank { "native" }
            if (key.isNotBlank() && (type == "native" && defaultUtilities.any { d -> d.key == key } || type == "web" && it.str("url").isNotBlank())) {
                val defName = defaultUtilities.firstOrNull { d -> d.key == key }?.name ?: key
                val name = it.str("name").let { n -> if (n.isBlank() || (rawKey == "wifi" && n.contains("Wi-Fi", true))) defName else n }
                utilities += Utility(key, type, name, it.str("url"), it.str("icon"))
            }
        }
        // Máy chủ cũ chưa biết tiện ích QR.
        if (o.optInt("schema", 1) < 2 && utilities.isNotEmpty() && utilities.none { it.key == "qr" }) {
            utilities += defaultUtilities.first { it.key == "qr" }
        }
        val apps = mutableListOf<StoreApp>()
        o.optJSONArray("apps")?.forEachObj {
            apps += StoreApp(
                id = it.str("id").ifBlank { it.str("name") },
                name = it.str("name"),
                pkg = it.str("package"),
                icon = it.str("icon"),
                versionCode = it.optLong("versionCode", 0),
                versionName = it.str("versionName"),
                size = it.optLong("size", 0),
                url = it.str("url"),
                mirror = it.str("mirror"),
                sha256 = it.str("sha256"),
                changelog = it.str("changelog"),
            )
        }
        val bookmarks = mutableListOf<Bookmark>()
        o.optJSONArray("bookmarks")?.forEachObj {
            if (it.str("url").isNotBlank()) bookmarks += Bookmark(it.str("title").ifBlank { it.str("url") }, it.str("url"))
        }
        return AppManifest(
            update,
            if (o.has("utilities")) utilities else defaultUtilities,
            apps,
            bookmarks,
        )
    }

    private inline fun JSONArray.forEachObj(block: (JSONObject) -> Unit) {
        for (i in 0 until length()) optJSONObject(i)?.let(block)
    }
}
