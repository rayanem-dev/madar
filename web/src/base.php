<?php
/** Connexion, schéma multisite et utilitaires. Tables communes + tables préfixées « s<id>_ » par société. */
declare(strict_types=1);

const ROLES = ['gerant', 'planificateur', 'magasinier', 'chauffeur', 'vendeur', 'caissier'];
const ROLES_TERRAIN = ['chauffeur', 'vendeur'];
const TABLES_SOCIETE = ['utilisateurs', 'clients', 'articles', 'vehicules', 'circuits', 'circuit_clients', 'tournees', 'arrets', 'commandes', 'commande_lignes',
    'livraison_lignes', 'ecritures', 'mouvements', 'remises', 'actions', 'journal'];

function conf(string $cle, mixed $defaut = null): mixed
{
    return config()[$cle] ?? (getenv('MADAR_' . strtoupper($cle)) ?: $defaut);
}

function config(): array
{
    static $c = null;
    if ($c === null) {
        $f = __DIR__ . '/../config.php';
        $c = is_file($f) ? require $f : [
            'dsn' => (string) getenv('MADAR_DSN'),
            'utilisateur' => (string) getenv('MADAR_DB_USER'),
            'mot_de_passe' => (string) getenv('MADAR_DB_PASSWORD'),
        ];
    }
    return $c;
}

