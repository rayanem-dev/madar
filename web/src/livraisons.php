<?php
/** Commandes, départ et fin de tournée, résultat d'un arrêt (rejouable sans doublon par le mode terrain). */
declare(strict_types=1);

const MODES = ['especes', 'cheque', 'virement'];

/** Commande verrouillée dès que le client a un arrêt, ce jour-là, dans une tournée partie. */
function commande_partie(string $p, int $client, string $date): bool
{
    return (bool) q("SELECT 1 FROM {$p}arrets a JOIN {$p}tournees t ON t.id = a.tournee_id
        WHERE a.client_id = ? AND t.date_tournee = ? AND t.statut <> 'prevue' LIMIT 1", [$client, $date])->fetchColumn();
}

function quantite(mixed $v, bool $zero = true): string
{
    $v = str_replace(',', '.', trim(is_scalar($v) ? (string) $v : ''));
    if (!preg_match('/^\d{1,9}(\.\d{1,3})?$/', $v) || (!$zero && (float) $v <= 0)) {
        throw new Refus('champ_invalide');
    }
    return $v;
}

/** Tournée que l'utilisateur a le droit de conduire : la sienne sur le terrain, toutes au bureau. */
function tournee_conduite(array $moi, int $id): array
{
    $t = q('SELECT * FROM ' . px($moi['societe']) . 'tournees WHERE id = ? FOR UPDATE', [$id])->fetch();
    $terrain = in_array($moi['role'], ROLES_TERRAIN, true);
    if (!$t || ($terrain && (int) $t['chauffeur_id'] !== $moi['id'])) {
        throw new Refus('introuvable', 404);
    }
    if (!$terrain && !in_array($moi['role'], ['gerant', 'planificateur'], true)) {
        throw new Refus('interdit', 403);
    }
    return $t;
}

/** Arrêts d'une tournée avec leurs lignes (figées au départ, sinon celles des commandes du jour). */
function arrets(string $p, array $t): array
{
    $l = q("SELECT a.id, a.client_id, a.statut, a.motif, a.signataire, a.montant, a.mode, a.fait_le, a.lat AS lat_preuve, a.lng AS lng_preuve,
            a.signature IS NOT NULL AS signe, c.nom, c.adresse, c.telephone, c.lat, c.lng FROM {$p}arrets a
            JOIN {$p}clients c ON c.id = a.client_id WHERE a.tournee_id = ? ORDER BY a.rang", [$t['id']])->fetchAll();
    foreach ($l as &$a) {
        $a['lignes'] = $t['statut'] === 'prevue'
            ? q("SELECT cl.id, cl.article_id, cl.quantite AS prevue, cl.prix_unitaire, NULL AS livree, NULL AS rendue FROM {$p}commandes co
                 JOIN {$p}commande_lignes cl ON cl.commande_id = co.id WHERE co.client_id = ? AND co.date_livraison = ? AND co.statut = 'validee' ORDER BY cl.id",
                [$a['client_id'], $t['date_tournee']])->fetchAll()
            : q("SELECT id, article_id, prevue, prix_unitaire, livree, rendue FROM {$p}livraison_lignes WHERE arret_id = ? ORDER BY id", [$a['id']])->fetchAll();
        foreach ($a['lignes'] as &$x) {
            $x += q("SELECT designation_fr, designation_en, designation_ar, unite FROM {$p}articles WHERE id = ?", [$x['article_id']])->fetch();
        }
    }
    return $l;
}

/** Enregistre l'identifiant d'action dans la même transaction que son effet. Faux s'il a déjà été traité. */
function premiere_fois(string $p, array $d, array $moi): bool
{
    $id = $d['action_id'] ?? '';
    if (!is_string($id) || !preg_match('/^[0-9a-f-]{36}$/', $id)) {
        throw new Refus('champ_invalide');
    }
    return q("INSERT IGNORE INTO {$p}actions (uuid, utilisateur_id, le) VALUES (?, ?, UTC_TIMESTAMP())", [$id, $moi['id']])->rowCount() === 1;
}

function terminer_arret(string $p, array $d, array $moi): array
{
    $tid = (int) q("SELECT tournee_id FROM {$p}arrets WHERE id = ?", [(int) ($d['arret_id'] ?? 0)])->fetchColumn();
    $t = tournee_conduite($moi, $tid);
    if (!premiere_fois($p, $d, $moi)) {
        return ['deja' => true];
    }
    $a = un("{$p}arrets", (int) $d['arret_id']);
    if ($t['statut'] !== 'en_route') {
        throw new Refus('tournee_pas_en_route', 409);
    }
    if ($a['statut'] !== 'prevu') {
        throw new Refus('arret_deja_traite', 409);
    }
    $echec = !empty($d['echec']);
    $lignes = q("SELECT id, prevue FROM {$p}livraison_lignes WHERE arret_id = ?", [$a['id']])->fetchAll();
    $recues = [];
    foreach (is_array($d['lignes'] ?? null) ? $d['lignes'] : [] as $x) {
        $recues[(int) ($x['id'] ?? 0)] = $x;
    }
    $partiel = false;
    foreach ($lignes as $l) {
        $x = $recues[(int) $l['id']] ?? null;
        if (!$echec && $x === null) {
            throw new Refus('champ_requis');
        }
        $livree = $echec ? '0' : quantite($x['livree'] ?? null);
        $rendue = quantite(($x['rendue'] ?? '') === '' ? '0' : $x['rendue']);
        if ((float) $livree > (float) $l['prevue']) {
            throw new Refus('quantite_trop_grande');
        }
        $partiel = $partiel || (float) $livree < (float) $l['prevue'];
        q("UPDATE {$p}livraison_lignes SET livree = ?, rendue = ? WHERE id = ?", [$livree, $rendue, $l['id']]);
    }
    $statut = $echec ? 'echec' : ($partiel ? 'partiel' : 'livre');
    $motif = valeur($d, 'motif', ['texte', $statut !== 'livre', 255]);
    $signataire = $signature = $montant = $mode = null;
    if (!$echec) {
        $signataire = valeur($d, 'signataire', ['texte', true, 120]);
        $signature = $d['signature'] ?? '';
        if (!is_string($signature) || strlen($signature) > 120000 || !preg_match('#^data:image/png;base64,[A-Za-z0-9+/]+=*$#', $signature)) {
            throw new Refus('signature_requise');
        }
        $montant = valeur($d, 'montant', ['decimal', false]);
        if ($montant !== null && (float) $montant > 0) {
            $mode = in_array($d['mode'] ?? '', MODES, true) ? $d['mode'] : throw new Refus('mode_requis');
        } else {
            $montant = null;
        }
    }
    $lat = valeur($d, 'lat', ['lat', false]);
    $lng = valeur($d, 'lng', ['lng', false]);
    // Heure de l'appareil, gardée si elle est plausible (envoi différé), sinon heure du serveur.
    $h = is_string($d['fait_le'] ?? null) ? strtotime($d['fait_le']) : false;
    $h = $h !== false && $h <= time() + 600 && $h > time() - 7 * 86400 ? $h : time();
    q("UPDATE {$p}arrets SET statut = ?, motif = ?, signataire = ?, signature = ?, montant = ?, mode = ?, lat = ?, lng = ?, fait_le = ? WHERE id = ?",
        [$statut, $motif, $signataire, $signature, $montant, $mode, $lat, $lng, gmdate('Y-m-d H:i:s', $h), $a['id']]);
    effets_arret($p, $t, $a, $montant === null ? null : (float) $montant, $mode, $moi['id']);
    journal($moi, 'arret.' . $statut, (int) $a['id']);
    return ['statut' => $statut];
}

function action_livraison(string $a, array $d, array $moi): mixed
{
    $p = px($moi['societe']);
    switch ($a) {
        case 'commandes.liste':
            exiger($moi, 'commandes', false);
            $date = date_valide($d['date'] ?? null);
            $l = q("SELECT co.id, co.client_id, co.date_livraison, co.statut, c.nom AS client FROM {$p}commandes co
                    JOIN {$p}clients c ON c.id = co.client_id WHERE co.date_livraison = ? ORDER BY co.id DESC", [$date])->fetchAll();
            foreach ($l as &$c) {
                $c['lignes'] = q("SELECT article_id, quantite, prix_unitaire FROM {$p}commande_lignes WHERE commande_id = ? ORDER BY id", [$c['id']])->fetchAll();
                $c['partie'] = commande_partie($p, (int) $c['client_id'], $date);
            }
            return $l;

        case 'commandes.choix':
            exiger($moi, 'commandes', true);
            return ['clients' => q("SELECT id, nom FROM {$p}clients WHERE actif = 1 ORDER BY nom")->fetchAll(),
                'articles' => q("SELECT id, designation_fr, designation_en, designation_ar, unite, prix FROM {$p}articles WHERE actif = 1 ORDER BY designation_fr")->fetchAll()];

        case 'commandes.enregistrer':
            exiger($moi, 'commandes', true);
            $id = (int) ($d['id'] ?? 0);
            $client = lien("{$p}clients", $d['client_id'] ?? null) ?? throw new Refus('champ_requis');
            $date = date_valide($d['date_livraison'] ?? null);
            $annulee = !empty($d['annulee']);
            $lignes = [];
            foreach (is_array($d['lignes'] ?? null) ? array_slice($d['lignes'], 0, 200) : [] as $x) {
                $art = lien("{$p}articles", $x['article_id'] ?? null) ?? throw new Refus('champ_requis');
                $lignes[] = [$art, quantite($x['quantite'] ?? null, false), valeur($x, 'prix_unitaire', ['decimal', false])];
            }
            if (!$lignes) {
                throw new Refus('ligne_requise');
            }
            return transaction(function () use ($p, $id, $client, $date, $annulee, $lignes, $moi, $a) {
                if ($id) {
                    $avant = un("{$p}commandes", $id);
                    if (commande_partie($p, (int) $avant['client_id'], $avant['date_livraison'])) {
                        throw new Refus('tournee_partie', 409);
                    }
                }
                if (commande_partie($p, $client, $date)) {
                    throw new Refus('tournee_partie', 409);
                }
                $v = [$client, $date, $annulee ? 'annulee' : 'validee'];
                if ($id) {
                    q("UPDATE {$p}commandes SET client_id = ?, date_livraison = ?, statut = ? WHERE id = ?", [...$v, $id]);
                    q("DELETE FROM {$p}commande_lignes WHERE commande_id = ?", [$id]);
                } else {
                    q("INSERT INTO {$p}commandes (uuid, client_id, date_livraison, statut) VALUES (?, ?, ?, ?)", [uuid(), ...$v]);
                    $id = (int) db()->lastInsertId();
                }
                foreach ($lignes as $x) {
                    q("INSERT INTO {$p}commande_lignes (commande_id, article_id, quantite, prix_unitaire) VALUES (?, ?, ?, ?)", [$id, ...$x]);
                }
                journal($moi, $a, $id);
                return ['id' => $id];
            });

        case 'tournees.hors': // commandes du jour dont le client n'a aucun arrêt
            exiger($moi, 'commandes', false);
            return q("SELECT DISTINCT c.nom FROM {$p}commandes co JOIN {$p}clients c ON c.id = co.client_id
                WHERE co.date_livraison = ? AND co.statut = 'validee' AND NOT EXISTS (SELECT 1 FROM {$p}arrets a
                JOIN {$p}tournees t ON t.id = a.tournee_id WHERE a.client_id = co.client_id AND t.date_tournee = co.date_livraison)",
                [date_valide($d['date'] ?? null)])->fetchAll(PDO::FETCH_COLUMN);

        case 'tournees.partir':
            return transaction(function () use ($p, $d, $moi, $a) {
                $t = tournee_conduite($moi, (int) ($d['id'] ?? 0));
                if ($t['statut'] !== 'prevue') {
                    return ['id' => (int) $t['id']];
                }
                q("INSERT INTO {$p}livraison_lignes (arret_id, article_id, prevue, prix_unitaire)
                   SELECT a.id, cl.article_id, cl.quantite, cl.prix_unitaire FROM {$p}arrets a
                   JOIN {$p}commandes co ON co.client_id = a.client_id AND co.date_livraison = ? AND co.statut = 'validee'
                   JOIN {$p}commande_lignes cl ON cl.commande_id = co.id WHERE a.tournee_id = ? ORDER BY cl.id", [$t['date_tournee'], $t['id']]);
                q("UPDATE {$p}tournees SET statut = 'en_route' WHERE id = ?", [$t['id']]);
                stock_depart($p, $t, $moi['id']);
                journal($moi, $a, (int) $t['id']);
                return ['id' => (int) $t['id']];
            });

        case 'arrets.terminer':
            return transaction(fn() => terminer_arret($p, $d, $moi));

        case 'arrets.preuve':
            exiger($moi, 'commandes', false);
            return ['signature' => un("{$p}arrets", (int) ($d['id'] ?? 0))['signature']];

        case 'tournees.terminer':
            return transaction(function () use ($p, $d, $moi, $a) {
                $t = tournee_conduite($moi, (int) ($d['id'] ?? 0));
                if (!premiere_fois($p, $d, $moi) || $t['statut'] === 'terminee') {
                    return ['deja' => true];
                }
                if ($t['statut'] !== 'en_route' || q("SELECT 1 FROM {$p}arrets WHERE tournee_id = ? AND statut = 'prevu' LIMIT 1", [$t['id']])->fetchColumn()) {
                    throw new Refus('arrets_restants', 409);
                }
                q("UPDATE {$p}tournees SET statut = 'terminee' WHERE id = ?", [$t['id']]);
                stock_retour($p, $t, $moi['id']);
                journal($moi, $a, (int) $t['id']);
                return ['id' => (int) $t['id']];
            });
    }
    throw new Refus('introuvable', 404);
}
