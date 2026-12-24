<?php
// Serveur de test : reproduit la réécriture .htaccess de /jawla-admin/v1/…
if (str_starts_with($_SERVER['REQUEST_URI'], '/jawla-admin/')) {
    require __DIR__ . '/../web/jawla-admin.php';
    return true;
}
return false;
