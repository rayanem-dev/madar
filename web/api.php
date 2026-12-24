<?php
/** Point d'entrée JSON : api.php?a=<action>. Session, jeton anti-CSRF, limite des essais de connexion. */
declare(strict_types=1);
require __DIR__ . '/src/base.php';
require __DIR__ . '/src/api.php';
require __DIR__ . '/src/livraisons.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function repondre(mixed $corps, int $statut = 200): never
{
    http_response_code($statut);
    echo json_encode($corps, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off';
    session_name('madar');
    session_set_cookie_params(['path' => '/', 'httponly' => true, 'secure' => $https, 'samesite' => 'Strict']);
    ini_set('session.use_strict_mode', '1');
    session_start();

    $a = (string) ($_GET['a'] ?? '');
    $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    $d = $post ? json_decode((string) file_get_contents('php://input', false, null, 0, 200000), true) : [];
    if (!is_array($d)) {
        throw new Refus('champ_invalide', 400);
    }

    // Utilisateur relu à chaque appel : une désactivation prend effet tout de suite.
    $moi = null;
    if (isset($_SESSION['u'])) {
        [$sid, $uid] = $_SESSION['u'];
        $s = q('SELECT id, code, nom FROM societes WHERE id = ? AND actif = 1', [$sid])->fetch();
        $u = $s ? q('SELECT id, nom, role FROM ' . px($sid) . 'utilisateurs WHERE id = ? AND actif = 1', [$uid])->fetch() : false;
        if ($u) {
            $moi = ['id' => (int) $u['id'], 'nom' => $u['nom'], 'role' => $u['role'], 'societe' => (int) $sid, 'societe_nom' => $s['nom']];
        }
    }

    if ($a === 'moi') {
        repondre(['moi' => $moi, 'jeton' => $moi ? $_SESSION['jeton'] : null]);
    }
    if (!$post || !str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
        throw new Refus('methode', 405);
    }
    if ($a === 'connexion') {
        $code = strtoupper(trim((string) ($d['societe'] ?? '')));
        $ident = trim((string) ($d['identifiant'] ?? ''));
        $cles = [hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . "\n$code\n" . mb_strtolower($ident)) => 8,
            hash('sha256', 'ip ' . ($_SERVER['REMOTE_ADDR'] ?? '')) => 40];
        q('DELETE FROM tentatives WHERE le < ?', [time() - 900]);
        foreach ($cles as $cle => $max) {
            if ((int) q('SELECT COUNT(*) FROM tentatives WHERE cle = ?', [$cle])->fetchColumn() >= $max) {
                throw new Refus('trop_d_essais', 429);
            }
        }
        $s = q('SELECT id FROM societes WHERE code = ? AND actif = 1', [$code])->fetch();
        $u = $s ? q('SELECT id, mot_de_passe FROM ' . px((int) $s['id']) . 'utilisateurs WHERE identifiant = ? AND actif = 1', [$ident])->fetch() : false;
        // Vérification faite même sans compte, pour un temps de réponse comparable.
        $ok = password_verify((string) ($d['mot_de_passe'] ?? ''), $u['mot_de_passe'] ?? '$2y$10$' . str_repeat('a', 53));
        if (!$u || !$ok) {
            foreach (array_keys($cles) as $cle) {
                q('INSERT INTO tentatives (cle, le) VALUES (?, ?)', [$cle, time()]);
            }
            throw new Refus('identifiants', 401);
        }
        session_regenerate_id(true);
        $_SESSION = ['u' => [(int) $s['id'], (int) $u['id']], 'jeton' => bin2hex(random_bytes(32))];
        repondre(['ok' => true]);
    }
    if (!$moi) {
        throw new Refus('session', 401);
    }
    if (!hash_equals($_SESSION['jeton'], $_SERVER['HTTP_X_JETON'] ?? '')) {
        throw new Refus('session', 403);
    }
    if ($a === 'deconnexion') {
        $_SESSION = [];
        session_destroy();
        repondre(['ok' => true]);
    }
    repondre(['donnees' => action($a, $d, $moi)]);
} catch (Refus $e) {
    repondre(['erreur' => $e->cle], $e->statut);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        repondre(['erreur' => 'doublon'], 409);
    }
    error_log('madar : ' . $e->getMessage());
    repondre(['erreur' => 'serveur'], 500);
} catch (Throwable $e) {
    error_log('madar : ' . $e->getMessage());
    repondre(['erreur' => 'serveur'], 500);
}
