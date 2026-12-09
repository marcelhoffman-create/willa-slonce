<?php
/**
 * Bony prezentowe (od 12.2026) - czysta logika, bez wysylki i bez zapisu.
 *
 * Model: bon kwotowy, platnosc online (Autopay). Kod i link do bonu do druku
 * gosc dostaje mailem dopiero po potwierdzeniu platnosci (ITN). Realizacja:
 * kontakt z wlascicielem (telefon/mail), wartosc odliczana od ceny pobytu.
 */

const VOUCHER_PRESETS    = [500, 1000, 1500];
const VOUCHER_MIN        = 300;
const VOUCHER_MAX        = 5000;
const VOUCHER_VALID_DAYS = 365;
const VOUCHER_DEDYK_MAX  = 200;
const VOUCHER_IMIE_MAX   = 60;

/** Kwota bonu: liczba calkowita w zl, w widelkach. */
function voucher_amount_valid($amount): bool
{
    if (!is_int($amount) && !(is_string($amount) && ctype_digit($amount))) return false;
    $a = (int) $amount;
    return $a >= VOUCHER_MIN && $a <= VOUCHER_MAX;
}

/** Kod bonu, np. WS-7K3M-Q9TD. Bez liter mylacych sie z cyframi (0/O, 1/I/L). */
function voucher_code(): string
{
    $abc = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < 8; $i++) {
        $out .= $abc[random_int(0, strlen($abc) - 1)];
    }
    return 'WS-' . substr($out, 0, 4) . '-' . substr($out, 4, 4);
}

/** Token linku do bonu do druku (nie do zgadniecia). */
function voucher_token(): string
{
    return bin2hex(random_bytes(16));
}

/** Token ma dokladnie 32 znaki hex - inaczej nie szukamy pliku. */
function voucher_token_valid(string $t): bool
{
    return (bool) preg_match('/^[a-f0-9]{32}$/', $t);
}

/** Data waznosci: data platnosci + 365 dni, format d.m.Y. */
function voucher_valid_until(string $paidAt): string
{
    $ts = strtotime($paidAt) ?: time();
    return date('d.m.Y', $ts + VOUCHER_VALID_DAYS * 86400);
}

/** Tekst jednoliniowy: bez znakow sterujacych, przyciety. */
function voucher_clean_line(string $s, int $max): string
{
    $s = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s);
    $s = trim(preg_replace('/\s+/u', ' ', (string) $s));
    return mb_substr($s, 0, $max, 'UTF-8');
}

/** 1500 -> "1 500 zł" (twarda spacja). */
function voucher_zl(int $a): string
{
    return number_format($a, 0, ',', "\u{00A0}") . "\u{00A0}zł";
}

/** Adres strony z bonem do druku. */
function voucher_print_url(string $site, string $token): string
{
    return rtrim($site, '/') . '/payment/bon.php?k=' . $token;
}

/** Temat maila do kupujacego. */
function voucher_mail_subject(array $o): string
{
    return 'Bon prezentowy do Willi Słońce - ' . voucher_zl((int) ($o['total'] ?? 0));
}

/** Tresc maila do kupujacego (HTML, do guest_mail_shell). */
function voucher_mail_inner(array $o, string $site, string $phone, string $email): string
{
    $e    = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $url  = voucher_print_url($site, (string) ($o['token'] ?? ''));
    $dla  = trim((string) ($o['dla'] ?? ''));

    return '<p>Dzień dobry,</p>'
        . '<p>dziękujemy za zakup bonu prezentowego do Willi Słońce w Brennej. Płatność została zaksięgowana.</p>'
        . '<table style="border-collapse:collapse;width:100%;margin:16px 0;">'
        . '<tr><td style="padding:6px 12px;background:#f5f0e8;font-weight:bold;width:40%;">Kod bonu</td><td style="padding:6px 12px;background:#f5f0e8;font-size:1.2em;font-weight:bold;letter-spacing:.06em;color:#C17817;">' . $e($o['code'] ?? '') . '</td></tr>'
        . '<tr><td style="padding:6px 12px;font-weight:bold;">Wartość</td><td style="padding:6px 12px;">' . $e(voucher_zl((int) ($o['total'] ?? 0))) . '</td></tr>'
        . ($dla !== '' ? '<tr><td style="padding:6px 12px;background:#f5f0e8;font-weight:bold;">Dla</td><td style="padding:6px 12px;background:#f5f0e8;">' . $e($dla) . '</td></tr>' : '')
        . '<tr><td style="padding:6px 12px;font-weight:bold;">Ważny do</td><td style="padding:6px 12px;">' . $e($o['validUntil'] ?? '') . '</td></tr>'
        . '</table>'
        . '<p><a href="' . $e($url) . '" style="display:inline-block;background:#C17817;color:#fff;padding:12px 22px;border-radius:30px;text-decoration:none;font-weight:bold;">Otwórz bon do druku</a></p>'
        . '<p style="font-size:.95em;">Bon możesz wydrukować albo przesłać obdarowanemu link. <strong>Jak go wykorzystać:</strong> obdarowany wybiera wolny termin w kalendarzu na stronie i zgłasza rezerwację telefonicznie (' . $e($phone) . ') albo mailowo (' . $e($email) . '), podając kod bonu. Wartość bonu odliczamy od ceny pobytu.</p>'
        . '<p style="font-size:.85em;color:#666;">Bon nie podlega wymianie na gotówkę. Jeśli pobyt kosztuje więcej niż wartość bonu, różnicę dopłaca się przy rezerwacji. Pełne zasady: regulamin, sekcja „Bony prezentowe”.</p>';
}

