package com.projifylab.utilities.qr

/** Nội dung đọc được từ một mã QR. */
sealed class Scanned(val raw: String) {
    class Url(raw: String) : Scanned(raw)
    class Wifi(raw: String, val ssid: String, val pass: String, val sec: String, val hidden: Boolean) : Scanned(raw)
    class Bank(raw: String, val bin: String, val acc: String, val amount: String, val note: String, val name: String) : Scanned(raw)
    class Contact(raw: String, val name: String, val phone: String, val email: String, val org: String, val job: String, val web: String, val addr: String) : Scanned(raw)
    class Tel(raw: String, val number: String) : Scanned(raw)
    class Sms(raw: String, val number: String, val body: String) : Scanned(raw)
    class Mail(raw: String, val to: String) : Scanned(raw)
    class Transfer(raw: String) : Scanned(raw)
    class Text(raw: String) : Scanned(raw)

    companion object {
        fun parse(s: String): Scanned {
            val t = s.trim()
            val low = t.lowercase()
            return when {
                low.startsWith("projifylab://transfer") -> Transfer(t)
                low.startsWith("wifi:") -> wifi(t)
                t.startsWith("000201") && t.contains("A000000727") -> bank(t) ?: Text(t)
                low.startsWith("begin:vcard") -> contact(t)
                low.startsWith("http://") || low.startsWith("https://") -> Url(t)
                low.startsWith("tel:") -> Tel(t, t.substring(4))
                low.startsWith("smsto:") || low.startsWith("sms:") -> {
                    val body = t.substringAfter(':')
                    Sms(t, body.substringBefore(':').substringBefore('?'), if (body.contains(':')) body.substringAfter(':') else "")
                }
                low.startsWith("mailto:") -> Mail(t, t.substring(7).substringBefore('?'))
                Regex("^(www\\.)?[a-z0-9-]+(\\.[a-z0-9-]+)+(/\\S*)?$").matches(low) -> Url("https://$t")
                else -> Text(t)
            }
        }

        /** Tách các trường K:V; có xử lý ký tự thoát "\". */
        private fun fields(body: String): Map<String, String> {
            val out = mutableMapOf<String, String>()
            val cur = StringBuilder()
            var i = 0
            val parts = mutableListOf<String>()
            while (i < body.length) {
                val c = body[i]
                if (c == '\\' && i + 1 < body.length) { cur.append(body[i + 1]); i += 2; continue }
                if (c == ';') { parts += cur.toString(); cur.clear() } else cur.append(c)
                i++
            }
            if (cur.isNotEmpty()) parts += cur.toString()
            for (p in parts) {
                val k = p.substringBefore(':', "")
                if (k.isNotEmpty() && !out.containsKey(k.uppercase())) out[k.uppercase()] = p.substringAfter(':')
            }
            return out
        }

        private fun wifi(t: String): Scanned {
            val f = fields(t.substring(5))
            return Wifi(t, f["S"].orEmpty(), f["P"].orEmpty(), (f["T"] ?: "nopass").ifBlank { "nopass" }, f["H"].equals("true", true))
        }

        private fun tlv(s: String): Map<String, String> {
            val out = mutableMapOf<String, String>()
            var i = 0
            while (i + 4 <= s.length) {
                val id = s.substring(i, i + 2)
                val len = s.substring(i + 2, i + 4).toIntOrNull() ?: break
                if (i + 4 + len > s.length) break
                out[id] = s.substring(i + 4, i + 4 + len)
                i += 4 + len
            }
            return out
        }

        private fun bank(t: String): Scanned? {
            val top = tlv(t)
            val m = top["38"]?.let { tlv(it) } ?: return null
            val acc = m["01"]?.let { tlv(it) } ?: return null
            return Bank(t, acc["00"].orEmpty(), acc["01"].orEmpty(), top["54"].orEmpty(),
                top["62"]?.let { tlv(it)["08"] }.orEmpty(), top["59"].orEmpty())
        }

        private fun contact(t: String): Scanned {
            val lines = t.replace("\r\n ", "").replace("\n ", "").split(Regex("\r?\n"))
            fun get(key: String): String {
                val l = lines.firstOrNull { it.substringBefore(':').substringBefore(';').equals(key, true) } ?: return ""
                return l.substringAfter(':').replace("\\,", ",").replace("\\;", ";").replace("\\n", "\n").trim()
            }
            var name = get("FN")
            if (name.isBlank()) name = get("N").split(';').filter { it.isNotBlank() }.reversed().joinToString(" ")
            val addr = get("ADR").split(';').filter { it.isNotBlank() }.joinToString(", ")
            return Contact(t, name, get("TEL"), get("EMAIL"), get("ORG").replace(";", " ").trim(), get("TITLE"), get("URL"), addr)
        }
    }
}
