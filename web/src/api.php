<?php
/** Actions de l'API. Chaque action vérifie le rôle ; la société vient toujours de la session. */
declare(strict_types=1);

final class Refus extends RuntimeException
{
    public function __construct(public readonly string $cle, public readonly int $statut = 422)
    {
        parent::__construct($cle);
    }
}

/** Champs modifiables : type, obligatoire, longueur maximale. */
const ENTITES = [
    'clients' => ['code' => ['texte', false, 40], 'nom' => ['texte', true, 160], 'adresse' => ['texte', false, 255],
        'telephone' => ['texte', false, 40], 'lat' => ['lat', false], 'lng' => ['lng', false], 'horaires' => ['texte', false, 80],
        'plafond' => ['decimal', false], 'actif' => ['bool', false]],
    'articles' => ['code' => ['texte', false, 40], 'designation_fr' => ['texte', true, 160], 'designation_en' => ['texte', false, 160],
        'designation_ar' => ['texte', false, 160], 'unite' => ['texte', true, 20], 'pieces_par_unite' => ['decimal', false],
        'code_barres' => ['texte', false, 64], 'prix' => ['decimal', false], 'actif' => ['bool', false]],
    'vehicules' => ['immatriculation' => ['texte', true, 40], 'libelle' => ['texte', false, 120], 'capacite' => ['texte', false, 60],
        'actif' => ['bool', false]],
];

/** Qui lit et qui écrit. */
const DROITS = [
    'clients' => [['gerant', 'planificateur', 'magasinier', 'caissier'], ['gerant', 'planificateur']],
    'articles' => [['gerant', 'planificateur', 'magasinier'], ['gerant', 'planificateur']],
    'vehicules' => [['gerant', 'planificateur', 'magasinier'], ['gerant', 'planificateur']],
    'circuits' => [['gerant', 'planificateur'], ['gerant', 'planificateur']],
    'tournees' => [['gerant', 'planificateur', 'magasinier', 'caissier', 'chauffeur', 'vendeur'], ['gerant', 'planificateur']],
    'utilisateurs' => [['gerant'], ['gerant']],
    'creances' => [['gerant', 'planificateur', 'caissier'], ['gerant', 'caissier']],
    'stock' => [['gerant', 'planificateur', 'magasinier'], ['gerant', 'magasinier']],
    'commandes' => [['gerant', 'planificateur', 'magasinier', 'caissier'], ['gerant', 'planificateur']],
];

function exiger(array $moi, string $entite, bool $ecrire): void
{
    if (!in_array($moi['role'], DROITS[$entite][$ecrire ? 1 : 0], true)) {
        throw new Refus('interdit', 403);
    }
}

function valeur(array $d, string $nom, array $regle): mixed
{
    [$type, $requis] = $regle;
    $v = $d[$nom] ?? null;
    if ($type === 'bool') {
        return $v === null ? 1 : ($v ? 1 : 0);
    }
    if ($v !== null && !is_scalar($v)) {
        throw new Refus('champ_invalide');
    }
    $v = trim((string) $v);
    if ($v === '') {
        if ($requis) {
            throw new Refus('champ_requis');
        }
        return null;
    }
    if ($type === 'texte') {
        if (mb_strlen($v) > $regle[2]) {
            throw new Refus('champ_trop_long');
        }
        return $v;
    }
    $v = str_replace(',', '.', $v);
    $ok = match ($type) {
        'decimal' => preg_match('/^\d{1,9}(\.\d{1,3})?$/', $v) === 1,
        'lat' => is_numeric($v) && abs((float) $v) <= 90,
        'lng' => is_numeric($v) && abs((float) $v) <= 180,
    };
    if (!$ok) {
        throw new Refus('champ_invalide');
    }
    return $v;
}

function date_valide(mixed $v): string
{
    $d = is_string($v) ? DateTimeImmutable::createFromFormat('!Y-m-d', $v) : false;
    if (!$d || $d->format('Y-m-d') !== $v) {
        throw new Refus('date_invalide');
    }
    return $v;
}

/** Vrai si le circuit passe à cette date (jour de la semaine, et une semaine sur deux si demandé). */
function circuit_prevu(array $c, string $date): bool
{
    $d = new DateTimeImmutable($date);
    if (!in_array($d->format('w'), explode(',', $c['jours']), true)) {
        return false;
    }
    if ((int) $c['frequence'] < 2 || !$c['depart']) {
        return true;
    }
    $lundi = fn(DateTimeImmutable $x) => $x->modify('-' . ((int) $x->format('N') - 1) . ' days');
    $semaines = intdiv((int) $lundi(new DateTimeImmutable($c['depart']))->diff($lundi($d))->format('%r%a'), 7);
    return $semaines % (int) $c['frequence'] === 0;
}

