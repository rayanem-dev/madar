<?php
// Essais de l'API sur une base MySQL / MariaDB VIDE : bash tests/lancer.sh
declare(strict_types=1);
require __DIR__ . '/../web/src/base.php';
require __DIR__ . '/../web/src/api.php';
require __DIR__ . '/../web/src/livraisons.php';

$base = getenv('MADAR_URL');
$n = 0;
$ko = 0;
function verifie(string $quoi, bool $ok): void
{
    global $n, $ko;
    $n++;
    if (!$ok) {
        $ko++;
        echo "ÉCHEC : $quoi\n";
    }
}
final class Client
{
    private string $cookie = '';
    public string $jeton = '';

    public function appel(string $a, ?array $corps = null, ?string $jeton = null): array
    {
        global $base;
        $c = curl_init("$base/api.php?a=$a");
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIE => $this->cookie]);
        if ($corps !== null) {
            curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode((object) $corps),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Jeton: ' . ($jeton ?? $this->jeton)]]);
        }
        $r = (string) curl_exec($c);
        $t = curl_getinfo($c, CURLINFO_HEADER_SIZE);
        if (preg_match('/^Set-Cookie: (madar=[^;]+)/mi', substr($r, 0, $t), $m)) {
            $this->cookie = $m[1];
        }
        return [curl_getinfo($c, CURLINFO_RESPONSE_CODE), json_decode(substr($r, $t), true)];
    }

    public function connecte(string $societe, string $identifiant, string $mdp = 'essai-12345'): int
    {
        [$s] = $this->appel('connexion', compact('societe', 'identifiant') + ['mot_de_passe' => $mdp]);
        if ($s === 200) {
            $this->jeton = $this->appel('moi')[1]['jeton'];
        }
        return $s;
    }

    public function ok(string $a, array $corps = []): mixed
    {
        [$s, $j] = $this->appel($a, $corps);
        verifie("$a répond 200 (reçu $s " . json_encode($j) . ')', $s === 200);
        return $j['donnees'] ?? null;
    }
}

creer_societe('DEMOA', 'Société fictive A', 'gerant', 'essai-12345');
creer_societe('DEMOB', 'Société fictive B', 'gerant', 'essai-12345');
$a = new Client();
$b = new Client();
verifie('mauvais mot de passe refusé', $a->connecte('DEMOA', 'gerant', 'faux-12345') === 401);
verifie('sans session : 401', $a->appel('clients.liste', [])[0] === 401);
verifie('connexion A', $a->connecte('demoa', 'gerant') === 200);
verifie('connexion B', $b->connecte('DEMOB', 'gerant') === 200);
verifie('sans jeton anti-CSRF : 403', $a->appel('clients.liste', [], 'x')[0] === 403);
verifie('écriture par GET refusée', $a->appel('clients.enregistrer')[0] === 405);

$c1 = $a->ok('clients.enregistrer', ['nom' => 'Épicerie Exemple A', 'plafond' => '1500,50', 'actif' => true])['id'];
$c2 = $a->ok('clients.enregistrer', ['nom' => 'Café Exemple B', 'lat' => '36.75', 'lng' => '3.05', 'actif' => true])['id'];
verifie('nom obligatoire', $a->appel('clients.enregistrer', ['nom' => ' '])[1]['erreur'] === 'champ_requis');
verifie('latitude hors bornes', $a->appel('clients.enregistrer', ['nom' => 'x', 'lat' => '200'])[1]['erreur'] === 'champ_invalide');
verifie('valeur non scalaire', $a->appel('clients.enregistrer', ['nom' => ['x']])[0] === 422);
verifie('A voit ses 2 clients', count($a->ok('clients.liste')) === 2);
verifie('B ne voit rien', $b->ok('clients.liste') === []);
verifie('B ne modifie pas un client de A', $b->appel('clients.enregistrer', ['id' => $c1, 'nom' => 'pirate'])[0] === 404);
verifie('B ne met pas un client de A dans son circuit', $b->appel('circuits.enregistrer', ['nom' => 'x', 'jours' => ['0'], 'clients' => [$c1]])[0] === 404);

$art = ['code' => 'A1', 'designation_fr' => 'Article exemple', 'unite' => 'carton', 'pieces_par_unite' => '12', 'actif' => true];
$a->ok('articles.enregistrer', $art);
verifie('prix jamais prérempli', $a->ok('articles.liste')[0]['prix'] === null);
$veh = $a->ok('vehicules.enregistrer', ['immatriculation' => '00000-000-00', 'actif' => true])['id'];
verifie('doublon : 409', $a->appel('vehicules.enregistrer', ['immatriculation' => '00000-000-00'])[0] === 409);

