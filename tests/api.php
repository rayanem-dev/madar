<?php
// Essais de l'API sur une base MySQL / MariaDB VIDE : bash tests/lancer.sh
declare(strict_types=1);
require __DIR__ . '/../web/src/base.php';
require __DIR__ . '/../web/src/api.php';
require __DIR__ . '/../web/src/livraisons.php';
require __DIR__ . '/../web/src/gestion.php';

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
$compte('plan', 'planificateur');
$compte('caisse', 'caissier');
$compte('vend', 'vendeur');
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

// ---- Lot 3 : créances, stock, caisse (suite de la tournée du 17 : 10 livrés + 4 sur 10, 1 rendu, 1000 encaissés) ----
$s = $a->ok('creances.liste');
$solde = array_column($s, 'solde', 'id');
verifie('solde du client payant partiellement', abs($solde[$c2] + $solde[$c1] - 400) < 0.001);
verifie('ancienneté calculée', in_array(0, array_column($s, 'jours'), true));
$st = $a->ok('stock.liste')[0];
verifie('dépôt : -20 chargés, +6 non livrés, +1 rendu', (float) $st['depot'] === -13.0 && (float) $st['embarque'] === 0.0);
$a->ok('stock.mouvement', ['article_id' => $artId, 'type' => 'entree', 'quantite' => '100']);
verifie('réception', (float) $a->ok('stock.liste')[0]['depot'] === 87.0);
verifie('motif exigé pour la casse', $a->appel('stock.mouvement', ['article_id' => $artId, 'type' => 'sortie', 'quantite' => '1'])[0] === 422);
$inv = $a->ok('stock.exporter');
verifie('format jard.inventaire', $inv['format'] === 'jard.inventaire' && $inv['version'] === '1.0' && count($inv['mouvements']) > 4);
$caisse = $a->ok('caisse.liste', ['date' => '2027-01-17'])[0];
verifie('caisse attendue', (float) $caisse['attendu'] === 1000.0);
$a->ok('caisse.remettre', ['id' => $caisse['id'], 'remis' => '990']);
verifie('une seule remise', $a->appel('caisse.remettre', ['id' => $caisse['id'], 'remis' => '990'])[0] === 409);
$a->ok('creances.regler', ['client_id' => $c2, 'montant' => '50', 'mode' => 'especes']);
$e = $a->ok('creances.releve', ['client_id' => $c2])['lignes'];
$dern = end($e);
$a->ok('creances.annuler', ['id' => $dern['id']]);
verifie('annulation unique', $a->appel('creances.annuler', ['id' => $dern['id']])[0] === 409);
verifie('B ne voit aucune créance de A', $b->ok('creances.liste') === [] && $b->appel('creances.releve', ['client_id' => $c2])[0] === 404);
verifie('chauffeur : ni créances ni stock', $d1b->appel('creances.liste', [])[0] === 403 && $d1b->appel('stock.liste', [])[0] === 403);
verifie('magasinier : stock oui, créances non', $m->appel('stock.liste', [])[0] === 200 && $m->appel('creances.liste', [])[0] === 403);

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

