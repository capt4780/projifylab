package com.projifylab.utilities.core

import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.os.Handler
import android.os.Looper
import android.util.LruCache
import android.widget.ImageView
import java.util.concurrent.Executors

/** Tải ảnh nhỏ (icon) từ mạng, có bộ nhớ đệm. */
object ImageLoader {
    private val cache = object : LruCache<String, Bitmap>(8 * 1024 * 1024) {
        override fun sizeOf(key: String, value: Bitmap): Int = value.byteCount
    }
    private val pool = Executors.newFixedThreadPool(3)
    private val main = Handler(Looper.getMainLooper())

    fun load(view: ImageView, url: String?, placeholder: Int) {
        view.tag = url
        if (url.isNullOrBlank()) {
            view.setImageResource(placeholder)
            return
        }
        cache.get(url)?.let { view.setImageBitmap(it); return }
        view.setImageResource(placeholder)
        pool.execute {
            val bmp = try {
                val c = Net.openFollow(url)
                try {
                    c.inputStream.use { BitmapFactory.decodeStream(it) }
                } finally {
                    c.disconnect()
                }
            } catch (e: Exception) {
                null
            }
            if (bmp != null) {
                cache.put(url, bmp)
                main.post { if (view.tag == url) view.setImageBitmap(bmp) }
            }
        }
    }
}
