package com.projifylab.utilities.core

import android.content.Context
import android.content.res.ColorStateList
import android.graphics.Typeface
import android.graphics.drawable.GradientDrawable
import android.text.TextUtils
import android.util.TypedValue
import android.view.Gravity
import android.view.View
import android.view.ViewGroup
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.TextView
import androidx.core.content.ContextCompat
import com.google.android.material.button.MaterialButton
import com.projifylab.utilities.R

/** Bảng màu dùng chung (giao diện sáng duy nhất). */
object C {
    const val BG = 0xFFF3F5FC.toInt()
    const val CARD = 0xFFFFFFFF.toInt()
    const val INK = 0xFF0F1633.toInt()
    const val INK2 = 0xFF3C4566.toInt()
    const val MUTED = 0xFF5A6382.toInt()
    const val LINE = 0xFFE4E8F4.toInt()
    const val BLUE = 0xFF2B55F5.toInt()
    const val BLUE_DARK = 0xFF1C3FD0.toInt()
    const val BLUE_SOFT = 0xFFE8EDFF.toInt()
    const val PURPLE = 0xFF6E45F0.toInt()
    const val PURPLE_SOFT = 0xFFEFE9FF.toInt()
    const val GREEN = 0xFF1E8A55.toInt()
    const val GREEN_SOFT = 0xFFE3F6EC.toInt()
    const val AMBER = 0xFFB26A00.toInt()
    const val AMBER_SOFT = 0xFFFFF4DB.toInt()
    const val RED = 0xFFB42318.toInt()
    const val WHITE = 0xFFFFFFFF.toInt()
    const val FOCUS = 0xFFA9BCFF.toInt()
}

fun Context.dp(v: Int): Int = (v * resources.displayMetrics.density + 0.5f).toInt()
fun Context.dpf(v: Float): Float = v * resources.displayMetrics.density
fun View.dp(v: Int): Int = context.dp(v)

val Context.screenWidthDp: Int get() = resources.configuration.screenWidthDp

/** Màn hình rộng (tablet ngang, PC, TV) dùng thanh điều hướng bên trái. */
fun Context.isWide(): Boolean = screenWidthDp >= 840 || Device.isTv(this)

/** Lề trang theo chiều rộng màn hình. */
fun Context.pagePad(): Int = when {
    Device.isTv(this) -> dp(48)
    screenWidthDp >= 840 -> dp(32)
    screenWidthDp >= 600 -> dp(24)
    screenWidthDp < 360 -> dp(16)
    else -> dp(20)
}

/** Nội dung rộng tối đa (dp). */
fun Context.contentMaxDp(): Int = if (screenWidthDp >= 840 || Device.isTv(this)) 1040 else 720

fun roundRect(color: Int, radiusPx: Float, strokeColor: Int = 0, strokePx: Int = 0): GradientDrawable =
    GradientDrawable().apply {
        shape = GradientDrawable.RECTANGLE
        cornerRadius = radiusPx
        setColor(color)
        if (strokePx > 0) setStroke(strokePx, strokeColor)
    }

fun Context.text(
    s: CharSequence = "",
    sizeSp: Float = 14f,
    color: Int = C.INK,
    bold: Boolean = false,
    lines: Int = 1,
): TextView = TextView(this).apply {
    text = s
    setTextSize(TypedValue.COMPLEX_UNIT_SP, sizeSp)
    setTextColor(color)
    if (bold) typeface = Typeface.create("sans-serif-medium", Typeface.BOLD)
    maxLines = lines
    if (lines == 1) isSingleLine = true
    ellipsize = TextUtils.TruncateAt.END
    includeFontPadding = true
}

fun Context.icon(res: Int, tint: Int = C.INK, sizeDp: Int = 24): ImageView = ImageView(this).apply {
    setImageResource(res)
    imageTintList = ColorStateList.valueOf(tint)
    scaleType = ImageView.ScaleType.FIT_CENTER
    layoutParams = LinearLayout.LayoutParams(dp(sizeDp), dp(sizeDp))
}

/** Ô vuông bo góc chứa icon. */
fun Context.iconBox(res: Int, tint: Int, bg: Int, boxDp: Int = 44, iconDp: Int = 22, radiusDp: Int = 12): FrameLayout =
    FrameLayout(this).apply {
        background = roundRect(bg, dpf(radiusDp.toFloat()))
        layoutParams = LinearLayout.LayoutParams(dp(boxDp), dp(boxDp))
        addView(icon(res, tint, iconDp).apply {
            layoutParams = FrameLayout.LayoutParams(dp(iconDp), dp(iconDp), Gravity.CENTER)
        })
    }

