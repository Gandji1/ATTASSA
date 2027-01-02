package com.attasabook.app

import android.Manifest
import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Intent
import android.content.pm.PackageManager
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.IBinder
import io.livekit.android.AudioOptions
import io.livekit.android.AudioType
import io.livekit.android.ConnectOptions
import io.livekit.android.LiveKit
import io.livekit.android.LiveKitOverrides
import io.livekit.android.RoomOptions
import io.livekit.android.audio.AudioBufferCallback
import io.livekit.android.audio.NoAudioHandler
import io.livekit.android.audio.ScreenAudioCapturer
import io.livekit.android.events.RoomEvent
import io.livekit.android.events.collect
import io.livekit.android.room.Room
import io.livekit.android.room.participant.AudioTrackPublishDefaults
import io.livekit.android.room.participant.VideoTrackPublishDefaults
import io.livekit.android.room.track.LocalAudioTrack
import io.livekit.android.room.track.LocalAudioTrackOptions
import io.livekit.android.room.track.LocalVideoTrack
import io.livekit.android.room.track.LocalVideoTrackOptions
import io.livekit.android.room.track.Track
import io.livekit.android.room.track.VideoCaptureParameter
import io.livekit.android.room.track.VideoEncoding
import io.livekit.android.room.track.screencapture.ScreenCaptureParams
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.cancel
import kotlinx.coroutines.launch
import java.nio.ByteBuffer

/**
 * Diffuse l'écran du téléphone dans un live pendant que la personne utilise une autre application.
 * La notification permanente permet de couper le son ou le micro et d'arrêter.
 */
class EcranService : Service() {
    companion object {
        const val DEMARRER = "com.attasabook.app.ecran.DEMARRER"
        const val ARRETER = "com.attasabook.app.ecran.ARRETER"
        private const val SON = "com.attasabook.app.ecran.SON"
        private const val MICRO = "com.attasabook.app.ecran.MICRO"
        private const val CANAL = "partage_ecran"
        private const val NUMERO = 4201
    }

    /** Un seul son part du téléphone : la voix (le micro) à laquelle on ajoute celui de l'application montrée. */
    private class Melange(var application: ScreenAudioCapturer?) : AudioBufferCallback {
        override fun onBuffer(buffer: ByteBuffer, audioFormat: Int, channelCount: Int, sampleRate: Int, bytesRead: Int, captureTimeNs: Long): Long {
            // Micro coupé : la voix est effacée avant d'ajouter le son de l'application
            if (!Ecran.micro) for (i in 0 until buffer.capacity()) buffer.put(i, 0)
            val app = application
            if (app == null || Build.VERSION.SDK_INT < 29) return captureTimeNs
            app.gain = if (Ecran.son) 1f else 0f
            return app.onBuffer(buffer, audioFormat, channelCount, sampleRate, bytesRead, captureTimeNs)
        }
    }

