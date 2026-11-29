package com.projifylab.utilities.qr

import com.projifylab.utilities.core.tr

import android.content.Context
import org.json.JSONArray
import org.json.JSONObject

/** Các loại mã QR có thể tạo. */
enum class QrType(val key: String, private val vi: String) {
    LINK("link", "Link"),
    WIFI("wifi", "Wi-Fi"),
    BANK("bank", "Ngân hàng"),
    TEXT("text", "Văn bản"),
    VCARD("vcard", "Danh thiếp"),
    SOCIAL("social", "Mạng xã hội");

    val label: String get() = com.projifylab.utilities.core.tr(vi)

    companion object {
        fun of(key: String?): QrType = values().firstOrNull { it.key == key } ?: TEXT
    }
}

/** Mạng xã hội hỗ trợ trong loại "Mạng xã hội". */
enum class Social(val key: String, val label: String, val color: Int, private val fieldVi: String) {
    ZALO("zalo", "Zalo", 0xFF0068FF.toInt(), "Số điện thoại"),
    FACEBOOK("facebook", "Facebook", 0xFF1877F2.toInt(), "Tài khoản"),
    MESSENGER("messenger", "Messenger", 0xFF7B4DFF.toInt(), "Tài khoản"),
    TIKTOK("tiktok", "TikTok", 0xFF111111.toInt(), "Tài khoản"),
    YOUTUBE("youtube", "YouTube", 0xFFE02020.toInt(), "Kênh"),
    INSTAGRAM("instagram", "Instagram", 0xFFD62976.toInt(), "Tài khoản"),
    TELEGRAM("telegram", "Telegram", 0xFF229ED9.toInt(), "Tài khoản");

    val field: String get() = com.projifylab.utilities.core.tr(fieldVi)

    fun url(raw: String): String {
        val v = raw.trim()
        if (v.startsWith("http://", true) || v.startsWith("https://", true)) return v
        val id = v.removePrefix("@").trim()
        return when (this) {
            ZALO -> "https://zalo.me/" + id.filter { it.isDigit() || it == '+' }.ifEmpty { id }
            FACEBOOK -> "https://www.facebook.com/$id"
            MESSENGER -> "https://m.me/$id"
            TIKTOK -> "https://www.tiktok.com/@$id"
            YOUTUBE -> "https://www.youtube.com/@$id"
            INSTAGRAM -> "https://www.instagram.com/$id"
            TELEGRAM -> "https://t.me/$id"
        }
    }

    companion object {
        fun of(key: String?): Social = values().firstOrNull { it.key == key } ?: ZALO
    }
}

/** Dựng nội dung mã QR từ các trường đã nhập. */
object QrPayload {

    fun build(type: QrType, f: Map<String, String>): String = when (type) {
        QrType.LINK -> normalizeUrl(f["url"].orEmpty())
        QrType.TEXT -> f["text"].orEmpty()
        QrType.WIFI -> wifi(f["ssid"].orEmpty(), f["pass"].orEmpty(), f["sec"] ?: "WPA", f["hidden"] == "1")
        QrType.BANK -> vietQr(f["bin"].orEmpty(), f["acc"].orEmpty(), f["amount"].orEmpty(), f["note"].orEmpty())
        QrType.VCARD -> vcard(f)
        QrType.SOCIAL -> Social.of(f["net"]).url(f["id"].orEmpty())
    }

    fun title(type: QrType, f: Map<String, String>): String = when (type) {
        QrType.LINK -> f["url"].orEmpty().removePrefix("https://").removePrefix("http://").trimEnd('/')
        QrType.TEXT -> f["text"].orEmpty().lineSequence().firstOrNull().orEmpty().take(60)
        QrType.WIFI -> f["ssid"].orEmpty()
        QrType.BANK -> listOfNotNull(Banks.byBin(f["bin"])?.short, f["acc"]).joinToString(" · ")
        QrType.VCARD -> f["name"].orEmpty().ifBlank { f["phone"].orEmpty() }
        QrType.SOCIAL -> Social.of(f["net"]).label + " · " + f["id"].orEmpty().removePrefix("@")
    }

