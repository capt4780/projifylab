package com.projifylab.utilities.ui

import android.content.Context
import android.content.Intent
import android.os.Bundle
import android.view.Menu
import android.view.View
import android.widget.FrameLayout
import android.widget.LinearLayout
import androidx.activity.OnBackPressedCallback
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.fragment.app.Fragment
import com.google.android.material.bottomnavigation.BottomNavigationView
import com.google.android.material.navigation.NavigationBarView
import com.google.android.material.navigationrail.NavigationRailView
import com.projifylab.utilities.R
import com.projifylab.utilities.core.C
import com.projifylab.utilities.core.MATCH
import com.projifylab.utilities.core.Repo
import com.projifylab.utilities.core.isWide
import com.projifylab.utilities.core.lp
import com.projifylab.utilities.download.Installer

/** Màn hình nào xử lý được nút Quay lại (ví dụ Quản lý file lùi thư mục). */
interface BackHandler {
    fun onBack(): Boolean
}

class MainActivity : AppCompatActivity() {

    private lateinit var nav: NavigationBarView
    private val tabs = listOf(
        Triple(TAB_HOME, "Tiện ích", R.drawable.ic_grid),
        Triple(TAB_STORE, "Kho APK", R.drawable.ic_store),
        Triple(TAB_FILES, "File", R.drawable.ic_folder),
        Triple(TAB_SETTINGS, "Cài đặt", R.drawable.ic_settings),
    )
    private var current = TAB_HOME

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        current = savedInstanceState?.getString(STATE_TAB) ?: intent.getStringExtra(EXTRA_TAB) ?: TAB_HOME

        val content = FrameLayout(this).apply { id = R.id.pl_content }
        val wide = isWide()
        nav = if (wide) NavigationRailView(this) else BottomNavigationView(this)
        nav.setBackgroundColor(C.CARD)
        nav.itemIconTintList = ContextCompat.getColorStateList(this, R.color.nav_item)
        nav.itemTextColor = ContextCompat.getColorStateList(this, R.color.nav_item)
        nav.labelVisibilityMode = NavigationBarView.LABEL_VISIBILITY_LABELED
        tabs.forEachIndexed { i, (key, title, icon) ->
            nav.menu.add(Menu.NONE, key.hashCode(), i, title).setIcon(icon)
        }
        nav.setOnItemSelectedListener { item ->
            val key = tabs.firstOrNull { it.first.hashCode() == item.itemId }?.first ?: TAB_HOME
            show(key)
            true
        }

        val root = LinearLayout(this).apply {
            setBackgroundColor(C.BG)
            if (wide) {
                orientation = LinearLayout.HORIZONTAL
                addView(nav, LinearLayout.LayoutParams(LinearLayout.LayoutParams.WRAP_CONTENT, MATCH))
                addView(View(context).apply { setBackgroundColor(C.LINE) }, LinearLayout.LayoutParams(1, MATCH))
                addView(content, lp(0, MATCH, 1f))
            } else {
                orientation = LinearLayout.VERTICAL
                addView(content, lp(MATCH, 0, 1f))
                addView(View(context).apply { setBackgroundColor(C.LINE) }, lp(MATCH, 1))
                addView(nav, lp(MATCH, LinearLayout.LayoutParams.WRAP_CONTENT))
            }
        }
        setContentView(root)

        nav.selectedItemId = current.hashCode()
        if (supportFragmentManager.findFragmentByTag(current) == null) show(current)

        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                val f = supportFragmentManager.findFragmentByTag(current)
                if (f is BackHandler && f.isVisible && f.onBack()) return
                if (current != TAB_HOME) {
                    selectTab(TAB_HOME)
                    return
                }
                isEnabled = false
                onBackPressedDispatcher.onBackPressed()
                isEnabled = true
            }
        })

        Repo.refresh(this) { ok ->
            if (ok) Repo.updateAvailable(this)?.let { u -> if (u.force) startActivity(Intent(this, UpdateActivity::class.java)) }
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        intent.getStringExtra(EXTRA_TAB)?.let { tab ->
            selectTab(tab)
            intent.getStringExtra(EXTRA_PATH)?.let { path ->
                (supportFragmentManager.findFragmentByTag(TAB_FILES) as? FilesFragment)?.openPath(path)
            }
        }
    }

    override fun onResume() {
        super.onResume()
        Installer.resumePending(this)
    }

    override fun onSaveInstanceState(outState: Bundle) {
        super.onSaveInstanceState(outState)
        outState.putString(STATE_TAB, current)
    }

    fun selectTab(key: String) {
        nav.selectedItemId = key.hashCode()
    }

    private fun create(key: String): Fragment = when (key) {
        TAB_STORE -> StoreFragment()
        TAB_FILES -> FilesFragment().apply {
            intent.getStringExtra(EXTRA_PATH)?.let { arguments = Bundle().apply { putString(FilesFragment.ARG_PATH, it) } }
        }
        TAB_SETTINGS -> SettingsFragment()
        else -> HomeFragment()
    }

    private fun show(key: String) {
        current = key
        val fm = supportFragmentManager
        val tx = fm.beginTransaction()
        tabs.forEach { (k, _, _) ->
            val f = fm.findFragmentByTag(k)
            if (k == key) {
                if (f == null) tx.add(R.id.pl_content, create(k), k) else tx.show(f)
            } else if (f != null) {
                tx.hide(f)
            }
        }
        tx.commitNowAllowingStateLoss()
    }

    companion object {
        const val TAB_HOME = "home"
        const val TAB_STORE = "store"
        const val TAB_FILES = "files"
        const val TAB_SETTINGS = "settings"
        const val EXTRA_TAB = "tab"
        const val EXTRA_PATH = "path"
        private const val STATE_TAB = "tab"

        fun openFiles(ctx: Context, path: String) {
            ctx.startActivity(
                Intent(ctx, MainActivity::class.java)
                    .putExtra(EXTRA_TAB, TAB_FILES)
                    .putExtra(EXTRA_PATH, path)
                    .addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP or Intent.FLAG_ACTIVITY_CLEAR_TOP)
            )
        }
    }
}
