package com.projifylab.utilities.transfer

import android.content.Context
import android.content.Intent
import android.net.Uri
import android.net.wifi.WifiManager
import android.os.Build
import android.os.Environment
import android.os.Handler
import android.os.Looper
import android.provider.OpenableColumns
import android.provider.Settings
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.tr
import org.json.JSONObject
import java.io.BufferedInputStream
import java.io.BufferedOutputStream
import java.io.DataInputStream
import java.io.DataOutputStream
import java.io.File
import java.io.FileOutputStream
import java.io.InputStream
import java.net.DatagramPacket
import java.net.DatagramSocket
import java.net.Inet4Address
import java.net.InetAddress
import java.net.InetSocketAddress
import java.net.NetworkInterface
import java.net.ServerSocket
import java.net.Socket
import java.security.SecureRandom
import java.util.concurrent.Executors
import java.util.concurrent.atomic.AtomicLong

/** Nguồn file để gởi: file trên máy hoặc file chọn qua trình chọn của hệ thống. */
class Source(val name: String, val size: Long, val open: () -> InputStream) {
    companion object {
        fun of(f: File) = Source(f.name, f.length()) { f.inputStream() }

        fun of(ctx: Context, uri: Uri): Source {
            var name = uri.lastPathSegment ?: "file"
            var size = -1L
            try {
                ctx.contentResolver.query(uri, arrayOf(OpenableColumns.DISPLAY_NAME, OpenableColumns.SIZE), null, null, null)?.use { c ->
                    if (c.moveToFirst()) {
                        val ni = c.getColumnIndex(OpenableColumns.DISPLAY_NAME)
                        val si = c.getColumnIndex(OpenableColumns.SIZE)
                        if (ni >= 0) c.getString(ni)?.let { name = it }
                        if (si >= 0 && !c.isNull(si)) size = c.getLong(si)
                    }
                }
            } catch (_: Exception) {
            }
            val app = ctx.applicationContext
            return Source(name, size) { app.contentResolver.openInputStream(uri) ?: throw java.io.IOException(tr("Không mở được file")) }
        }
    }
}

/**
 * Gởi & nhận file hai chiều giữa các máy cùng cài Utilities trong cùng một mạng.
 * Máy hiện mã 6 số (và mã QR); máy kia nhập mã hoặc quét QR để kết nối.
 */
object Transfer {

    const val DISCOVERY_PORT = 47320
    private const val TCP_PORT = 47321
    private const val MAGIC = "PLU1"

    enum class State { OFF, READY, NO_NETWORK, CONNECTING, CONNECTED }

    class Item(val id: Long, val name: String, val incoming: Boolean, var size: Long) {
        @Volatile var done: Long = 0
        @Volatile var finished = false
        @Volatile var failed = false
        var file: File? = null
        val fraction: Float get() = if (size > 0) (done.toFloat() / size).coerceIn(0f, 1f) else 0f
    }

    @Volatile var state = State.OFF; private set
    @Volatile var code = ""; private set
    @Volatile var peerName = ""; private set
    @Volatile var peerType = ""; private set
    @Volatile var lastError: String? = null; private set
    val items = mutableListOf<Item>()

    private var appCtx: Context? = null
    private var server: ServerSocket? = null
    private var udp: DatagramSocket? = null
    private var socket: Socket? = null
    private var out: DataOutputStream? = null
    private var lock: WifiManager.MulticastLock? = null
    private var sender = Executors.newSingleThreadExecutor()
    private val ids = AtomicLong(1)
    private val main = Handler(Looper.getMainLooper())
    private val listeners = mutableSetOf<() -> Unit>()
    private var users = 0
    @Volatile private var sending = false
    private val wrongGuesses = HashSet<String>()
    private var wrongSince = 0L

    private fun newCode() = (100000 + SecureRandom().nextInt(900000)).toString()

    /** Ghi nhận mã sai từ máy khác; dò nhiều mã khác nhau trong thời gian ngắn thì đổi mã mới. */
    @Synchronized
    private fun noteWrong(guess: String) {
        if (state != State.READY || guess.isBlank()) return
        val now = System.currentTimeMillis()
        if (now - wrongSince > 300_000) { wrongGuesses.clear(); wrongSince = now }
        wrongGuesses.add(guess)
        if (wrongGuesses.size >= 8) {
            code = newCode()
            wrongGuesses.clear()
            wrongSince = now
            changed()
        }
    }

