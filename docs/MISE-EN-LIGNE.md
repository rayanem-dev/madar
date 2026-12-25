# Mise en ligne de Madar (gestes du propriétaire)

## 1. Chez l'hébergeur
- Sous-domaine `madar.jawladev.com` avec certificat HTTPS, PHP 8.3 ou plus (pdo_mysql, mbstring, openssl, curl).
- Une base MySQL / MariaDB vide et son utilisateur. Les tables se créent seules.
- Boîte `madar@jawladev.com` (expéditeur des invitations).

## 2. Dans GitHub : Settings → Secrets and variables → Actions
| Secret | Contenu |
|---|---|
| `FTP_USERNAME`, `FTP_PASSWORD` | accès FTPS |
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` | la base |
| `JAWLA_ADMIN_KEY` | 32 caractères au hasard ou plus, à saisir aussi dans la console JawlaDev |
| `MADAR_BACKUP_KEY` | 32 caractères au hasard ou plus ; **à conserver ailleurs** : sans elle les sauvegardes sont illisibles |

Variables : `FTP_DIR` (dossier du sous-domaine, obligatoire). Ne pas créer `DATA_DIR`. `ANDROID_SHA256` plus tard (étape 5).
`INSTALL_KEY` n'est pas utilisé par Madar.

## 3. Publier
Onglet **Actions** → « Publier sur madar.jawladev.com (FTPS) » → **Run workflow** (branche `main`).
Le workflow finit par vérifier que le site répond, que la base fonctionne et que les fichiers privés sont fermés.

## 4. Vérifier à la main
- Connexion à la démonstration : code `DEMO`, identifiant `demo`, mot de passe `demo`.
- Depuis la console JawlaDev : créer une évaluation avec votre adresse, recevoir l'e-mail, choisir le mot de passe.
- Sur un téléphone : installer, démarrer une tournée, couper le réseau, livrer, rétablir le réseau.

## 5. Android
- **Essai** : l'APK `madar-essai` est joint à chaque exécution du workflow « Essais ». Il affiche la barre d'adresse (normal sans la clé définitive).
- **Version définitive** : voir `android/LISEZMOI.md` (clé de signature, secrets `ANDROID_KEYSTORE_BASE64` et `ANDROID_KEYSTORE_PASSWORD`, variable `ANDROID_SHA256`, republier, puis workflow « Android »).

## 6. Après
Repasser le dépôt en privé. Annoncer l'adresse à la session JawlaDev pour « prête pour la vitrine ».
