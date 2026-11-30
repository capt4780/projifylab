package com.projifylab.utilities.ui

import android.content.Context
import android.content.Intent
import android.os.Bundle
import android.widget.FrameLayout
import androidx.activity.OnBackPressedCallback
import androidx.appcompat.app.AppCompatActivity
import androidx.fragment.app.Fragment
import com.projifylab.utilities.R

/** Mở một tiện ích (Kho APK, Quản lý file) thành màn hình con có nút quay lại. */
class HostActivity : AppCompatActivity() {

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val holder = FrameLayout(this).apply { id = R.id.pl_content }
        val key = if (intent.getStringExtra(EXTRA_SCREEN) == SCREEN_FILES) "files" else "store"
        setContentView(com.projifylab.utilities.core.Nav.wrap(this, holder, key))
        if (savedInstanceState == null) {
            val f: Fragment = when (intent.getStringExtra(EXTRA_SCREEN)) {
                SCREEN_STORE -> StoreFragment()
                else -> FilesFragment().apply {
                    intent.getStringExtra(EXTRA_PATH)?.let { arguments = Bundle().apply { putString(FilesFragment.ARG_PATH, it) } }
                }
            }
            supportFragmentManager.beginTransaction().add(R.id.pl_content, f, TAG).commitNow()
        }
        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                val f = supportFragmentManager.findFragmentByTag(TAG)
                if (f is BackHandler && f.onBack()) return
                finish()
            }
        })
    }

    companion object {
        private const val TAG = "screen"
        const val EXTRA_SCREEN = "screen"
        const val EXTRA_PATH = "path"
        const val SCREEN_STORE = "store"
        const val SCREEN_FILES = "files"

        fun openStore(ctx: Context) {
            ctx.startActivity(Intent(ctx, HostActivity::class.java).putExtra(EXTRA_SCREEN, SCREEN_STORE))
        }

        fun openFiles(ctx: Context, path: String? = null) {
            ctx.startActivity(Intent(ctx, HostActivity::class.java).putExtra(EXTRA_SCREEN, SCREEN_FILES).putExtra(EXTRA_PATH, path))
        }
    }
}
