package com.projifylab.utilities.core

import android.content.Context
import android.os.Build
import com.projifylab.utilities.BuildConfig
import com.projifylab.utilities.R
import java.io.InputStream
import java.net.HttpURLConnection
import java.net.URL
import java.security.KeyStore
import java.security.cert.CertificateException
import java.security.cert.CertificateFactory
import java.security.cert.X509Certificate
import javax.net.ssl.HttpsURLConnection
import javax.net.ssl.SSLContext
import javax.net.ssl.TrustManagerFactory
import javax.net.ssl.X509TrustManager

object Net {

    val userAgent: String
        get() = "ProjifyLabUtilities/${BuildConfig.VERSION_NAME} (Android ${Build.VERSION.RELEASE}; ${Build.MODEL})"

    /**
     * Android 7.0 trở xuống không có sẵn chứng chỉ gốc ISRG (Let's Encrypt).
     * Gộp chứng chỉ đi kèm app với chứng chỉ hệ thống để kết nối HTTPS không lỗi trên máy cũ.
     */
    fun installTls(ctx: Context) {
        if (Build.VERSION.SDK_INT >= 25) return
        try {
            val cf = CertificateFactory.getInstance("X.509")
            val ks = KeyStore.getInstance(KeyStore.getDefaultType()).apply { load(null, null) }
            listOf(R.raw.isrg_root_x1, R.raw.isrg_root_x2).forEachIndexed { i, res ->
                ctx.resources.openRawResource(res).use { input: InputStream ->
                    ks.setCertificateEntry("pl_root_$i", cf.generateCertificate(input))
                }
            }
            val extraTmf = TrustManagerFactory.getInstance(TrustManagerFactory.getDefaultAlgorithm()).apply { init(ks) }
            val sysTmf = TrustManagerFactory.getInstance(TrustManagerFactory.getDefaultAlgorithm()).apply { init(null as KeyStore?) }
            val extra = extraTmf.trustManagers.filterIsInstance<X509TrustManager>().first()
            val system = sysTmf.trustManagers.filterIsInstance<X509TrustManager>().first()
            val composite = CompositeTrustManager(listOf(system, extra))
            val ssl = SSLContext.getInstance("TLS").apply { init(null, arrayOf(composite), null) }
            HttpsURLConnection.setDefaultSSLSocketFactory(ssl.socketFactory)
        } catch (e: Exception) {
            // Giữ cấu hình mặc định nếu không nạp được.
        }
    }

    private class CompositeTrustManager(private val tms: List<X509TrustManager>) : X509TrustManager {
        override fun checkClientTrusted(chain: Array<out X509Certificate>?, authType: String?) {
            var last: CertificateException? = null
            for (tm in tms) {
                try { tm.checkClientTrusted(chain, authType); return } catch (e: CertificateException) { last = e }
            }
            throw last ?: CertificateException(tr("Không tin cậy"))
        }

        override fun checkServerTrusted(chain: Array<out X509Certificate>?, authType: String?) {
            var last: CertificateException? = null
            for (tm in tms) {
                try { tm.checkServerTrusted(chain, authType); return } catch (e: CertificateException) { last = e }
            }
            throw last ?: CertificateException(tr("Không tin cậy"))
        }

        override fun getAcceptedIssuers(): Array<X509Certificate> = tms.flatMap { it.acceptedIssuers.toList() }.toTypedArray()
    }

    fun open(url: String, timeoutMs: Int = 20000): HttpURLConnection {
        val c = URL(url).openConnection() as HttpURLConnection
        c.connectTimeout = timeoutMs
        c.readTimeout = timeoutMs
        c.instanceFollowRedirects = true
        c.setRequestProperty("User-Agent", userAgent)
        c.setRequestProperty("Accept-Language", "vi,en;q=0.8")
        return c
    }

    /** Mở kết nối, tự theo chuyển hướng kể cả khi đổi http ↔ https. */
    fun openFollow(url: String, headers: Map<String, String> = emptyMap(), timeoutMs: Int = 20000): HttpURLConnection {
        var current = url
        repeat(8) {
            val c = open(current, timeoutMs)
            c.instanceFollowRedirects = false
            headers.forEach { (k, v) -> c.setRequestProperty(k, v) }
            val code = c.responseCode
            if (code in 300..399) {
                val loc = c.getHeaderField("Location")
                c.disconnect()
                if (loc.isNullOrBlank()) throw java.io.IOException(tr("Chuyển hướng không hợp lệ"))
                current = URL(URL(current), loc).toString()
            } else {
                return c
            }
        }
        throw java.io.IOException(tr("Chuyển hướng quá nhiều lần"))
    }

    fun getText(url: String): String {
        val c = openFollow(url, mapOf("Accept" to "application/json"))
        try {
            if (c.responseCode !in 200..299) throw java.io.IOException("HTTP ${c.responseCode}")
            return c.inputStream.bufferedReader(Charsets.UTF_8).use { it.readText() }
        } finally {
            c.disconnect()
        }
    }
}