// ---- Lot 4 : console signée, sauvegardes, licences, démo ----
function console_appel(string $methode, string $route, ?array $corps = null, ?string $idem = null, ?string $cle = null): array
{
    global $base;
    $chemin = '/jawla-admin/v1/' . $route;
    $c = $corps === null ? '' : json_encode($corps);
    $t = time();
    $n = bin2hex(random_bytes(16));
    $sig = hash_hmac('sha256', "$methode\n$chemin\n$t\n$n\n" . hash('sha256', $c), $cle ?? getenv('JAWLA_ADMIN_KEY'));
    $h = ["X-JD-Time: $t", "X-JD-Nonce: $n", "X-JD-Sig: $sig", 'Content-Type: application/json'];
    if ($idem) {
        $h[] = "X-JD-Idem: $idem";
    }
    $x = curl_init($base . $chemin);
    curl_setopt_array($x, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_HTTPHEADER => $h] + ($methode === 'POST' ? [CURLOPT_POSTFIELDS => $c] : []));
    $r = (string) curl_exec($x);
    return [curl_getinfo($x, CURLINFO_RESPONSE_CODE), json_decode($r, true)];
}
verifie('console : mauvaise clé 401', console_appel('GET', 'clients', null, null, str_repeat('z', 40))[0] === 401);
[$s, $j] = console_appel('GET', 'clients');
verifie('console : liste des clients sans donnée métier', $s === 200 && count($j['clients']) === 2 && !str_contains(json_encode($j), 'Épicerie'));
$idem = bin2hex(random_bytes(16));
$corps = ['nom' => 'Société Essai', 'contact_email' => 'essai@example.org', 'jours' => 15];
[$s, $j] = console_appel('POST', 'evaluation', $corps, $idem);
verifie('évaluation créée', $s === 200 && $j['client']['licence']['statut'] === 'essai' && !isset($j['client']['mot_de_passe']));
[$s2, $j2] = console_appel('POST', 'evaluation', $corps, $idem);
verifie('même action : rien de refait', $s2 === 200 && $j2['client']['id'] === $j['client']['id'] && count(console_appel('GET', 'clients')[1]['clients']) === 3);
verifie('jours hors bornes : 422', console_appel('POST', 'evaluation', ['jours' => 90] + $corps, bin2hex(random_bytes(16)))[0] === 422);
$lic = fn(array $x) => console_appel('POST', 'licence', $x, bin2hex(random_bytes(16)));
$lic(['id' => 'c2', 'action' => 'fin', 'date' => '2020-01-01']);
$b2 = new Client();
verifie('licence expirée : connexion possible', $b2->connecte('DEMOB', 'livreur') === 200);
$b3 = new Client();
$cles = q('DELETE FROM tentatives')->rowCount();
$b3->connecte('DEMOB', 'gerant');
verifie('licence expirée : lecture oui, écriture non', $b3->appel('clients.liste', [])[0] === 200 && $b3->appel('clients.enregistrer', ['nom' => 'x'])[1]['erreur'] === 'licence_expiree');
$lic(['id' => 'c2', 'action' => 'suspendre']);
verifie('suspendue : session coupée et connexion refusée', $b3->appel('clients.liste', [])[0] === 401 && (new Client())->connecte('DEMOB', 'gerant') === 403);
$lic(['id' => 'c2', 'action' => 'reactiver']);
$lic(['id' => 'c2', 'action' => 'prolonger', 'jours' => 30]);
$jeton = str_repeat('a', 64);
q('INSERT INTO invitations VALUES (?, 3, 1, ?)', [hash('sha256', $jeton), time() + 60]);
$code3 = q('SELECT code FROM societes WHERE id = 3')->fetchColumn();
$v = new Client();
verifie('invitation : mot de passe choisi', $v->appel('invitation', ['jeton' => $jeton, 'mot_de_passe' => 'choisi-12345'])[0] === 200 && $v->connecte($code3, 'gerant', 'choisi-12345') === 200);
verifie('invitation à usage unique', $v->appel('invitation', ['jeton' => $jeton, 'mot_de_passe' => 'autre-12345'])[0] === 404);

$g = new Client();
$g->connecte('DEMOA', 'gerant');
$sv = $g->ok('sauvegardes.creer');
$avant = count($g->ok('clients.liste'));
$g->ok('clients.enregistrer', ['nom' => 'Ajouté après la sauvegarde', 'actif' => true]);
verifie('téléchargement de sa sauvegarde', str_starts_with((string) base64_decode($g->ok('sauvegardes.lien', ['id' => $sv['id']])['contenu']), 'SBK1'));
verifie('mauvaise confirmation refusée', $g->appel('sauvegardes.restaurer', ['id' => $sv['id'], 'confirme' => 'non'])[0] === 409);
$g->ok('sauvegardes.restaurer', ['id' => $sv['id'], 'confirme' => 'DEMOA']);
verifie('restauration de son espace', count($g->ok('clients.liste')) === $avant);
$o = new Client();
$o->connecte($code3, 'gerant', 'choisi-12345');
verifie('sauvegarde d’une autre société inaccessible', $o->appel('sauvegardes.restaurer', ['id' => $sv['id'], 'confirme' => $code3])[0] !== 200 && $o->appel('sauvegardes.lien', ['id' => $sv['id']])[0] !== 200);
[$s, $j] = console_appel('POST', 'sauvegarde', ['espace' => 'tous', 'type' => 'auto'], bin2hex(random_bytes(16)));
verifie('console : sauvegarde de tous les espaces', $s === 200 && count($j['sauvegardes']) === 4 && $j['echecs'] === []);

$dm = new Client();
verifie('démo / demo', $dm->connecte('DEMO', 'demo', 'demo') === 200);
verifie('données de démonstration', count($dm->ok('clients.liste')) === 3 && count($dm->ok('tournees.liste', ['date' => gmdate('Y-m-d')])) === 1);
verifie('démo : comptes et sauvegardes bloqués', $dm->appel('sauvegardes.liste', [])[0] === 403 && $dm->appel('utilisateurs.enregistrer', [])[0] === 403);
verifie('démo absente de la console', count(console_appel('GET', 'clients')[1]['clients']) === 3);

// ---- Sauvegarde avant publication : ne bloque qu'un site installé ----
$avant = function (string $url, ?string $cle = null) use ($base): int {
    exec('CLE=' . escapeshellarg($cle ?? getenv('JAWLA_ADMIN_KEY')) . ' php ' . escapeshellarg(__DIR__ . '/../outils/sauvegarde-distante.php') . ' ' . escapeshellarg($url), $sortie, $code);
    return $code;
};
verifie('publication : aucun serveur, on continue', $avant('http://127.0.0.1:9') === 0);
verifie('publication : page absente, on continue', $avant("$base/pas-installe") === 0);
verifie('publication : site installé sauvegardé', $avant($base) === 0);
verifie('publication : site installé non sauvegardé, arrêt', $avant($base, str_repeat('z', 40)) === 1);

echo "$n vérifications, $ko échec(s)\n";
exit($ko ? 1 : 0);
