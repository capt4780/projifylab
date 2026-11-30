package com.projifylab.utilities.ui

import com.projifylab.utilities.core.tr

import android.os.Bundle
import android.view.Gravity
import android.widget.ImageView
import android.widget.LinearLayout
import androidx.activity.OnBackPressedCallback
import androidx.appcompat.app.AppCompatActivity
import com.projifylab.utilities.R
import com.projifylab.utilities.core.BtnKind
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.Device
import com.projifylab.utilities.core.Fmt
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.Repo
import com.projifylab.utilities.core.WRAP
import com.projifylab.utilities.core.appBar
import com.projifylab.utilities.core.appLogo
import com.projifylab.utilities.core.BarMenu
import com.projifylab.utilities.core.barButton
import com.projifylab.utilities.core.button
import com.projifylab.utilities.core.card
import com.projifylab.utilities.core.dp
import com.projifylab.utilities.core.dpf
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.core.margins
import com.projifylab.utilities.core.progress
import com.projifylab.utilities.core.roundRect
import com.projifylab.utilities.core.scrollPage
import com.projifylab.utilities.core.text
import com.projifylab.utilities.core.vbox
import com.projifylab.utilities.download.Downloader
import com.projifylab.utilities.download.Installer

class UpdateActivity : AppCompatActivity() {

    private val jobId = "projifylab-utilities-self"
    private lateinit var body: LinearLayout
    private var force = false
    private val listener: (Downloader.Job) -> Unit = { if (it.id == jobId) render() }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        force = Repo.updateAvailable(this)?.force == true
        val page = vbox().apply { setBackgroundColor(C.BG) }
        page.addView(appBar(tr("Cập nhật ứng dụng"), if (force) null else ({ finish() }),
            barButton(R.drawable.ic_refresh, tr("Kiểm tra lại")) { Repo.refresh(this) { if (!isFinishing) render() } },
            listOf(BarMenu(tr("Giới thiệu")) { Common.about(this) })), lp(MATCH, WRAP))
        page.addView(android.view.View(this).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
        body = vbox()
        page.addView(scrollPage(body), lp(MATCH, 0, 1f))
        setContentView(com.projifylab.utilities.core.Nav.wrap(this, page, "settings"))
        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                if (force) moveTaskToBack(true) else finish()
            }
        })
        render()
    }

    override fun onStart() {
        super.onStart()
        Downloader.addListener(listener)
    }

    override fun onStop() {
        Downloader.removeListener(listener)
        super.onStop()
    }

    override fun onResume() {
        super.onResume()
        Installer.resumePending(this)
        render()
    }

    private fun render() {
        body.removeAllViews()
        val u = Repo.updateAvailable(this)
        body.gravity = Gravity.CENTER_HORIZONTAL

        body.addView(appLogo(128), LinearLayout.LayoutParams(dp(128), dp(128)).margins(t = dp(12)))

        if (u == null) {
            body.addView(text(tr("Đang dùng bản mới nhất"), 20f, C.INK, bold = true).apply { gravity = Gravity.CENTER }, lp().margins(t = dp(20)))
            body.addView(text(tr("Phiên bản ${Device.appVersionName(this)}"), 14f, C.MUTED).apply { gravity = Gravity.CENTER }, lp().margins(t = dp(4)))
            body.addView(button(tr("Đóng"), BtnKind.OUTLINE) { finish() }, lp(MATCH, WRAP).margins(t = dp(28)))
            return
        }

        body.addView(text("Utilities ${u.versionName.ifBlank { u.versionCode.toString() }}", 22f, C.INK, bold = true, lines = 2).apply { gravity = Gravity.CENTER }, lp().margins(t = dp(18)))
        body.addView(text(tr("Đang dùng ${Device.appVersionName(this)}") + if (u.size > 0) " · ${Fmt.size(u.size)}" else "", 13f, C.MUTED).apply { gravity = Gravity.CENTER }, lp().margins(t = dp(4)))

        if (u.changelog.isNotBlank()) {
            body.addView(card(18).apply {
                addView(text(tr("Có gì mới"), 14f, C.INK, bold = true))
                addView(text(u.changelog, 14f, C.INK2, lines = 30).apply { setLineSpacing(0f, 1.2f) }, lp().margins(t = dp(8)))
            }, lp().margins(t = dp(22)))
        }

        val job = Downloader.get(jobId)
        val ready = Downloader.downloadedFile(this, jobId)
        if (job != null && (job.state == Downloader.State.RUNNING || job.state == Downloader.State.QUEUED)) {
            body.addView(card(18).apply {
                addView(text(tr("Đang tải ${(job.fraction * 100).toInt()}%"), 14f, C.INK, bold = true))
                addView(progress().apply { progress = (job.fraction * 1000).toInt() }, lp(MATCH, dp(8)).margins(t = dp(10)))
            }, lp().margins(t = dp(14)))
        } else if (job != null && job.state == Downloader.State.FAILED && job.error != null) {
            body.addView(text(job.error ?: "", 13f, C.RED, lines = 3).apply { gravity = Gravity.CENTER }, lp().margins(t = dp(14)))
        }

        val running = job != null && (job.state == Downloader.State.RUNNING || job.state == Downloader.State.QUEUED)
        if (!running) {
            body.addView(button(if (ready != null) tr("Cài đặt cập nhật") else tr("Tải & cài đặt"), BtnKind.PRIMARY) {
                if (ready != null) Installer.install(this, ready)
                else {
                    Device.requestNotify(this)
                    Downloader.start(this, jobId, "Utilities ${u.versionName}", u.url, u.mirror, u.sha256, u.size, true)
                }
            }, lp(MATCH, dp(54)).margins(t = dp(24)))
        }
        if (!force) {
            body.addView(button(tr("Để sau"), BtnKind.OUTLINE) { finish() }, lp(MATCH, WRAP).margins(t = dp(10)))
        }
    }
}