function db(): PDO
{
    static $p = null;
    if ($p === null) {
        $c = config();
        $p = new PDO($c['dsn'], $c['utilisateur'], $c['mot_de_passe'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $p->exec('SET NAMES utf8mb4');
    }
    return $p;
}

function q(string $sql, array $v = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute($v);
    return $s;
}

function uuid(): string
{
    $o = random_bytes(16);
    $o[6] = chr((ord($o[6]) & 0x0f) | 0x40);
    $o[8] = chr((ord($o[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($o), 4));
}

/** Préfixe des tables d'une société : construit seulement à partir d'un entier. */
function px(int $societe): string
{
    return 's' . $societe . '_';
}

function schema_commun(): void
{
    $f = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    q('CREATE TABLE IF NOT EXISTS societes (id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(32) NOT NULL UNIQUE,
        nom VARCHAR(120) NOT NULL, actif TINYINT NOT NULL DEFAULT 1, cree_le DATETIME NOT NULL, type VARCHAR(12) NOT NULL DEFAULT \'gratuit\',
        statut VARCHAR(12) NOT NULL DEFAULT \'actif\', fin DATE, limite INT, contact_email VARCHAR(190), derniere_connexion DATETIME, note VARCHAR(40))' . $f);
    q('CREATE TABLE IF NOT EXISTS invitations (empreinte CHAR(64) PRIMARY KEY, societe_id INT NOT NULL, utilisateur_id INT NOT NULL, expire INT NOT NULL)' . $f);
    q('CREATE TABLE IF NOT EXISTS tentatives (cle CHAR(64) NOT NULL, le INT NOT NULL, KEY (cle, le))' . $f);
}

function schema_societe(int $id): void
{
    $p = px($id);
    $f = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    $t = [
        'utilisateurs' => 'id INT AUTO_INCREMENT PRIMARY KEY, identifiant VARCHAR(40) NOT NULL UNIQUE, nom VARCHAR(120) NOT NULL,
            role VARCHAR(20) NOT NULL, mot_de_passe VARCHAR(255) NOT NULL, actif TINYINT NOT NULL DEFAULT 1',
        'clients' => 'id INT AUTO_INCREMENT PRIMARY KEY, uuid CHAR(36) NOT NULL UNIQUE, code VARCHAR(40), nom VARCHAR(160) NOT NULL,
            adresse VARCHAR(255), telephone VARCHAR(40), lat DECIMAL(9,6), lng DECIMAL(9,6), horaires VARCHAR(80),
            plafond DECIMAL(14,2), ref_externe VARCHAR(64) UNIQUE, actif TINYINT NOT NULL DEFAULT 1',
        'articles' => 'id INT AUTO_INCREMENT PRIMARY KEY, uuid CHAR(36) NOT NULL UNIQUE, code VARCHAR(40), designation_fr VARCHAR(160) NOT NULL,
            designation_en VARCHAR(160), designation_ar VARCHAR(160), unite VARCHAR(20) NOT NULL, pieces_par_unite DECIMAL(12,3),
            code_barres VARCHAR(64), prix DECIMAL(14,2), ref_externe VARCHAR(64) UNIQUE, actif TINYINT NOT NULL DEFAULT 1',
        'vehicules' => 'id INT AUTO_INCREMENT PRIMARY KEY, immatriculation VARCHAR(40) NOT NULL UNIQUE, libelle VARCHAR(120),
            capacite VARCHAR(60), actif TINYINT NOT NULL DEFAULT 1',
        'circuits' => 'id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(120) NOT NULL, jours VARCHAR(20) NOT NULL,
            frequence TINYINT NOT NULL DEFAULT 1, depart DATE, chauffeur_id INT, vehicule_id INT, actif TINYINT NOT NULL DEFAULT 1',
        'circuit_clients' => 'circuit_id INT NOT NULL, client_id INT NOT NULL, rang INT NOT NULL, PRIMARY KEY (circuit_id, client_id)',
        'tournees' => 'id INT AUTO_INCREMENT PRIMARY KEY, date_tournee DATE NOT NULL, circuit_id INT NOT NULL, chauffeur_id INT,
            vehicule_id INT, statut VARCHAR(20) NOT NULL DEFAULT \'prevue\', UNIQUE (circuit_id, date_tournee)',
        'arrets' => 'id INT AUTO_INCREMENT PRIMARY KEY, tournee_id INT NOT NULL, client_id INT NOT NULL, rang INT NOT NULL,
            statut VARCHAR(20) NOT NULL DEFAULT \'prevu\', motif VARCHAR(255), signataire VARCHAR(120), signature MEDIUMTEXT, montant DECIMAL(14,2),
            mode VARCHAR(12), lat DECIMAL(9,6), lng DECIMAL(9,6), fait_le DATETIME, UNIQUE (tournee_id, client_id)',
        'commandes' => 'id INT AUTO_INCREMENT PRIMARY KEY, uuid CHAR(36) NOT NULL UNIQUE, client_id INT NOT NULL, date_livraison DATE NOT NULL,
            statut VARCHAR(20) NOT NULL, KEY (date_livraison, client_id)',
        'commande_lignes' => 'id INT AUTO_INCREMENT PRIMARY KEY, commande_id INT NOT NULL, article_id INT NOT NULL, quantite DECIMAL(12,3) NOT NULL,
            prix_unitaire DECIMAL(14,2), KEY (commande_id)',
        'livraison_lignes' => 'id INT AUTO_INCREMENT PRIMARY KEY, arret_id INT NOT NULL, article_id INT NOT NULL, prevue DECIMAL(12,3) NOT NULL,
            prix_unitaire DECIMAL(14,2), livree DECIMAL(12,3), rendue DECIMAL(12,3), KEY (arret_id)',
        'ecritures' => 'id INT AUTO_INCREMENT PRIMARY KEY, uuid CHAR(36) NOT NULL UNIQUE, client_id INT NOT NULL, debit DECIMAL(14,2) NOT NULL,
            credit DECIMAL(14,2) NOT NULL, cause VARCHAR(20) NOT NULL, mode VARCHAR(12), arret_id INT, annule_id INT UNIQUE, par INT, le DATETIME NOT NULL, KEY (client_id)',
        'mouvements' => 'id INT AUTO_INCREMENT PRIMARY KEY, uuid CHAR(36) NOT NULL UNIQUE, article_id INT NOT NULL, quantite DECIMAL(12,3) NOT NULL, type VARCHAR(12) NOT NULL,
            nature VARCHAR(20) NOT NULL, de INT, vers INT, motif VARCHAR(160) NOT NULL DEFAULT \'\', origine VARCHAR(40), par INT, le DATETIME NOT NULL, KEY (article_id)',
        'remises' => 'tournee_id INT PRIMARY KEY, remis DECIMAL(14,2) NOT NULL, par INT, le DATETIME NOT NULL',
        'actions' => 'uuid CHAR(36) PRIMARY KEY, utilisateur_id INT NOT NULL, le DATETIME NOT NULL',
        'journal' => 'id INT AUTO_INCREMENT PRIMARY KEY, utilisateur_id INT, action VARCHAR(60) NOT NULL, cible INT, le DATETIME NOT NULL',
    ];
    foreach ($t as $nom => $colonnes) {
        q("CREATE TABLE IF NOT EXISTS {$p}{$nom} ($colonnes)$f");
    }
}

function creer_societe(string $code, string $nom, string $identifiant, string $motDePasse): int
{
    schema_commun();
    $code = strtoupper(trim($code));
    if (!preg_match('/^[A-Z0-9_-]{2,32}$/', $code) || trim($nom) === '' || trim($identifiant) === '' || strlen($motDePasse) < 8) {
        throw new InvalidArgumentException('Code (2 à 32 lettres ou chiffres), nom, identifiant et mot de passe (8 caractères) requis.');
    }
    q('INSERT INTO societes (code, nom, cree_le) VALUES (?, ?, UTC_TIMESTAMP())', [$code, trim($nom)]);
    $id = (int) db()->lastInsertId();
    schema_societe($id);
    q('INSERT INTO ' . px($id) . 'utilisateurs (identifiant, nom, role, mot_de_passe) VALUES (?, ?, ?, ?)',
        [trim($identifiant), trim($identifiant), 'gerant', password_hash($motDePasse, PASSWORD_DEFAULT)]);
    return $id;
}
