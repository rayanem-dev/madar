<?php
// Sauvegarde de tous les espaces avant publication (appel signé).
// Ne bloque QUE si le site est installé (application et base répondent) et que la sauvegarde échoue.
function appel(string $url, string $corps, array $entetes, int $delai): array
{
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => $corps, CURLOPT_TIMEOUT => $delai,
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $entetes)]);
    $r = (string) curl_exec($c);
    return [curl_getinfo($c, CURLINFO_RESPONSE_CODE), json_decode($r, true)];
}

$base = rtrim($argv[1], '/');
$chemin = '/jawla-admin/v1/sauvegarde';
$corps = json_encode(['espace' => 'tous', 'type' => 'auto']);
$t = time();
$n = bin2hex(random_bytes(16));
$sig = hash_hmac('sha256', "POST\n$chemin\n$t\n$n\n" . hash('sha256', $corps), (string) getenv('CLE'));
[$code, $rep] = appel($base . $chemin, $corps, ["X-JD-Time: $t", "X-JD-Nonce: $n", "X-JD-Sig: $sig", 'X-JD-Idem: ' . bin2hex(random_bytes(16))], 120);
echo "Sauvegarde distante : $code\n";
if ($code === 200 && is_array($rep) && empty($rep['echecs'])) {
    exit(0);
}
// Installé ? La connexion à la démonstration ne réussit que si l'application ET sa base fonctionnent.
[$c2, $r2] = appel("$base/api.php?a=connexion", json_encode(['societe' => 'DEMO', 'identifiant' => 'demo', 'mot_de_passe' => 'demo']), [], 60);
if (($c2 === 200 && ($r2['ok'] ?? false) === true) || ($c2 === 429 && isset($r2['erreur']))) {
    echo "::error::le site est installé mais la sauvegarde a échoué ($code) : publication arrêtée\n";
    exit(1);
}
echo "::warning::site pas encore en ligne (sauvegarde : $code, application : $c2) : pas de sauvegarde, la publication continue\n";
exit(0);
