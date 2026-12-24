# Madar : plan Android (PWA puis TWA)

Paquet : `com.jawladev.madar`. Rien n'est construit avant que l'application web soit en ligne.

## Conditions préalables
1. `https://madar.jawladev.com/` en HTTPS (sous-domaine créé par le propriétaire).
2. PWA complète : `manifest.json`, `sw.js` avec gestionnaire `fetch`, icônes 192, 512 et « maskable ».
3. Mode terrain hors réseau (file d'actions en IndexedDB) : il appartient à la PWA, la TWA ne l'apporte pas.

## Étapes
1. Dossier `android/` : projet TWA (Bubblewrap), sur le modèle de Siraj, à consulter.
2. Nom « Madar », couleurs bleu nuit `#10243f` et orange `#d6760c`, orientation portrait, `fr` / `en` / `ar`.
3. `/.well-known/assetlinks.json` sur le domaine, avec l'empreinte de la clé de signature (sinon la barre d'adresse reste visible).
4. Construction par GitHub Actions : APK de test, puis AAB. Clé de signature et mots de passe en secrets GitHub, jamais dans le dépôt.
5. Essais sur téléphone réel : connexion, tournée hors réseau puis reprise, appel, itinéraire, signature, photo, RTL.
6. Publication sur Google Play : seulement avec l'accord du propriétaire (compte, fiche, politique de confidentialité, déclaration des données).

## Permissions
Internet. Position et appareil photo demandés par le navigateur au moment de la preuve de livraison. Pas de suivi en arrière-plan : une TWA ne le permet pas ; s'il devient nécessaire, il faudra une application native.

## À décider
Clé de signature (qui la crée et la conserve), compte Google Play, diffusion publique ou fichier remis aux clients.