    fun addListener(l: () -> Unit) { synchronized(listeners) { listeners.add(l) } }
    fun removeListener(l: () -> Unit) { synchronized(listeners) { listeners.remove(l) } }
    private fun changed() {
        val copy = synchronized(listeners) { listeners.toList() }
        main.post { copy.forEach { it() } }
    }

    /* ---------------- Thông tin máy ---------------- */

    fun deviceName(ctx: Context): String {
        val n = try {
            if (Build.VERSION.SDK_INT >= 25) Settings.Global.getString(ctx.contentResolver, Settings.Global.DEVICE_NAME) else null
        } catch (_: Exception) { null }
        return (n?.takeIf { it.isNotBlank() } ?: "${Device.brand} ${Device.model}").trim()
    }

    fun deviceType(ctx: Context): String = when {
        Device.isTv(ctx) -> "tv"
        ctx.resources.configuration.smallestScreenWidthDp >= 600 -> "tablet"
        else -> "phone"
    }

    fun localIp(): String? {
        try {
            val all = NetworkInterface.getNetworkInterfaces()?.toList() ?: return null
            val ranked = all.filter { it.isUp && !it.isLoopback }.sortedBy { n ->
                val name = n.name.lowercase()
                when {
                    name.startsWith("wlan") -> 0
                    name.startsWith("eth") -> 1
                    name.startsWith("ap") || name.contains("softap") || name.startsWith("swlan") -> 2
                    else -> 3
                }
            }
            for (n in ranked) for (a in n.inetAddresses.toList()) {
                if (a is Inet4Address && !a.isLoopbackAddress && a.isSiteLocalAddress) return a.hostAddress
            }
        } catch (_: Exception) {
        }
        return null
    }

    private fun broadcastTargets(): List<InetAddress> {
        val out = mutableListOf<InetAddress>()
        try {
            NetworkInterface.getNetworkInterfaces()?.toList()?.filter { it.isUp && !it.isLoopback }?.forEach { n ->
                n.interfaceAddresses.forEach { ia -> ia.broadcast?.let { out += it } }
            }
        } catch (_: Exception) {
        }
        try { out += InetAddress.getByName("255.255.255.255") } catch (_: Exception) {}
        return out.distinctBy { it.hostAddress }
    }

    /** Nội dung mã QR. */
    fun qrText(): String? {
        val ip = localIp() ?: return null
        val port = server?.localPort ?: return null
        return "projifylab://transfer?c=$code&h=$ip&p=$port"
    }

