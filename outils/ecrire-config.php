<?php
// Écrit config.php (et assetlinks.json) à partir des variables du workflow. Aucune valeur n'est affichée.
$d = $argv[1];
$c = ['dsn' => 'mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';dbname=' . getenv('DB_NAME') . ';charset=utf8mb4',
    'utilisateur' => getenv('DB_USER'), 'mot_de_passe' => getenv('DB_PASSWORD'), 'jawla_admin_key' => getenv('CLE'),
    'backup_key' => getenv('SAUV'), 'base_url' => 'https://madar.jawladev.com'];
if (getenv('DATA_DIR')) {
    $c['data_dir'] = getenv('DATA_DIR');
}
file_put_contents("$d/config.php", '<?php return ' . var_export($c, true) . ";\n");
$sha = trim((string) getenv('ANDROID_SHA256'));
if (preg_match('/^([0-9A-Fa-f]{2}:){31}[0-9A-Fa-f]{2}$/', $sha)) {
    mkdir("$d/.well-known");
    file_put_contents("$d/.well-known/assetlinks.json", json_encode([['relation' => ['delegate_permission/common.handle_all_urls'],
        'target' => ['namespace' => 'android_app', 'package_name' => 'com.jawladev.madar', 'sha256_cert_fingerprints' => [strtoupper($sha)]]]]));
}
