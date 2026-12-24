<?php
/** Ce qui est propre à Madar pour la console JawlaDev : licences, clients, évaluations, adaptateur des sauvegardes, invitations. */
declare(strict_types=1);

function version_app(): string
{
    return (string) (json_decode((string) file_get_contents(__DIR__ . '/../version.json'), true)['version'] ?? '0');
}

/** Statut réellement appliqué : actif, essai, expire (lecture seule) ou suspendu (connexion refusée). */
function statut_licence(array $s): string
{
    if ($s['statut'] === 'suspendu') {
        return 'suspendu';
    }
    if ($s['fin'] && $s['fin'] < gmdate('Y-m-d')) {
        return 'expire';
    }
    return $s['type'] === 'essai' ? 'essai' : 'actif';
}

function fiche_client(array $s): array
{
    $p = px((int) $s['id']);
    return ['id' => 'c' . $s['id'], 'nom' => $s['nom'], 'contact_email' => $s['contact_email'],
        'licence' => ['type' => $s['type'], 'debut' => substr($s['cree_le'], 0, 10), 'fin' => $s['fin'], 'statut' => statut_licence($s)],
        'utilisateurs' => (int) q("SELECT COUNT(*) FROM {$p}utilisateurs WHERE actif = 1")->fetchColumn(), 'limite_utilisateurs' => $s['limite'] === null ? null : (int) $s['limite'],
        'modules' => [], 'cree' => substr($s['cree_le'], 0, 10), 'derniere_connexion' => $s['derniere_connexion'] ? str_replace(' ', 'T', $s['derniere_connexion']) . '+00:00' : null];
}

function clients_editeur(): array
{
    schema_commun();
    return ['api' => 1, 'app' => 'madar', 'version' => version_app(), 'generated' => gmdate('c'),
        'clients' => array_map('fiche_client', q("SELECT * FROM societes WHERE code <> 'DEMO' ORDER BY id LIMIT 2000")->fetchAll())];
}

function url_base(): string
{
    return rtrim((string) conf('base_url', 'https://madar.jawladev.com'), '/');
}

function inviter(int $societe, int $utilisateur, string $email, string $code): void
{
    $jeton = bin2hex(random_bytes(32));
    q('INSERT INTO invitations (empreinte, societe_id, utilisateur_id, expire) VALUES (?,?,?,?)', [hash('sha256', $jeton), $societe, $utilisateur, time() + 7 * 86400]);
    $lien = url_base() . '/#invitation=' . $jeton;
    $texte = "Bonjour,\n\nVotre évaluation gratuite de Madar est prête.\nCode société : $code\nIdentifiant : gerant\nChoisissez votre mot de passe (lien valable 7 jours) :\n$lien\n\n"
        . "Hello, your free Madar evaluation is ready. Company code: $code, username: gerant. Choose your password with the link above.\n\n"
        . "مرحبا، التقييم المجاني لمدار جاهز. رمز الشركة: $code، اسم المستخدم: gerant. اختر كلمة المرور عبر الرابط أعلاه.\n";
    $de = (string) conf('expediteur', 'madar@jawladev.com');
    if (!@mail($email, '=?UTF-8?B?' . base64_encode('Madar : votre évaluation gratuite') . '?=', $texte, "From: Madar <$de>\r\nContent-Type: text/plain; charset=UTF-8")) {
        error_log('madar : invitation non envoyée (société ' . $societe . ')');
    }
}

/** @return array{0:int,1:array} */
function evaluation(array $b): array
{
    $nom = trim((string) ($b['nom'] ?? ''));
    $email = trim((string) ($b['contact_email'] ?? ''));
    $jours = (int) ($b['jours'] ?? 0);
    if ($nom === '' || mb_strlen($nom) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return [400, ['ok' => false, 'err' => 'corps']];
    }
    if ($jours < 1 || $jours > 60) {
        return [422, ['ok' => false, 'err' => 'jours']];
    }
    schema_commun();
    $base = substr(preg_replace('/[^A-Z0-9]/', '', strtoupper((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nom))) ?: 'SOC', 0, 20);
    do {
        $code = $base . random_int(100, 999);
    } while (q('SELECT 1 FROM societes WHERE code = ?', [$code])->fetchColumn());
    $id = creer_societe($code, $nom, 'gerant', bin2hex(random_bytes(16)));
    q("UPDATE societes SET type = 'essai', fin = ?, contact_email = ? WHERE id = ?", [gmdate('Y-m-d', time() + $jours * 86400), $email, $id]);
    inviter($id, 1, $email, $code);
    return [200, ['ok' => true, 'client' => fiche_client(q('SELECT * FROM societes WHERE id = ?', [$id])->fetch())]];
}

