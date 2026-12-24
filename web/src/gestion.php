<?php
/** Créances (écritures), stock (mouvements au format jard.inventaire) et remise de caisse. Rien n'est effacé : on corrige par une écriture inverse. */
declare(strict_types=1);

function ecriture(string $p, int $client, float $debit, float $credit, string $cause, ?string $mode, ?int $arret, int $par, ?int $annule = null): void
{
    q("INSERT INTO {$p}ecritures (uuid, client_id, debit, credit, cause, mode, arret_id, annule_id, par, le) VALUES (?,?,?,?,?,?,?,?,?, UTC_TIMESTAMP())",
        [uuid(), $client, number_format($debit, 2, '.', ''), number_format($credit, 2, '.', ''), $cause, $mode, $arret, $annule, $par]);
}

/** Mouvement de stock. Emplacement 0 = dépôt, sinon identifiant du véhicule ; null = hors de l'entreprise. */
function mouvement(string $p, int $article, float $qte, string $type, string $nature, ?int $de, ?int $vers, int $par, string $motif = '', ?string $origine = null): void
{
    if ($qte <= 0) {
        return;
    }
    q("INSERT INTO {$p}mouvements (uuid, article_id, quantite, type, nature, de, vers, motif, origine, par, le) VALUES (?,?,?,?,?,?,?,?,?,?, UTC_TIMESTAMP())",
        [uuid(), $article, number_format($qte, 3, '.', ''), $type, $nature, $de, $vers, $motif, $origine, $par]);
}

function emplacement_tournee(array $t): int
{
    return (int) ($t['vehicule_id'] ?? 0) ?: -(int) $t['id']; // sans véhicule : un stock embarqué propre à la tournée
}

/** Au départ : chargement du dépôt vers le véhicule. */
function stock_depart(string $p, array $t, int $par): void
{
    $l = q("SELECT l.article_id, SUM(l.prevue) AS q FROM {$p}livraison_lignes l JOIN {$p}arrets a ON a.id = l.arret_id WHERE a.tournee_id = ? GROUP BY l.article_id", [$t['id']])->fetchAll();
    foreach ($l as $x) {
        mouvement($p, (int) $x['article_id'], (float) $x['q'], 'transfert', 'expedition', 0, emplacement_tournee($t), $par, '', 'tournee:' . $t['id']);
    }
}

/** Après un arrêt : sorties du véhicule, retours du client, débit du client (si tous les prix sont connus) et encaissement. */
function effets_arret(string $p, array $t, array $a, ?float $montant, ?string $mode, int $par): void
{
    $lignes = q("SELECT article_id, livree, rendue, prix_unitaire FROM {$p}livraison_lignes WHERE arret_id = ?", [$a['id']])->fetchAll();
    $du = 0.0;
    $connu = true;
    foreach ($lignes as $l) {
        mouvement($p, (int) $l['article_id'], (float) $l['livree'], 'sortie', 'expedition', emplacement_tournee($t), null, $par, '', 'arret:' . $a['id']);
        mouvement($p, (int) $l['article_id'], (float) $l['rendue'], 'entree', 'retour', null, emplacement_tournee($t), $par, '', 'arret:' . $a['id']);
        if ((float) $l['livree'] > 0) {
            $connu = $connu && $l['prix_unitaire'] !== null;
            $du += (float) $l['livree'] * (float) $l['prix_unitaire'];
        }
    }
    if ($connu && $du > 0) {
        ecriture($p, (int) $a['client_id'], $du, 0, 'livraison', null, (int) $a['id'], $par);
    }
    if ($montant) {
        ecriture($p, (int) $a['client_id'], 0, $montant, 'encaissement', $mode, (int) $a['id'], $par);
    }
}

