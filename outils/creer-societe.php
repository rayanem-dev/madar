<?php
// Usage : MADAR_DSN=… MADAR_DB_USER=… MADAR_DB_PASSWORD=… MADAR_MDP=… php outils/creer-societe.php CODE "Nom" identifiant
declare(strict_types=1);
require __DIR__ . '/../web/src/base.php';
if (PHP_SAPI !== 'cli' || $argc !== 4 || !getenv('MADAR_MDP')) {
    fwrite(STDERR, "Usage : MADAR_MDP=… php outils/creer-societe.php CODE \"Nom\" identifiant\n");
    exit(1);
}
echo 'Société créée, numéro ', creer_societe($argv[1], $argv[2], $argv[3], (string) getenv('MADAR_MDP')), "\n";