fun Context.vbox(gapDp: Int = 0): LinearLayout = LinearLayout(this).apply {
    orientation = LinearLayout.VERTICAL
    if (gapDp > 0) {
        showDividers = LinearLayout.SHOW_DIVIDER_MIDDLE
        dividerDrawable = GradientDrawable().apply { setSize(1, dp(gapDp)); setColor(0) }
    }
}

fun Context.hbox(gapDp: Int = 0): LinearLayout = LinearLayout(this).apply {
    orientation = LinearLayout.HORIZONTAL
    gravity = Gravity.CENTER_VERTICAL
    isBaselineAligned = false
    if (gapDp > 0) {
        showDividers = LinearLayout.SHOW_DIVIDER_MIDDLE
        dividerDrawable = GradientDrawable().apply { setSize(dp(gapDp), 1); setColor(0) }
    }
}

fun Context.card(padDp: Int = 16): LinearLayout = vbox().apply {
    background = roundRect(C.CARD, dpf(20f))
    setPadding(dp(padDp), dp(padDp), dp(padDp), dp(padDp))
}

fun lp(w: Int = ViewGroup.LayoutParams.MATCH_PARENT, h: Int = ViewGroup.LayoutParams.WRAP_CONTENT, weight: Float = 0f) =
    LinearLayout.LayoutParams(w, h, weight)

fun LinearLayout.LayoutParams.margins(l: Int = 0, t: Int = 0, r: Int = 0, b: Int = 0) = apply { setMargins(l, t, r, b) }

const val MATCH = ViewGroup.LayoutParams.MATCH_PARENT
const val WRAP = ViewGroup.LayoutParams.WRAP_CONTENT

enum class BtnKind { PRIMARY, OUTLINE, SOFT, DANGER, PURPLE }

fun Context.button(label: String, kind: BtnKind = BtnKind.PRIMARY, onClick: (() -> Unit)? = null): MaterialButton =
    MaterialButton(this).apply {
        text = label
        isAllCaps = false
        minHeight = dp(48)
        minimumHeight = dp(48)
        insetTop = 0
        insetBottom = 0
        cornerRadius = dp(14)
        setTextSize(TypedValue.COMPLEX_UNIT_SP, 15f)
        letterSpacing = 0f
        maxLines = 1
        ellipsize = TextUtils.TruncateAt.END
        setPadding(dp(16), 0, dp(16), 0)
        when (kind) {
            BtnKind.PRIMARY -> {
                backgroundTintList = ColorStateList.valueOf(C.BLUE); setTextColor(C.WHITE)
            }
            BtnKind.PURPLE -> {
                backgroundTintList = ColorStateList.valueOf(C.PURPLE); setTextColor(C.WHITE)
            }
            BtnKind.SOFT -> {
                backgroundTintList = ColorStateList.valueOf(C.BLUE_SOFT); setTextColor(C.BLUE_DARK)
            }
            BtnKind.OUTLINE, BtnKind.DANGER -> {
                backgroundTintList = ColorStateList.valueOf(C.CARD)
                setTextColor(if (kind == BtnKind.DANGER) C.RED else C.INK)
                strokeColor = ColorStateList.valueOf(0xFFD5DBEE.toInt())
                strokeWidth = dp(1)
            }
        }
        stateListAnimator = null
        elevation = 0f
        // Viền chọn xanh nhạt khi điều khiển bằng remote.
        if (android.os.Build.VERSION.SDK_INT >= 23) {
            foreground = ContextCompat.getDrawable(context, R.drawable.bg_focus_ring)
        }
        onClick?.let { cb -> setOnClickListener { cb() } }
    }

/** Nút chỉ có icon, cao 48dp. */
fun Context.iconButton(res: Int, desc: String, tint: Int = C.INK, onClick: () -> Unit): FrameLayout =
    FrameLayout(this).apply {
        contentDescription = desc
        isFocusable = true
        isClickable = true
        background = ContextCompat.getDrawable(context, R.drawable.bg_icon_btn)
        layoutParams = LinearLayout.LayoutParams(dp(48), dp(48))
        addView(icon(res, tint, 22).apply {
            layoutParams = FrameLayout.LayoutParams(dp(22), dp(22), Gravity.CENTER)
        })
        setOnClickListener { onClick() }
    }

fun Context.progress(): ProgressBar = ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal).apply {
    progressDrawable = ContextCompat.getDrawable(context, R.drawable.progress_bar)
    max = 1000
    layoutParams = lp(MATCH, dp(6))
}

