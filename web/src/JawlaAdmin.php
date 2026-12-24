<?php
/**
 * API d'administration JawlaDev — partie SAUVEGARDES, reprise de Sijil 3.69.0 (php/src/JawlaAdmin.php) sans rien changer au protocole.
 *   GET  /jawla-admin/v1/ping                      → {"api":1,"app":"<application>","version":"…"}
 *   GET  /jawla-admin/v1/sauvegardes               → {"api":1,"app","version","sauvegardes":[…],"derniere_ok","prochaine"}
 *   POST /jawla-admin/v1/sauvegarde                → {"espace":"CODE"|"tous","type":"auto"|"manuelle"} : lance une sauvegarde
 *   GET  /jawla-admin/v1/sauvegardes/<id>/fichier  → lien signé à usage unique (5 minutes) : {"ok":true,"url","expire_le","sha256","taille"}
 *   POST /jawla-admin/v1/restauration              → {"id","espace","confirme"} : UN espace ; refus si le fichier n'appartient pas à l'espace cible
 * Signature : en-têtes X-JD-Time (±120 s), X-JD-Nonce (16 à 64 caractères hexadécimaux, usage unique, gardé 5 minutes), X-JD-Sig = hex(HMAC-SHA256(clé,
 * METHODE \n chemin_reçu \n heure \n nonce \n sha256_hex(corps))). Les POST exigent en plus X-JD-Idem (16 à 64 hexadécimaux) : une action déjà vue renvoie le même résultat sans rien refaire.
 * Clé : variable d'environnement JAWLA_ADMIN_KEY (ou « jawla_admin_key » de config.php, jamais dans le dépôt), 32 caractères au moins.
 * Réponses : 503 sans clé, 401 sans détail si la signature est mauvaise, 429 au-delà de 30 appels par minute ; actions : 400 corps invalide, 404 inconnu, 409 refus, 422 schéma.
 * Si l'application a DÉJÀ un JawlaAdmin (clients, licences…), ne pas copier ce fichier : fusionner les points listés dans integration.md (§ « Routes signées »).
 * Ce fichier sert aussi de modèle complet et de banc d'essai (tests/sauvegardes.php).
 */
