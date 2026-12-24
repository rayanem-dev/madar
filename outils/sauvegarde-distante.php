<?php
// Demande une sauvegarde de tous les espaces (appel signé). Arrête le déploiement si le site répond mais refuse.
$chemin = '/jawla-admin/v1/sauvegarde';
$corps = json_encode(['espace' => 'tous', 'type' => 'auto']);
$t = time();
$n = bin2hex(random_bytes(16));
$sig = hash_hmac('sha256', "POST\n$chemin\n$t\n$n\n" . hash('sha256', $corps), (string) getenv('CLE'));
$c = curl_init(rtrim($argv[1], '/') . $chemin);
curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => $corps, CURLOPT_TIMEOUT => 120,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', "X-JD-Time: $t", "X-JD-Nonce: $n", "X-JD-Sig: $sig", 'X-JD-Idem: ' . bin2hex(random_bytes(16))]]);
curl_exec($c);
$code = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
echo "Sauvegarde distante : $code\n";
exit(in_array($code, [0, 200, 404], true) ? 0 : 1); // 0 et 404 : site pas encore en ligne
