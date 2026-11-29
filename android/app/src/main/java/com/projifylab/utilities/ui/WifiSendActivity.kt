package com.projifylab.utilities.ui

import android.graphics.Bitmap
import android.graphics.Color
import android.os.Build
import android.os.Bundle
import android.os.Environment
import android.os.Handler
import android.os.Looper
import android.view.Gravity
import android.view.View
import android.view.WindowManager
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.TextView
import androidx.appcompat.app.AppCompatActivity
import com.google.zxing.BarcodeFormat
import com.google.zxing.EncodeHintType
import com.google.zxing.qrcode.QRCodeWriter
import com.google.zxing.qrcode.decoder.ErrorCorrectionLevel
import com.projifylab.utilities.R
import com.projifylab.utilities.core.BtnKind
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.Fmt
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.appBar
import com.projifylab.utilities.core.button
import com.projifylab.utilities.core.card
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.hbox
import com.projifylab.utilities.core.iconBox
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.progress
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.screenWidthDp
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox
import fi.iki.elonen.NanoHTTPD
import java.io.File
import java.io.FileOutputStream
import java.net.Inet4Address
import java.net.NetworkInterface
import java.net.URLDecoder

/**
 * Gửi file qua Wi-Fi: máy này hiện mã QR, điện thoại quét rồi chọn file để gửi.
 * Điện thoại không cần cài app, chỉ cần trình duyệt và dùng chung mạng.
 */
class WifiSendActivity : AppCompatActivity() {

    private class Item(val name: String, var size: Long, var done: Long = 0, var finished: Boolean = false, var failed: Boolean = false)

    private var server: Server? = null
    private var url: String? = null
    private lateinit var body: LinearLayout
    private lateinit var listBox: LinearLayout
    private lateinit var countText: TextView
    private val items = mutableListOf<Item>()
    private val rows = mutableMapOf<Item, Pair<ProgressBar, TextView>>()
    private val main = Handler(Looper.getMainLooper())
    private var sender: String = ""
    private lateinit var saveDir: File

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        saveDir = pickSaveDir()
        val page = vbox().apply { setBackgroundColor(C.BG) }
        page.addView(appBar("Gửi file qua Wi-Fi", { finish() }), lp(MATCH, WRAP))
        page.addView(View(this).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
        body = vbox()
        page.addView(scrollPage(body), lp(MATCH, 0, 1f))
        setContentView(page)
        startServer()
        render()
    }

    override fun onDestroy() {
        try { server?.stop() } catch (_: Exception) {}
        server = null
        super.onDestroy()
    }

