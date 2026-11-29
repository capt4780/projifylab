package com.projifylab.utilities.transfer

import android.os.Bundle
import android.widget.FrameLayout
import androidx.activity.OnBackPressedCallback
import androidx.appcompat.app.AppCompatActivity
import com.projifylab.utilities.R
import com.projifylab.utilities.ui.BackHandler
import com.projifylab.utilities.ui.FilesFragment

/** Mở thư mục đã nhận mà không ngắt phiên Gởi & nhận đang chạy. */
class FolderActivity : AppCompatActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(FrameLayout(this).apply { id = R.id.pl_content })
        if (savedInstanceState == null) {
            val f = FilesFragment().apply {
                arguments = Bundle().apply { putString(FilesFragment.ARG_PATH, intent.getStringExtra(EXTRA_PATH)) }
            }
            supportFragmentManager.beginTransaction().add(R.id.pl_content, f, "files").commitNow()
        }
        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                val f = supportFragmentManager.findFragmentByTag("files")
                if (f is BackHandler && f.onBack()) return
                finish()
            }
        })
    }

    companion object {
        const val EXTRA_PATH = "path"
    }
}
