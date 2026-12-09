<?php
/**
 * Bon prezentowy do druku: /payment/bon.php?k=<token>
 * Pokazuje bon tylko dla oplaconego zamowienia typu voucher. Token jest w mailu do kupujacego.
 */

require __DIR__ . '/p24-config.php';
require_once __DIR__ . '/voucher-lib.php';
require_once __DIR__ . '/guest-mail.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$token = (string) ($_GET['k'] ?? '');
$found = null;

if (voucher_token_valid($token)) {
    foreach (glob(ORDERS_DIR . '/BON-*.json') ?: [] as $file) {
        $o = json_decode((string) file_get_contents($file), true);
        if (is_array($o) && ($o['type'] ?? '') === 'voucher'
            && hash_equals((string) ($o['token'] ?? ''), $token)
            && ($o['status'] ?? '') === 'paid') {
            $found = $o;
            break;
        }
    }
}

header('Content-Type: text/html; charset=utf-8');

if (!$found) {
    http_response_code(404);
    echo '<!DOCTYPE html><html lang="pl"><head><meta charset="utf-8"><meta name="robots" content="noindex">'
        . '<title>Bon niedostępny - Willa Słońce</title></head>'
        . '<body style="font-family:sans-serif;max-width:520px;margin:60px auto;padding:0 20px;line-height:1.6;color:#333">'
        . '<h1 style="font-size:1.5rem">Nie znaleźliśmy tego bonu</h1>'
        . '<p>Link jest niepełny albo płatność nie została jeszcze potwierdzona. Sprawdź link z maila albo zadzwoń: '
        . htmlspecialchars(WILLA_CONTACT_PHONE) . '.</p></body></html>';
    exit;
}

echo voucher_print_html($found, WILLA_CONTACT_PHONE, WILLA_SITE);