    val saveDir: File
        get() {
            val ctx = appCtx
            val pub = File(Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_DOWNLOADS), "ProjifyLab")
            try {
                pub.mkdirs()
                val probe = File(pub, ".probe")
                if (probe.createNewFile() || probe.exists()) { probe.delete(); return pub }
            } catch (_: Exception) {
            }
            val base = ctx?.getExternalFilesDir(Environment.DIRECTORY_DOWNLOADS) ?: ctx?.filesDir ?: pub
            return File(base, "ProjifyLab").apply { mkdirs() }
        }

    /* ---------------- Bật / tắt ---------------- */

    /** Gọi khi mở màn hình Gởi & nhận. */
    @Synchronized
    fun start(ctx: Context) {
        users++
        appCtx = ctx.applicationContext
        if (state != State.OFF && state != State.NO_NETWORK) { changed(); return }
        code = newCode()
        wrongGuesses.clear()
        if (localIp() == null) {
            state = State.NO_NETWORK
            changed()
            return
        }
        try {
            val wm = ctx.applicationContext.getSystemService(Context.WIFI_SERVICE) as? WifiManager
            lock = wm?.createMulticastLock("projifylab-transfer")?.apply { setReferenceCounted(false); acquire() }
        } catch (_: Exception) {
        }
        val srv = try {
            ServerSocket().apply { reuseAddress = true; bind(InetSocketAddress(TCP_PORT)) }
        } catch (_: Exception) {
            ServerSocket(0)
        }
        server = srv
        state = State.READY
        Thread({ acceptLoop(srv) }, "plu-accept").start()
        Thread({ discoveryLoop() }, "plu-udp").start()
        changed()
    }

    /** Gọi khi rời màn hình Gởi & nhận. */
    @Synchronized
    fun stop(force: Boolean = false) {
        users = if (force) 0 else (users - 1).coerceAtLeast(0)
        if (users > 0) return
        closeSession(sendBye = true)
        try { server?.close() } catch (_: Exception) {}
        try { udp?.close() } catch (_: Exception) {}
        try { lock?.release() } catch (_: Exception) {}
        server = null; udp = null; lock = null
        state = State.OFF
        changed()
    }

    /** Thử lại khi vừa có mạng. */
    fun retry(ctx: Context) {
        if (state == State.NO_NETWORK) {
            state = State.OFF
            users = (users - 1).coerceAtLeast(0)
            start(ctx)
        }
    }

    /* ---------------- Máy chủ & tìm máy ---------------- */

    private fun acceptLoop(srv: ServerSocket) {
        while (!srv.isClosed) {
            val s = try { srv.accept() } catch (_: Exception) { break }
            Thread({ handleIncoming(s) }, "plu-in").start()
        }
    }

    private fun handleIncoming(s: Socket) {
        try {
            s.soTimeout = 15000
            val input = DataInputStream(BufferedInputStream(s.getInputStream()))
            val output = DataOutputStream(BufferedOutputStream(s.getOutputStream()))
            val hello = JSONObject(input.readUTF())
            val ok = hello.optString("m") == MAGIC && hello.optString("code") == code && state == State.READY
            if (!ok) {
                if (hello.optString("m") == MAGIC) noteWrong(hello.optString("code"))
                output.writeUTF(JSONObject().put("t", "deny").put("busy", state == State.CONNECTED).toString())
                output.flush()
                s.close()
                return
            }
            val ctx = appCtx ?: return
            output.writeUTF(JSONObject().put("t", "ok").put("m", MAGIC).put("name", deviceName(ctx)).put("type", deviceType(ctx)).toString())
            output.flush()
            begin(s, input, output, hello.optString("name"), hello.optString("type"))
        } catch (_: Exception) {
            try { s.close() } catch (_: Exception) {}
        }
    }

    private fun discoveryLoop() {
        val sock = try {
            DatagramSocket(null).apply { reuseAddress = true; broadcast = true; bind(InetSocketAddress(DISCOVERY_PORT)) }
        } catch (_: Exception) {
            return
        }
        udp = sock
        val buf = ByteArray(512)
        while (!sock.isClosed) {
            try {
                val p = DatagramPacket(buf, buf.size)
                sock.receive(p)
                val msg = String(p.data, 0, p.length, Charsets.UTF_8).split(' ')
                if (msg.size >= 2 && msg[0] == "PLUFIND" && msg[1] != code) noteWrong(msg[1])
                if (msg.size >= 2 && msg[0] == "PLUFIND" && msg[1] == code && state == State.READY) {
                    val port = server?.localPort ?: continue
                    val reply = "PLUHERE $port".toByteArray(Charsets.UTF_8)
                    sock.send(DatagramPacket(reply, reply.size, p.address, p.port))
                }
            } catch (_: Exception) {
                if (sock.isClosed) break
            }
        }
    }

    /* ---------------- Kết nối tới máy khác ---------------- */

    /** Nhập mã 6 số: tìm máy trong cùng mạng rồi kết nối. */
    fun connectByCode(target: String, onFail: (String) -> Unit) {
        val ctx = appCtx ?: return
        if (target == code) { onFail(tr("Đây là mã của chính máy này")); return }
        state = State.CONNECTING
        changed()
        Thread {
            var found: Pair<InetAddress, Int>? = null
            try {
                DatagramSocket().use { ds ->
                    ds.broadcast = true
                    ds.soTimeout = 700
                    val msg = "PLUFIND $target".toByteArray(Charsets.UTF_8)
                    val targets = broadcastTargets()
                    val buf = ByteArray(256)
                    for (round in 0 until 6) {
                        targets.forEach { t -> try { ds.send(DatagramPacket(msg, msg.size, t, DISCOVERY_PORT)) } catch (_: Exception) {} }
                        try {
                            val p = DatagramPacket(buf, buf.size)
                            ds.receive(p)
                            val parts = String(p.data, 0, p.length, Charsets.UTF_8).split(' ')
                            if (parts.size >= 2 && parts[0] == "PLUHERE") {
                                found = p.address to parts[1].toInt()
                                break
                            }
                        } catch (_: Exception) {
                        }
                    }
                }
            } catch (_: Exception) {
            }
            val f = found
            if (f == null) {
                fail(tr("Không tìm thấy máy có mã này. Hai máy cần dùng chung một mạng."), onFail)
            } else {
                connect(ctx, f.first.hostAddress ?: "", f.second, target, onFail)
            }
        }.start()
    }

    /** Quét QR: kết nối thẳng, nếu không được thì tìm bằng mã. */
    fun connectByQr(text: String, onFail: (String) -> Unit) {
        val ctx = appCtx ?: return
        val uri = try { Uri.parse(text) } catch (_: Exception) { null }
        val c = uri?.getQueryParameter("c")
        val h = uri?.getQueryParameter("h")
        val p = uri?.getQueryParameter("p")?.toIntOrNull()
        if (uri?.scheme != "projifylab" || c.isNullOrBlank()) { onFail(tr("Mã QR không phải của Utilities")); return }
        if (c == code) { onFail(tr("Đây là mã của chính máy này")); return }
        state = State.CONNECTING
        changed()
        Thread {
            if (!h.isNullOrBlank() && p != null && connect(ctx, h, p, c, null)) return@Thread
            connectByCode(c, onFail)
        }.start()
    }

    private fun fail(msg: String, onFail: ((String) -> Unit)?) {
        lastError = msg
        if (state == State.CONNECTING) state = if (server != null) State.READY else State.OFF
        changed()
        onFail?.let { cb -> main.post { cb(msg) } }
    }

    private fun connect(ctx: Context, host: String, port: Int, target: String, onFail: ((String) -> Unit)?): Boolean {
        val s = Socket()
        return try {
            s.connect(InetSocketAddress(host, port), 4000)
            s.soTimeout = 15000
            val input = DataInputStream(BufferedInputStream(s.getInputStream()))
            val output = DataOutputStream(BufferedOutputStream(s.getOutputStream()))
            output.writeUTF(JSONObject().put("m", MAGIC).put("code", target).put("name", deviceName(ctx)).put("type", deviceType(ctx)).toString())
            output.flush()
            val res = JSONObject(input.readUTF())
            if (res.optString("t") != "ok") {
                s.close()
                fail(if (res.optBoolean("busy")) tr("Máy kia đang kết nối với máy khác") else tr("Mã không đúng"), onFail)
                return onFail != null
            }
            begin(s, input, output, res.optString("name"), res.optString("type"))
            true
        } catch (e: Exception) {
            try { s.close() } catch (_: Exception) {}
            if (onFail != null) fail(tr("Không kết nối được tới máy kia"), onFail)
            false
        }
    }

    /* ---------------- Phiên kết nối ---------------- */

    @Synchronized
    private fun begin(s: Socket, input: DataInputStream, output: DataOutputStream, name: String, type: String) {
        s.soTimeout = 0
        s.tcpNoDelay = true
        socket = s
        out = output
        peerName = name.ifBlank { tr("Máy kia") }
        peerType = type
        lastError = null
        state = State.CONNECTED
        sender = Executors.newSingleThreadExecutor()
        changed()
        Thread({ readLoop(s, input) }, "plu-read").start()
    }

    private fun readLoop(s: Socket, input: DataInputStream) {
        try {
            while (!s.isClosed) {
                val head = JSONObject(input.readUTF())
                when (head.optString("t")) {
                    "file" -> receiveFile(input, head.optString("name", "file"), head.optLong("size", 0))
                    "bye" -> break
                }
            }
        } catch (_: Exception) {
        }
        closeSession(sendBye = false)
    }

    private fun uniqueFile(dir: File, name: String): File {
        val clean = name.replace(Regex("[\\\\/:*?\"<>|]"), "_").trim().ifBlank { "file" }
        var f = File(dir, clean)
        if (!f.exists()) return f
        val dot = clean.lastIndexOf('.')
        val base = if (dot > 0) clean.substring(0, dot) else clean
        val ext = if (dot > 0) clean.substring(dot) else ""
        var i = 1
        while (f.exists()) { f = File(dir, "$base ($i)$ext"); i++ }
        return f
    }

    private fun receiveFile(input: DataInputStream, name: String, size: Long) {
        val item = Item(ids.getAndIncrement(), name, true, size)
        synchronized(items) { items.add(0, item) }
        changed()
        val target = uniqueFile(saveDir, name)
        val part = File(target.path + ".part")
        var ok = false
        try {
            FileOutputStream(part).use { fo ->
                val buf = ByteArray(64 * 1024)
                var remaining = size
                var last = 0L
                while (remaining > 0) {
                    val n = input.read(buf, 0, minOf(buf.size.toLong(), remaining).toInt())
                    if (n < 0) throw java.io.EOFException()
                    fo.write(buf, 0, n)
                    remaining -= n
                    item.done += n
                    val now = System.currentTimeMillis()
                    if (now - last > 300) { last = now; changed() }
                }
            }
            ok = part.renameTo(target) || run { part.copyTo(target, true); part.delete() }
            item.file = target
        } catch (e: Exception) {
            part.delete()
            item.failed = true
            changed()
            throw e
        }
        item.finished = ok
        item.failed = !ok
        changed()
        if (ok) appCtx?.let { notifyReceived(it, target) }
    }

    private fun notifyReceived(ctx: Context, f: File) {
        if (com.projifylab.utilities.App.foreground || !Device.hasNotify(ctx) ||
            !com.projifylab.utilities.core.Prefs.notify(ctx, com.projifylab.utilities.core.Prefs.N_RECEIVE)) return
        val i = Intent(ctx, TransferActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
        val pi = android.app.PendingIntent.getActivity(ctx, 4301, i,
            android.app.PendingIntent.FLAG_UPDATE_CURRENT or android.app.PendingIntent.FLAG_IMMUTABLE)
        val n = androidx.core.app.NotificationCompat.Builder(ctx, com.projifylab.utilities.App.CHANNEL_INFO)
            .setSmallIcon(android.R.drawable.stat_sys_download_done)
            .setContentTitle(tr("Đã nhận file"))
            .setContentText(f.name)
            .setAutoCancel(true)
            .setContentIntent(pi)
            .build()
        try { androidx.core.app.NotificationManagerCompat.from(ctx).notify(4301, n) } catch (_: SecurityException) { }
    }

    /** Gởi danh sách file cho máy kia (lần lượt từng file). */
    fun send(sources: List<Source>) {
        if (state != State.CONNECTED) return
        sources.forEach { src ->
            val item = Item(ids.getAndIncrement(), src.name, false, src.size)
            synchronized(items) { items.add(0, item) }
            sender.execute { sendOne(src, item) }
        }
        changed()
    }

    private fun sendOne(src: Source, item: Item) {
        val o = out ?: run { item.failed = true; changed(); return }
        sending = true
        try {
            src.open().use { input ->
                // Kích thước chưa biết: đọc ra file tạm để biết chính xác.
                var size = src.size
                var stream: InputStream = input
                var temp: File? = null
                if (size < 0) {
                    temp = File.createTempFile("plu", ".tmp", appCtx?.cacheDir)
                    temp.outputStream().use { input.copyTo(it) }
                    size = temp.length()
                    stream = temp.inputStream()
                    item.size = size
                }
                try {
                    synchronized(o) {
                        o.writeUTF(JSONObject().put("t", "file").put("name", src.name).put("size", size).toString())
                        val buf = ByteArray(64 * 1024)
                        var last = 0L
                        var remaining = size
                        while (remaining > 0) {
                            val n = stream.read(buf, 0, minOf(buf.size.toLong(), remaining).toInt())
                            if (n < 0) throw java.io.EOFException()
                            o.write(buf, 0, n)
                            remaining -= n
                            item.done += n
                            val now = System.currentTimeMillis()
                            if (now - last > 300) { last = now; changed() }
                        }
                        o.flush()
                    }
                } finally {
                    if (temp != null) { try { stream.close() } catch (_: Exception) {}; temp.delete() }
                }
            }
            item.finished = true
        } catch (e: Exception) {
            item.failed = true
        } finally {
            sending = false
        }
        changed()
    }

    fun clearFinished() {
        synchronized(items) { items.removeAll { it.finished || it.failed } }
        changed()
    }

    fun disconnect() {
        closeSession(sendBye = true)
    }

    @Synchronized
    private fun closeSession(sendBye: Boolean) {
        val s = socket ?: return
        val o = out
        val busy = sending
        socket = null
        out = null
        try { sender.shutdownNow() } catch (_: Exception) {}
        synchronized(items) { items.forEach { if (!it.finished) it.failed = true } }
        state = if (server != null && server?.isClosed == false) State.READY else State.OFF
        changed()
        // Mạng không được chạy trên luồng giao diện.
        Thread {
            if (sendBye && !busy && o != null) {
                try { o.writeUTF(JSONObject().put("t", "bye").toString()); o.flush() } catch (_: Exception) {}
            }
            try { s.close() } catch (_: Exception) {}
        }.start()
    }
}