    private val travail = CoroutineScope(SupervisorJob() + Dispatchers.Main)
    private var salle: Room? = null
    private var capteur: ScreenAudioCapturer? = null
    private var aDuSon = false
    private var aUnePiste = false   // ni son ni micro demandés : rien d'audio n'est publié
    private var arrete = false

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        when (intent?.action) {
            DEMARRER -> demarrer()
            SON -> { Ecran.son = !Ecran.son; actualiser() }
            MICRO -> { Ecran.micro = !Ecran.micro; actualiser() }
            else -> arreter(null)
        }
        return START_NOT_STICKY
    }

    private fun demarrer() {
        val d = Ecran.demande ?: return arreter(null)
        Ecran.demande = null
        if (salle != null) return
        arrete = false
        Ecran.chemin = d.chemin
        val microPermis = checkSelfPermission(Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED
        aDuSon = d.son && microPermis && Build.VERSION.SDK_INT >= 29
        Ecran.son = aDuSon
        Ecran.micro = d.micro && microPermis
        aUnePiste = aDuSon || Ecran.micro

        val notification = notification()
        try {
            if (Build.VERSION.SDK_INT >= 29) {
                var type = ServiceInfo.FOREGROUND_SERVICE_TYPE_MEDIA_PROJECTION
                if (Build.VERSION.SDK_INT >= 30 && aUnePiste) type = type or ServiceInfo.FOREGROUND_SERVICE_TYPE_MICROPHONE
                startForeground(NUMERO, notification, type)
            } else startForeground(NUMERO, notification)
        } catch (e: Exception) {
            return arreter(getString(R.string.ecran_erreur))
        }

        val room = LiveKit.create(
            applicationContext,
            options = RoomOptions(
                // Pas de traitement de voix sur ce qui sera mélangé : la musique doit passer telle quelle
                audioTrackCaptureDefaults = LocalAudioTrackOptions(noiseSuppression = false, echoCancellation = false, autoGainControl = false, highPassFilter = false, typingNoiseDetection = false),
                audioTrackPublishDefaults = AudioTrackPublishDefaults(audioBitrate = 64_000, dtx = false),
                // 720p suffit pour lire un écran, et reste raisonnable en données mobiles
                screenShareTrackCaptureDefaults = LocalVideoTrackOptions(isScreencast = true, captureParams = VideoCaptureParameter(1280, 720, 20)),
                screenShareTrackPublishDefaults = VideoTrackPublishDefaults(videoEncoding = VideoEncoding(1_500_000, 20), simulcast = true),
            ),
            // Le son des autres applications doit continuer : ni mode « appel », ni prise de la priorité audio
            overrides = LiveKitOverrides(audioOptions = AudioOptions(audioOutputType = AudioType.MediaAudioType(), audioHandler = NoAudioHandler())),
        )
        salle = room

        travail.launch {
            launch {
                room.events.collect { e ->
                    // Live terminé, ou arrêt demandé depuis la page du live
                    if (e is RoomEvent.Disconnected) arreter(null)
                }
            }
            try {
                room.connect(d.adresse, d.jeton, ConnectOptions(autoSubscribe = false))
                val ok = room.localParticipant.setScreenShareEnabled(true, ScreenCaptureParams(
                    mediaProjectionPermissionResultData = d.projection,
                    notificationId = NUMERO,
                    notification = notification,
                    onStop = { travail.launch { arreter(null) } },   // arrêté depuis Android (barre d'état, verrouillage)
                ))
                if (!ok) return@launch arreter(getString(R.string.ecran_erreur))
                if (aUnePiste) sonner(room)
                Ecran.enCours = true
                Ecran.observateur?.invoke(null)
                actualiser()
            } catch (e: Exception) {
                arreter(getString(R.string.ecran_reseau))
            }
        }
    }

    /** Publie le micro et y mélange le son de l'application montrée. */
    private suspend fun sonner(room: Room) {
        room.localParticipant.setMicrophoneEnabled(true)
        val micro = room.localParticipant.getTrackPublication(Track.Source.MICROPHONE)?.track as? LocalAudioTrack ?: return
        if (aDuSon && Build.VERSION.SDK_INT >= 29 && checkSelfPermission(Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED) {
            val image = room.localParticipant.getTrackPublication(Track.Source.SCREEN_SHARE)?.track as? LocalVideoTrack
            capteur = ScreenAudioCapturer.createFromScreenShareTrack(image)
        }
        micro.setAudioBufferCallback(Melange(capteur))
    }

    private fun arreter(erreur: String?) {
        if (arrete) return
        arrete = true
        val room = salle
        salle = null
        (room?.localParticipant?.getTrackPublication(Track.Source.MICROPHONE)?.track as? LocalAudioTrack)?.setAudioBufferCallback(null)
        if (Build.VERSION.SDK_INT >= 29) capteur?.releaseAudioResources()
        capteur = null
        room?.disconnect()
        room?.release()
        Ecran.enCours = false
        Ecran.observateur?.invoke(erreur)
        if (Build.VERSION.SDK_INT >= 24) stopForeground(STOP_FOREGROUND_REMOVE) else @Suppress("DEPRECATION") stopForeground(true)
        stopSelf()
    }

    override fun onDestroy() {
        arreter(null)
        travail.cancel()
        super.onDestroy()
    }

    // ───────────── notification ─────────────
    private fun actualiser() = (getSystemService(NOTIFICATION_SERVICE) as NotificationManager).notify(NUMERO, notification())

    private fun commande(action: String, code: Int) = PendingIntent.getService(this, code, Intent(this, EcranService::class.java).setAction(action), PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)

    private fun notification(): Notification {
        if (Build.VERSION.SDK_INT >= 26) {
            (getSystemService(NOTIFICATION_SERVICE) as NotificationManager)
                .createNotificationChannel(NotificationChannel(CANAL, getString(R.string.canal_ecran), NotificationManager.IMPORTANCE_LOW))
        }
        @Suppress("DEPRECATION")
        val n = if (Build.VERSION.SDK_INT >= 26) Notification.Builder(this, CANAL) else Notification.Builder(this)
        n.setSmallIcon(R.drawable.ic_notification)
            .setContentTitle(getString(R.string.ecran_en_cours))
            .setContentText(getString(R.string.ecran_notification))
            .setOngoing(true)
            .setOnlyAlertOnce(true)
            .setContentIntent(PendingIntent.getActivity(this, 0, Intent(this, EcranActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK), PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT))
        fun action(texte: Int, quoi: String, code: Int) = n.addAction(Notification.Action.Builder(null, getString(texte), commande(quoi, code)).build())
        action(R.string.ecran_arreter_court, ARRETER, 1)
        if (aDuSon) action(if (Ecran.son) R.string.ecran_couper_son else R.string.ecran_remettre_son, SON, 2)
        if (aUnePiste) action(if (Ecran.micro) R.string.ecran_couper_micro else R.string.ecran_remettre_micro, MICRO, 3)
        return n.build()
    }
}