    fun valid(type: QrType, f: Map<String, String>): Boolean = when (type) {
        QrType.LINK -> f["url"].orEmpty().isNotBlank()
        QrType.TEXT -> f["text"].orEmpty().isNotBlank()
        QrType.WIFI -> f["ssid"].orEmpty().isNotBlank()
        QrType.BANK -> f["bin"].orEmpty().isNotBlank() && f["acc"].orEmpty().isNotBlank()
        QrType.VCARD -> f["name"].orEmpty().isNotBlank() || f["phone"].orEmpty().isNotBlank()
        QrType.SOCIAL -> f["id"].orEmpty().isNotBlank()
    }

    fun normalizeUrl(s: String): String {
        val t = s.trim()
        if (t.isEmpty() || t.contains("://") || t.startsWith("mailto:") || t.startsWith("tel:")) return t
        return "https://$t"
    }

    private fun esc(s: String) = s.replace("\\", "\\\\").replace(";", "\\;").replace(",", "\\,").replace(":", "\\:").replace("\"", "\\\"")

    fun wifi(ssid: String, pass: String, sec: String, hidden: Boolean): String {
        val t = if (sec == "nopass" || pass.isEmpty()) "nopass" else sec
        val sb = StringBuilder("WIFI:T:").append(t).append(";S:").append(esc(ssid)).append(';')
        if (t != "nopass") sb.append("P:").append(esc(pass)).append(';')
        if (hidden) sb.append("H:true;")
        return sb.append(';').toString()
    }

    private fun tlv(id: String, v: String) = id + v.length.toString().padStart(2, '0') + v

    /** VietQR theo chuẩn EMVCo của NAPAS. */
    fun vietQr(bin: String, acc: String, amount: String, note: String): String {
        val amt = amount.filter { it.isDigit() }.trimStart('0')
        val merchant = tlv("00", "A000000727") + tlv("01", tlv("00", bin) + tlv("01", acc.trim())) + tlv("02", "QRIBFTTA")
        val sb = StringBuilder()
        sb.append(tlv("00", "01"))
        sb.append(tlv("01", if (amt.isNotEmpty()) "12" else "11"))
        sb.append(tlv("38", merchant))
        sb.append(tlv("53", "704"))
        if (amt.isNotEmpty()) sb.append(tlv("54", amt))
        sb.append(tlv("58", "VN"))
        val n = ascii(note).take(50)
        if (n.isNotBlank()) sb.append(tlv("62", tlv("08", n)))
        sb.append("6304")
        return sb.append(crc16(sb.toString())).toString()
    }

    /** Bỏ dấu tiếng Việt cho nội dung chuyển khoản. */
    fun ascii(s: String): String {
        val n = java.text.Normalizer.normalize(s.replace('đ', 'd').replace('Đ', 'D'), java.text.Normalizer.Form.NFD)
        return n.replace(Regex("\\p{M}+"), "").replace(Regex("[^A-Za-z0-9 ]"), " ").replace(Regex(" +"), " ").trim()
    }

    fun crc16(s: String): String {
        var crc = 0xFFFF
        for (b in s.toByteArray(Charsets.UTF_8)) {
            crc = crc xor ((b.toInt() and 0xFF) shl 8)
            repeat(8) { crc = if (crc and 0x8000 != 0) (crc shl 1) xor 0x1021 else crc shl 1 }
            crc = crc and 0xFFFF
        }
        return crc.toString(16).uppercase().padStart(4, '0')
    }

    private fun vesc(s: String) = s.replace("\\", "\\\\").replace(",", "\\,").replace(";", "\\;").replace("\n", "\\n")

