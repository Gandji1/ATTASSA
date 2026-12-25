package com.attasabook.app;

import android.annotation.SuppressLint;
import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.media.AudioAttributes;
import android.media.RingtoneManager;
import android.os.Build;

import androidx.annotation.NonNull;

import com.google.androidbrowserhelper.trusted.DelegationService;

/**
 * Les notifications du site sont affichées par l'application. Pour un appel entrant, elles passent par
 * un canal « Appels entrants » qui joue LA SONNERIE DU TÉLÉPHONE, en boucle, jusqu'à ce que la personne
 * réponde, refuse, ou pendant 45 secondes au plus. Tout le reste garde le comportement habituel.
 *
 * Le site marque ces notifications par l'étiquette « attasa-appel-… » ; celle qui sonne porte les boutons
 * Décrocher / Refuser, celle qui annonce « Appel manqué » n'en a pas.
 */
public class AppelService extends DelegationService {

    private static final String MARQUE = "attasa-appel-";
    private static final String CANAL = "appels-entrants";
    private static final long DUREE_MS = 45_000L;

    // L'autorisation est vérifiée par areNotificationsEnabled() ; sans elle Android n'affiche rien, sans erreur
    @SuppressLint("MissingPermission")
    @Override
    public boolean onNotifyNotificationWithChannel(@NonNull String platformTag, int platformId,
            @NonNull Notification notification, @NonNull String channelName) {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O && platformTag.contains(MARQUE)) {
            NotificationManager manager = (NotificationManager) getSystemService(NOTIFICATION_SERVICE);
            boolean sonne = notification.actions != null && notification.actions.length > 0;
            if (manager != null && manager.areNotificationsEnabled()) {
                if (sonne) {
                    creerCanal(manager);
                    Notification appel = Notification.Builder.recoverBuilder(this, notification)
                            .setChannelId(CANAL)
                            .setCategory(Notification.CATEGORY_CALL)
                            .setOnlyAlertOnce(false)
                            .setTimeoutAfter(DUREE_MS)
                            .build();
                    appel.flags |= Notification.FLAG_INSISTENT;   // la sonnerie se répète
                    manager.notify(platformTag, platformId, appel);
                    return true;
                }
                manager.cancel(platformTag, platformId);          // coupe la sonnerie avant « Appel manqué »
            }
        }
        return super.onNotifyNotificationWithChannel(platformTag, platformId, notification, channelName);
    }

    @androidx.annotation.RequiresApi(Build.VERSION_CODES.O)
    private void creerCanal(NotificationManager manager) {
        NotificationChannel canal = new NotificationChannel(CANAL, getString(R.string.canal_appels), NotificationManager.IMPORTANCE_HIGH);
        canal.setSound(RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE), new AudioAttributes.Builder()
                .setUsage(AudioAttributes.USAGE_NOTIFICATION_RINGTONE)
                .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
                .build());
        canal.enableVibration(true);
        canal.setVibrationPattern(new long[] {0, 800, 400, 800, 400});
        canal.setLockscreenVisibility(Notification.VISIBILITY_PUBLIC);
        manager.createNotificationChannel(canal);   // sans effet s'il existe : les réglages de la personne sont gardés
    }
}
