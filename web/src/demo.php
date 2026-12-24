<?php
/** Démonstration « demo / demo » : société fictive DEMO, refaite au premier accès de chaque jour. Exclue de la console et des sauvegardes. */
declare(strict_types=1);

function demo_a_jour(): void
{
    schema_commun();
    if (!q("SELECT GET_LOCK('madar_demo', 30)")->fetchColumn()) {
        return;
    }
    try {
        $s = q("SELECT id, note FROM societes WHERE code = 'DEMO'")->fetch();
        if ($s && $s['note'] === gmdate('Y-m-d')) {
            return;
        }
        if ($s) {
            foreach (TABLES_SOCIETE as $t) {
                q('DROP TABLE IF EXISTS ' . px((int) $s['id']) . $t);
            }
            $id = (int) $s['id'];
            schema_societe($id);
        } else {
            $id = creer_societe('DEMO', 'Distribution fictive (démonstration)', 'demo', bin2hex(random_bytes(16)));
        }
        demo_donnees($id);
        q("UPDATE societes SET note = ?, type = 'gratuit' WHERE id = ?", [gmdate('Y-m-d'), $id]);
    } finally {
        q("SELECT RELEASE_LOCK('madar_demo')");
    }
}

function demo_donnees(int $id): void
{
    $p = px($id);
    q("DELETE FROM {$p}utilisateurs");
    $mdp = password_hash('demo', PASSWORD_DEFAULT);
    foreach ([[1, 'demo', 'Gérant démo', 'gerant'], [2, 'demo-chauffeur', 'Chauffeur démo', 'chauffeur'], [3, 'demo-magasin', 'Magasinier démo', 'magasinier'], [4, 'demo-caisse', 'Caissier démo', 'caissier']] as $u) {
        q("INSERT INTO {$p}utilisateurs (id, identifiant, nom, role, mot_de_passe) VALUES (?,?,?,?,?)", [...$u, $mdp]);
    }
    foreach ([['Épicerie Exemple', 'Rue fictive 1'], ['Supérette Modèle', 'Rue fictive 2'], ['Café Essai', 'Rue fictive 3']] as [$nom, $adr]) {
        q("INSERT INTO {$p}clients (uuid, nom, adresse, plafond) VALUES (?,?,?, 50000)", [uuid(), $nom, $adr]);
    }
    foreach ([['A1', 'Eau 1,5 L (pack)', 'Water 1.5 L (pack)', 'ماء 1.5 ل (حزمة)', '180'], ['A2', 'Jus 1 L (carton)', 'Juice 1 L (box)', 'عصير 1 ل (علبة)', '960']] as $a) {
        q("INSERT INTO {$p}articles (uuid, code, designation_fr, designation_en, designation_ar, prix, unite) VALUES (?,?,?,?,?,?, 'carton')", [uuid(), ...$a]);
        mouvement($p, (int) db()->lastInsertId(), 200, 'entree', 'reception', null, 0, 1);
    }
    q("INSERT INTO {$p}vehicules (immatriculation, libelle) VALUES ('00000-000-00', 'Camionnette démo')");
    q("INSERT INTO {$p}circuits (nom, jours, chauffeur_id, vehicule_id) VALUES ('Centre-ville', '0,1,2,3,4,5,6', 2, 1)");
    foreach ([1, 2, 3] as $c) {
        q("INSERT INTO {$p}circuit_clients (circuit_id, client_id, rang) VALUES (1, ?, ?)", [$c, $c]);
        q("INSERT INTO {$p}commandes (uuid, client_id, date_livraison, statut) VALUES (?, ?, ?, 'validee')", [uuid(), $c, gmdate('Y-m-d')]);
        $cmd = (int) db()->lastInsertId();
        q("INSERT INTO {$p}commande_lignes (commande_id, article_id, quantite, prix_unitaire) VALUES (?, 1, ?, 180), (?, 2, 2, 960)", [$cmd, 5 * $c, $cmd]);
    }
    q("INSERT INTO {$p}tournees (date_tournee, circuit_id, chauffeur_id, vehicule_id) VALUES (?, 1, 2, 1)", [gmdate('Y-m-d')]);
    q("INSERT INTO {$p}arrets (tournee_id, client_id, rang) VALUES (1,1,1), (1,2,2), (1,3,3)");
}