/** @return array{0:int,1:array} */
function licence(array $b): array
{
    schema_commun();
    $id = preg_match('/^c(\d+)$/', (string) ($b['id'] ?? ''), $m) ? (int) $m[1] : 0;
    $s = q("SELECT * FROM societes WHERE id = ? AND code <> 'DEMO'", [$id])->fetch();
    if (!$s) {
        return [404, ['ok' => false, 'err' => 'client']];
    }
    $date = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : null;
    switch ($b['action'] ?? '') {
        case 'prolonger':
            $j = (int) ($b['jours'] ?? 0);
            if ($j < 1 || $j > 3660) {
                return [422, ['ok' => false, 'err' => 'jours']];
            }
            $depuis = max($s['fin'] ?: gmdate('Y-m-d'), gmdate('Y-m-d'));
            q('UPDATE societes SET fin = ? WHERE id = ?', [gmdate('Y-m-d', strtotime($depuis . ' UTC') + $j * 86400), $id]);
            break;
        case 'fin':
            $d = $date($b['date'] ?? null);
            if (!$d) {
                return [422, ['ok' => false, 'err' => 'date']];
            }
            q('UPDATE societes SET fin = ? WHERE id = ?', [$d, $id]);
            break;
        case 'suspendre':
        case 'reactiver':
            q('UPDATE societes SET statut = ? WHERE id = ?', [$b['action'] === 'suspendre' ? 'suspendu' : 'actif', $id]);
            break;
        case 'convertir':
            if ($s['type'] !== 'essai') {
                return [409, ['ok' => false, 'err' => 'deja_payant']];
            }
            $d = $date($b['fin'] ?? null);
            $lim = isset($b['limite_utilisateurs']) ? (int) $b['limite_utilisateurs'] : null;
            if (!in_array($b['type'] ?? '', ['mensuel', 'annuel'], true) || !$d || ($lim !== null && $lim < 1)) {
                return [422, ['ok' => false, 'err' => 'valeur']];
            }
            q("UPDATE societes SET type = ?, fin = ?, limite = ?, statut = 'actif' WHERE id = ?", [$b['type'], $d, $lim, $id]);
            break;
        default:
            return [400, ['ok' => false, 'err' => 'action']];
    }
    return [200, ['ok' => true, 'client' => fiche_client(q('SELECT * FROM societes WHERE id = ?', [$id])->fetch())]];
}

final class SauvegardesMadar implements SauvegardesHote
{
    public function application(): string { return 'madar'; }
    public function version(): string { return version_app(); }
    public function schema(): int { return 1; }

    public function espaces(): array
    {
        schema_commun();
        $r = ['ADMIN' => ['code' => 'ADMIN', 'nom' => 'Éditeur', 'prefixe' => '', 'portee' => 'editeur']];
        foreach (q("SELECT id, code, nom FROM societes WHERE code <> 'DEMO'")->fetchAll() as $s) {
            $r[$s['code']] = ['code' => $s['code'], 'nom' => $s['nom'], 'prefixe' => px((int) $s['id']), 'portee' => 'espace'];
        }
        return $r;
    }

    public function exporter(array $espace): array
    {
        $tables = [];
        if ($espace['prefixe'] !== '') {
            db()->beginTransaction(); // lecture cohérente
            foreach (TABLES_SOCIETE as $t) {
                $tables[$t] = q("SELECT * FROM {$espace['prefixe']}{$t}")->fetchAll();
            }
            db()->commit();
        }
        return ['tables' => $tables];
    }

    public function importer(array $espace, array $contenu): array
    {
        if ($espace['prefixe'] === '') {
            return ['tables' => 0];
        }
        db()->beginTransaction();
        try {
            $n = 0;
            foreach (TABLES_SOCIETE as $t) {
                if (!isset($contenu['tables'][$t])) {
                    continue;
                }
                q("DELETE FROM {$espace['prefixe']}{$t}");
                foreach ($contenu['tables'][$t] as $l) {
                    $col = array_keys($l);
                    foreach ($col as $c) {
                        if (!preg_match('/^[a-z0-9_]+$/', (string) $c)) {
                            throw new RuntimeException('colonne invalide');
                        }
                    }
                    q("INSERT INTO {$espace['prefixe']}{$t} (" . implode(',', $col) . ') VALUES (' . implode(',', array_fill(0, count($col), '?')) . ')', array_values($l));
                }
                $n++;
            }
            db()->commit();
            return ['tables' => $n];
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
    }

    public function exclusif(callable $f)
    {
        if (!q("SELECT GET_LOCK('madar_sauvegarde', 30)")->fetchColumn()) {
            throw new RuntimeException('occupé');
        }
        try {
            return $f();
        } finally {
            q("SELECT RELEASE_LOCK('madar_sauvegarde')");
        }
    }

    public function nomsConfirmation(array $espace): array { return [$espace['nom']]; }
    public function dossierDonnees(): string { return (string) conf('data_dir', __DIR__ . '/../data'); }
    public function urlBase(): string { return url_base(); }
    public function cleConfiguree(): string { return (string) conf('backup_key', (string) getenv('MADAR_BACKUP_KEY')); }
}
