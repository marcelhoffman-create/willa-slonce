<?php
/**
 * Obsluga transakcji z Autopay ITN (bez wejscia HTTP) - wolana z autopay-notify.php i z testow.
 * Wymaga wczesniej: autopay-config.php, voucher-lib.php, guest-mail.php, voucher-send.php.
 */

/**
 * Mail do admina po zaksięgowaniu płatności Autopay (analogicznie do przelewu).
 */
function autopay_admin_paid_email(array $o): void
{
    $adminEmail = 'marcelhoffman@gmail.com';
    $isBooking  = ($o['type'] ?? '') === 'booking';
    $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

    if ($isBooking) {
        $who   = trim(($o['imie'] ?? '') . ' ' . ($o['nazwisko'] ?? ''));
        $title = 'Opłacona rezerwacja - ' . $who . ' - ' . ($o['checkin'] ?? '');
        $rows  = '<tr><td style="padding:6px 12px;background:#f5f0e8;font-weight:bold;width:40%;">Gość</td><td style="padding:6px 12px;">' . $e($who) . '</td></tr>'
               . '<tr><td style="padding:6px 12px;font-weight:bold;">Email</td><td style="padding:6px 12px;">' . $e($o['email'] ?? '') . '</td></tr>'
               . '<tr><td style="padding:6px 12px;background:#f5f0e8;font-weight:bold;">Telefon</td><td style="padding:6px 12px;">' . $e($o['telefon'] ?? '') . '</td></tr>'
               . '<tr><td style="padding:6px 12px;font-weight:bold;">Przyjazd</td><td style="padding:6px 12px;">' . $e($o['checkin'] ?? '') . '</td></tr>'
               . '<tr><td style="padding:6px 12px;background:#f5f0e8;font-weight:bold;">Wyjazd</td><td style="padding:6px 12px;">' . $e($o['checkout'] ?? '') . '</td></tr>'
               . '<tr><td style="padding:6px 12px;font-weight:bold;">Noce / goście</td><td style="padding:6px 12px;">' . ((int) ($o['noce'] ?? 0)) . ' / ' . ((int) ($o['goscie'] ?? 0)) . '</td></tr>';
        $kwota = (int) ($o['kwota'] ?? 0);
    } else {
        $who   = $o['name'] ?? '';
        $isBon = ($o['type'] ?? '') === 'voucher';
        $title = $isBon
            ? 'Kupiono bon prezentowy ' . (string) ($o['code'] ?? '') . ' - ' . (int) ($o['total'] ?? 0) . ' zł - ' . $who
            : 'Opłacone zamówienie (sklep) - ' . $who;
        $items = '';
        foreach (($o['items'] ?? []) as $it) {
            $items .= $e($it['name'] ?? '') . ' x' . ((int) ($it['qty'] ?? 1)) . '<br>';
        }
        $rows  = '<tr><td style="padding:6px 12px;background:#f5f0e8;font-weight:bold;width:40%;">Klient</td><td style="padding:6px 12px;">' . $e($who) . '</td></tr>'
               . '<tr><td style="padding:6px 12px;font-weight:bold;">Email</td><td style="padding:6px 12px;">' . $e($o['email'] ?? '') . '</td></tr>'
               . '<tr><td style="padding:6px 12px;background:#f5f0e8;font-weight:bold;">Telefon</td><td style="padding:6px 12px;">' . $e($o['phone'] ?? '') . '</td></tr>'
               . '<tr><td style="padding:6px 12px;font-weight:bold;">Produkty</td><td style="padding:6px 12px;">' . ($items ?: '-') . '</td></tr>'
               . '<tr><td style="padding:6px 12px;background:#f5f0e8;font-weight:bold;">Dostawa</td><td style="padding:6px 12px;">' . $e($o['delivery'] ?? '') . (!empty($o['address']) ? ' / ' . $e($o['address']) : '') . '</td></tr>';
        $kwota = (int) ($o['total'] ?? 0);
    }

    if (($o['type'] ?? '') === 'voucher') {
        // Bon: kod i szczegoly na gorze - wlasciciel musi je miec do realizacji rezerwacji.
        $bon = '<tr><td style="padding:6px 12px;background:#f5f0e8;font-weight:bold;">Kod bonu</td><td style="padding:6px 12px;background:#f5f0e8;font-size:1.2em;font-weight:bold;letter-spacing:.06em;color:#C17817;">' . $e($o['code'] ?? '') . '</td></tr>'
             . '<tr><td style="padding:6px 12px;font-weight:bold;">Ważny do</td><td style="padding:6px 12px;">' . $e($o['validUntil'] ?? '') . '</td></tr>'
             . (trim((string) ($o['dla'] ?? '')) !== '' ? '<tr><td style="padding:6px 12px;background:#f5f0e8;font-weight:bold;">Dla</td><td style="padding:6px 12px;">' . $e($o['dla']) . '</td></tr>' : '')
             . (trim((string) ($o['dedykacja'] ?? '')) !== '' ? '<tr><td style="padding:6px 12px;font-weight:bold;">Dedykacja</td><td style="padding:6px 12px;">' . $e($o['dedykacja']) . '</td></tr>' : '')
             . '<tr><td style="padding:6px 12px;background:#f5f0e8;font-weight:bold;">Bon do druku</td><td style="padding:6px 12px;"><a href="' . $e(voucher_print_url(WILLA_SITE, (string) ($o['token'] ?? ''))) . '">otwórz bon</a></td></tr>';
        $rows = $bon . $rows;
    }

    $html = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body style="font-family:sans-serif;color:#222;max-width:600px;margin:0 auto;padding:20px;">'
          . '<h2 style="color:#C17817;">Płatność zaksięgowana - Willa Słońce</h2>'
          . '<table style="border-collapse:collapse;width:100%;">' . $rows
          . '<tr><td style="padding:6px 12px;font-weight:bold;font-size:1.1em;">Kwota</td><td style="padding:6px 12px;font-size:1.1em;color:#C17817;font-weight:bold;">' . $kwota . ' zł</td></tr>'
          . '</table>'
          . '<p style="margin-top:20px;color:#888;font-size:.85em;">Płatność: Autopay (online) | Ref: ' . $e($o['sessionId'] ?? '') . ' | ' . date('d.m.Y H:i') . '</p>'
          . '</body></html>';

    willa_mail($adminEmail, $title, $html, 'Willa Slonce <noreply@willaslonce.pl>');
}


