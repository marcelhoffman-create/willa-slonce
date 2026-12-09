<?php
// Pomocnik testu ITN: php itn-helper.php <orderId> <kwota>  -> wypisuje CONFIRMED/NOTCONFIRMED.
// Uruchamiany z -d sendmail_path=<atrapa>, wiec nic nie wychodzi na zewnatrz.
require __DIR__ . '/../autopay-config.php';
require_once __DIR__ . '/../voucher-lib.php';
require_once __DIR__ . '/../guest-mail.php';
require_once __DIR__ . '/../voucher-send.php';
require_once __DIR__ . '/../autopay-itn.php';
echo autopay_process_tx($argv[1], ['orderID' => $argv[1], 'amount' => $argv[2], 'currency' => $argv[3] ?? 'PLN', 'paymentStatus' => $argv[4] ?? 'SUCCESS']);
