<?php
// Pomocnik testu ITN: php itn-helper.php <orderId> <kwota>  -> wypisuje CONFIRMED/NOTCONFIRMED.
// Uruchamiany z -d sendmail_path=<atrapa>, wiec nic nie wychodzi na zewnatrz.
require __DIR__ . '/../autopay-config.php';
require_once __DIR__ . '/../voucher-lib.php';
require_once __DIR__ . '/../guest-mail.php';
require_once __DIR__ . '/../voucher-send.php';
require_once __DIR__ . '/../autopay-itn.php';
if (($argv[2] ?? '') === 'deliver' || ($argv[2] ?? '') === 'resend') {
    // Tryb wysylki bonu: deliver = jak strona powrotu, resend = przycisk w panelu (wymuszenie)
    $l = order_lock($argv[1]); $o = load_order($argv[1]);
    echo voucher_deliver($argv[1], $o, $argv[2] === 'resend') ? 'SENT' : 'NOTSENT';
    order_unlock($l);
    exit;
}
echo autopay_process_tx($argv[1], ['orderID' => $argv[1], 'amount' => $argv[2], 'currency' => $argv[3] ?? 'PLN', 'paymentStatus' => $argv[4] ?? 'SUCCESS']);
