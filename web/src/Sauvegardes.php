<?php
/**
 * Sauvegardes d'un espace — règle commune JawlaDev (docs/SAUVEGARDES-MULTISITES.md de la console), reprise TELLE QUELLE de Sijil 3.69.0 (php/src/Sauvegardes.php).
 *  - un espace = l'éditeur (code « ADMIN », portée « editeur ») ou une entreprise (portée « espace ») ;
 *  - chaque sauvegarde est un fichier chiffré au repos (AES-256-GCM, clé propre à l'application hors dépôt) rangé hors du site, avec un manifeste
 *    (application, espace, portée, version de l'application, version du schéma, date, SHA-256 du contenu) ;
 *  - types : « auto » (déclenchée chaque nuit par la console), « manuelle », « avant_restauration » ;
 *  - rotation : 7 quotidiennes + la dernière de chaque mois (12 mois) pour les « auto » ; « avant_restauration » 30 jours ; 10 manuelles ;
 *  - restauration : refus si application, espace ou portée ne correspondent pas, ou si le schéma est plus récent ; confirmation par le nom de l'espace ;
 *    sauvegarde « avant_restauration » juste avant ; un seul espace à la fois ; journal.
 * Ce fichier est LE CŒUR : il ne change pas d'une application à l'autre. Ce qui est propre à l'application (quelles tables, quels fichiers, où est le dossier de
 * données, quelle clé) est fourni par un adaptateur qui implémente SauvegardesHote (voir AdaptateurSiraj.php) : Sauvegardes::hote(new MonAdaptateur()).
 */
class SauvegardesErreur extends Exception { public $errCode; public function __construct(string $m, string $code = '') { parent::__construct($m); $this->errCode = $code; } }

interface SauvegardesHote {
    /** Nom de l'application dans les manifestes et les noms de fichiers (« sijil », « siraj »…). */
    public function application(): string;
    public function version(): string;
    /** Version du schéma des données : une sauvegarde plus récente que l'application est refusée. */
    public function schema(): int;
    /** @return array<string,array{code:string,nom:string,prefixe:string,portee:string}> par code : « ADMIN » (portée editeur) + les entreprises (portée espace). */
    public function espaces(): array;
    /** Contenu d'un espace (tableau sérialisable en JSON : tables, fichiers…). Jamais l'annuaire des clients ni les demandes d'essai. */
    public function exporter(array $espace): array;
    /** Remplace le contenu de l'espace par $contenu (déjà vérifié par le cœur) ; renvoie des compteurs, ex. ['tables' => 12, 'pointage' => 340]. Appelée sous verrou. */
    public function importer(array $espace, array $contenu): array;
    /** Exécute $f en ne laissant écrire qu'un seul espace à la fois (verrou de l'application). */
    public function exclusif(callable $f);
    /** Autres noms acceptés pour confirmer la restauration (ex. nom de la société dans ses paramètres). */
    public function nomsConfirmation(array $espace): array;
    /** Dossier de données de l'application (hors dépôt, hors web) ; les sauvegardes sont rangées dans <dossier>/sauvegardes. */
    public function dossierDonnees(): string;
    /** Adresse publique de l'application, sans « / » final (pour le lien de téléchargement). */
    public function urlBase(): string;
    /** Clé de chiffrement configurée (hors dépôt) ; vide : le cœur en génère une dans <dossier>/sauvegardes/.cle. */
    public function cleConfiguree(): string;
}

final class Sauvegardes {
    const MAGIE = 'SBK1';
    const QUOTIDIENNES = 7; const MOIS = 12; const AVANT_JOURS = 30; const MANUELLES = 10;
    const TYPES = ['auto', 'manuelle', 'avant_restauration'];
    private static $h;
    public static function hote(SauvegardesHote $h): void { self::$h = $h; }
    private static function h(): SauvegardesHote { if (!self::$h) throw new SauvegardesErreur('Sauvegardes : adaptateur non branché'); return self::$h; }
    public static function application(): string { return self::h()->application(); }
    public static function version(): string { return self::h()->version(); }