/**
 * Blokada na caly odczyt -> zmiana -> zapis -> wysylka. Dwa rownolegle ITN nie wysla bonu dwa razy.
 * Zwraca CONFIRMED / NOTCONFIRMED (odpowiedz dla Autopay) albo ERROR (blad po naszej stronie:
 * autopay-notify.php odpowiada wtedy HTTP 500, a Autopay ponawia ITN).
 */
function autopay_process_tx(string $orderId, array $tx): string
{
    $lock = order_lock($orderId);
    if ($lock === null) {
        error_log("Autopay ITN: brak blokady | orderId=$orderId");
        return 'ERROR';
    }
    try {
        return autopay_handle_tx($orderId, $tx);
    } finally {
        order_unlock($lock);
    }
}

/** Kwota i waluta z ITN zgodne z zamowieniem (przy kazdym ITN, takze powtorzonym). */
function autopay_tx_matches(array $order, array $tx): bool
{
    $expected = ($order['type'] ?? '') === 'booking' ? ($order['kwota'] ?? 0) : ($order['total'] ?? 0);
    $amountOk = number_format((float) ($tx['amount'] ?? 0), 2, '.', '') === number_format((float) $expected, 2, '.', '');
    $currency = strtoupper((string) ($tx['currency'] ?? ''));
    return $amountOk && $currency === 'PLN';
}

/**
 * Obsluga jednej transakcji z ITN (wywolywana pod blokada zamowienia).
 * CONFIRMED = ITN zweryfikowany i stan platnosci trwale zapisany. Wysylka bonu ma wlasny cykl
 * (voucher-send.php) i nie wplywa na odpowiedz dla Autopay.
 */
function autopay_handle_tx(string $orderId, array $tx): string
{
    $order = load_order($orderId);
    if (!$order) {
        error_log("Autopay ITN: brak zamowienia | orderId=$orderId");
        return 'NOTCONFIRMED';
    }

    $status    = $tx['paymentStatus'] ?? '';
    $isVoucher = ($order['type'] ?? '') === 'voucher';

    if (($status === 'SUCCESS' || $status === 'FAILURE') && !autopay_tx_matches($order, $tx)) {
        error_log("Autopay ITN: niezgodna kwota lub waluta | orderId=$orderId | ITN=" . ($tx['amount'] ?? '') . ' ' . ($tx['currency'] ?? ''));
        return 'NOTCONFIRMED';
    }

    // Juz oplacone: potwierdzamy; dla bonu przy okazji ponawiamy wysylke po wczesniejszym bledzie.
    if (($order['status'] ?? '') === 'paid') {
        if ($isVoucher) voucher_deliver($orderId, $order);
        return 'CONFIRMED';
    }

    if ($status === 'SUCCESS') {
        $teraz = $isVoucher ? voucher_now() : null;
        $order['status']      = 'paid';
        $order['paidAt']      = $teraz ? $teraz->format('Y-m-d H:i:s') : date('Y-m-d H:i:s');
        $order['autopayData'] = $tx;
        if ($isVoucher) {
            $order['validUntil'] = voucher_valid_until($order['paidAt']);
            if (!save_order_checked($orderId, $order)) {
                error_log("Autopay ITN: nie zapisano statusu paid | orderId=$orderId");
                return 'ERROR';
            }
        } else {
            save_order($orderId, $order);
        }

        // Webhook i mail do wlasciciela tylko raz: przy przejsciu pending -> paid (pod blokada).
        $webhookUrl = ($order['type'] ?? '') === 'booking' ? N8N_BOOKING_WEBHOOK : N8N_SHOP_WEBHOOK;
        send_webhook($webhookUrl, array_merge($order, ['payment_method' => 'autopay', 'source' => 'autopay_itn']));
        autopay_admin_paid_email($order);

        if ($isVoucher) voucher_deliver($orderId, $order);
        return 'CONFIRMED';
    }

    if ($status === 'FAILURE') {
        $order['status'] = 'failed';
        save_order($orderId, $order);
    }
    // FAILURE i PENDING: potwierdzamy odbior notyfikacji
    return 'CONFIRMED';
}