    private fun pickSaveDir(): File {
        val pub = File(Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_DOWNLOADS), "ProjifyLab")
        try {
            pub.mkdirs()
            val probe = File(pub, ".probe")
            if (probe.createNewFile() || probe.exists()) {
                probe.delete()
                return pub
            }
        } catch (_: Exception) {
        }
        return File(getExternalFilesDir(Environment.DIRECTORY_DOWNLOADS) ?: filesDir, "ProjifyLab").apply { mkdirs() }
    }

    private fun localIp(): String? {
        try {
            val all = NetworkInterface.getNetworkInterfaces()?.toList() ?: return null
            val ranked = all.filter { it.isUp && !it.isLoopback }
                .sortedBy { n ->
                    val name = n.name.lowercase()
                    when {
                        name.startsWith("wlan") -> 0
                        name.startsWith("eth") -> 1
                        name.startsWith("ap") || name.contains("softap") -> 2
                        else -> 3
                    }
                }
            for (n in ranked) {
                for (a in n.inetAddresses.toList()) {
                    if (a is Inet4Address && !a.isLoopbackAddress && a.isSiteLocalAddress) return a.hostAddress
                }
            }
        } catch (_: Exception) {
        }
        return null
    }

    private fun startServer() {
        val ip = localIp() ?: return
        for (port in 8080..8090) {
            try {
                val s = Server(port)
                s.start(60_000, true)
                server = s
                url = "http://$ip:$port/"
                return
            } catch (_: Exception) {
            }
        }
    }

    private fun qr(text: String, sizePx: Int): Bitmap {
        val hints = mapOf(EncodeHintType.MARGIN to 1, EncodeHintType.ERROR_CORRECTION to ErrorCorrectionLevel.M)
        val m = QRCodeWriter().encode(text, BarcodeFormat.QR_CODE, sizePx, sizePx, hints)
        val px = IntArray(sizePx * sizePx)
        for (y in 0 until sizePx) for (x in 0 until sizePx) px[y * sizePx + x] = if (m.get(x, y)) C.INK else Color.WHITE
        return Bitmap.createBitmap(px, sizePx, sizePx, Bitmap.Config.RGB_565)
    }

    private fun render() {
        body.removeAllViews()
        rows.clear()
        val tv = Device.isTv(this)
        val wide = tv || screenWidthDp >= 840 || (screenWidthDp >= 600 && resources.configuration.orientation == android.content.res.Configuration.ORIENTATION_LANDSCAPE)

        val u = url
        if (u == null) {
            body.addView(card(24).apply {
                addView(iconBox(R.drawable.ic_wifi, C.AMBER, C.AMBER_SOFT, 48, 24, 14))
                addView(text("Chưa kết nối mạng nội bộ", 16f, C.INK, bold = true), lp().margins(t = dp(12)))
                addView(text("Kết nối Wi-Fi hoặc mạng dây rồi thử lại.", 14f, C.INK2, lines = 2), lp().margins(t = dp(4)))
                addView(button("Thử lại", BtnKind.PRIMARY) { startServer(); render() }, lp(WRAP, WRAP).margins(t = dp(14)))
            })
            return
        }

        val qrSize = dp(if (tv) 280 else if (wide) 260 else 240)
        val qrCard = vbox().apply {
            gravity = Gravity.CENTER_HORIZONTAL
            background = roundRect(C.CARD, dpf(24f))
            setPadding(dp(20), dp(20), dp(20), dp(18))
            addView(ImageView(context).apply {
                setImageBitmap(qr(u, qrSize))
                contentDescription = "Mã QR kết nối"
            }, LinearLayout.LayoutParams(qrSize, qrSize))
            addView(text("Quét bằng điện thoại", if (tv) 20f else 16f, C.INK, bold = true).apply { gravity = Gravity.CENTER }, lp().margins(t = dp(14)))
        }

        val info = vbox()
        val addr = card(16).apply {
            addView(text("Địa chỉ", 12f, C.MUTED))
            addView(text(u.removePrefix("http://").trimEnd('/'), if (tv) 20f else 17f, C.INK, bold = true))
        }
        info.addView(addr)

        val head = hbox(8)
        countText = text("", 13f, C.MUTED)
        head.addView(text(if (sender.isBlank()) "Đã nhận" else "Đang nhận từ $sender", 16f, C.INK, bold = true), lp(0, WRAP, 1f))
        head.addView(countText)
        info.addView(head, lp().margins(t = dp(18), b = dp(10)))
        listBox = vbox(8)
        info.addView(listBox)
        info.addView(button("Mở thư mục đã nhận", BtnKind.SOFT) {
            MainActivity.openFiles(this, saveDir.absolutePath)
            finish()
        }, lp(WRAP, WRAP).margins(t = dp(16)))

        if (wide) {
            val row = hbox().apply { gravity = Gravity.TOP }
            row.addView(qrCard, lp(WRAP, WRAP))
            row.addView(info, lp(0, WRAP, 1f).margins(l = dp(if (tv) 48 else 28)))
            body.addView(row)
        } else {
            body.addView(qrCard, lp(MATCH, WRAP))
            body.addView(info, lp().margins(t = dp(16)))
        }
        renderList()
    }

    private fun renderList() {
        if (!::listBox.isInitialized) return
        listBox.removeAllViews()
        rows.clear()
        val done = items.count { it.finished }
        countText.text = if (items.isEmpty()) "" else "$done / ${items.size} file"
        if (items.isEmpty()) {
            listBox.addView(text("Chưa có file nào", 14f, C.MUTED).apply {
                gravity = Gravity.CENTER
                background = roundRect(C.CARD, dpf(18f))
            }, lp(MATCH, dp(64)))
            return
        }
        items.asReversed().take(50).forEach { it ->
            val r = hbox(12).apply {
                background = roundRect(C.CARD, dpf(18f))
                setPadding(dp(14), dp(12), dp(14), dp(12))
                minimumHeight = dp(64)
            }
            val ok = it.finished
            r.addView(iconBox(if (ok) R.drawable.ic_check else if (it.failed) R.drawable.ic_close else R.drawable.ic_download,
                if (ok) C.GREEN else if (it.failed) C.RED else C.BLUE,
                if (ok) C.GREEN_SOFT else if (it.failed) 0xFFFDE8E8.toInt() else C.BLUE_SOFT, 40, 20, 12))
            val col = vbox()
            col.addView(text(it.name, 14f, C.INK, bold = true).apply { ellipsize = android.text.TextUtils.TruncateAt.MIDDLE })
            val bar = progress()
            val meta = text("", 12f, C.MUTED)
            if (!ok && !it.failed) {
                bar.progress = if (it.size > 0) ((it.done * 1000) / it.size).toInt() else 0
                col.addView(bar, lp(MATCH, dp(6)).margins(t = dp(6), b = dp(2)))
            }
            meta.text = if (it.failed) "Gửi lỗi" else Fmt.size(if (ok) it.done else it.size)
            col.addView(meta)
            r.addView(col, lp(0, WRAP, 1f))
            rows[it] = bar to meta
            listBox.addView(r)
        }
    }

    private fun uniqueFile(name: String): File {
        val clean = name.replace(Regex("[\\\\/:*?\"<>|]"), "_").trim().ifBlank { "file" }
        var f = File(saveDir, clean)
        if (!f.exists()) return f
        val dot = clean.lastIndexOf('.')
        val base = if (dot > 0) clean.substring(0, dot) else clean
        val ext = if (dot > 0) clean.substring(dot) else ""
        var i = 1
        while (f.exists()) { f = File(saveDir, "$base ($i)$ext"); i++ }
        return f
    }

    /* ---------------- Máy chủ ---------------- */

    private inner class Server(port: Int) : NanoHTTPD(port) {
        override fun serve(session: IHTTPSession): Response {
            return try {
                when {
                    session.method == Method.GET && (session.uri == "/" || session.uri == "/index.html") ->
                        newFixedLengthResponse(Response.Status.OK, "text/html; charset=utf-8", page())
                    session.method == Method.GET && session.uri == "/logo.jpg" -> {
                        val bytes = resources.openRawResource(R.drawable.logo_light).use { it.readBytes() }
                        newFixedLengthResponse(Response.Status.OK, "image/jpeg", java.io.ByteArrayInputStream(bytes), bytes.size.toLong())
                    }
                    session.method == Method.POST && session.uri == "/upload" -> upload(session)
                    else -> newFixedLengthResponse(Response.Status.NOT_FOUND, "text/plain", "Not found")
                }
            } catch (e: Exception) {
                newFixedLengthResponse(Response.Status.INTERNAL_ERROR, "application/json", "{\"ok\":false}")
            }
        }

        private fun upload(session: IHTTPSession): Response {
            val headers = session.headers
            val rawName = headers["x-file-name"] ?: "file"
            val name = try { URLDecoder.decode(rawName, "UTF-8") } catch (_: Exception) { rawName }
            val len = headers["content-length"]?.toLongOrNull() ?: -1L
            val device = headers["x-device"]?.let { try { URLDecoder.decode(it, "UTF-8") } catch (_: Exception) { it } } ?: ""
            val item = Item(name, len)
            main.post {
                if (device.isNotBlank() && device != sender) { sender = device; render() }
                items += item
                renderList()
            }
            val target = uniqueFile(name)
            val part = File(target.path + ".part")
            var ok = false
            try {
                val input = session.inputStream
                FileOutputStream(part).use { out ->
                    val buf = ByteArray(64 * 1024)
                    var remaining = if (len >= 0) len else Long.MAX_VALUE
                    var last = 0L
                    while (remaining > 0) {
                        val n = input.read(buf, 0, minOf(buf.size.toLong(), remaining).toInt())
                        if (n < 0) break
                        out.write(buf, 0, n)
                        remaining -= n
                        item.done += n
                        val now = System.currentTimeMillis()
                        if (now - last > 300) {
                            last = now
                            main.post { rows[item]?.let { (bar, _) -> if (item.size > 0) bar.progress = ((item.done * 1000) / item.size).toInt() } }
                        }
                    }
                    ok = len < 0 || remaining == 0L
                }
                if (ok) ok = part.renameTo(target)
            } catch (_: Exception) {
                ok = false
            }
            if (!ok) part.delete()
            main.post {
                item.finished = ok
                item.failed = !ok
                if (ok) item.size = item.done
                renderList()
            }
            return newFixedLengthResponse(
                if (ok) Response.Status.OK else Response.Status.INTERNAL_ERROR,
                "application/json", if (ok) "{\"ok\":true}" else "{\"ok\":false}"
            )
        }
    }

    private fun page(): String {
        val device = (Device.brand + " " + Device.model).trim().replace("<", "").replace(">", "")
        return """
<!doctype html><html lang="vi"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Gửi file tới $device</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#F3F5FC;color:#0F1633;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
header{display:flex;align-items:center;gap:12px;padding:16px 20px;background:#fff;border-bottom:1px solid #E4E8F4}
header img{width:52px;height:52px;mix-blend-mode:multiply;flex-shrink:0}
header small{display:block;color:#5A6382;font-size:12px}header b{display:block;font-size:17px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.hd{min-width:0;flex:1}.st{color:#1E8A55;font-size:12px;font-weight:600;white-space:nowrap}
main{max-width:720px;margin:0 auto;padding:18px 20px 120px}
.pick{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.pick label{display:flex;align-items:center;justify-content:center;gap:8px;min-height:52px;border-radius:16px;background:#fff;font-weight:600;font-size:14px;cursor:pointer;box-shadow:0 1px 2px rgba(15,22,51,.06);padding:0 10px;text-align:center}
.pick input{display:none}
.sum{display:flex;justify-content:space-between;align-items:center;margin:18px 2px 10px;font-weight:700;font-size:15px;gap:8px}
.sum button{border:0;background:none;color:#2B55F5;font-weight:600;font-size:13px;min-height:40px;padding:0 6px}
ul{list-style:none;margin:0;padding:0;background:#fff;border-radius:20px;overflow:hidden}
li{display:flex;align-items:center;gap:12px;padding:12px 16px;border-top:1px solid #EEF1F8;min-height:64px}li:first-child{border-top:0}
li input{width:20px;height:20px;accent-color:#2B55F5;flex-shrink:0}
.ext{width:40px;height:40px;border-radius:12px;background:#E8EDFF;color:#1C3FD0;font-size:10px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;text-transform:uppercase}
.nm{flex:1;min-width:0}.nm b{display:block;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.nm small{color:#5A6382;font-size:12px}
.bar{height:6px;border-radius:3px;background:#E8EDFF;margin-top:6px;overflow:hidden}.bar i{display:block;height:6px;width:0;background:#2B55F5}
.ok{color:#1E8A55!important}.err{color:#B42318!important}
.empty{padding:28px;text-align:center;color:#5A6382;background:#fff;border-radius:20px}
footer{position:fixed;left:0;right:0;bottom:0;padding:12px 20px 20px;background:linear-gradient(to top,#F3F5FC 75%,rgba(243,245,252,0))}
footer button{display:block;width:100%;max-width:680px;margin:0 auto;height:54px;border:0;border-radius:18px;background:#2B55F5;color:#fff;font-size:16px;font-weight:700}
footer button:disabled{background:#A9BCFF}
</style></head><body>
<header><img src="/logo.jpg" alt=""><div class="hd"><small>Gửi tới</small><b>$device</b></div><span class="st">● Đã kết nối</span></header>
<main>
<div class="pick">
<label>Chọn file<input id="f1" type="file" multiple></label>
<label>Ảnh &amp; video<input id="f2" type="file" multiple accept="image/*,video/*"></label>
</div>
<div class="sum"><span id="sum">Chưa chọn file</span><button id="clr" hidden>Bỏ chọn</button></div>
<div id="list"><div class="empty">Bấm “Chọn file” để chọn một hoặc nhiều file</div></div>
</main>
<footer><button id="send" disabled>Gửi</button></footer>
<script>
var files=[],busy=false;
function sz(b){if(b>=1073741824)return(b/1073741824).toFixed(1).replace('.',',')+' GB';if(b>=1048576)return(b/1048576).toFixed(1).replace('.',',')+' MB';if(b>=1024)return Math.round(b/1024)+' KB';return b+' B'}
function add(list){for(var i=0;i<list.length;i++)files.push({f:list[i],on:true,st:0,p:0});draw()}
document.getElementById('f1').onchange=function(){add(this.files);this.value=''};
document.getElementById('f2').onchange=function(){add(this.files);this.value=''};
document.getElementById('clr').onclick=function(){if(!busy){files=files.filter(function(x){return x.st==2});files.forEach(function(x){x.on=false});draw()}};
function draw(){var sel=files.filter(function(x){return x.on&&x.st!=2}),tot=0;sel.forEach(function(x){tot+=x.f.size});
document.getElementById('sum').textContent=files.length?('Đã chọn '+sel.length+' file · '+sz(tot)):'Chưa chọn file';
document.getElementById('clr').hidden=!files.length||busy;
var b=document.getElementById('send');b.disabled=busy||!sel.length;b.textContent=busy?'Đang gửi…':(sel.length?'Gửi '+sel.length+' file':'Gửi');
var box=document.getElementById('list');if(!files.length){box.innerHTML='<div class="empty">Bấm “Chọn file” để chọn một hoặc nhiều file</div>';return}
var ul=document.createElement('ul');files.forEach(function(x,i){var li=document.createElement('li');
var cb=document.createElement('input');cb.type='checkbox';cb.checked=x.on;cb.disabled=busy||x.st==2;cb.onchange=function(){x.on=cb.checked;draw()};
var e=document.createElement('span');e.className='ext';var n=x.f.name,d=n.lastIndexOf('.');e.textContent=d>0?n.substr(d+1,4):'FILE';
var nm=document.createElement('div');nm.className='nm';var t=document.createElement('b');t.textContent=n;var s=document.createElement('small');
s.textContent=x.st==2?'Đã gửi · '+sz(x.f.size):x.st==3?'Gửi lỗi':sz(x.f.size);if(x.st==2)s.className='ok';if(x.st==3)s.className='err';
nm.appendChild(t);if(x.st==1){var bar=document.createElement('div');bar.className='bar';var ii=document.createElement('i');ii.style.width=x.p+'%';bar.appendChild(ii);nm.appendChild(bar)}nm.appendChild(s);
li.appendChild(cb);li.appendChild(e);li.appendChild(nm);ul.appendChild(li)});box.innerHTML='';box.appendChild(ul)}
function next(){var x=files.filter(function(y){return y.on&&y.st==0})[0];if(!x){busy=false;draw();return}
x.st=1;draw();var r=new XMLHttpRequest();r.open('POST','/upload');r.setRequestHeader('X-File-Name',encodeURIComponent(x.f.name));
r.setRequestHeader('X-Device',encodeURIComponent((navigator.userAgentData&&navigator.userAgentData.platform)||navigator.platform||'Điện thoại'));
r.upload.onprogress=function(ev){if(ev.lengthComputable){x.p=Math.round(ev.loaded*100/ev.total);var el=document.querySelectorAll('li')[files.indexOf(x)];if(el){var i=el.querySelector('.bar i');if(i)i.style.width=x.p+'%'}}};
r.onload=function(){x.st=r.status==200?2:3;if(x.st==2)x.on=false;next()};r.onerror=function(){x.st=3;next()};r.send(x.f)}
document.getElementById('send').onclick=function(){if(busy)return;busy=true;files.forEach(function(x){if(x.on&&x.st==3)x.st=0});next()};
</script></body></html>
""".trimIndent()
    }

    @Suppress("unused")
    private val sdk = Build.VERSION.SDK_INT
}
