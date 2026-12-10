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
if (($_GET['test'] ?? '') !== '') {
    $znak = preg_replace('/[^A-Za-z0-9]/', '', (string) $_GET['test']);
    $h = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: Willa Slonce <noreply@willaslonce.pl>\r\n";
    $ok1 = mail('marcelhoffman@gmail.com', 'Test poczty Willa ' . $znak . ' A', '<p>Test A (From noreply)</p>', $h);
    $ok2 = mail('marcelhoffman@gmail.com', 'Test poczty Willa ' . $znak . ' B', '<p>Test B (bez From)</p>', "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n");
    echo "test A=", var_export($ok1, true), " B=", var_export($ok2, true), "\n";
}