    // ----- espaces -----
    /** Espaces de l'application, clés ET codes toujours en chaîne (PHP convertit une clé « 1 » en entier : « 1 », « 007 » doivent rester des chaînes). */
    public static function espaces(): array {
        $o = []; foreach (self::h()->espaces() as $code => $e) { $c = (string)($e['code'] ?? $code); $e['code'] = $c; $o[$c] = $e; }
        return $o;
    }
    private static function espace(string $code): array { $e = self::espaces()[strtoupper((string)$code)] ?? null; if (!$e) throw new SauvegardesErreur('Espace introuvable'); return $e; }

    // ----- stockage et chiffrement -----
    public static function racine(): string {
        $d = rtrim(self::h()->dossierDonnees(), '/') . '/sauvegardes';
        if (!is_dir($d) && !@mkdir($d, 0750, true) && !is_dir($d)) throw new SauvegardesErreur('Dossier de sauvegarde inaccessible');
        if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
        return $d;
    }
    private static function dir(string $espace): string {
        $d = self::racine() . '/' . preg_replace('/[^A-Z0-9_-]/', '', strtoupper($espace));
        if (!is_dir($d) && !@mkdir($d, 0750, true) && !is_dir($d)) throw new SauvegardesErreur('Dossier de sauvegarde inaccessible');
        return $d;
    }
    /** Clé de chiffrement : celle de l'application (hors dépôt), sinon fichier généré dans le dossier de données (hors dépôt, hors web). */
    private static function cle(): string {
        $k = self::h()->cleConfiguree();
        if (strlen($k) < 32) {
            $f = self::racine() . '/.cle';
            if (!is_file($f)) { file_put_contents($f, bin2hex(random_bytes(32))); @chmod($f, 0600); }
            $k = trim((string)file_get_contents($f));
        }
        return hash('sha256', $k, true);
    }
    private static function chiffrer(string $clair): string {
        $iv = random_bytes(12); $tag = ''; $ct = openssl_encrypt($clair, 'aes-256-gcm', self::cle(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($ct === false) throw new SauvegardesErreur('Chiffrement de la sauvegarde impossible');
        return self::MAGIE . $iv . $tag . $ct;
    }
    private static function dechiffrer(string $blob): string {
        if (strlen($blob) < 33 || substr($blob, 0, 4) !== self::MAGIE) throw new SauvegardesErreur('Fichier de sauvegarde illisible');
        $r = openssl_decrypt(substr($blob, 32), 'aes-256-gcm', self::cle(), OPENSSL_RAW_DATA, substr($blob, 4, 12), substr($blob, 16, 16));
        if ($r === false) throw new SauvegardesErreur('Sauvegarde illisible : fichier altéré ou clé différente');
        return $r;
    }

    // ----- création -----
    /** Sauvegarde d'un espace ; renvoie ses métadonnées (aucune donnée métier). */
    public static function creer(string $codeEspace, string $type = 'manuelle', string $par = ''): array {
        if (!in_array($type, self::TYPES, true)) throw new SauvegardesErreur('Type de sauvegarde invalide');
        $e = self::espace($codeEspace); $h = self::h();
        try {
            $json = json_encode($h->exporter($e), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            $date = gmdate('Y-m-d\TH:i:s\Z');
            $manifeste = ['application' => $h->application(), 'espace' => $e['code'], 'portee' => $e['portee'], 'version_app' => $h->version(), 'version_schema' => $h->schema(), 'date' => $date, 'sha256' => hash('sha256', $json)];
            $blob = self::chiffrer(json_encode(['manifest' => $manifeste, 'contenu' => $json], JSON_UNESCAPED_UNICODE));
            $id = 'S' . gmdate('YmdHis') . bin2hex(random_bytes(4)); $d = self::dir($e['code']);
            if (file_put_contents($d . '/' . $id . '.sbk', $blob) === false) throw new SauvegardesErreur('Écriture de la sauvegarde impossible');
            $meta = ['id' => $id, 'espace' => $e['code'], 'type' => $type, 'portee' => $e['portee'], 'date' => $date, 'taille' => strlen($blob), 'sha256' => $manifeste['sha256'], 'sha256_fichier' => hash('sha256', $blob), 'version_app' => $h->version(), 'statut' => 'ok', 'par' => $par];
            file_put_contents($d . '/' . $id . '.json', json_encode($meta, JSON_UNESCAPED_UNICODE));
            self::journaliser('creation', $e['code'], $id, $type, $par);
            self::rotation($e['code']);
            return self::publique($meta, '');
        } catch (Throwable $ex) { self::journaliser('echec', $e['code'], '', $type, $par, $ex->getMessage()); throw $ex; }
    }

    // ----- liste et rotation -----
    private static function metas(string $espace): array {
        $out = []; foreach (glob(self::dir($espace) . '/S*.json') ?: [] as $f) { $m = json_decode((string)file_get_contents($f), true); if (is_array($m) && !empty($m['id']) && is_file(substr($f, 0, -5) . '.sbk')) $out[] = $m; }
        usort($out, fn($a, $b) => strcmp($b['date'], $a['date']));
        return $out;
    }
    /** Ce que la règle garde : 7 jours (la dernière « auto » de chaque jour), puis la dernière de chaque mois pendant 12 mois. */
    private static function gardes(array $metas, ?int $now = null): array {
        $now = $now ?? time(); $g = []; $jours = []; $mois = [];
        foreach ($metas as $m) { // du plus récent au plus ancien
            if ($m['type'] !== 'auto') continue;
            $j = substr($m['date'], 0, 10);
            if (!isset($jours[$j])) { $jours[$j] = $m['id']; if (count($jours) <= self::QUOTIDIENNES) { $g[$m['id']] = 'quotidienne'; continue; } }
            $mo = substr($m['date'], 0, 7);
            if (!isset($mois[$mo]) && !isset($g[$m['id']]) && $m['date'] >= gmdate('Y-m-d\TH:i:s\Z', $now - 366 * 86400)) { $mois[$mo] = $m['id']; $g[$m['id']] = 'mensuelle'; }
        }
        return $g;
    }
    public static function rotation(string $espace, ?int $now = null): int {
        $now = $now ?? time(); $metas = self::metas($espace); $g = self::gardes($metas, $now); $sup = 0; $man = 0;
        foreach ($metas as $m) {
            $x = false;
            if ($m['type'] === 'auto') $x = !isset($g[$m['id']]);
            elseif ($m['type'] === 'avant_restauration') $x = $m['date'] < gmdate('Y-m-d\TH:i:s\Z', $now - self::AVANT_JOURS * 86400);
            elseif (++$man > self::MANUELLES) $x = true;
            if ($x) { @unlink(self::dir($espace) . '/' . $m['id'] . '.sbk'); @unlink(self::dir($espace) . '/' . $m['id'] . '.json'); $sup++; }
        }
        return $sup;
    }
    private static function publique(array $m, string $garde): array {
        return ['id' => $m['id'], 'espace' => $m['espace'], 'type' => $m['type'], 'portee' => $m['portee'], 'date' => $m['date'], 'taille' => (int)$m['taille'], 'sha256' => $m['sha256_fichier'] ?? $m['sha256'], 'version_app' => $m['version_app'], 'statut' => $m['statut'], 'garde' => $garde];
    }
    /** Sauvegardes d'un espace (ou de tous si null), avec ce que la rotation en garde. */
    public static function lister(?string $espace = null): array {
        $out = []; foreach (self::espaces() as $code => $e) {
            $code = (string)$code; if ($espace !== null && strtoupper((string)$espace) !== $code) continue;
            $metas = self::metas($code); $g = self::gardes($metas);
            foreach ($metas as $m) $out[] = self::publique($m, $g[$m['id']] ?? '');
        }
        usort($out, fn($a, $b) => strcmp($b['date'], $a['date']));
        return $out;
    }
    /** Dernière sauvegarde « auto » réussie la plus ancienne parmi les espaces (alerte de la console : un espace sans sauvegarde récente). */
    public static function derniereOk(): ?string {
        $min = null; foreach (self::espaces() as $code => $e) { $code = (string)$code; $d = null; foreach (self::metas($code) as $m) if ($m['type'] === 'auto' && $m['statut'] === 'ok') { $d = $m['date']; break; } if ($d === null) return null; if ($min === null || $d < $min) $min = $d; }
        return $min;
    }
    /** Prochaine sauvegarde programmée par la console : minuit, heure d'Alger. */
    public static function prochaine(?int $now = null): string {
        $tz = new DateTimeZone('Africa/Algiers'); $d = (new DateTime('@' . ($now ?? time())))->setTimezone($tz); $d->setTime(0, 0, 0)->modify('+1 day');
        return $d->format('c');
    }

    // ----- téléchargement : lien signé à usage unique, quelques minutes -----
    private static function nomFichier(array $m): string { return self::h()->application() . '-' . strtolower($m['espace']) . '-' . gmdate('Ymd-His', strtotime($m['date'])) . '-' . $m['type'] . '.sbk'; }
    public static function lienFichier(string $id, int $now = 0): array {
        $m = self::trouver($id); $now = $now ?: time(); $d = self::racine() . '/_liens'; if (!is_dir($d)) @mkdir($d, 0750, true);
        foreach (glob($d . '/*') ?: [] as $f) if ($now - (int)@filemtime($f) > 900) @unlink($f);
        $t = bin2hex(random_bytes(16)); file_put_contents($d . '/' . $t, json_encode(['id' => $m['id'], 'espace' => $m['espace'], 'exp' => $now + 300]));
        self::journaliser('lien', $m['espace'], $m['id'], $m['type'], '');
        return ['url' => rtrim(self::h()->urlBase(), '/') . '/jawla-admin/v1/telechargement/' . $t, 'expire_le' => gmdate('Y-m-d\TH:i:s\Z', $now + 300), 'sha256' => $m['sha256_fichier'], 'taille' => (int)$m['taille']];
    }
    /** Consomme le jeton (une seule fois) et renvoie le fichier. */
    public static function fichierParJeton(string $token, int $now = 0): ?array {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) return null; $now = $now ?: time(); $f = self::racine() . '/_liens/' . $token;
        $h = @fopen($f, 'r+'); if (!$h) return null; flock($h, LOCK_EX); $l = json_decode((string)stream_get_contents($h), true); fclose($h); @unlink($f); // à usage unique
        if (!is_array($l) || $l['exp'] < $now) return null;
        $m = self::trouver($l['id']); $blob = (string)file_get_contents(self::dir($m['espace']) . '/' . $m['id'] . '.sbk');
        if (hash('sha256', $blob) !== $m['sha256_fichier']) return null;
        self::journaliser('telechargement', $m['espace'], $m['id'], $m['type'], '');
        return ['nom' => self::nomFichier($m), 'octets' => $blob, 'sha256' => $m['sha256_fichier']];
    }
    /** Téléchargement direct par l'administrateur de l'espace (écran de l'application). */
    public static function fichier(string $id, string $espaceAttendu): array {
        $m = self::trouver($id); if ($m['espace'] !== strtoupper($espaceAttendu)) throw new SauvegardesErreur('Accès refusé', 'FORBIDDEN');
        $blob = (string)file_get_contents(self::dir($m['espace']) . '/' . $m['id'] . '.sbk'); if (hash('sha256', $blob) !== $m['sha256_fichier']) throw new SauvegardesErreur('Sauvegarde altérée');
        self::journaliser('telechargement', $m['espace'], $m['id'], $m['type'], '');
        return ['nom' => self::nomFichier($m), 'mime' => 'application/octet-stream', 'base64' => base64_encode($blob)];
    }
    public static function trouver(string $id): array {
        if (!preg_match('/^S\d{14}[a-f0-9]{8}$/', $id)) throw new SauvegardesErreur('Sauvegarde introuvable', 'INTROUVABLE');
        foreach (array_keys(self::espaces()) as $code) foreach (self::metas((string)$code) as $m) if ($m['id'] === $id) return $m;
        throw new SauvegardesErreur('Sauvegarde introuvable', 'INTROUVABLE');
    }
    public static function supprimer(string $id, string $espaceAttendu): void {
        $m = self::trouver($id); if ($m['espace'] !== strtoupper($espaceAttendu)) throw new SauvegardesErreur('Accès refusé', 'FORBIDDEN');
        @unlink(self::dir($m['espace']) . '/' . $m['id'] . '.sbk'); @unlink(self::dir($m['espace']) . '/' . $m['id'] . '.json');
        self::journaliser('suppression', $m['espace'], $m['id'], $m['type'], '');
    }

    // ----- restauration -----
    private static function norm(string $s): string {
        $s = mb_strtolower($s); $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe', 'æ' => 'ae', 'ñ' => 'n']);
        return preg_replace('/[^a-z0-9]/', '', $s);
    }
    /** Le nom de l'espace cible retapé : son code, son nom dans l'annuaire, ou un autre nom fourni par l'application (éditeur : « éditeur » ou « admin »). */
    private static function confirmeOk(array $e, string $confirme): bool {
        $c = self::norm($confirme); if ($c === '') return false;
        $ok = [self::norm($e['code']), self::norm($e['nom'])];
        if ($e['code'] === 'ADMIN') $ok[] = 'editeur';
        try { foreach (self::h()->nomsConfirmation($e) as $n) $ok[] = self::norm((string)$n); } catch (Throwable $x) { /* paramètres illisibles */ }
        return in_array($c, array_filter($ok), true);
    }
    /** @return array{avant:string} + compteurs de l'adaptateur (ex. tables, pointage) */
    public static function restaurer(string $id, string $espaceCible, string $confirme, string $par = ''): array {
        $m = self::trouver($id); $e = self::espace($espaceCible); $h = self::h();
        if ($m['espace'] !== $e['code'] || $m['portee'] !== $e['portee']) throw new SauvegardesErreur("Cette sauvegarde n'appartient pas à l'espace « " . ($e['code'] === 'ADMIN' ? 'éditeur' : $e['nom']) . " » : restauration refusée", 'ESPACE');
        if (!self::confirmeOk($e, $confirme)) throw new SauvegardesErreur("Confirmation incorrecte : retapez le nom de l'espace (" . ($e['code'] === 'ADMIN' ? 'éditeur' : $e['nom']) . ')', 'CONFIRMATION');
        $blob = (string)file_get_contents(self::dir($m['espace']) . '/' . $m['id'] . '.sbk');
        if (hash('sha256', $blob) !== $m['sha256_fichier']) throw new SauvegardesErreur('Sauvegarde altérée : restauration refusée', 'ALTEREE');
        $p = json_decode(self::dechiffrer($blob), true); $mf = $p['manifest'] ?? null;
        if (!is_array($mf) || ($mf['application'] ?? '') !== $h->application() || ($mf['espace'] ?? '') !== $e['code'] || ($mf['portee'] ?? '') !== $e['portee']) throw new SauvegardesErreur("Le contenu de la sauvegarde ne correspond pas à l'espace cible : restauration refusée", 'ESPACE');
        if ((int)($mf['version_schema'] ?? 0) > $h->schema()) throw new SauvegardesErreur("Sauvegarde faite par une version plus récente de l'application : mettez-la à jour avant de la restaurer", 'SCHEMA');
        $contenu = json_decode((string)($p['contenu'] ?? ''), true);
        if (!is_array($contenu) || hash('sha256', (string)$p['contenu']) !== ($mf['sha256'] ?? '')) throw new SauvegardesErreur('Contenu de la sauvegarde altéré : restauration refusée', 'ALTEREE');
        $avant = self::creer($e['code'], 'avant_restauration', $par);
        $r = $h->exclusif(fn() => $h->importer($e, $contenu));
        self::journaliser('restauration', $e['code'], $m['id'], $m['type'], $par, 'avant : ' . $avant['id']);
        return ['avant' => $avant['id']] + (array)$r;
    }

    // ----- journal -----
    public static function journaliser(string $action, string $espace, string $id, string $type, string $par, string $detail = ''): void {
        try { file_put_contents(self::racine() . '/journal.log', json_encode(['le' => gmdate('Y-m-d\TH:i:s\Z'), 'action' => $action, 'espace' => $espace, 'id' => $id, 'type' => $type, 'par' => mb_substr($par, 0, 60), 'detail' => mb_substr($detail, 0, 160)], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX); } catch (Throwable $e) { error_log('Journal des sauvegardes : ' . $e->getMessage()); }
    }
    public static function journal(?string $espace = null, int $max = 50): array {
        $f = self::racine() . '/journal.log'; if (!is_file($f)) return [];
        $out = []; foreach (array_reverse(file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) as $l) { $j = json_decode($l, true); if (!is_array($j) || ($espace !== null && $j['espace'] !== strtoupper($espace))) continue; $out[] = $j; if (count($out) >= $max) break; }
        return $out;
    }
}