function un(string $table, int $id): array
{
    $l = q("SELECT * FROM $table WHERE id = ?", [$id])->fetch();
    if (!$l) {
        throw new Refus('introuvable', 404);
    }
    return $l;
}

/** Identifiant facultatif d'une ligne active de la société. */
function lien(string $table, mixed $id, string $condition = ''): ?int
{
    if ($id === null || $id === '') {
        return null;
    }
    if (!q("SELECT 1 FROM $table WHERE id = ? AND actif = 1 $condition", [(int) $id])->fetchColumn()) {
        throw new Refus('introuvable', 404);
    }
    return (int) $id;
}

function chauffeur_lien(string $p, mixed $id): ?int
{
    return lien("{$p}utilisateurs", $id, "AND role IN ('chauffeur','vendeur')");
}

/** Remplace l'ordre des lignes (clients d'un circuit ou arrêts d'une tournée) sans doublon. */
function liste_clients(string $p, mixed $ids): array
{
    if (!is_array($ids) || count($ids) > 500) {
        throw new Refus('champ_invalide');
    }
    $ids = array_values(array_unique(array_map('intval', $ids)));
    foreach ($ids as $id) {
        lien("{$p}clients", $id);
    }
    return $ids;
}

function transaction(callable $f): mixed
{
    db()->beginTransaction();
    try {
        $r = $f();
        db()->commit();
        return $r;
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}

function journal(array $moi, string $action, int $cible): void
{
    q('INSERT INTO ' . px($moi['societe']) . 'journal (utilisateur_id, action, cible, le) VALUES (?, ?, ?, UTC_TIMESTAMP())',
        [$moi['id'], $action, $cible]);
}

function action(string $a, array $d, array $moi): mixed
{
    $p = px($moi['societe']);
    [$entite, $verbe] = array_pad(explode('.', $a, 2), 2, '');

    if (isset(ENTITES[$entite])) {
        if ($verbe === 'liste') {
            exiger($moi, $entite, false);
            return q("SELECT * FROM {$p}{$entite} ORDER BY actif DESC, id DESC")->fetchAll();
        }
        if ($verbe === 'enregistrer') {
            exiger($moi, $entite, true);
            $v = [];
            foreach (ENTITES[$entite] as $nom => $regle) {
                $v[$nom] = valeur($d, $nom, $regle);
            }
            $id = (int) ($d['id'] ?? 0);
            if ($id) {
                un("{$p}{$entite}", $id);
                q("UPDATE {$p}{$entite} SET " . implode(' = ?, ', array_keys($v)) . ' = ? WHERE id = ?', [...array_values($v), $id]);
            } else {
                if ($entite !== 'vehicules') {
                    $v['uuid'] = uuid();
                }
                q("INSERT INTO {$p}{$entite} (" . implode(',', array_keys($v)) . ') VALUES (' . implode(',', array_fill(0, count($v), '?')) . ')', array_values($v));
                $id = (int) db()->lastInsertId();
            }
            journal($moi, $a, $id);
            return ['id' => $id];
        }
    }

    switch ($a) {
        case 'utilisateurs.liste':
            exiger($moi, 'utilisateurs', false);
            return q("SELECT id, identifiant, nom, role, actif FROM {$p}utilisateurs ORDER BY actif DESC, nom")->fetchAll();

        case 'utilisateurs.enregistrer':
            exiger($moi, 'utilisateurs', true);
            $id = (int) ($d['id'] ?? 0);
            $ident = valeur($d, 'identifiant', ['texte', true, 40]);
            $nom = valeur($d, 'nom', ['texte', true, 120]);
            $role = $d['role'] ?? '';
            $actif = valeur($d, 'actif', ['bool', false]);
            $mdp = (string) ($d['mot_de_passe'] ?? '');
            if (!in_array($role, ROLES, true)) {
                throw new Refus('champ_invalide');
            }
            if (($mdp !== '' || !$id) && strlen($mdp) < 8) {
                throw new Refus('mot_de_passe_court');
            }
            if ($id === $moi['id'] && ($role !== 'gerant' || !$actif)) {
                throw new Refus('dernier_gerant');
            }
            $limite = q('SELECT limite FROM societes WHERE id = ?', [$moi['societe']])->fetchColumn();
            if ($actif && $limite && (int) q("SELECT COUNT(*) FROM {$p}utilisateurs WHERE actif = 1 AND id <> ?", [$id])->fetchColumn() >= $limite) {
                throw new Refus('limite_utilisateurs', 409);
            }
            if ($id) {
                un("{$p}utilisateurs", $id);
                q("UPDATE {$p}utilisateurs SET identifiant = ?, nom = ?, role = ?, actif = ? WHERE id = ?", [$ident, $nom, $role, $actif, $id]);
                if ($mdp !== '') {
                    q("UPDATE {$p}utilisateurs SET mot_de_passe = ? WHERE id = ?", [password_hash($mdp, PASSWORD_DEFAULT), $id]);
                }
            } else {
                q("INSERT INTO {$p}utilisateurs (identifiant, nom, role, actif, mot_de_passe) VALUES (?, ?, ?, ?, ?)",
                    [$ident, $nom, $role, $actif, password_hash($mdp, PASSWORD_DEFAULT)]);
                $id = (int) db()->lastInsertId();
            }
            journal($moi, $a, $id);
            return ['id' => $id];

        case 'choix': // listes courtes pour les formulaires
            exiger($moi, 'circuits', false);
            return [
                'clients' => q("SELECT id, nom FROM {$p}clients WHERE actif = 1 ORDER BY nom")->fetchAll(),
                'chauffeurs' => q("SELECT id, nom FROM {$p}utilisateurs WHERE actif = 1 AND role IN ('chauffeur','vendeur') ORDER BY nom")->fetchAll(),
                'vehicules' => q("SELECT id, immatriculation AS nom FROM {$p}vehicules WHERE actif = 1 ORDER BY immatriculation")->fetchAll(),
            ];

        case 'circuits.liste':
            exiger($moi, 'circuits', false);
            $l = q("SELECT * FROM {$p}circuits ORDER BY actif DESC, nom")->fetchAll();
            foreach ($l as &$c) {
                $c['clients'] = q("SELECT client_id FROM {$p}circuit_clients WHERE circuit_id = ? ORDER BY rang", [$c['id']])->fetchAll(PDO::FETCH_COLUMN);
            }
            return $l;

        case 'circuits.enregistrer':
            exiger($moi, 'circuits', true);
            $id = (int) ($d['id'] ?? 0);
            $jours = is_array($d['jours'] ?? null) ? array_values(array_intersect(['0', '1', '2', '3', '4', '5', '6'], array_map('strval', $d['jours']))) : [];
            if (!$jours) {
                throw new Refus('jour_requis');
            }
            $freq = (int) ($d['frequence'] ?? 1) === 2 ? 2 : 1;
            $v = [valeur($d, 'nom', ['texte', true, 120]), implode(',', $jours), $freq,
                $freq === 2 ? date_valide($d['depart'] ?? null) : null,
                chauffeur_lien($p, $d['chauffeur_id'] ?? null), lien("{$p}vehicules", $d['vehicule_id'] ?? null),
                valeur($d, 'actif', ['bool', false])];
            $clients = liste_clients($p, $d['clients'] ?? []);
            return transaction(function () use ($p, $id, $v, $clients, $moi, $a) {
                if ($id) {
                    un("{$p}circuits", $id);
                    q("UPDATE {$p}circuits SET nom = ?, jours = ?, frequence = ?, depart = ?, chauffeur_id = ?, vehicule_id = ?, actif = ? WHERE id = ?", [...$v, $id]);
                } else {
                    q("INSERT INTO {$p}circuits (nom, jours, frequence, depart, chauffeur_id, vehicule_id, actif) VALUES (?, ?, ?, ?, ?, ?, ?)", $v);
                    $id = (int) db()->lastInsertId();
                }
                q("DELETE FROM {$p}circuit_clients WHERE circuit_id = ?", [$id]);
                foreach ($clients as $rang => $client) {
                    q("INSERT INTO {$p}circuit_clients (circuit_id, client_id, rang) VALUES (?, ?, ?)", [$id, $client, $rang + 1]);
                }
                journal($moi, $a, $id);
                return ['id' => $id];
            });

        case 'tournees.generer': // une tournée par circuit prévu ce jour ; sans effet si elle existe déjà
            exiger($moi, 'tournees', true);
            $date = date_valide($d['date'] ?? null);
            return transaction(function () use ($p, $date, $moi, $a) {
                $n = 0;
                foreach (q("SELECT * FROM {$p}circuits WHERE actif = 1")->fetchAll() as $c) {
                    if (!circuit_prevu($c, $date)) {
                        continue;
                    }
                    $s = q("INSERT IGNORE INTO {$p}tournees (date_tournee, circuit_id, chauffeur_id, vehicule_id) VALUES (?, ?, ?, ?)",
                        [$date, $c['id'], $c['chauffeur_id'], $c['vehicule_id']]);
                    if ($s->rowCount() !== 1) {
                        continue;
                    }
                    $tid = (int) db()->lastInsertId();
                    q("INSERT INTO {$p}arrets (tournee_id, client_id, rang) SELECT ?, cc.client_id, cc.rang FROM {$p}circuit_clients cc
                       JOIN {$p}clients c ON c.id = cc.client_id AND c.actif = 1 WHERE cc.circuit_id = ?", [$tid, $c['id']]);
                    journal($moi, $a, $tid);
                    $n++;
                }
                return ['creees' => $n];
            });

        case 'tournees.liste':
            exiger($moi, 'tournees', false);
            $date = date_valide($d['date'] ?? null);
            $terrain = in_array($moi['role'], ROLES_TERRAIN, true);
            $l = q("SELECT t.*, c.nom AS circuit, u.nom AS chauffeur, v.immatriculation AS vehicule FROM {$p}tournees t
                    JOIN {$p}circuits c ON c.id = t.circuit_id LEFT JOIN {$p}utilisateurs u ON u.id = t.chauffeur_id
                    LEFT JOIN {$p}vehicules v ON v.id = t.vehicule_id WHERE t.date_tournee = ?" . ($terrain ? ' AND t.chauffeur_id = ?' : '') . ' ORDER BY c.nom',
                $terrain ? [$date, $moi['id']] : [$date])->fetchAll();
            foreach ($l as &$t) {
                $t['arrets'] = arrets($p, $t);
            }
            return $l;

        case 'tournees.modifier': // affectation et arrêts du jour, tant que la tournée est seulement prévue
            exiger($moi, 'tournees', true);
            $id = (int) ($d['id'] ?? 0);
            $t = un("{$p}tournees", $id);
            if ($t['statut'] !== 'prevue') {
                throw new Refus('tournee_partie', 409);
            }
            $chauffeur = chauffeur_lien($p, $d['chauffeur_id'] ?? null);
            $vehicule = lien("{$p}vehicules", $d['vehicule_id'] ?? null);
            $clients = liste_clients($p, $d['clients'] ?? []);
            return transaction(function () use ($p, $id, $chauffeur, $vehicule, $clients, $moi, $a) {
                q("UPDATE {$p}tournees SET chauffeur_id = ?, vehicule_id = ? WHERE id = ?", [$chauffeur, $vehicule, $id]);
                q("DELETE FROM {$p}arrets WHERE tournee_id = ?", [$id]);
                foreach ($clients as $rang => $client) {
                    q("INSERT INTO {$p}arrets (tournee_id, client_id, rang) VALUES (?, ?, ?)", [$id, $client, $rang + 1]);
                }
                journal($moi, $a, $id);
                return ['id' => $id];
            });
    }
    if (str_starts_with($a, 'sauvegardes.')) {
        return action_sauvegardes($a, $d, $moi);
    }
    if (preg_match('/^(creances|stock|caisse)\./', $a)) {
        return action_gestion($a, $d, $moi);
    }
    return action_livraison($a, $d, $moi);
}

/** L'entreprise cliente : liste, sauvegarde manuelle, téléchargement et restauration de SON espace seulement. */
function action_sauvegardes(string $a, array $d, array $moi): mixed
{
    if ($moi['role'] !== 'gerant') {
        throw new Refus('interdit', 403);
    }
    $code = (string) q('SELECT code FROM societes WHERE id = ?', [$moi['societe']])->fetchColumn();
    try {
        switch ($a) {
            case 'sauvegardes.liste':
                return Sauvegardes::lister($code);
            case 'sauvegardes.creer':
                return Sauvegardes::creer($code, 'manuelle', 'gerant');
            case 'sauvegardes.lien':
                $f = Sauvegardes::fichier((string) ($d['id'] ?? ''), $code);
                return ['nom' => $f['nom'], 'contenu' => $f['base64']];
            case 'sauvegardes.restaurer':
                return Sauvegardes::restaurer((string) ($d['id'] ?? ''), $code, (string) ($d['confirme'] ?? ''), 'gerant');
        }
    } catch (SauvegardesErreur $e) {
        throw new Refus(['CONFIRMATION' => 'confirmation', 'INTROUVABLE' => 'introuvable'][$e->errCode] ?? 'sauvegarde_refusee', 409);
    }
    throw new Refus('introuvable', 404);
}
