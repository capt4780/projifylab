package com.projifylab.utilities.qr

import android.content.Context
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Canvas
import android.graphics.Paint
import android.graphics.Path
import android.graphics.RectF
import android.net.Uri
import com.google.zxing.BarcodeFormat
import com.google.zxing.BinaryBitmap
import com.google.zxing.DecodeHintType
import com.google.zxing.EncodeHintType
import com.google.zxing.RGBLuminanceSource
import com.google.zxing.common.GlobalHistogramBinarizer
import com.google.zxing.common.HybridBinarizer
import com.google.zxing.qrcode.QRCodeReader
import com.google.zxing.qrcode.QRCodeWriter
import com.google.zxing.qrcode.decoder.ErrorCorrectionLevel

/** Tạo và đọc mã QR, chạy hoàn toàn offline. */
object QrCodec {

    /** Vẽ mã QR vuông cạnh [sizePx]. Có logo thì dùng mức sửa lỗi H. */
    fun encode(text: String, sizePx: Int, color: Int, logo: Bitmap?): Bitmap {
        val hints = mapOf(
            EncodeHintType.CHARACTER_SET to "UTF-8",
            EncodeHintType.MARGIN to 2,
            EncodeHintType.ERROR_CORRECTION to if (logo != null) ErrorCorrectionLevel.H else ErrorCorrectionLevel.M,
        )
        val m = QRCodeWriter().encode(text, BarcodeFormat.QR_CODE, 0, 0, hints)
        val n = m.width
        val cell = maxOf(1, sizePx / n)
        val size = cell * n
        val px = IntArray(size * size)
        for (y in 0 until n) for (x in 0 until n) {
            val c = if (m.get(x, y)) color else 0xFFFFFFFF.toInt()
            val oy = y * cell; val ox = x * cell
            for (dy in 0 until cell) {
                val row = (oy + dy) * size + ox
                for (dx in 0 until cell) px[row + dx] = c
            }
        }
        val bmp = Bitmap.createBitmap(size, size, Bitmap.Config.ARGB_8888)
        bmp.setPixels(px, 0, size, 0, 0, size, size)
        if (logo != null) drawLogo(bmp, logo)
        return bmp
    }

    private fun drawLogo(bmp: Bitmap, logo: Bitmap) {
        val c = Canvas(bmp)
        val s = bmp.width * 0.22f
        val pad = s * 0.12f
        val l = (bmp.width - s) / 2f
        val box = RectF(l - pad, l - pad, l + s + pad, l + s + pad)
        val paint = Paint(Paint.ANTI_ALIAS_FLAG or Paint.FILTER_BITMAP_FLAG)
        paint.color = 0xFFFFFFFF.toInt()
        c.drawRoundRect(box, box.width() * 0.26f, box.width() * 0.26f, paint)
        val dst = RectF(l, l, l + s, l + s)
        val clip = Path().apply { addRoundRect(dst, s * 0.24f, s * 0.24f, Path.Direction.CW) }
        c.save()
        c.clipPath(clip)
        // Giữ nguyên tỉ lệ logo, căn giữa.
        val ratio = logo.width.toFloat() / logo.height
        val d = if (ratio >= 1f) RectF(dst.left, dst.centerY() - s / ratio / 2, dst.right, dst.centerY() + s / ratio / 2)
            else RectF(dst.centerX() - s * ratio / 2, dst.top, dst.centerX() + s * ratio / 2, dst.bottom)
        c.drawBitmap(logo, null, d, paint)
        c.restore()
    }

    fun decodeBitmap(src: Bitmap): String? {
        val w = src.width; val h = src.height
        val px = IntArray(w * h)
        src.getPixels(px, 0, w, 0, 0, w, h)
        val lum = RGBLuminanceSource(w, h, px)
        val hints = mapOf(DecodeHintType.POSSIBLE_FORMATS to listOf(BarcodeFormat.QR_CODE), DecodeHintType.TRY_HARDER to true)
        val reader = QRCodeReader()
        for (b in listOf(BinaryBitmap(HybridBinarizer(lum)), BinaryBitmap(GlobalHistogramBinarizer(lum)), BinaryBitmap(HybridBinarizer(lum.invert())))) {
            try { return reader.decode(b, hints).text } catch (_: Exception) { } finally { reader.reset() }
        }
        return null
    }

    fun decodeImage(ctx: Context, uri: Uri): String? {
        val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        ctx.contentResolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, bounds) }
        var sample = 1
        while (maxOf(bounds.outWidth, bounds.outHeight) / sample > 1600) sample *= 2
        val bmp = ctx.contentResolver.openInputStream(uri)?.use {
            BitmapFactory.decodeStream(it, null, BitmapFactory.Options().apply { inSampleSize = sample })
        } ?: return null
        decodeBitmap(bmp)?.let { return it }
        // Ảnh lớn đôi khi đọc được khi thu nhỏ thêm.
        if (maxOf(bmp.width, bmp.height) > 800) {
            val k = 800f / maxOf(bmp.width, bmp.height)
            val small = Bitmap.createScaledBitmap(bmp, (bmp.width * k).toInt(), (bmp.height * k).toInt(), true)
            return decodeBitmap(small)
        }
        return null
    }
}
