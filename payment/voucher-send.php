<?php
/**
 * Wysylka bonu prezentowego do kupujacego (ITN i panel admina).
 * Wymaga wczesniej: p24-config.php (save_order_checked), voucher-lib.php, guest-mail.php.
 */

/**
 * Wysylka bonu do kupujacego: stan wysylki (mailStatus) jest niezalezny od statusu platnosci.
 * Nieudana proba -> NOTCONFIRMED, wiec Autopay ponowi ITN i wysylka sprobuje jeszcze raz.
 * Po VOUCHER_MAIL_MAX_PROB probach: CONFIRMED + alarm do wlasciciela (wyslac bon recznie).
 */
function voucher_deliver(string $orderId, array $order): string
{
    if (($order['mailStatus'] ?? '') === 'wyslany') return 'CONFIRMED';
    if (($order['mailStatus'] ?? '') === 'blad-reczna') return 'CONFIRMED';

    $sent = guest_send(
        $order,
        voucher_mail_subject($order),
        guest_mail_shell('Twój bon prezentowy', voucher_mail_inner($order, WILLA_SITE, WILLA_CONTACT_PHONE, WILLA_CONTACT_EMAIL))
    );
    $order['mailProby'] = (int) ($order['mailProby'] ?? 0) + 1;

    if ($sent) {
        $order['mailStatus'] = 'wyslany';
        $order['mailWyslany'] = date('Y-m-d H:i:s');
        if (!save_order_checked($orderId, $order)) {
            // Mail poszedl, ale stan sie nie zapisal: lepiej potwierdzic niz wyslac drugi raz.
            error_log("Autopay ITN: bon wyslany, stan niezapisany | orderId=$orderId");
        }
        return 'CONFIRMED';
    }

    if ($order['mailProby'] >= VOUCHER_MAIL_MAX_PROB) {
        $order['mailStatus'] = 'blad-reczna';
        save_order_checked($orderId, $order);
        voucher_alarm_email($order);
        return 'CONFIRMED';
    }

    $order['mailStatus'] = 'blad-ponowie';
    save_order_checked($orderId, $order);
    return 'NOTCONFIRMED';
}

/** Alarm do wlasciciela: bon oplacony, ale mail do kupujacego nie wyszedl. */
function voucher_alarm_email(array $o): void
{
    $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $subject = '=?UTF-8?B?' . base64_encode('PILNE: bon opłacony, mail do klienta nie wyszedł - ' . ($o['name'] ?? '')) . '?=';
    $html = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body style="font-family:sans-serif;">'
          . '<p>Bon ' . $e($o['code'] ?? '') . ' (' . (int) ($o['total'] ?? 0) . ' zł) jest opłacony, ale po ' . (int) ($o['mailProby'] ?? 0) . ' próbach mail do kupującego nie wyszedł.</p>'
          . '<p>Klient: ' . $e($o['name'] ?? '') . ', ' . $e($o['email'] ?? '') . ', ' . $e($o['phone'] ?? '') . '</p>'
          . '<p>Link do bonu do druku (wyślij ręcznie): ' . $e(voucher_print_url(WILLA_SITE, (string) ($o['token'] ?? ''))) . '</p>'
          . '<p>Ref: ' . $e($o['sessionId'] ?? '') . '</p></body></html>';
    $headers  = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: Willa Slonce <noreply@willaslonce.pl>\r\n";
    @mail(WILLA_CONTACT_EMAIL, $subject, $html, $headers);
}
