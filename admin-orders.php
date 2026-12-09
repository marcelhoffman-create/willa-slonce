<?php
/**
 * Lista zamowien dla panelu admina (PII - tylko POST + haslo).
 * POST /admin-orders.php  body: { "password": "..." }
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

require_once __DIR__ . '/admin-auth.php';

$body = json_decode(file_get_contents('php://input'), true) ?: [];
if (!admin_password_valid($body['password'] ?? '')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

// --- Akcje na bonie prezentowym (saldo / uniewaznienie), pod blokada zamowienia ---
$action = $body['action'] ?? 'list';
$isBonId = strncmp((string) ($body['id'] ?? ''), 'BON-', 4) === 0;
if ($action === 'voucher-use' || $action === 'voucher-cancel' || $action === 'voucher-resend'
    || ($isBonId && ($action === 'mark-paid' || $action === 'archive'))) {
    require_once __DIR__ . '/payment/p24-config.php';
    require_once __DIR__ . '/payment/voucher-lib.php';
    require_once __DIR__ . '/payment/guest-mail.php';
    require_once __DIR__ . '/payment/voucher-send.php';
    $id = safe_order_id((string) ($body['id'] ?? ''));
    if ($id === '' || !is_file(ORDERS_DIR . '/' . $id . '.json')) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Nie znaleziono bonu']);
        exit;
    }
    $lock = order_lock($id);
    if ($lock === null) {
        http_response_code(503);
        echo json_encode(['ok' => false, 'error' => 'Bon jest właśnie zmieniany, spróbuj za chwilę']);
        exit;
    }
    try {
        $o = load_order($id) ?: [];
        $teraz = voucher_now()->format('Y-m-d H:i:s');
        $odmowa = function (string $m) { http_response_code(400); echo json_encode(['ok' => false, 'error' => $m], JSON_UNESCAPED_UNICODE); exit; };

        if ($action === 'archive') {
            // Bon znika z archiwum dla linku do druku i dla ITN - archiwizujemy tylko bony zakonczone.
            $saldo = (int) ($o['saldo'] ?? 0);
            // Tylko oplacone i zakonczone. Pending/failed zostaja: pozne ITN z Autopay musi je znalezc.
            $koniec = ($o['status'] ?? '') === 'paid'
                && (($o['voucherStatus'] ?? '') === 'uniewazniony' || $saldo <= 0 || voucher_expired($o, substr($teraz, 0, 10)));
            if (!$koniec) $odmowa('Archiwizować można tylko bon opłacony i zakończony: unieważniony, wykorzystany w całości albo po terminie.');
            $archiveDir = ORDERS_DIR . '/_archive';
            if (!is_dir($archiveDir)) { @mkdir($archiveDir, 0755, true); }
            if (!@rename(ORDERS_DIR . '/' . $id . '.json', $archiveDir . '/' . $id . '.json')) { http_response_code(500); echo json_encode(['ok' => false, 'error' => 'Blad archiwizacji']); exit; }
            echo json_encode(['ok' => true]);
            exit;
        }

        if ($action === 'mark-paid') {
            // Tylko udokumentowana platnosc reczna (np. przelew), z potwierdzeniem w panelu.
            if (($o['status'] ?? '') === 'paid') $odmowa('Bon jest już opłacony.');
            if (($body['potwierdzenie'] ?? '') !== 'platnosc-reczna') $odmowa('Brak potwierdzenia płatności ręcznej.');
            $opis = voucher_clean_line((string) ($body['opis'] ?? ''), 200);
            if ($opis === '') $odmowa('Podaj, czym i kiedy wpłynęła płatność (np. przelew z 12.12).');
            $o['status'] = 'paid'; $o['paidAt'] = $teraz; $o['paidManually'] = true; $o['platnoscReczna'] = $opis;
            $o['validUntil'] = voucher_valid_until($teraz);
            if (!save_order_checked($id, $o)) { http_response_code(500); echo json_encode(['ok' => false, 'error' => 'Błąd zapisu']); exit; }
            echo json_encode(['ok' => true, 'guestMailed' => voucher_deliver($id, $o)]);
            exit;
        }

        if ($action === 'voucher-resend') {
            // Wlasciciel decyduje o ponownej wysylce (takze po stanie "do sprawdzenia").
            if (($o['status'] ?? '') !== 'paid') $odmowa('Bon nie jest opłacony.');
            if (($o['voucherStatus'] ?? 'aktywny') === 'uniewazniony') $odmowa('Bon jest unieważniony.');
            echo json_encode(['ok' => true, 'guestMailed' => voucher_deliver($id, $o, true)]);
            exit;
        }
        $r = $action === 'voucher-use'
            ? voucher_apply_use($o, $body['kwota'] ?? null, (string) ($body['opis'] ?? ''), $teraz)
            : voucher_apply_cancel($o, (string) ($body['opis'] ?? ''), $teraz);
        if (!$r['ok']) { http_response_code(400); echo json_encode(['ok' => false, 'error' => $r['error']], JSON_UNESCAPED_UNICODE); exit; }
        if (!save_order_checked($id, $r['order'])) { http_response_code(500); echo json_encode(['ok' => false, 'error' => 'Błąd zapisu']); exit; }
        echo json_encode(['ok' => true, 'saldo' => (int) ($r['order']['saldo'] ?? 0)]);
        exit;
    } finally {
        order_unlock($lock);
    }
}

if ($action === 'mark-paid' || $action === 'archive') {
    $id = safe_order_id((string) ($body['id'] ?? ''));
    if ($id === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Brak id zamowienia']);
        exit;
    }
    $file = __DIR__ . '/payment/orders/' . $id . '.json';
    if (!is_file($file)) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Nie znaleziono zamowienia']);
        exit;
    }

    if ($action === 'mark-paid') {
        $o = json_decode(file_get_contents($file), true) ?: [];
        $o['status']       = 'paid';
        $o['paidAt']       = date('Y-m-d H:i:s');
        $o['paidManually'] = true; // recznie oznaczone w panelu (bez ITN, bez webhooka)
        file_put_contents($file, json_encode($o, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);

        // Potwierdzenie dla goscia - tylko dla rezerwacji (zamowienia ze sklepu maja inny obieg).
        $mailed = false;
        if (($o['type'] ?? '') === 'booking_bank' || ($o['type'] ?? '') === 'booking') {
            require_once __DIR__ . '/payment/guest-mail.php';
            $mailed = guest_send_booking_paid($o + ['bookingId' => $id]);
        }
        echo json_encode(['ok' => true, 'guestMailed' => $mailed]);
        exit;
    }

    // archive - przenies do _archive (dziedziczy .htaccess Require all denied)
    $archiveDir = __DIR__ . '/payment/orders/_archive';
    if (!is_dir($archiveDir)) { @mkdir($archiveDir, 0755, true); }
    if (!@rename($file, $archiveDir . '/' . $id . '.json')) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Blad archiwizacji']);
        exit;
    }
    echo json_encode(['ok' => true]);
    exit;
}

$orders = [];
foreach (glob(__DIR__ . '/payment/orders/*.json') ?: [] as $file) {
    $o = json_decode(@file_get_contents($file), true);
    if (!is_array($o)) continue;
    $orders[] = [
        'id'        => basename($file, '.json'),
        'type'      => $o['type']      ?? '',
        'sessionId' => $o['sessionId'] ?? '',
        'created'   => $o['created']   ?? '',
        'status'    => $o['status']    ?? '',
        'paidAt'    => $o['paidAt']    ?? '',
        'kwota'     => $o['kwota']     ?? ($o['total'] ?? 0),
        'imie'      => $o['imie']      ?? '',
        'nazwisko'  => $o['nazwisko']  ?? '',
        'name'      => $o['name']      ?? '',
        'email'     => $o['email']     ?? '',
        'telefon'   => $o['telefon']   ?? ($o['phone'] ?? ''),
        'checkin'   => $o['checkin']   ?? '',
        'checkout'  => $o['checkout']  ?? '',
        'noce'      => $o['noce']      ?? 0,
        'goscie'    => $o['goscie']    ?? 0,
        'items'     => $o['items']     ?? [],
        'order'     => $o['order']     ?? '',
        'delivery'  => $o['delivery']  ?? '',
        'address'   => $o['address']   ?? '',
        // Bon prezentowy
        'code'          => $o['code']          ?? '',
        'saldo'         => $o['saldo']         ?? null,
        'voucherStatus' => $o['voucherStatus'] ?? '',
        'validUntil'    => $o['validUntil']    ?? '',
        'mailStatus'    => $o['mailStatus']    ?? '',
        'alarm'         => $o['alarm']         ?? null,
        'operacje'      => $o['operacje']      ?? [],
    ];
}
usort($orders, fn($a, $b) => strcmp((string) $b['created'], (string) $a['created']));

echo json_encode(['ok' => true, 'orders' => $orders], JSON_UNESCAPED_UNICODE);