$compte = fn(string $i, string $r) => $a->ok('utilisateurs.enregistrer', ['identifiant' => $i, 'nom' => $i, 'role' => $r, 'mot_de_passe' => 'essai-12345', 'actif' => true])['id'];
$ch1 = $compte('chauffeur1', 'chauffeur');
$compte('chauffeur2', 'chauffeur');
$compte('mag', 'magasinier');
verifie('mot de passe court refusé', $a->appel('utilisateurs.enregistrer', ['identifiant' => 'z', 'nom' => 'z', 'role' => 'gerant', 'mot_de_passe' => '123'])[1]['erreur'] === 'mot_de_passe_court');
verifie('le gérant garde son accès', $a->appel('utilisateurs.enregistrer', ['id' => 1, 'identifiant' => 'gerant', 'nom' => 'g', 'role' => 'gerant', 'actif' => false])[1]['erreur'] === 'dernier_gerant');

// 2027-01-03 est un dimanche.
$circ = $a->ok('circuits.enregistrer', ['nom' => 'Centre', 'jours' => ['0'], 'frequence' => 2, 'depart' => '2027-01-03',
    'chauffeur_id' => $ch1, 'vehicule_id' => $veh, 'clients' => [$c2, $c1, $c2], 'actif' => true])['id'];
verifie('clients ordonnés sans doublon', array_map('intval', $a->ok('circuits.liste')[0]['clients']) === [$c2, $c1]);
verifie('tournée créée le bon jour', $a->ok('tournees.generer', ['date' => '2027-01-03'])['creees'] === 1);
verifie('pas de doublon au second clic', $a->ok('tournees.generer', ['date' => '2027-01-03'])['creees'] === 0);
verifie('rien la semaine intercalaire', $a->ok('tournees.generer', ['date' => '2027-01-10'])['creees'] === 0);
verifie('de nouveau deux semaines après', $a->ok('tournees.generer', ['date' => '2027-01-17'])['creees'] === 1);
verifie('rien un lundi', $a->ok('tournees.generer', ['date' => '2027-01-04'])['creees'] === 0);
verifie('date impossible refusée', $a->appel('tournees.generer', ['date' => '2027-02-30'])[1]['erreur'] === 'date_invalide');
$t = $a->ok('tournees.liste', ['date' => '2027-01-03'])[0];
verifie('arrêts dans l’ordre', array_map(fn($x) => (int) $x['client_id'], $t['arrets']) === [$c2, $c1]);

$d1 = new Client();
$d2 = new Client();
$m = new Client();
$d1->connecte('DEMOA', 'chauffeur1');
$d2->connecte('DEMOA', 'chauffeur2');
$m->connecte('DEMOA', 'mag');
verifie('le chauffeur voit sa tournée', count($d1->ok('tournees.liste', ['date' => '2027-01-03'])) === 1);
verifie('l’autre chauffeur ne la voit pas', $d2->ok('tournees.liste', ['date' => '2027-01-03']) === []);
foreach (['clients.liste', 'circuits.liste', 'utilisateurs.liste', 'choix', 'tournees.generer'] as $x) {
    verifie("chauffeur interdit : $x", $d1->appel($x, ['date' => '2027-01-03'])[0] === 403);
}
verifie('magasinier lit les articles', $m->appel('articles.liste', [])[0] === 200);
verifie('magasinier n’écrit pas', $m->appel('articles.enregistrer', $art)[0] === 403);

$a->ok('tournees.modifier', ['id' => $t['id'], 'chauffeur_id' => $ch1, 'clients' => [$c1]]);
verifie('arrêt retiré', count($a->ok('tournees.liste', ['date' => '2027-01-03'])[0]['arrets']) === 1);
verifie('le circuit n’a pas changé', count($a->ok('circuits.liste')[0]['clients']) === 2);
q('UPDATE s1_tournees SET statut = ? WHERE id = ?', ['en_route', $t['id']]);
verifie('tournée partie non modifiable', $a->appel('tournees.modifier', ['id' => $t['id'], 'clients' => []])[0] === 409);