/** En fin de tournée : ce qui reste à bord (non livré et retours) revient au dépôt. */
function stock_retour(string $p, array $t, int $par): void
{
    $o = 'tournee:' . $t['id'];
    $l = q("SELECT l.article_id, SUM(l.prevue - COALESCE(l.livree,0) + COALESCE(l.rendue,0)) AS q FROM {$p}livraison_lignes l
        JOIN {$p}arrets a ON a.id = l.arret_id WHERE a.tournee_id = ? GROUP BY l.article_id", [$t['id']])->fetchAll();
    foreach ($l as $x) {
        mouvement($p, (int) $x['article_id'], (float) $x['q'], 'transfert', 'retour', emplacement_tournee($t), 0, $par, '', $o);
    }
}

/** Ancienneté : les règlements couvrent d'abord les dettes les plus anciennes. */
function soldes(string $p): array
{
    $r = [];
    foreach (q("SELECT c.id, c.nom, c.plafond, e.debit, e.credit, e.le FROM {$p}clients c JOIN {$p}ecritures e ON e.client_id = c.id ORDER BY c.nom, c.id, e.id")->fetchAll() as $e) {
        $r[$e['id']] ??= ['id' => (int) $e['id'], 'nom' => $e['nom'], 'plafond' => $e['plafond'], 'debits' => [], 'credit' => 0.0, 'solde' => 0.0];
        $x = &$r[$e['id']];
        $x['solde'] = round($x['solde'] + $e['debit'] - $e['credit'], 2);
        $x['credit'] += (float) $e['credit'];
        if ((float) $e['debit'] > 0) {
            $x['debits'][] = [(float) $e['debit'], $e['le']];
        }
        unset($x);
    }
    foreach ($r as &$x) {
        $reste = $x['credit'];
        $x['jours'] = null;
        foreach ($x['debits'] as [$d, $le]) {
            if (round($d - $reste, 2) > 0) {
                $x['jours'] = max(0, intdiv(time() - strtotime($le . ' UTC'), 86400));
                break;
            }
            $reste -= $d;
        }
        unset($x['debits'], $x['credit']);
    }
    return array_values($r);
}

function stock(string $p): array
{
    return q("SELECT a.id, a.designation_fr, a.designation_en, a.designation_ar, a.unite,
        COALESCE(SUM(CASE WHEN m.vers = 0 THEN m.quantite ELSE 0 END),0) - COALESCE(SUM(CASE WHEN m.de = 0 THEN m.quantite ELSE 0 END),0) AS depot,
        COALESCE(SUM(CASE WHEN m.vers <> 0 THEN m.quantite ELSE 0 END),0) - COALESCE(SUM(CASE WHEN m.de <> 0 THEN m.quantite ELSE 0 END),0) AS embarque
        FROM {$p}articles a LEFT JOIN {$p}mouvements m ON m.article_id = a.id WHERE a.actif = 1 GROUP BY a.id ORDER BY a.designation_fr")->fetchAll();
}

/** Export au format commun jard.inventaire 1.0 (projet). */
function inventaire_jard(string $p, string $societe): array
{
    $iso = fn(string $d) => str_replace(' ', 'T', $d) . 'Z';
    $emp = fn($v) => $v === null ? null : ((int) $v === 0 ? 'depot' : 'emb_' . $v);
    $articles = [];
    $ids = [];
    foreach (q("SELECT * FROM {$p}articles ORDER BY id")->fetchAll() as $a) {
        $ids[$a['id']] = $a['uuid'];
        $articles[] = array_filter(['id' => $a['uuid'], 'code' => $a['code'], 'designation' => array_filter(['fr' => $a['designation_fr'], 'en' => $a['designation_en'], 'ar' => $a['designation_ar']]),
            'unite' => $a['unite'], 'suivi' => 'quantite', 'pieces_par_unite' => $a['pieces_par_unite'], 'codes_barres' => $a['code_barres'] ? [$a['code_barres']] : null,
            'actif' => (bool) $a['actif']], fn($v) => $v !== null);
    }
    $emplacements = ['depot' => ['id' => 'depot', 'nom' => 'Dépôt', 'actif' => true]];
    $mouvements = [];
    foreach (q("SELECT * FROM {$p}mouvements ORDER BY id")->fetchAll() as $m) {
        foreach ([$m['de'], $m['vers']] as $v) {
            if ($v !== null && (int) $v !== 0) {
                $nom = q("SELECT immatriculation FROM {$p}vehicules WHERE id = ?", [(int) $v])->fetchColumn();
                $emplacements['emb_' . $v] = ['id' => 'emb_' . $v, 'nom' => $nom ?: 'Tournée ' . abs((int) $v), 'actif' => true];
            }
        }
        $mouvements[] = ['id' => $m['uuid'], 'date' => $iso($m['le']), 'type' => $m['type'], 'nature' => $m['nature'], 'article' => $ids[$m['article_id']],
            'quantite' => $m['quantite'], 'de' => $emp($m['de']), 'vers' => $emp($m['vers']), 'motif' => $m['motif'], 'origine' => $m['origine'] ? ['app' => 'madar', 'ref' => $m['origine']] : null, 'annule' => null];
    }
    return ['format' => 'jard.inventaire', 'version' => '1.0', 'source' => ['app' => 'madar', 'organisation' => $societe], 'genere_le' => gmdate('Y-m-d\TH:i:s\Z'),
        'articles' => $articles, 'emplacements' => array_values($emplacements), 'mouvements' => $mouvements];
}

function action_gestion(string $a, array $d, array $moi): mixed
{
    $p = px($moi['societe']);
    switch ($a) {
        case 'creances.liste':
            exiger($moi, 'creances', false);
            return soldes($p);
        case 'creances.releve':
            exiger($moi, 'creances', false);
            $c = un("{$p}clients", (int) ($d['client_id'] ?? 0));
            return ['client' => $c['nom'], 'lignes' => q("SELECT id, debit, credit, cause, mode, le, annule_id,
                EXISTS(SELECT 1 FROM {$p}ecritures x WHERE x.annule_id = e.id) AS annulee FROM {$p}ecritures e WHERE client_id = ? ORDER BY id", [$c['id']])->fetchAll()];
        case 'creances.regler':
            exiger($moi, 'creances', true);
            $client = lien("{$p}clients", $d['client_id'] ?? null) ?? throw new Refus('champ_requis');
            $montant = (float) quantite($d['montant'] ?? null, false);
            $mode = in_array($d['mode'] ?? '', MODES, true) ? $d['mode'] : throw new Refus('mode_requis');
            ecriture($p, $client, 0, $montant, 'reglement', $mode, null, $moi['id']);
            journal($moi, $a, $client);
            return ['ok' => true];
        case 'creances.annuler': // écriture inverse, une seule fois ; réservé au gérant
            if ($moi['role'] !== 'gerant') {
                throw new Refus('interdit', 403);
            }
            return transaction(function () use ($p, $d, $moi, $a) {
                $e = q("SELECT * FROM {$p}ecritures WHERE id = ? FOR UPDATE", [(int) ($d['id'] ?? 0)])->fetch() ?: throw new Refus('introuvable', 404);
                if ($e['annule_id'] || q("SELECT 1 FROM {$p}ecritures WHERE annule_id = ?", [$e['id']])->fetchColumn()) {
                    throw new Refus('deja_annulee', 409);
                }
                ecriture($p, (int) $e['client_id'], (float) $e['credit'], (float) $e['debit'], 'annulation', $e['mode'], null, $moi['id'], (int) $e['id']);
                journal($moi, $a, (int) $e['id']);
                return ['ok' => true];
            });
        case 'stock.liste':
            exiger($moi, 'stock', false);
            return stock($p);
        case 'stock.mouvement':
            exiger($moi, 'stock', true);
            $article = lien("{$p}articles", $d['article_id'] ?? null) ?? throw new Refus('champ_requis');
            $type = $d['type'] ?? '';
            $motif = valeur($d, 'motif', ['texte', $type !== 'entree', 160]) ?? '';
            $q = (float) quantite($d['quantite'] ?? null, false);
            match ($type) {
                'entree' => mouvement($p, $article, $q, 'entree', 'reception', null, 0, $moi['id'], $motif),
                'sortie' => mouvement($p, $article, $q, 'sortie', 'casse', 0, null, $moi['id'], $motif),
                'ajout' => mouvement($p, $article, $q, 'ajustement', 'inventaire', null, 0, $moi['id'], $motif),
                'retrait' => mouvement($p, $article, $q, 'ajustement', 'inventaire', 0, null, $moi['id'], $motif),
                default => throw new Refus('champ_invalide'),
            };
            journal($moi, $a, $article);
            return ['ok' => true];
        case 'stock.exporter':
            exiger($moi, 'stock', false);
            return inventaire_jard($p, (string) q('SELECT code FROM societes WHERE id = ?', [$moi['societe']])->fetchColumn());
        case 'caisse.liste':
            exiger($moi, 'creances', false);
            return q("SELECT t.id, c.nom AS circuit, u.nom AS chauffeur, t.statut,
                (SELECT COALESCE(SUM(montant),0) FROM {$p}arrets WHERE tournee_id = t.id AND mode IN ('especes','cheque')) AS attendu,
                r.remis FROM {$p}tournees t JOIN {$p}circuits c ON c.id = t.circuit_id LEFT JOIN {$p}utilisateurs u ON u.id = t.chauffeur_id
                LEFT JOIN {$p}remises r ON r.tournee_id = t.id WHERE t.date_tournee = ? AND t.statut <> 'prevue' ORDER BY c.nom", [date_valide($d['date'] ?? null)])->fetchAll();
        case 'caisse.remettre':
            exiger($moi, 'creances', true);
            $t = un("{$p}tournees", (int) ($d['id'] ?? 0));
            if ($t['statut'] !== 'terminee') {
                throw new Refus('tournee_non_terminee', 409);
            }
            q("INSERT INTO {$p}remises (tournee_id, remis, par, le) VALUES (?,?,?, UTC_TIMESTAMP())", [$t['id'], quantite($d['remis'] ?? null), $moi['id']]);
            journal($moi, $a, (int) $t['id']);
            return ['ok' => true];
    }
    throw new Refus('introuvable', 404);
}