final class JawlaAdmin {
    const TOLERANCE = 120; const NONCE_TTL = 300; const LIMITE_MINUTE = 30; const IDEM_JOURS = 60;
    /** @return array{0:int,1:?string} code HTTP et corps JSON (null = corps vide) */
    public static function repondre(string $methode, string $chemin, array $serveur, string $corps, ?string $cle, ?int $maintenant = null, ?string $dossier = null): array {
        $now = $maintenant ?? time();
        $dossier = $dossier ?? rtrim((string)conf('data_dir'), '/') . '/jawla-admin';
        if ($cle === null || strlen($cle) < 32) return [503, null];                       // sans clé configurée : rien ne répond
        if (!self::https($serveur) && !conf('jawla_admin_http')) return [403, null];       // HTTPS seulement
        if (!self::dossier($dossier)) return [503, null];
        if (!self::cadence($dossier, $now)) { self::journal($dossier, $now, $chemin, 429); return [429, null]; }
        $route = preg_match('#/jawla-admin/v1/(ping|clients|evaluation|licence|sauvegardes|sauvegarde|restauration)(?:/(S\d{14}[a-f0-9]{8})/fichier)?/?$#', $chemin, $m) ? $m[1] : ''; $idSauv = (string)($m[2] ?? '');
        if ($route === 'sauvegardes' && $idSauv !== '') $route = 'fichier'; elseif ($route !== 'sauvegardes' && $idSauv !== '') $route = '';
        $t = (int)($serveur['HTTP_X_JD_TIME'] ?? 0); $n = (string)($serveur['HTTP_X_JD_NONCE'] ?? ''); $s = (string)($serveur['HTTP_X_JD_SIG'] ?? '');
        if ($route === '' || abs($now - $t) > self::TOLERANCE || !preg_match('/^[a-f0-9]{16,64}$/', $n) || $s === '') { self::journal($dossier, $now, $route ?: '?', 401); return [401, null]; }
        $attendu = hash_hmac('sha256', $methode . "\n" . $chemin . "\n" . $t . "\n" . $n . "\n" . hash('sha256', $corps), $cle);
        if (!hash_equals($attendu, strtolower($s))) { self::journal($dossier, $now, $route, 401); return [401, null]; }
        if (!self::nonceNeuf($dossier, $n, $now)) { self::journal($dossier, $now, $route, 401); return [401, null]; }   // rejeu
        $action = in_array($route, ['sauvegarde', 'restauration', 'evaluation', 'licence'], true);
        if ($methode !== ($action ? 'POST' : 'GET')) { self::journal($dossier, $now, $route, 405); return [405, null]; }
        if ($action) return self::executer($route, $corps, (string)($serveur['HTTP_X_JD_IDEM'] ?? ''), $now, $dossier);
        try {
            if ($route === 'fichier') { $reponse = ['ok' => true] + Sauvegardes::lienFichier($idSauv, $now); }
            else $reponse = $route === 'ping' ? self::ping() : ($route === 'clients' ? clients_editeur() : self::listeSauvegardes($now));
        }
        catch (SauvegardesErreur $e) { self::journal($dossier, $now, $route, $e->errCode === 'INTROUVABLE' ? 404 : 400); return self::refus($e->errCode === 'INTROUVABLE' ? 404 : 400, strtolower($e->errCode)); }
        catch (Throwable $e) { error_log('jawla-admin : ' . $e->getMessage()); self::journal($dossier, $now, $route, 500); return [500, null]; }
        self::journal($dossier, $now, $route, 200);
        return [200, json_encode($reponse, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    }
    public static function cle(): ?string {
        $k = getenv('JAWLA_ADMIN_KEY'); if ($k === false || $k === '') $k = $_SERVER['JAWLA_ADMIN_KEY'] ?? $_SERVER['REDIRECT_JAWLA_ADMIN_KEY'] ?? '';
        if ($k === '') $k = (string)conf('jawla_admin_key', '');
        return $k === '' ? null : (string)$k;
    }
    private static function https(array $s): bool { return (!empty($s['HTTPS']) && $s['HTTPS'] !== 'off') || strtolower((string)($s['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https' || (string)($s['SERVER_PORT'] ?? '') === '443'; }
    private static function dossier(string $d): bool { foreach ([$d, $d . '/n', $d . '/idem'] as $x) if (!is_dir($x) && !@mkdir($x, 0750, true) && !is_dir($x)) return false; return true; }
    /** 30 appels par minute au plus, tous appels confondus (compteur dans un fichier). */
    private static function cadence(string $d, int $now): bool {
        $f = $d . '/cadence'; $h = @fopen($f, 'c+'); if (!$h) return false; flock($h, LOCK_EX);
        $v = explode(' ', trim((string)stream_get_contents($h))); $min = intdiv($now, 60); $nb = ((int)($v[0] ?? 0) === $min) ? (int)($v[1] ?? 0) : 0; $nb++;
        ftruncate($h, 0); rewind($h); fwrite($h, $min . ' ' . $nb); flock($h, LOCK_UN); fclose($h);
        return $nb <= self::LIMITE_MINUTE;
    }
    /** Jeton à usage unique : refusé s'il a déjà été vu dans les 5 dernières minutes. */
    private static function nonceNeuf(string $d, string $n, int $now): bool {
        foreach (glob($d . '/n/*') ?: [] as $f) if ($now - (int)@filemtime($f) > self::NONCE_TTL) @unlink($f);
        $f = $d . '/n/' . $n; $h = @fopen($f, 'x'); if (!$h) return false; fclose($h); @touch($f, $now); return true;
    }
    private static function ecrireJournal(string $d, string $fichier, string $ligne): void { $f = $d . '/' . $fichier; if (@filesize($f) > 1048576) @rename($f, $f . '.1'); @file_put_contents($f, $ligne . "\n", FILE_APPEND | LOCK_EX); }
    private static function journal(string $d, int $now, string $route, int $code): void { self::ecrireJournal($d, 'appels.log', gmdate('Y-m-d\TH:i:s\Z', $now) . ' ' . $route . ' ' . $code); }   // date, route et résultat : jamais la clé
    private static function ping(): array { return ['api' => 1, 'app' => Sauvegardes::application(), 'version' => Sauvegardes::version()]; }

    private static function refus(int $code, string $err): array { return [$code, json_encode(['ok' => false, 'err' => $err])]; }
    /** Une action déjà vue (même X-JD-Idem) renvoie le résultat déjà obtenu sans rien refaire ; seul un succès est mémorisé. */
    private static function executer(string $route, string $corps, string $idem, int $now, string $dossier): array {
        if (!preg_match('/^[a-f0-9]{16,64}$/', $idem)) { self::journal($dossier, $now, $route, 400); return self::refus(400, 'idem'); }
        foreach (glob($dossier . '/idem/*') ?: [] as $f) if ($now - (int)@filemtime($f) > self::IDEM_JOURS * 86400) @unlink($f);
        $h = @fopen($dossier . '/idem/' . $idem, 'c+'); if (!$h) return [503, null]; flock($h, LOCK_EX);
        try {
            $deja = (string)stream_get_contents($h);
            if ($deja !== '') { $r = json_decode($deja, true); self::journal($dossier, $now, $route . ' idem', (int)$r['code']); return [(int)$r['code'], (string)$r['corps']]; }
            $b = json_decode($corps, true);
            if (!is_array($b)) { self::journal($dossier, $now, $route, 400); return self::refus(400, 'corps'); }
            try {
                if ($route === 'evaluation' || $route === 'licence') { [$code, $rep] = $route($b); $client = (string)($rep['client']['id'] ?? $b['id'] ?? '-'); $action = $route . (isset($b['action']) ? ':' . preg_replace('/[^a-z]/', '', (string)$b['action']) : ''); }
                else [$code, $rep, $client, $action] = $route === 'sauvegarde' ? self::sauvegarde($b, $now) : self::restauration($b, $now);
            }
            catch (Throwable $e) { error_log('jawla-admin : ' . $e->getMessage()); self::journal($dossier, $now, $route, 500); return self::refus(500, 'erreur'); }
            self::journal($dossier, $now, $route, $code);
            if ($code !== 200) return [$code, json_encode($rep)];
            $json = json_encode($rep, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            ftruncate($h, 0); rewind($h); fwrite($h, json_encode(['code' => 200, 'corps' => $json]));
            self::ecrireJournal($dossier, 'actions.log', gmdate('Y-m-d\TH:i:s\Z', $now) . ' ' . $action . ' ' . $client . ' ' . $idem);   // date, action, client, idem
            return [200, $json];
        } finally { flock($h, LOCK_UN); fclose($h); }
    }
    // ----- sauvegardes (règle commune : docs/SAUVEGARDES-MULTISITES.md de la console) -----
    private static function listeSauvegardes(int $now): array {
        return ['api' => 1, 'app' => Sauvegardes::application(), 'version' => Sauvegardes::version(), 'sauvegardes' => Sauvegardes::lister(), 'derniere_ok' => Sauvegardes::derniereOk(), 'prochaine' => Sauvegardes::prochaine($now)];
    }
    /** POST /sauvegarde {espace|"tous", type?} : lance une sauvegarde (« auto » par défaut, « manuelle » depuis le bouton de la console). */
    private static function sauvegarde(array $b, int $now): array {
        $esp = trim((string)($b['espace'] ?? '')); $type = (string)($b['type'] ?? 'auto');
        if ($esp === '' || !in_array($type, ['auto', 'manuelle'], true)) return [400, ['ok' => false, 'err' => 'corps'], $esp ?: '-', 'sauvegarde'];
        $cibles = strtolower($esp) === 'tous' ? array_map('strval', array_keys(Sauvegardes::espaces())) : [strtoupper($esp)];
        if (strtolower($esp) !== 'tous' && !isset(Sauvegardes::espaces()[$cibles[0]])) return [404, ['ok' => false, 'err' => 'espace'], $esp, 'sauvegarde'];
        $faites = []; $echecs = [];
        foreach ($cibles as $c) { try { $faites[] = Sauvegardes::creer($c, $type, 'console'); } catch (Throwable $e) { error_log('jawla-admin sauvegarde ' . $c . ' : ' . $e->getMessage()); $echecs[] = ['espace' => $c, 'err' => 'echec']; } }
        if (!$faites) return [500, ['ok' => false, 'err' => 'echec', 'echecs' => $echecs], $esp, 'sauvegarde'];
        return [200, ['ok' => true, 'sauvegardes' => $faites, 'echecs' => $echecs], strtolower($esp) === 'tous' ? 'tous' : $cibles[0], 'sauvegarde'];
    }
    /** POST /restauration {id, espace, confirme} : un seul espace ; refus si le fichier n'appartient pas à l'espace cible. */
    private static function restauration(array $b, int $now): array {
        $id = (string)($b['id'] ?? ''); $esp = strtoupper(trim((string)($b['espace'] ?? ''))); $conf = (string)($b['confirme'] ?? '');
        if ($id === '' || $esp === '' || $esp === 'TOUS' || $conf === '') return [400, ['ok' => false, 'err' => 'corps'], $esp ?: '-', 'restauration'];
        try { $r = Sauvegardes::restaurer($id, $esp, $conf, 'console'); }
        catch (SauvegardesErreur $e) {
            $http = ['INTROUVABLE' => 404, 'ESPACE' => 409, 'ALTEREE' => 409, 'CONFIRMATION' => 400, 'SCHEMA' => 422][$e->errCode] ?? 400;
            return [$http, ['ok' => false, 'err' => strtolower($e->errCode)], $esp, 'restauration'];
        }
        return [200, ['ok' => true, 'restauration' => ['espace' => $esp, 'id' => $id] + $r], $esp, 'restauration'];
    }
}