/**
 * Khung giới hạn chiều rộng nội dung và căn giữa, để màn rộng không bị kéo dài hết chiều ngang.
 */
class MaxWidthFrame(context: Context, private val maxWidthPx: Int) : FrameLayout(context) {
    override fun onMeasure(widthMeasureSpec: Int, heightMeasureSpec: Int) {
        val w = MeasureSpec.getSize(widthMeasureSpec)
        val mode = MeasureSpec.getMode(widthMeasureSpec)
        val spec = if (mode != MeasureSpec.UNSPECIFIED && w > maxWidthPx) {
            MeasureSpec.makeMeasureSpec(maxWidthPx, MeasureSpec.EXACTLY)
        } else widthMeasureSpec
        super.onMeasure(spec, heightMeasureSpec)
        if (mode != MeasureSpec.UNSPECIFIED && w > maxWidthPx) {
            setMeasuredDimension(w, measuredHeight)
        }
    }

    override fun onLayout(changed: Boolean, left: Int, top: Int, right: Int, bottom: Int) {
        val total = right - left
        val inner = minOf(total, maxWidthPx)
        val offset = (total - inner) / 2
        for (i in 0 until childCount) {
            val c = getChildAt(i)
            c.layout(offset, 0, offset + inner, c.measuredHeight)
        }
    }
}

/** Logo app (logo gốc) bo góc đồng bộ với ô icon tiện ích. */
fun Context.appLogo(sizeDp: Int): ImageView = ImageView(this).apply {
    setImageResource(R.drawable.app_icon_full)
    scaleType = ImageView.ScaleType.CENTER_CROP
    background = roundRect(C.CARD, dpf(sizeDp * 0.31f))
    clipToOutline = true
    outlineProvider = android.view.ViewOutlineProvider.BACKGROUND
    contentDescription = "Utilities"
    layoutParams = LinearLayout.LayoutParams(dp(sizeDp), dp(sizeDp))
}

/** Nút trên topbar: nền trong suốt, viền chọn xanh nhạt khi dùng remote. */
fun Context.barButton(res: Int, desc: String, tint: Int = C.INK, active: Boolean = false, onClick: (View) -> Unit): FrameLayout =
    FrameLayout(this).apply {
        contentDescription = desc
        isFocusable = true
        isClickable = true
        background = if (active) roundRect(C.BLUE_SOFT, dpf(14f)) else ContextCompat.getDrawable(context, R.drawable.bg_row)
        layoutParams = LinearLayout.LayoutParams(dp(48), dp(48))
        addView(icon(res, if (active) C.BLUE else tint, 22).apply {
            layoutParams = FrameLayout.LayoutParams(dp(22), dp(22), Gravity.CENTER)
        })
        setOnClickListener { onClick(it) }
    }

/** Nút Quét QR nền xanh, luôn ở bên phải topbar. */
fun Context.scanButton(): FrameLayout = FrameLayout(this).apply {
    contentDescription = tr("Quét QR")
    isFocusable = true
    isClickable = true
    val tv = Device.isTv(context)
    val s = dp(if (tv) 48 else 44)
    layoutParams = LinearLayout.LayoutParams(s, s).apply { leftMargin = dp(4); rightMargin = dp(2) }
    background = android.graphics.drawable.RippleDrawable(
        android.content.res.ColorStateList.valueOf(C.BLUE_DARK),
        roundRect(C.BLUE, dpf(14f)), roundRect(C.BLUE, dpf(14f)))
    addView(icon(R.drawable.ic_scan, C.WHITE, 22).apply {
        layoutParams = FrameLayout.LayoutParams(dp(22), dp(22), Gravity.CENTER)
    })
    setOnClickListener { com.projifylab.utilities.transfer.ScanActivity.open(context) }
}

/** Một mục trong menu ⋮ của topbar. */
class BarMenu(val label: String, val action: () -> Unit)

fun Context.showMenu(anchor: View, items: List<BarMenu>) {
    val pm = android.widget.PopupMenu(this, anchor, Gravity.END)
    items.forEachIndexed { i, m -> pm.menu.add(0, i, i, m.label) }
    pm.setOnMenuItemClickListener { items.getOrNull(it.itemId)?.action?.invoke(); true }
    pm.show()
}

/**
 * Topbar chuẩn cho mọi màn hình: cao 64dp, nền trắng.
 * Tab chính: logo + tiêu đề. Màn hình con: nút quay lại + tiêu đề.
 * Bên phải luôn có 1 nút thao tác chính và menu ⋮.
 */
