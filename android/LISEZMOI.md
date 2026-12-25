# Application Android (TWA) `com.jawladev.madar`

Projet généré avec Bubblewrap depuis `twa-manifest.json`. L'APK et l'AAB se construisent (essai en session le 25/12, signature vérifiée avec une clé jetable). **Jamais essayé sur un téléphone ; workflow GitHub jamais lancé.**

Si le projet est régénéré avec Bubblewrap, remettre `mavenCentral()` à la place de `jcenter()` dans `build.gradle`, et `minifyEnabled false` dans `app/build.gradle` (sinon plantage au lancement).

À faire par le propriétaire, après la mise en ligne du site :
1. Créer la clé de signature (la garder en lieu sûr, jamais dans le dépôt) :
   `keytool -genkeypair -v -keystore madar.keystore -alias madar -keyalg RSA -keysize 2048 -validity 10000`
2. Secrets GitHub : `ANDROID_KEYSTORE_BASE64` (`base64 -w0 madar.keystore`) et `ANDROID_KEYSTORE_PASSWORD` (même mot de passe pour le magasin et la clé).
3. Variable GitHub `ANDROID_SHA256` : l'empreinte affichée par `keytool -list -v -keystore madar.keystore` ; le déploiement écrit alors `/.well-known/assetlinks.json`.
4. Lancer le workflow « Android ».

Limite : une TWA ne permet pas de suivre la position en arrière-plan.
