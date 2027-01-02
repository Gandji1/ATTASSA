package com.attasabook.app

import android.content.Intent

/** Ce que l'écran de confirmation transmet au service qui diffuse, et l'état du partage en cours. */
object Ecran {
    class Demande(
        val adresse: String,      // serveur vidéo
        val jeton: String,        // ne permet que d'émettre l'écran et le son, dans ce seul live
        val chemin: String,       // page du live sur le site
        val titre: String,
        val projection: Intent,   // l'accord d'Android pour capturer l'écran
        val son: Boolean,
        val micro: Boolean,
    )

    // En mémoire seulement : le jeton n'est jamais écrit sur le téléphone
    @Volatile var demande: Demande? = null
    @Volatile var enCours = false
    @Volatile var chemin: String? = null
    @Volatile var son = true
    @Volatile var micro = true

    /** Prévient l'écran de contrôle ouvert (démarrage, arrêt, erreur). */
    @Volatile var observateur: ((erreur: String?) -> Unit)? = null
}
