# Activité web de confiance : rien de spécifique (la bibliothèque fournit ses propres règles).
# Partage d'écran : la bibliothèque vidéo est appelée depuis le code natif
-keep class livekit.** { *; }
-keep class io.livekit.** { *; }
-dontwarn org.slf4j.**
-dontwarn javax.naming.**
# Classe produite à la compilation de WebRTC, absente de la bibliothèque publiée et jamais appelée
-dontwarn livekit.org.jni_zero.JniZeroJni