// ---- Lot 2 : commandes et livraisons (2027-01-17) ----
$d1b = new Client();
$d1b->connecte('DEMOA', 'chauffeur1');
$artId = (int) $a->ok('articles.liste')[0]['id'];
$cmd = ['client_id' => $c1, 'date_livraison' => '2027-01-17', 'lignes' => [['article_id' => $artId, 'quantite' => '10', 'prix_unitaire' => '100']]];
$cmdId = $a->ok('commandes.enregistrer', $cmd)['id'];
$a->ok('commandes.enregistrer', ['client_id' => $c2] + $cmd);
verifie('commande sans ligne refusée', $a->appel('commandes.enregistrer', ['lignes' => []] + $cmd)[1]['erreur'] === 'ligne_requise');
verifie('quantité nulle refusée', $a->appel('commandes.enregistrer', ['lignes' => [['article_id' => $artId, 'quantite' => '0']]] + $cmd)[0] === 422);
verifie('B ne commande pas pour un client de A', $b->appel('commandes.enregistrer', $cmd)[0] === 404);
verifie('chauffeur ne saisit pas de commande', $d1b->appel('commandes.enregistrer', $cmd)[0] === 403);
$a->ok('commandes.enregistrer', ['date_livraison' => '2027-01-18'] + $cmd);
verifie('commande hors tournée signalée', count($a->ok('tournees.hors', ['date' => '2027-01-18'])) === 1);
$t2 = $a->ok('tournees.liste', ['date' => '2027-01-17'])[0];
verifie('lignes visibles avant le départ', count($t2['arrets'][0]['lignes']) === 1);
[$s1, $s2] = [(int) $t2['arrets'][0]['id'], (int) $t2['arrets'][1]['id']];
$sig = 'data:image/png;base64,iVBORw0KGgo=';
$fin = fn(int $arret, array $x) => ['action_id' => uuid(), 'arret_id' => $arret] + $x;
verifie('pas de livraison avant le départ', $d1b->appel('arrets.terminer', $fin($s1, ['echec' => true, 'motif' => 'fermé']))[0] === 409);
verifie('autre chauffeur : départ refusé', $d2->appel('tournees.partir', ['id' => $t2['id']])[0] === 404);
verifie('magasinier : départ refusé', $m->appel('tournees.partir', ['id' => $t2['id']])[0] === 403);
$d1b->ok('tournees.partir', ['id' => $t2['id']]);
$d1b->ok('tournees.partir', ['id' => $t2['id']]);
$ar = $d1b->ok('tournees.liste', ['date' => '2027-01-17'])[0]['arrets'];
verifie('lignes figées une seule fois', count($ar[0]['lignes']) === 1 && count($ar[1]['lignes']) === 1);
verifie('commande verrouillée après le départ', $a->appel('commandes.enregistrer', ['id' => $cmdId] + $cmd)[0] === 409);
$l1 = (int) $ar[0]['lignes'][0]['id'];
$l2 = (int) $ar[1]['lignes'][0]['id'];
$bon = ['lignes' => [['id' => $l1, 'livree' => '10', 'rendue' => '0']], 'signataire' => 'M. Exemple', 'signature' => $sig, 'montant' => '1000', 'mode' => 'especes'];
verifie('plus que prévu refusé', $d1b->appel('arrets.terminer', $fin($s1, ['lignes' => [['id' => $l1, 'livree' => '11']]] + $bon))[1]['erreur'] === 'quantite_trop_grande');
verifie('signature obligatoire', $d1b->appel('arrets.terminer', $fin($s1, ['signature' => 'x'] + $bon))[1]['erreur'] === 'signature_requise');
verifie('mode de paiement obligatoire', $d1b->appel('arrets.terminer', $fin($s1, ['mode' => ''] + $bon))[1]['erreur'] === 'mode_requis');
$envoi = $fin($s1, $bon);
verifie('livré', $d1b->ok('arrets.terminer', $envoi)['statut'] === 'livre');
verifie('renvoi du même envoi sans effet', $d1b->ok('arrets.terminer', $envoi)['deja'] === true);
verifie('arrêt déjà traité', $d1b->appel('arrets.terminer', $fin($s1, $bon))[1]['erreur'] === 'arret_deja_traite');
verifie('fin refusée s’il reste un arrêt', $d1b->appel('tournees.terminer', ['id' => $t2['id'], 'action_id' => uuid()])[0] === 409);
$part = ['lignes' => [['id' => $l2, 'livree' => '4', 'rendue' => '1']], 'signataire' => 'Mme Exemple', 'signature' => $sig];
verifie('motif obligatoire si partiel', $d1b->appel('arrets.terminer', $fin($s2, $part))[1]['erreur'] === 'champ_requis');
verifie('partiel', $d1b->ok('arrets.terminer', $fin($s2, $part + ['motif' => 'refus partiel']))['statut'] === 'partiel');
$d1b->ok('tournees.terminer', ['id' => $t2['id'], 'action_id' => uuid()]);
verifie('tournée terminée', $a->ok('tournees.liste', ['date' => '2027-01-17'])[0]['statut'] === 'terminee');
verifie('preuve lue par le bureau', $a->ok('arrets.preuve', ['id' => $s1])['signature'] === $sig);
verifie('preuve refusée au chauffeur', $d1b->appel('arrets.preuve', ['id' => $s1])[0] === 403);

$b->ok('utilisateurs.enregistrer', ['identifiant' => 'livreur', 'nom' => 'livreur', 'role' => 'chauffeur', 'mot_de_passe' => 'essai-12345', 'actif' => true]);
$a->ok('utilisateurs.enregistrer', ['id' => $ch1, 'identifiant' => 'chauffeur1', 'nom' => 'c', 'role' => 'chauffeur', 'actif' => false]);
verifie('compte désactivé coupé tout de suite', $d1->appel('tournees.liste', ['date' => '2027-01-03'])[0] === 401);
$a->ok('deconnexion');
verifie('après déconnexion : 401', $a->appel('clients.liste', [])[0] === 401);
$f = new Client();
for ($i = 0; $i < 8; $i++) {
    $f->connecte('DEMOB', 'gerant', 'faux-12345');
}
verifie('essais limités', $f->connecte('DEMOB', 'gerant') === 429);

echo "$n vérifications, $ko échec(s)\n";
exit($ko ? 1 : 0);
