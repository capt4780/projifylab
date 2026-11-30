package com.projifylab.utilities.ui

import com.projifylab.utilities.core.tr

import android.annotation.SuppressLint
import android.app.DownloadManager
import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Paint
import android.graphics.Path
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Environment
import android.os.SystemClock
import android.view.Gravity
import android.view.KeyEvent
import android.view.MotionEvent
import android.view.View
import android.view.inputmethod.EditorInfo
import android.view.inputmethod.InputMethodManager
import android.webkit.CookieManager
import android.webkit.URLUtil
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.EditText
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.PopupMenu
import android.widget.ProgressBar
import android.widget.Toast
import androidx.activity.OnBackPressedCallback
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import com.projifylab.utilities.R
import com.projifylab.utilities.core.BarMenu
import com.projifylab.utilities.core.Bookmark
import com.projifylab.utilities.core.appBar
import com.projifylab.utilities.core.appLogo
import com.projifylab.utilities.core.barButton
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.MaxWidthFrame
import com.projifylab.utilities.core.Repo
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.contentMaxDp
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.iconBox
import com.projifylab.utilities.core.iconButton
import com.projifylab.utilities.core.isWide
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.pagePad
import com.projifylab.utilities.core.progress
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.screenWidthDp
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox
import com.projifylab.utilities.download.Downloader
import org.json.JSONArray

/** Trình duyệt gọn nhẹ chạy ngay trong app (dùng nhân WebView của máy). */
class BrowserActivity : AppCompatActivity() {

    private lateinit var web: WebView
    private lateinit var address: EditText
    private lateinit var loadBar: ProgressBar
    private lateinit var start: View
    private lateinit var cursor: CursorView
    private var appTitle: String? = null
    private var desktop = false
    private var cursorBtn: FrameLayout? = null
    private var cursorOn = false
    private var fileCallback: ValueCallback<Array<Uri>>? = null
    private lateinit var mobileUa: String

    private val pickFiles = registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { res ->
        val uris = WebChromeClient.FileChooserParams.parseResult(res.resultCode, res.data)
        fileCallback?.onReceiveValue(uris)
        fileCallback = null
    }

    @SuppressLint("SetJavaScriptEnabled")
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        appTitle = intent.getStringExtra(EXTRA_APP_TITLE)
        val startUrl = intent.getStringExtra(EXTRA_URL)
        val tv = Device.isTv(this)
        val wide = isWide()

        web = try {
            WebView(this).apply { id = R.id.pl_webview }
        } catch (e: Exception) {
            Toast.makeText(this, tr("Máy chưa có Android System WebView. Hãy cài hoặc cập nhật WebView."), Toast.LENGTH_LONG).show()
            finish()
            return
        }
        mobileUa = web.settings.userAgentString
        with(web.settings) {
            javaScriptEnabled = true
            domStorageEnabled = true
            @Suppress("DEPRECATION")
            databaseEnabled = true
            loadWithOverviewMode = true
            useWideViewPort = true
            builtInZoomControls = true
            displayZoomControls = false
            setSupportZoom(true)
            mediaPlaybackRequiresUserGesture = false
            mixedContentMode = WebSettings.MIXED_CONTENT_COMPATIBILITY_MODE
            allowFileAccess = false
            textZoom = 100
        }
        CookieManager.getInstance().setAcceptThirdPartyCookies(web, true)
        web.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean = handleScheme(request.url.toString())

            @Deprecated("Deprecated in Java")
            override fun shouldOverrideUrlLoading(view: WebView, url: String): Boolean = handleScheme(url)

            override fun onPageStarted(view: WebView, url: String, favicon: Bitmap?) {
                if (!address.hasFocus()) address.setText(url)
                loadBar.visibility = View.VISIBLE
            }

