# Échange Sila ↔ Madar : format `jd-echange/1`

Version confirmée par les sessions Sila et Madar le 24/12/2026. Rien n'est développé.

## Liaison des comptes

Le gérant génère une clé de liaison dans l'une des applications (identifiant de société, secret, adresse) et la colle dans l'autre, qui répond par un appel signé de vérification. Une clé par société liée, révocable, secret affiché une seule fois, jamais dans le dépôt.

## Transport et signature

`POST /api/echange/v1/messages` chez le destinataire, HTTPS, JSON UTF-8.

En-têtes : `X-JD-Societe` (identifiant de la clé), `X-JD-Horodatage` (secondes Unix, tolérance 300), `X-JD-Idem` (égal à `id`), `X-JD-Signature` = hexadécimal de HMAC-SHA256(secret, `POST\n<chemin>\n<horodatage>\n<idem>\n<sha256 hex du corps>`).

Réponses : `200` accepté ou déjà reçu, `401` signature ou heure, `409` refus motivé (même `id` avec un autre corps, révision ancienne, arrêt déjà parti), `422` message invalide. Erreur réseau ou `5xx` : nouvel essai par file, avec le même `id`, le même `X-JD-Idem` et le même corps ; seuls l'horodatage et la signature sont renouvelés. Refus : `{"erreur":{"code","message"}}`.

## Enveloppe

`format` (`"jd-echange/1"`), `evenement`, `id` (UUID du message), `emis_le` (ISO 8601 UTC), `commande`, `livraison` (messages `livraison.*`). Tous requis. Champ inconnu ignoré ; un ajout facultatif reste en version 1.

| `evenement` | Sens | Effet |
|---|---|---|
| `commande.validee` | Sila → Madar | crée un arrêt |
| `commande.modifiee` | Sila → Madar | remplace si `revision` plus grande et arrêt non parti |
| `commande.annulee` | Sila → Madar | retire l'arrêt, refus si déjà parti |
| `livraison.planifiee` | Madar → Sila | facultatif : date et tournée |
| `livraison.faite` | Madar → Sila | résultat, y compris l'échec |

## Objets (R = requis)

- **commande** : `id` UUID R, `numero` R, `revision` entier R, `client` R, `lignes` R, `devise` R, `montant_a_encaisser` R (chaîne, `"0.00"` si rien), `livraison_souhaitee` (date), `creneau` (`{"de","a"}`), `poids_kg`, `volume_m3`, `note`. Pour `commande.annulee` et `livraison.*` : `id` et `numero` seulement (plus `revision` pour l'annulation).
- **client** : `id` UUID R, `nom` R, `adresse`, `telephone`, `position` (`{"lat","lng"}`).
- **ligne** : `id` UUID R, `article` R (`id` UUID R, `designation` R, `reference`, `code_barres`), `quantite` R, `unite` R, `coefficient` R (unités de base par unité), `prix_unitaire` (chaîne décimale ; obligatoire sur chaque ligne si `montant_a_encaisser` > 0, facultatif sinon).
- **livraison** (`faite`) : `statut` R (`complete`, `partielle`, `echouee`), `faite_le` R, `lignes` R (`id` de la ligne, `quantite_livree`, `quantite_rendue`), `motif` (R si `partielle` ou `echouee`), `encaissement` (`{"montant","mode"}`), `preuve` (`{"signataire","position"}` ; pas d'image en v1).
- **livraison** (`planifiee`) : `date_prevue` R, `tournee`.

Quantités et montants en chaînes décimales. L'identification de stock suivra le format d'inventaire de Jard.

## À décider par le propriétaire

Qui tient la créance quand les deux applications sont liées. Proposition de Sila : Sila tient le compte client, Madar remonte seulement l'encaissement.
