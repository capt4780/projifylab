package com.projifylab.utilities.qr

import android.content.Context
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.text.InputType
import android.view.Gravity
import android.view.View
import android.widget.EditText
import android.widget.ImageView
import android.widget.LinearLayout
import com.projifylab.utilities.R
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.icon
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox

object QrUi {

    fun typeIcon(t: QrType): Int = when (t) {
        QrType.LINK -> R.drawable.ic_link
        QrType.WIFI -> R.drawable.ic_wifi
        QrType.BANK -> R.drawable.ic_bank
        QrType.TEXT -> R.drawable.ic_text
        QrType.VCARD -> R.drawable.ic_contact
        QrType.SOCIAL -> R.drawable.ic_social
    }

    fun typeColors(t: QrType): Pair<Int, Int> = when (t) {
        QrType.LINK, QrType.TEXT -> C.BLUE to C.BLUE_SOFT
        QrType.WIFI, QrType.VCARD -> C.PURPLE to C.PURPLE_SOFT
        QrType.BANK -> C.GREEN to C.GREEN_SOFT
        QrType.SOCIAL -> C.BLUE to C.BLUE_SOFT
    }

    /** Ô nhập có nhãn phía trên, không có chữ gợi ý. */
    fun field(ctx: Context, label: String, value: String?, type: Int = InputType.TYPE_CLASS_TEXT, lines: Int = 1, trailing: View? = null): Pair<View, EditText> {
        val tv = Device.isTv(ctx)
        val box = ctx.vbox()
        box.addView(ctx.text(label, 13f, C.INK2, bold = true), lp(MATCH, WRAP).margins(b = ctx.dp(6)))
        val et = EditText(ctx).apply {
            setText(value.orEmpty())
            hint = ""
            inputType = type or (if (lines > 1) InputType.TYPE_TEXT_FLAG_MULTI_LINE else 0)
            if (lines > 1) { minLines = lines; maxLines = lines + 4; gravity = Gravity.TOP or Gravity.START } else setSingleLine()
            textSize = if (tv) 18f else 16f
            setTextColor(C.INK)
            background = roundRect(C.BG, ctx.dpf(14f))
            setPadding(ctx.dp(14), ctx.dp(12), ctx.dp(14), ctx.dp(12))
            minHeight = ctx.dp(if (tv) 56 else 52)
        }
        if (trailing == null) box.addView(et, lp(MATCH, WRAP))
        else box.addView(ctx.hbox(8).apply {
            addView(et, lp(0, WRAP, 1f))
            addView(trailing)
        }, lp(MATCH, WRAP))
        return box to et
    }

    /** Nút chọn dạng viên. */
    fun chip(ctx: Context, label: String, selected: Boolean, dot: Int? = null, onClick: () -> Unit): View =
        ctx.hbox(8).apply {
            gravity = Gravity.CENTER
            isFocusable = true
            isClickable = true
            minimumHeight = ctx.dp(44)
            setPadding(ctx.dp(12), 0, ctx.dp(12), 0)
            background = if (selected) roundRect(C.BLUE_SOFT, ctx.dpf(14f), C.BLUE, ctx.dp(2))
                else roundRect(C.CARD, ctx.dpf(14f), C.LINE, ctx.dp(1))
            if (dot != null) addView(View(ctx).apply { background = roundRect(dot, ctx.dpf(6f)) }, lp(ctx.dp(12), ctx.dp(12)))
            addView(ctx.text(label, 14f, if (selected) C.BLUE_DARK else C.INK, bold = true))
            setOnClickListener { onClick() }
        }

    fun logo(ctx: Context, mode: String): Bitmap? = try {
        when (mode) {
            "none" -> null
            "custom" -> QrStore.logoFile(ctx).takeIf { it.exists() }?.let { BitmapFactory.decodeFile(it.absolutePath) }
                ?: BitmapFactory.decodeResource(ctx.resources, R.drawable.app_icon_full)
            else -> BitmapFactory.decodeResource(ctx.resources, R.drawable.app_icon_full)
        }
    } catch (_: Throwable) { null }

    /** Ảnh thu nhỏ của mã, vẽ ở luồng nền. */
    fun thumb(ctx: Context, e: QrEntry, sizeDp: Int): View {
        val img = ImageView(ctx).apply {
            background = roundRect(C.WHITE, ctx.dpf(10f), C.LINE, ctx.dp(1))
            setPadding(ctx.dp(3), ctx.dp(3), ctx.dp(3), ctx.dp(3))
            layoutParams = LinearLayout.LayoutParams(ctx.dp(sizeDp), ctx.dp(sizeDp))
        }
        val px = ctx.dp(sizeDp) * 2
        Thread {
            val b = try { QrCodec.encode(e.payload, px, e.color, null) } catch (_: Throwable) { null }
            img.post { if (b != null) img.setImageBitmap(b) }
        }.start()
        return img
    }

    fun rowIcon(ctx: Context, res: Int): View = ctx.icon(res, C.MUTED, 20)
}