fun Context.appBar(
    title: String,
    onBack: (() -> Unit)?,
    primary: View?,
    menu: List<BarMenu>,
    middle: View? = null,
    scan: Boolean = true,
): LinearLayout = LinearLayout(this).apply {
    orientation = LinearLayout.HORIZONTAL
    gravity = Gravity.CENTER_VERTICAL
    setBackgroundColor(C.CARD)
    val tv = Device.isTv(context)
    val pad = pagePad()
    minimumHeight = dp(if (tv) 76 else 64)
    setPadding(if (onBack != null) pad - dp(12) else pad, dp(8), pad - dp(12), dp(8))
    if (onBack != null) {
        addView(barButton(R.drawable.ic_back, tr("Quay lại")) { onBack() })
    } else {
        addView(appLogo(if (tv) 44 else 36).apply {
            (layoutParams as LinearLayout.LayoutParams).rightMargin = dp(12)
        })
    }
    if (middle != null) {
        addView(middle, LinearLayout.LayoutParams(0, dp(if (tv) 52 else 46), 1f).apply { leftMargin = dp(4); rightMargin = dp(4) })
    } else {
        addView(text(title, if (tv) 24f else 20f, C.INK, bold = true), LinearLayout.LayoutParams(0, WRAP, 1f).apply {
            if (onBack != null) leftMargin = dp(4)
        })
    }
    primary?.let { addView(it) }
    if (scan && Device.hasCameraHw(context)) addView(scanButton())
    val more = barButton(R.drawable.ic_more, "Menu") {}
    more.setOnClickListener { v -> showMenu(v, menu) }
    if (menu.isEmpty()) more.visibility = View.INVISIBLE
    addView(more)
}

/** Đường kẻ dưới topbar. */
fun Context.barLine(): View = View(this).apply { setBackgroundColor(C.LINE) }

/** Xếp các ô thành lưới `span` cột, mọi ô trong hàng cao bằng nhau. */
fun Context.gridOf(cells: List<View>, span: Int, gapPx: Int): LinearLayout {
    val wrap = vbox()
    cells.chunked(span).forEachIndexed { r, row ->
        val line = EqualRow(this)
        for (i in 0 until span) {
            val v = if (i < row.size) row[i] else View(this)
            line.addView(v, cellLp(if (i > 0) gapPx else 0))
        }
        wrap.addView(line, lp(MATCH, WRAP).margins(t = if (r > 0) gapPx else 0))
    }
    return wrap
}

/** Bọc nội dung cuộn: lề trang + giới hạn chiều rộng. */
fun Context.scrollPage(content: View): android.widget.ScrollView =
    android.widget.ScrollView(this).apply {
        isFillViewport = true
        clipToPadding = false
        val frame = MaxWidthFrame(context, dp(contentMaxDp()))
        val pad = pagePad()
        content.setPadding(pad, dp(16), pad, dp(24))
        frame.addView(content, FrameLayout.LayoutParams(MATCH, WRAP))
        addView(frame, FrameLayout.LayoutParams(MATCH, WRAP))
    }

/**
 * Hàng chia cột đều: các ô cao bằng ô cao nhất trong hàng, không bị kéo giãn theo màn hình.
 */
class EqualRow(context: Context) : LinearLayout(context) {
    init {
        orientation = HORIZONTAL
        isBaselineAligned = false
    }

    override fun onMeasure(widthMeasureSpec: Int, heightMeasureSpec: Int) {
        val wrap = MeasureSpec.makeMeasureSpec(MeasureSpec.getSize(heightMeasureSpec), MeasureSpec.UNSPECIFIED)
        super.onMeasure(widthMeasureSpec, wrap)
        var max = 0
        for (i in 0 until childCount) {
            val c = getChildAt(i)
            if (c.visibility != GONE) max = maxOf(max, c.measuredHeight)
        }
        val exact = MeasureSpec.makeMeasureSpec(max, MeasureSpec.EXACTLY)
        for (i in 0 until childCount) {
            val c = getChildAt(i)
            if (c.visibility != GONE && c.measuredHeight != max) {
                c.measure(MeasureSpec.makeMeasureSpec(c.measuredWidth, MeasureSpec.EXACTLY), exact)
            }
        }
        setMeasuredDimension(measuredWidth, max + paddingTop + paddingBottom)
    }
}

/** Ô trong EqualRow: chiếm 1 phần chiều ngang, cao theo nội dung. */
fun cellLp(leftMarginPx: Int = 0) = LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f).apply { leftMargin = leftMarginPx }