    fun vcard(f: Map<String, String>): String {
        val sb = StringBuilder("BEGIN:VCARD\nVERSION:3.0\n")
        val name = f["name"].orEmpty().trim()
        if (name.isNotEmpty()) {
            val parts = name.split(Regex("\\s+"))
            val last = parts.first(); val first = parts.drop(1).joinToString(" ")
            sb.append("N:").append(vesc(last)).append(';').append(vesc(first)).append(";;;\n")
            sb.append("FN:").append(vesc(name)).append('\n')
        }
        f["org"]?.takeIf { it.isNotBlank() }?.let { sb.append("ORG:").append(vesc(it.trim())).append('\n') }
        f["job"]?.takeIf { it.isNotBlank() }?.let { sb.append("TITLE:").append(vesc(it.trim())).append('\n') }
        f["phone"]?.takeIf { it.isNotBlank() }?.let { sb.append("TEL;TYPE=CELL:").append(it.trim()).append('\n') }
        f["email"]?.takeIf { it.isNotBlank() }?.let { sb.append("EMAIL:").append(it.trim()).append('\n') }
        f["web"]?.takeIf { it.isNotBlank() }?.let { sb.append("URL:").append(normalizeUrl(it)).append('\n') }
        f["addr"]?.takeIf { it.isNotBlank() }?.let { sb.append("ADR:;;").append(vesc(it.trim())).append(";;;;\n") }
        return sb.append("END:VCARD").toString()
    }
}

/** Một mã đã tạo, lưu trong lịch sử. */
class QrEntry(
    val id: String,
    val type: QrType,
    val fields: Map<String, String>,
    var color: Int,
    var logo: String,          // "app" | "custom" | "none"
    var pinned: Boolean,
    var time: Long,
) {
    val payload: String get() = QrPayload.build(type, fields)
    val title: String get() = QrPayload.title(type, fields).ifBlank { type.label }

    fun toJson() = JSONObject().apply {
        put("id", id); put("type", type.key); put("color", color); put("logo", logo)
        put("pinned", pinned); put("time", time)
        put("f", JSONObject().apply { fields.forEach { (k, v) -> put(k, v) } })
    }

    companion object {
        fun from(o: JSONObject): QrEntry {
            val f = o.optJSONObject("f")
            val map = mutableMapOf<String, String>()
            f?.keys()?.forEach { k -> map[k] = f.optString(k) }
            return QrEntry(o.optString("id"), QrType.of(o.optString("type")), map,
                o.optInt("color", QrStore.COLORS[0]), o.optString("logo", "app"),
                o.optBoolean("pinned"), o.optLong("time"))
        }
    }
}

/** Lịch sử mã QR: Đã ghim và Gần đây. */
object QrStore {
    val COLORS = intArrayOf(
        0xFF0F1633.toInt(), 0xFF2B55F5.toInt(), 0xFF6E45F0.toInt(),
        0xFF1E8A55.toInt(), 0xFFB42318.toInt(), 0xFFB26A00.toInt(), 0xFF0E7490.toInt(),
    )
    private const val MAX_RECENT = 40

    private fun prefs(ctx: Context) = ctx.getSharedPreferences("qr", Context.MODE_PRIVATE)

    fun all(ctx: Context): List<QrEntry> {
        val arr = try { JSONArray(prefs(ctx).getString("items", "[]")) } catch (_: Exception) { JSONArray() }
        return (0 until arr.length()).mapNotNull { arr.optJSONObject(it)?.let { o -> QrEntry.from(o) } }
            .sortedByDescending { it.time }
    }

    private fun write(ctx: Context, list: List<QrEntry>) {
        val pinned = list.filter { it.pinned }
        val recent = list.filter { !it.pinned }.sortedByDescending { it.time }.take(MAX_RECENT)
        val arr = JSONArray(); (pinned + recent).forEach { arr.put(it.toJson()) }
        prefs(ctx).edit().putString("items", arr.toString()).apply()
    }

    fun get(ctx: Context, id: String?): QrEntry? = all(ctx).firstOrNull { it.id == id }

    fun save(ctx: Context, e: QrEntry) {
        val list = all(ctx).filter { it.id != e.id }.toMutableList()
        list.add(e)
        write(ctx, list)
    }

    fun delete(ctx: Context, id: String) = write(ctx, all(ctx).filter { it.id != id })

    fun clearRecent(ctx: Context) = write(ctx, all(ctx).filter { it.pinned })

    fun logoFile(ctx: Context) = java.io.File(ctx.filesDir, "qr_logo.png")
}