/** Strona bonu do druku (A4, jedna strona). */
function voucher_print_html(array $o, string $phone, string $site): string
{
    $e    = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $dla  = trim((string) ($o['dla'] ?? ''));
    $ded  = trim((string) ($o['dedykacja'] ?? ''));

    return '<!DOCTYPE html><html lang="pl"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow">'
        . '<title>Bon prezentowy - Willa Słońce</title>'
        . '<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">'
        . '<style>'
        . '@page{size:A4 landscape;margin:0}'
        . '*{box-sizing:border-box;margin:0;padding:0}'
        . 'body{font-family:Inter,sans-serif;background:#EDE7DD;color:#2B2118;display:flex;flex-direction:column;align-items:center;padding:24px;gap:16px}'
        . '.bon{width:100%;max-width:1000px;aspect-ratio:297/210;background:#FAF8F5;border:10px solid #fff;outline:1px solid #C17817;outline-offset:-22px;display:grid;grid-template-columns:1.1fr 1fr;box-shadow:0 10px 40px rgba(0,0,0,.12)}'
        . '.foto{background:url(' . $e(rtrim($site, '/')) . '/img/ogrod-trawnik-dom.jpg) center/cover}'
        . '.tresc{padding:7% 8%;display:flex;flex-direction:column;justify-content:center;gap:14px}'
        . '.lab{font-size:12px;letter-spacing:.18em;text-transform:uppercase;color:#C17817;font-weight:600}'
        . 'h1{font-family:"Playfair Display",serif;font-size:clamp(26px,4vw,44px);line-height:1.1}'
        . '.kw{font-family:"Playfair Display",serif;font-size:clamp(30px,5vw,56px);color:#C17817}'
        . '.dla{font-size:18px}.ded{font-style:italic;color:#5a4b3c;line-height:1.5}'
        . '.kod{display:inline-block;border:1px dashed #C17817;padding:8px 14px;font-weight:600;letter-spacing:.1em;font-size:18px}'
        . '.mal{font-size:12px;color:#6b5d4f;line-height:1.5}'
        . '.druk{background:#C17817;color:#fff;border:0;padding:12px 26px;border-radius:30px;font-weight:600;font-size:15px;cursor:pointer}'
        . '@media print{body{background:#fff;padding:0}.druk{display:none}.bon{box-shadow:none;max-width:none;width:297mm;height:210mm;border:0}}'
        . '@media (max-width:700px){.bon{grid-template-columns:1fr;aspect-ratio:auto}.foto{min-height:200px}}'
        . '</style></head><body>'
        . '<button class="druk" onclick="window.print()">Drukuj albo zapisz jako PDF</button>'
        . '<div class="bon"><div class="foto" role="img" aria-label="Willa Słońce w Brennej"></div><div class="tresc">'
        . '<p class="lab">Bon prezentowy</p>'
        . '<h1>Pobyt w Willi Słońce<br>w Brennej</h1>'
        . '<p class="kw">' . $e(voucher_zl((int) ($o['total'] ?? 0))) . '</p>'
        . ($dla !== '' ? '<p class="dla">Dla: <strong>' . $e($dla) . '</strong></p>' : '')
        . ($ded !== '' ? '<p class="ded">„' . $e($ded) . '”</p>' : '')
        . '<p><span class="kod">' . $e($o['code'] ?? '') . '</span></p>'
        . '<p class="mal">Ważny do ' . $e($o['validUntil'] ?? '') . '. Domek z sauną dla maksymalnie 6 osób, Beskid Śląski. '
        . 'Rezerwacja: wybierz wolny termin na willaslonce.pl i zadzwoń (' . $e($phone) . ') albo napisz, podając kod bonu. '
        . 'Wartość bonu odliczamy od ceny pobytu.</p>'
        . '</div></div></body></html>';
}