            override fun onPageFinished(view: WebView, url: String) {
                loadBar.visibility = View.GONE
                if (!address.hasFocus()) address.setText(url)
                if (appTitle == null && url.startsWith("http")) remember(url, view.title ?: url)
            }
        }
        web.webChromeClient = object : WebChromeClient() {
            override fun onProgressChanged(view: WebView, newProgress: Int) {
                loadBar.progress = newProgress * 10
            }

            override fun onShowFileChooser(webView: WebView, callback: ValueCallback<Array<Uri>>, params: FileChooserParams): Boolean {
                fileCallback?.onReceiveValue(null)
                fileCallback = callback
                return try {
                    pickFiles.launch(params.createIntent())
                    true
                } catch (e: Exception) {
                    fileCallback = null
                    false
                }
            }
        }
        web.setDownloadListener { url, ua, disposition, mime, _ -> download(url, ua, disposition, mime) }

        address = EditText(this).apply {
            hint = ""
            contentDescription = tr("Địa chỉ web")
            setCompoundDrawablesWithIntrinsicBounds(R.drawable.ic_search, 0, 0, 0)
            compoundDrawablePadding = dp(10)
            if (android.os.Build.VERSION.SDK_INT >= 23) compoundDrawableTintList = android.content.res.ColorStateList.valueOf(C.MUTED)
            setSingleLine()
            textSize = if (tv) 18f else 15f
            setTextColor(C.INK)
            setHintTextColor(C.MUTED)
            background = roundRect(C.BG, dpf(14f))
            setPadding(dp(14), 0, dp(14), 0)
            imeOptions = EditorInfo.IME_ACTION_GO
            inputType = android.text.InputType.TYPE_TEXT_VARIATION_URI or android.text.InputType.TYPE_CLASS_TEXT
            setSelectAllOnFocus(true)
            setOnEditorActionListener { _, id, ev ->
                if (id == EditorInfo.IME_ACTION_GO || id == EditorInfo.IME_ACTION_DONE || ev?.keyCode == KeyEvent.KEYCODE_ENTER) {
                    go(text.toString()); true
                } else false
            }
        }
        cursorBtn = if (tv) barButton(R.drawable.ic_cursor, tr("Chuột ảo")) { setCursor(!cursorOn) } else null
        val top = if (appTitle != null) {
            appBar(appTitle ?: "", { finish() },
                barButton(R.drawable.ic_refresh, tr("Tải lại")) { web.reload() },
                listOf(BarMenu(tr("Mở bằng trình duyệt khác")) {
                    web.url?.let { Device.safeStart(this, Intent(Intent.ACTION_VIEW, Uri.parse(it))) }
                }))
        } else {
            val items = mutableListOf<BarMenu>()
            if (wide) {
                items += BarMenu(tr("Lùi")) { if (web.canGoBack()) web.goBack() }
                items += BarMenu(tr("Tiến")) { if (web.canGoForward()) web.goForward() }
                items += BarMenu(tr("Tải lại")) { web.reload() }
            }
            items += BarMenu(tr("Trang đầu")) { showStart() }
            items += BarMenu(tr("Bật / tắt chế độ máy tính")) { toggleDesktop() }
            if (!tv) items += BarMenu(tr("Bật / tắt chuột ảo")) { setCursor(!cursorOn) }
            items += BarMenu(tr("Mở bằng trình duyệt khác")) {
                web.url?.let { Device.safeStart(this, Intent(Intent.ACTION_VIEW, Uri.parse(it))) }
            }
            appBar("", { finish() }, cursorBtn, items, middle = address)
        }

        loadBar = progress().apply { visibility = View.GONE }

        val frame = FrameLayout(this)
        frame.addView(web, FrameLayout.LayoutParams(MATCH, MATCH))
        start = buildStart()
        frame.addView(start, FrameLayout.LayoutParams(MATCH, MATCH))
        cursor = CursorView(this).apply { visibility = View.GONE }
        frame.addView(cursor, FrameLayout.LayoutParams(MATCH, MATCH))

        val root = vbox().apply { setBackgroundColor(C.BG) }
        root.addView(top, lp(MATCH, WRAP))
        root.addView(loadBar, lp(MATCH, dp(3)))
        root.addView(View(this).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
        root.addView(frame, lp(MATCH, 0, 1f))
        if (!wide && appTitle == null) {
            val bar = LinearLayout(this).apply {
                orientation = LinearLayout.HORIZONTAL
                setBackgroundColor(C.CARD)
                setPadding(dp(8), dp(6), dp(8), dp(6))
            }
            listOf(
                Triple(R.drawable.ic_back, tr("Lùi")) { if (web.canGoBack()) web.goBack() },
                Triple(R.drawable.ic_forward, tr("Tiến")) { if (web.canGoForward()) web.goForward() },
                Triple(R.drawable.ic_home, tr("Trang đầu")) { showStart() },
                Triple(R.drawable.ic_refresh, tr("Tải lại")) { web.reload() },
                Triple(R.drawable.ic_desktop, tr("Chế độ máy tính")) { toggleDesktop() },
            ).forEach { (ic, d, cb) ->
                val b = iconButton(ic, d) { cb() }
                b.background = ContextCompat.getDrawable(this, R.drawable.bg_row)
                bar.addView(b, LinearLayout.LayoutParams(0, dp(48), 1f))
            }
            root.addView(View(this).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
            root.addView(bar, lp(MATCH, WRAP))
        }
        setContentView(com.projifylab.utilities.core.Nav.wrap(this, root, "browser"))

        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                when {
                    start.visibility != View.VISIBLE && web.canGoBack() -> web.goBack()
                    start.visibility != View.VISIBLE && appTitle == null -> showStart()
                    else -> finish()
                }
            }
        })

        if (tv) setCursor(true)
        if (!startUrl.isNullOrBlank()) go(startUrl) else showStart()
    }

    override fun onDestroy() {
        if (::web.isInitialized) try { web.destroy() } catch (_: Exception) {}
        super.onDestroy()
    }

    override fun onPause() {
        super.onPause()
        if (::web.isInitialized) web.onPause()
    }

    override fun onResume() {
        super.onResume()
        if (::web.isInitialized) web.onResume()
    }

    /* ---------------- Điều hướng ---------------- */

    private fun go(input: String) {
        val s = input.trim()
        if (s.isEmpty()) return
        val url = when {
            s.startsWith("http://") || s.startsWith("https://") -> s
            !s.contains(' ') && s.contains('.') -> "https://$s"
            else -> "https://www.google.com/search?q=" + Uri.encode(s)
        }
        start.visibility = View.GONE
        web.visibility = View.VISIBLE
        web.loadUrl(url)
        address.clearFocus()
        (getSystemService(Context.INPUT_METHOD_SERVICE) as? InputMethodManager)?.hideSoftInputFromWindow(address.windowToken, 0)
        web.requestFocus()
        if (cursorOn) cursor.visibility = View.VISIBLE
    }

    private fun showStart() {
        if (appTitle != null) return
        (start as? FrameLayout)?.let { s ->
            s.removeAllViews()
            s.addView(buildStartContent())
        }
        start.visibility = View.VISIBLE
        cursor.visibility = View.GONE
        address.setText("")
    }

    private fun handleScheme(url: String): Boolean {
        if (url.startsWith("http://") || url.startsWith("https://")) return false
        try {
            val i = if (url.startsWith("intent:")) Intent.parseUri(url, Intent.URI_INTENT_SCHEME) else Intent(Intent.ACTION_VIEW, Uri.parse(url))
            startActivity(i)
        } catch (_: Exception) {
        }
        return true
    }

    private fun toggleDesktop() {
        desktop = !desktop
        web.settings.userAgentString = if (desktop) DESKTOP_UA else mobileUa
        web.settings.useWideViewPort = true
        web.settings.loadWithOverviewMode = true
        Toast.makeText(this, if (desktop) tr("Chế độ máy tính: BẬT") else tr("Chế độ máy tính: TẮT"), Toast.LENGTH_SHORT).show()
        if (start.visibility != View.VISIBLE) web.reload()
    }

    private fun download(url: String, ua: String?, disposition: String?, mime: String?) {
        val name = URLUtil.guessFileName(url, disposition, mime)
        if (name.endsWith(".apk", true) || mime == "application/vnd.android.package-archive") {
            Device.requestNotify(this)
            Downloader.start(this, "web-" + name.hashCode().toString(), name.removeSuffix(".apk"), url, autoInstall = true)
            Toast.makeText(this, tr("Đang tải $name"), Toast.LENGTH_SHORT).show()
            return
        }
        try {
            val req = DownloadManager.Request(Uri.parse(url)).apply {
                setMimeType(mime)
                addRequestHeader("User-Agent", ua)
                CookieManager.getInstance().getCookie(url)?.let { addRequestHeader("Cookie", it) }
                setTitle(name)
                setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
                setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, name)
            }
            (getSystemService(Context.DOWNLOAD_SERVICE) as DownloadManager).enqueue(req)
            Toast.makeText(this, tr("Đang tải $name"), Toast.LENGTH_SHORT).show()
        } catch (e: Exception) {
            Device.safeStart(this, Intent(Intent.ACTION_VIEW, Uri.parse(url)))
        }
    }

    /* ---------------- Trang đầu ---------------- */

    private fun buildStart(): View = FrameLayout(this).apply {
        setBackgroundColor(C.BG)
        addView(buildStartContent())
    }

    private fun buildStartContent(): View {
        val tv = Device.isTv(this)
        val content = vbox()
        val pad = pagePad()
        content.setPadding(pad, dp(24), pad, dp(24))
        content.addView(text(tr("Trang đã ghim"), if (tv) 20f else 16f, C.INK, bold = true), lp().margins(b = dp(14)))

        val fixed = listOf(Bookmark("ProjifyLab", "https://projifylab.com/"), Bookmark("Google", "https://www.google.com/"))
        val fixedHosts = fixed.map { (Uri.parse(it.url).host ?: "").removePrefix("www.") }
        val pins = fixed + Repo.manifest.bookmarks.filter { b ->
            (Uri.parse(b.url).host ?: "").removePrefix("www.") !in fixedHosts
        }
        val span = when {
            tv -> 5
            screenWidthDp >= 840 -> 6
            screenWidthDp >= 600 -> 5
            else -> 4
        }
        val gap = dp(if (tv) 20 else 10)
        pins.chunked(span).forEachIndexed { r, row ->
            val line = com.projifylab.utilities.core.EqualRow(this)
            for (i in 0 until span) {
                val v: View = if (i < row.size) pin(row[i], tv) else View(this)
                line.addView(v, com.projifylab.utilities.core.cellLp(if (i > 0) gap else 0))
            }
            content.addView(line, lp().margins(t = if (r > 0) gap else 0))
        }

        val recent = recents()
        if (recent.isNotEmpty()) {
            content.addView(text(tr("Gần đây"), if (tv) 20f else 16f, C.INK, bold = true), lp().margins(t = dp(28), b = dp(12)))
            val list = vbox().apply { background = roundRect(C.CARD, dpf(20f)); setPadding(dp(6), dp(6), dp(6), dp(6)) }
            recent.take(8).forEach { (title, url) ->
                list.addView(hbox(12).apply {
                    background = ContextCompat.getDrawable(context, R.drawable.bg_row)
                    setPadding(dp(12), dp(10), dp(12), dp(10))
                    minimumHeight = dp(56)
                    isFocusable = true; isClickable = true
                    addView(context.iconBox(R.drawable.ic_history, C.MUTED, C.BG, 36, 18, 10))
                    val col = vbox()
                    col.addView(text(title, 14f, C.INK, bold = true))
                    col.addView(text(url, 12f, C.MUTED))
                    addView(col, lp(0, WRAP, 1f))
                    setOnClickListener { go(url) }
                })
            }
            content.addView(list)
        }

        val scroll = android.widget.ScrollView(this).apply { isFillViewport = true }
        val frame = MaxWidthFrame(this, dp(contentMaxDp()))
        frame.addView(content, FrameLayout.LayoutParams(MATCH, WRAP))
        scroll.addView(frame, FrameLayout.LayoutParams(MATCH, WRAP))
        return scroll
    }

    private fun pin(b: Bookmark, tv: Boolean): View {
        val box = if (tv) 64 else 56
        return vbox().apply {
            gravity = Gravity.CENTER_HORIZONTAL
            background = ContextCompat.getDrawable(context, R.drawable.bg_tile)
            setPadding(dp(4), dp(12), dp(4), dp(10))
            isFocusable = true; isClickable = true
            contentDescription = b.title
            val host = Uri.parse(b.url).host ?: ""
            if (host.contains("projifylab")) {
                addView(appLogo(box))
            } else {
                val letter = (b.title.firstOrNull { it.isLetterOrDigit() } ?: '•').uppercaseChar().toString()
                addView(text(letter, if (tv) 26f else 22f, C.BLUE, bold = true).apply {
                    gravity = Gravity.CENTER
                    background = roundRect(C.BLUE_SOFT, dpf(box * 0.31f))
                }, LinearLayout.LayoutParams(dp(box), dp(box)))
            }
            addView(text(b.title, if (tv) 15f else 12f, C.INK, bold = true).apply { gravity = Gravity.CENTER }, lp().margins(t = dp(8)))
            setOnClickListener { go(b.url) }
        }
    }

    private fun recents(): List<Pair<String, String>> {
        val raw = getSharedPreferences("browser", MODE_PRIVATE).getString("recent", "[]") ?: "[]"
        return try {
            val a = JSONArray(raw)
            (0 until a.length()).mapNotNull { i ->
                a.optJSONObject(i)?.let { it.optString("t") to it.optString("u") }
            }.filter { it.second.isNotBlank() }
        } catch (_: Exception) {
            emptyList()
        }
    }

    private fun remember(url: String, title: String) {
        val list = recents().filter { it.second != url }.toMutableList()
        list.add(0, title to url)
        val a = JSONArray()
        list.take(20).forEach { (t, u) -> a.put(org.json.JSONObject().put("t", t).put("u", u)) }
        getSharedPreferences("browser", MODE_PRIVATE).edit().putString("recent", a.toString()).apply()
    }

    /* ---------------- Chuột ảo (TV / remote) ---------------- */

    private fun setCursor(on: Boolean) {
        cursorOn = on
        cursorBtn?.let { b ->
            b.background = if (on) roundRect(C.BLUE_SOFT, dpf(14f)) else ContextCompat.getDrawable(this, R.drawable.bg_row)
            (b.getChildAt(0) as? ImageView)?.imageTintList = android.content.res.ColorStateList.valueOf(if (on) C.BLUE else C.INK)
            b.contentDescription = if (on) tr("Chuột ảo: đang bật") else tr("Chuột ảo: đang tắt")
        }
        cursor.visibility = if (on && start.visibility != View.VISIBLE) View.VISIBLE else View.GONE
        if (on) cursor.post { cursor.center() }
    }

    override fun dispatchKeyEvent(event: KeyEvent): Boolean {
        if (!::cursor.isInitialized) return super.dispatchKeyEvent(event)
        val active = cursorOn && start.visibility != View.VISIBLE && !address.hasFocus()
        if (active) {
            cursor.visibility = View.VISIBLE
            val step = dp(if (event.repeatCount > 3) 36 else 18)
            val down = event.action == KeyEvent.ACTION_DOWN
            when (event.keyCode) {
                KeyEvent.KEYCODE_DPAD_LEFT -> { if (down) moveCursor(-step, 0); return true }
                KeyEvent.KEYCODE_DPAD_RIGHT -> { if (down) moveCursor(step, 0); return true }
                KeyEvent.KEYCODE_DPAD_UP -> {
                    if (down) {
                        if (cursor.y0 <= dp(4) && !web.canScrollVertically(-1)) {
                            address.requestFocus(); return true
                        }
                        moveCursor(0, -step)
                    }
                    return true
                }
                KeyEvent.KEYCODE_DPAD_DOWN -> { if (down) moveCursor(0, step); return true }
                KeyEvent.KEYCODE_DPAD_CENTER, KeyEvent.KEYCODE_ENTER, KeyEvent.KEYCODE_NUMPAD_ENTER -> {
                    if (down && event.repeatCount == 0) click()
                    return true
                }
            }
        }
        return super.dispatchKeyEvent(event)
    }

    private fun moveCursor(dx: Int, dy: Int) {
        val edge = dp(24)
        var nx = cursor.x0 + dx
        var ny = cursor.y0 + dy
        if (ny > cursor.height - edge) { web.scrollBy(0, dy); ny = cursor.height - edge }
        if (ny < edge && dy < 0 && web.canScrollVertically(-1)) { web.scrollBy(0, dy); ny = edge }
        if (nx < 0) nx = 0
        if (nx > cursor.width - 1) nx = cursor.width - 1
        if (ny < 0) ny = 0
        cursor.moveTo(nx, ny)
    }

    private fun click() {
        val x = cursor.x0.toFloat()
        val y = cursor.y0.toFloat()
        val t = SystemClock.uptimeMillis()
        val d = MotionEvent.obtain(t, t, MotionEvent.ACTION_DOWN, x, y, 0)
        val u = MotionEvent.obtain(t, t + 60, MotionEvent.ACTION_UP, x, y, 0)
        web.dispatchTouchEvent(d)
        web.dispatchTouchEvent(u)
        d.recycle(); u.recycle()
    }

    class CursorView(ctx: Context) : View(ctx) {
        var x0 = 0; private set
        var y0 = 0; private set
        private val fill = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = Color.WHITE; style = Paint.Style.FILL }
        private val stroke = Paint(Paint.ANTI_ALIAS_FLAG).apply {
            color = C.INK; style = Paint.Style.STROKE; strokeWidth = ctx.dpf(1.6f); strokeJoin = Paint.Join.ROUND
        }
        private val path = Path()

        fun center() { moveTo(width / 2, height / 2) }
        fun moveTo(x: Int, y: Int) { x0 = x; y0 = y; invalidate() }

        override fun onDraw(canvas: Canvas) {
            val s = context.dpf(1.4f)
            path.reset()
            path.moveTo(x0.toFloat(), y0.toFloat())
            path.lineTo(x0 + 15 * s, y0 + 11 * s)
            path.lineTo(x0 + 8.5f * s, y0 + 12.2f * s)
            path.lineTo(x0 + 12 * s, y0 + 19 * s)
            path.lineTo(x0 + 9 * s, y0 + 20.4f * s)
            path.lineTo(x0 + 5.5f * s, y0 + 13.6f * s)
            path.lineTo(x0.toFloat(), y0 + 17 * s)
            path.close()
            canvas.drawPath(path, fill)
            canvas.drawPath(path, stroke)
        }
    }

    companion object {
        const val EXTRA_URL = "url"
        const val EXTRA_APP_TITLE = "app_title"
        private const val DESKTOP_UA =
            "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36"
    }
}
