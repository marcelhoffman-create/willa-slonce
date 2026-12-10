<?php
// TYMCZASOWA diagnostyka bonow (bez danych osobowych) - usunac zaraz po uzyciu
header('Content-Type: text/plain; charset=utf-8');
echo 'php ', PHP_VERSION, "\n";
echo 'mail() sendmail_path=', ini_get('sendmail_path'), "\n";
$pliki = glob(__DIR__ . '/orders/BON-*.json') ?: [];
usort($pliki, fn($a, $b) => filemtime($b) <=> filemtime($a));
foreach (array_slice($pliki, 0, 5) as $f) {
    $o = json_decode((string) file_get_contents($f), true) ?: [];
    echo basename($f), ' | ', $o['status'] ?? '?', ' | total=', $o['total'] ?? '?', ' | mailStatus=', $o['mailStatus'] ?? '-',
        ' | proby=', $o['mailProby'] ?? '-', ' | paidAt=', $o['paidAt'] ?? '-', ' | alarm=', json_encode($o['alarm'] ?? null),
        ' | itnStatus=', $o['autopayData']['paymentStatus'] ?? '-', "\n";
}
$log = __DIR__ . '/orders/_hash_mismatch.log';
echo 'hash_mismatch.log: ', file_exists($log) ? date('Y-m-d H:i', filemtime($log)) . ' ' . filesize($log) . ' B' : 'brak', "\n";
