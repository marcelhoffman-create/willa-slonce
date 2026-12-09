<?php
/**
 * Autopay ITN - notyfikacja o platnosci.
 * POST /payment/autopay-notify.php  (pole `transactions` = base64(XML))
 * URL skonfigurowac w panel.autopay.eu -> usluga -> adres powiadomien.
 */

require __DIR__ . '/autopay-config.php';
require_once __DIR__ . '/voucher-lib.php';
require_once __DIR__ . '/guest-mail.php';
require_once __DIR__ . '/voucher-send.php';
require_once __DIR__ . '/autopay-itn.php';

header('Content-Type: application/xml; charset=utf-8');

$transactionsParam = $_POST['transactions'] ?? '';
if ($transactionsParam === '') {
    error_log('Autopay ITN: brak pola transactions | ' . file_get_contents('php://input'));
    http_response_code(400);
    echo '<error>missing transactions</error>';
    exit;
}

$parsed = autopay_parse_itn($transactionsParam);
if ($parsed === null) {
    error_log('Autopay ITN: nie udalo sie sparsowac | ' . $transactionsParam);
    http_response_code(400);
    echo '<error>invalid xml</error>';
    exit;
}

// Notyfikacja musi dotyczyc naszej uslugi
if ((string) AUTOPAY_SERVICE_ID !== '' && $parsed['serviceID'] !== (string) AUTOPAY_SERVICE_ID) {
    error_log('Autopay ITN: niezgodny serviceID | otrzymano=' . $parsed['serviceID']);
    http_response_code(400);
    echo '<error>service mismatch</error>';
    exit;
}

// Weryfikacja hasha CALEGO komunikatu (jeden hash dla transactionList)
if (!autopay_verify_message_hash($parsed, AUTOPAY_HASH_KEY, AUTOPAY_HASH_ALGO, AUTOPAY_HASH_SEP)) {
    // Diagnostyka (bez klucza/danych osobowych) - gdyby Autopay zmienil format hasha
    @file_put_contents(__DIR__ . '/orders/_hash_mismatch.log',
        '[' . date('Y-m-d H:i:s') . "] HASH MISMATCH\n"
        . 'values=' . implode('|', $parsed['hashValues'] ?? []) . "\n"
        . 'received=' . ($parsed['hash'] ?? '') . "\n----\n", FILE_APPEND | LOCK_EX);
    http_response_code(400);
    echo '<error>invalid hash</error>';
    exit;
}

$confirmations = [];
foreach ($parsed['transactions'] as $tx) {
    $orderId = $tx['orderID'] ?? '';
    if ($orderId === '') continue;

    $wynik = autopay_process_tx($orderId, $tx);
    if ($wynik === 'ERROR') {
        // Blad zapisu po naszej stronie: bez potwierdzenia, HTTP 500 -> Autopay ponowi ITN.
        http_response_code(500);
        echo '<error>temporary failure</error>';
        exit;
    }
    $confirmations[$orderId] = $wynik;
}

if (empty($confirmations)) {
    http_response_code(400);
    echo '<error>no transactions</error>';
    exit;
}

echo autopay_confirmation_xml((string) AUTOPAY_SERVICE_ID, $confirmations, AUTOPAY_HASH_KEY, AUTOPAY_HASH_ALGO, AUTOPAY_HASH_SEP);
