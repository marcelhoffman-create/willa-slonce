<?php
/**
 * Zakup bonu prezentowego - inicjalizacja platnosci Autopay.
 * POST /payment/voucher-init.php
 *
 * Body JSON:
 * { "email": "...", "name": "...", "phone": "...", "amount": 1000,
 *   "dla": "imie obdarowanego (opcjonalnie)", "dedykacja": "tekst (opcjonalnie)", "regulamin": true }
 *
 * Kod bonu powstaje teraz, ale trafia do kupujacego dopiero po ITN (autopay-notify.php).
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: https://willaslonce.pl');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit(0); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

require __DIR__ . '/autopay-config.php';
require_once __DIR__ . '/voucher-lib.php';

function voucher_fail(int $code, string $msg): void
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!autopay_configured()) {
    voucher_fail(503, 'Płatności online są chwilowo niedostępne. Zadzwoń do nas, przygotujemy bon ręcznie.');
}

$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body)) voucher_fail(400, 'Nieprawidłowe dane.');

$email     = trim((string) ($body['email'] ?? ''));
$name      = voucher_clean_line((string) ($body['name'] ?? ''), 80);
$phone     = voucher_clean_line((string) ($body['phone'] ?? ''), 30);
$amount    = $body['amount'] ?? null;
$dla       = voucher_clean_line((string) ($body['dla'] ?? ''), VOUCHER_IMIE_MAX);
$dedykacja = voucher_clean_line((string) ($body['dedykacja'] ?? ''), VOUCHER_DEDYK_MAX);

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $email)) {
    voucher_fail(400, 'Podaj poprawny adres e-mail. Na niego wyślemy bon.');
}
if ($name === '') voucher_fail(400, 'Podaj imię i nazwisko kupującego.');
if (!voucher_amount_valid($amount)) {
    voucher_fail(400, 'Kwota bonu musi być liczbą całkowitą od ' . VOUCHER_MIN . ' do ' . VOUCHER_MAX . ' zł.');
}
if (($body['regulamin'] ?? null) !== true) voucher_fail(400, 'Zaakceptuj regulamin.');

$amount    = (int) $amount;
$sessionId = 'BON-' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
$label     = 'Bon prezentowy ' . $amount . ' zl';

$saved = save_order_checked($sessionId, [
    'type'        => 'voucher',
    'sessionId'   => $sessionId,
    'email'       => $email,
    'name'        => $name,
    'imie'        => $name,      // zgodnosc z kopia maila dla wlasciciela (guest-mail.php)
    'nazwisko'    => '',
    'phone'       => $phone,
    'telefon'     => $phone,
    'dla'         => $dla,
    'dedykacja'   => $dedykacja,
    'code'        => voucher_code(),
    'token'       => voucher_token(),
    'items'       => [['id' => 'bon-' . $amount, 'name' => $label, 'qty' => 1, 'price' => $amount]],
    'subtotal'    => $amount,
    'shipping'    => 0,
    'total'       => $amount,
    'delivery'    => 'email',
    'description' => $label,
    'created'     => date('Y-m-d H:i:s'),
    'status'      => 'pending',
    'payment'     => 'autopay',
    // Bon: saldo i rejestr operacji (wykorzystanie, zwrot) prowadzi wlasciciel w panelu admina
    'saldo'          => $amount,
    'voucherStatus'  => 'aktywny',
    'operacje'       => [],
    // Wersja zaakceptowanych warunkow (regulamin.html#bony) i czas akceptacji
    'regulaminWersja'     => VOUCHER_TERMS_VERSION,
    'regulaminAkceptacja' => date('Y-m-d H:i:s'),
    // Wysylka bonu: stan niezalezny od statusu platnosci
    'mailStatus'  => 'oczekuje',
    'mailProby'   => 0,
]);

if (!$saved) {
    voucher_fail(500, 'Nie udało się zapisać zamówienia, płatność nie została rozpoczęta. Spróbuj ponownie za chwilę albo zadzwoń do nas.');
}

$pay = autopay_payment($sessionId, (float) $amount, $email, 'Willa Slonce: ' . $label);

echo json_encode([
    'ok'         => true,
    'gatewayUrl' => $pay['gatewayUrl'],
    'fields'     => $pay['fields'],
    'sessionId'  => $sessionId,
]);
