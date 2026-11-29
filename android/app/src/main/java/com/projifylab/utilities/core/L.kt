package com.projifylab.utilities.core

/**
 * Ngôn ngữ giao diện. Chữ trong mã viết bằng tiếng Việt và đi qua tr();
 * khi chọn English thì tra bảng dịch, câu có tham số khớp theo mẫu.
 */
object L {
    @Volatile var en = false

    private val patterns: List<Pair<Regex, String>> by lazy {
        EN_PATTERNS.map { (k, v) -> Regex(k) to v }
    }

    fun t(s: String): String {
        if (!en || s.isEmpty()) return s
        EN_MAP[s]?.let { return it }
        for ((r, e) in patterns) {
            val m = r.matchEntire(s) ?: continue
            var out = e
            m.groupValues.drop(1).forEachIndexed { i, g -> out = out.replace("{$i}", t(g)) }
            return out
        }
        return s
    }
}

fun tr(s: String): String = L.t(s)
