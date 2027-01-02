package com.attasabook.app

import android.Manifest
import android.app.Activity
import android.content.Intent
import android.content.pm.PackageManager
import android.content.pm.ResolveInfo
import android.graphics.Color
import android.graphics.Typeface
import android.media.projection.MediaProjectionManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.view.Gravity
import android.view.View
import android.view.ViewGroup
import android.widget.Button
import android.widget.CheckBox
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL
import kotlin.concurrent.thread

/**
 * « Partager l'écran » d'un live.
 *
 * La page du live ouvre cette fenêtre avec un code à usage unique (attasa://ecran?code=…). Le code est échangé auprès du
 * site de l'application (jamais d'une autre adresse) ; la personne confirme, puis Android demande quoi montrer.
 * Rien n'est diffusé sans ces deux accords.
 */
class EcranActivity : Activity() {
    private var billet: JSONObject? = null
    private var avecSon = true
    private var avecMicro = true
    private val site by lazy { getString(R.string.site_url) }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        Ecran.observateur = { erreur -> runOnUiThread { if (erreur != null) message(erreur) else if (Ecran.enCours) controle() else fermer() } }
        ouvrir(intent)
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        ouvrir(intent)
    }

    override fun onDestroy() {
        Ecran.observateur = null
        super.onDestroy()
    }

    private fun ouvrir(intent: Intent) {
        val code = intent.data?.getQueryParameter("code")
        // Touché depuis la notification, ou lien rouvert pendant un partage : les commandes
        if (Ecran.enCours) return controle()
        if (code == null || !code.matches(Regex("[A-Za-z0-9]{48}"))) return message(getString(R.string.ecran_depuis_live))
        message(getString(R.string.ecran_connexion))
        thread {
            try {
                val c = URL("$site/ecran-android/echange").openConnection() as HttpURLConnection
                c.requestMethod = "POST"
                c.connectTimeout = 15000
                c.readTimeout = 15000
                c.doOutput = true
                c.instanceFollowRedirects = false
                c.setRequestProperty("Content-Type", "application/json")
                c.setRequestProperty("Accept", "application/json")
                c.outputStream.use { it.write(JSONObject().put("code", code).toString().toByteArray()) }
                val ok = c.responseCode == 200
                val corps = (if (ok) c.inputStream else c.errorStream)?.bufferedReader()?.use { it.readText() } ?: ""
                val json = try { JSONObject(corps) } catch (e: Exception) { JSONObject() }
                runOnUiThread {
                    if (ok && json.has("token")) { billet = json; confirmation() }
                    else message(json.optString("message").ifBlank { getString(R.string.ecran_erreur) })
                }
            } catch (e: Exception) {
                runOnUiThread { message(getString(R.string.ecran_reseau)) }
            }
        }
    }

    // ───────────── écrans ─────────────
    private fun page(remplir: LinearLayout.() -> Unit) {
        val colonne = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(dp(20), dp(28), dp(20), dp(28))
            remplir()
        }
        setContentView(ScrollView(this).apply { fitsSystemWindows = true; addView(colonne) })
    }

    private fun LinearLayout.texte(t: CharSequence, taille: Float = 16f, gras: Boolean = false) = addView(TextView(context).apply {
        text = t; textSize = taille; setTextColor(Color.parseColor("#111827")); setPadding(0, dp(6), 0, dp(10))
        if (gras) setTypeface(typeface, Typeface.BOLD)
    })

    private fun LinearLayout.bouton(t: CharSequence, principal: Boolean, action: () -> Unit) = addView(Button(context).apply {
        text = t; isAllCaps = false; textSize = 16f
        if (principal) { setBackgroundColor(resources.getColor(R.color.theme_color, theme)); setTextColor(Color.WHITE) }
        setOnClickListener { action() }
    }, LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(52)).apply { topMargin = dp(10) })

    private fun message(t: String) = page {
        texte(getString(R.string.ecran_titre), 22f, true)
        texte(t)
        bouton(getString(R.string.ecran_retour), false) { fermer() }
    }

    private fun confirmation() = page {
        val b = billet ?: return@page
        texte(getString(R.string.ecran_titre), 22f, true)
        texte(getString(R.string.ecran_confirmer, b.optString("titre"), b.optString("animateur")))
        texte(getString(R.string.ecran_attention), 14f)
        val son = CheckBox(context).apply { text = getString(R.string.ecran_son); textSize = 16f; isChecked = avecSon }
        // Android ne donne le son des autres applications qu'à partir de la version 10
        if (Build.VERSION.SDK_INT >= 29) addView(son) else texte(getString(R.string.ecran_son_ancien), 14f)
        val micro = CheckBox(context).apply { text = getString(R.string.ecran_micro); textSize = 16f; isChecked = avecMicro }
        addView(micro)
        bouton(getString(R.string.ecran_commencer), true) {
            avecSon = Build.VERSION.SDK_INT >= 29 && son.isChecked
            avecMicro = micro.isChecked
            autorisations()
        }
        bouton(getString(R.string.ecran_annuler), false) { fermer() }
    }

    private fun controle() = page {
        texte(getString(R.string.ecran_en_cours), 22f, true)
        texte(getString(R.string.ecran_choisir_appli))
        bouton(getString(R.string.ecran_retour_live), true) { retourLive() }
        bouton(getString(R.string.ecran_arreter), false) { startService(Intent(context, EcranService::class.java).setAction(EcranService.ARRETER)) }
        texte(getString(R.string.ecran_applications), 16f, true)
        for (appli in applications()) addView(ligne(appli))
    }

    private fun applications(): List<ResolveInfo> = packageManager
        .queryIntentActivities(Intent(Intent.ACTION_MAIN).addCategory(Intent.CATEGORY_LAUNCHER), 0)
        .filter { it.activityInfo.packageName != packageName }
        .sortedBy { it.loadLabel(packageManager).toString().lowercase() }

    private fun ligne(appli: ResolveInfo): View = LinearLayout(this).apply {
        orientation = LinearLayout.HORIZONTAL
        gravity = Gravity.CENTER_VERTICAL
        setPadding(0, dp(8), 0, dp(8))
        isClickable = true
        addView(ImageView(context).apply { setImageDrawable(appli.loadIcon(packageManager)) }, LinearLayout.LayoutParams(dp(40), dp(40)))
        addView(TextView(context).apply { text = appli.loadLabel(packageManager); textSize = 16f; setTextColor(Color.parseColor("#111827")); setPadding(dp(14), 0, 0, 0) })
        setOnClickListener {
            packageManager.getLaunchIntentForPackage(appli.activityInfo.packageName)?.let { startActivity(it.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)) }
        }
    }

    private fun retourLive() {
        val chemin = Ecran.chemin ?: return fermer()
        startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(site + chemin))
            .setClassName(this, "com.google.androidbrowserhelper.trusted.LauncherActivity")
            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
        finish()
    }

    private fun fermer() = finish()

    // ───────────── accords ─────────────
    private fun autorisations() {
        val voulues = mutableListOf<String>()
        if (avecSon || avecMicro) voulues.add(Manifest.permission.RECORD_AUDIO)
        if (Build.VERSION.SDK_INT >= 33) voulues.add(Manifest.permission.POST_NOTIFICATIONS)
        val manquantes = voulues.filter { checkSelfPermission(it) != PackageManager.PERMISSION_GRANTED }
        if (manquantes.isEmpty()) demanderEcran() else requestPermissions(manquantes.toTypedArray(), 1)
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        // Micro refusé : on partage quand même l'image, sans son
        if (checkSelfPermission(Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED) { avecSon = false; avecMicro = false }
        demanderEcran()
    }

    private fun demanderEcran() {
        val gestionnaire = getSystemService(MEDIA_PROJECTION_SERVICE) as MediaProjectionManager
        // Android 14 et plus propose lui-même « une seule application » ou « tout l'écran »
        startActivityForResult(gestionnaire.createScreenCaptureIntent(), 2)
    }

    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        if (requestCode != 2) return
        val b = billet
        if (resultCode != RESULT_OK || data == null || b == null) return confirmation()
        Ecran.demande = Ecran.Demande(b.getString("url"), b.getString("token"), b.optString("chemin"), b.optString("titre"), data, avecSon, avecMicro)
        message(getString(R.string.ecran_demarrage))
        startForegroundServiceCompat(Intent(this, EcranService::class.java).setAction(EcranService.DEMARRER))
    }

    private fun startForegroundServiceCompat(i: Intent) {
        if (Build.VERSION.SDK_INT >= 26) startForegroundService(i) else startService(i)
    }

    private fun dp(n: Int) = (n * resources.displayMetrics.density).toInt()
}
