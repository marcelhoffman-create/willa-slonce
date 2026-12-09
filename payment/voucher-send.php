<?php
/**
 * Wysylka bonu prezentowego do kupujacego (ITN, strona powrotu, panel admina).
 * Wymaga wczesniej: p24-config.php (save_order_checked, order_lock), voucher-lib.php, guest-mail.php.
 * Wolac POD BLOKADA zamowienia (order_lock).
 *
 * Zasada "najwyzej raz": przed mail() zapisujemy trwale mailStatus=wysylam. Nie da sie zapisac -> nie wysylamy.
 * Po mail() zapisujemy wyslany/blad. Gdy ten zapis sie nie uda, zostaje "wysylam" i automat juz nie ponawia
 * (nie wiadomo, czy mail wyszedl) - decyzja nalezy do wlasciciela w panelu (przycisk "Wyślij bon").
 *
 * Ponowienia po bledzie: powtorzony ITN, wejscie klienta na strone powrotu, przycisk w panelu.
 * Stan i alarm sa widoczne w panelu admina niezaleznie od poczty.
 */

const VOUCHER_AUTO_MAX_PROB = 5; // automatyczne proby (ITN + strona powrotu); panel moze wiecej

/**
 * @param bool $wymus  panel admina: wysylka mimo stanu "wysylam"/"do-sprawdzenia" i limitu prob
 * @return bool true, gdy bon jest wyslany (teraz albo wczesniej)
 */
function voucher_deliver(string $orderId, array $order, bool $wymus = false): bool
{
    $stan = (string) ($order['mailStatus'] ?? 'oczekuje');
    if ($stan === 'wyslany') return true;
    if (($order['status'] ?? '') !== 'paid' || ($order['type'] ?? '') !== 'voucher') return false;
    if (($order['voucherStatus'] ?? 'aktywny') === 'uniewazniony') return false;
    if (!$wymus) {
        if ($stan === 'wysylam' || $stan === 'do-sprawdzenia') {
            // Poprzednia proba przerwana w polowie: nie wysylamy drugi raz w ciemno.
            if ($stan === 'wysylam') {
                $order['mailStatus'] = 'do-sprawdzenia';
                save_order_checked($orderId, $order);
                voucher_alarm($orderId, $order, 'Przerwana wysyłka - nie wiadomo, czy klient dostał bon.');
            }
            return false;
        }
        if ((int) ($order['mailProby'] ?? 0) >= VOUCHER_AUTO_MAX_PROB) return false;
    }

    $przed = $order; // stan sprzed proby - wraca do alarmu, gdy znacznika nie da sie zapisac
    $order['mailStatus'] = 'wysylam';
    $order['mailProby']  = (int) ($order['mailProby'] ?? 0) + 1;
    $order['mailOstatniaProba'] = voucher_now()->format('Y-m-d H:i:s');
    if (!save_order_checked($orderId, $order)) {
        error_log("Bon: nie zapisano znacznika wysylki, mail wstrzymany | orderId=$orderId");
        // Stan zostaje "oczekuje": ponowi powtorzony ITN albo strona powrotu. Alarm probuje tez maila.
        voucher_alarm($orderId, $przed, 'Nie udało się zapisać zamówienia przed wysyłką bonu - bon jeszcze nie wyszedł.');
        return false;
    }

    $sent = guest_send(
        $order,
        voucher_mail_subject($order),
        guest_mail_shell('Twój bon prezentowy', voucher_mail_inner($order, WILLA_SITE, WILLA_CONTACT_PHONE, WILLA_CONTACT_EMAIL))
    );

    $order['mailStatus'] = $sent ? 'wyslany' : 'blad';
    if ($sent) $order['mailWyslany'] = voucher_now()->format('Y-m-d H:i:s');
    if (!save_order_checked($orderId, $order)) {
        // Zostaje "wysylam": automat nie wysle drugi raz, panel pokaze stan do sprawdzenia.
        error_log("Bon: stan po wysylce niezapisany | orderId=$orderId | sent=" . ($sent ? 1 : 0));
        return $sent;
    }
    if (!$sent) voucher_alarm($orderId, $order, 'Mail z bonem nie wyszedł (próba ' . $order['mailProby'] . ').');
    return $sent;
}

/**
 * Alarm dla wlasciciela: zapis w zamowieniu (widoczny w panelu, nie zalezy od poczty) + proba maila.
 * Wynik maila alarmowego tez jest zapisany.
 */
function voucher_alarm(string $orderId, array $order, string $powod): void
{
    $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $subject = '=?UTF-8?B?' . base64_encode('PILNE: bon prezentowy - ' . $powod) . '?=';
    $html = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body style="font-family:sans-serif;">'
          . '<p>' . $e($powod) . '</p>'
          . '<p>Bon ' . $e($order['code'] ?? '') . ' (' . (int) ($order['total'] ?? 0) . ' zł), opłacony.</p>'
          . '<p>Klient: ' . $e($order['name'] ?? '') . ', ' . $e($order['email'] ?? '') . ', ' . $e($order['phone'] ?? '') . '</p>'
          . '<p>Link do bonu do druku: ' . $e(voucher_print_url(WILLA_SITE, (string) ($order['token'] ?? ''))) . '</p>'
          . '<p>W panelu admina (Rezerwacje i zamówienia) jest przycisk „Wyślij bon”. Ref: ' . $e($order['sessionId'] ?? '') . '</p></body></html>';
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: Willa Slonce <noreply@willaslonce.pl>\r\n";
    $ok = @mail(WILLA_CONTACT_EMAIL, $subject, $html, $headers);

    $order['alarm'] = ['powod' => $powod, 'kiedy' => voucher_now()->format('Y-m-d H:i:s'), 'mail' => $ok ? 'wyslany' : 'blad'];
    if (!save_order_checked($orderId, $order)) error_log("Bon: alarm niezapisany | orderId=$orderId | $powod");
}
