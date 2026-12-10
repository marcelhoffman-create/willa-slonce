<?php
/**
 * Bony prezentowe (od 12.2026) - czysta logika, bez wysylki i bez zapisu.
 *
 * Model: bon kwotowy, platnosc online (Autopay). Kod i link do bonu do druku
 * gosc dostaje mailem dopiero po potwierdzeniu platnosci (ITN). Realizacja:
 * kontakt z wlascicielem (telefon/mail), wartosc odliczana od ceny pobytu.
 */

const VOUCHER_PRESETS    = [500, 1000, 1500];
const VOUCHER_MIN        = 1; // TYMCZASOWO na test Marcela 10.12.2026 - przywrocic 300
const VOUCHER_MAX        = 5000;
const VOUCHER_VALID_MONTHS = 12;
const VOUCHER_MAIL_MAX_PROB = 10;   // tyle prob wysylki (kolejne ITN co ok. 3 min), potem alarm do wlasciciela
/** Wersja warunkow bonu = data ostatniej zmiany sekcji regulamin.html#bony. Zmieniasz warunki -> zmien wersje. */
const VOUCHER_TERMS_VERSION = '2026-12-10';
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

/** Biezacy czas w Europe/Warsaw - jedno zrodlo dla paidAt i validUntil (niezaleznie od strefy PHP serwera). */
function voucher_now(): DateTime
{
    return new DateTime('now', new DateTimeZone('Europe/Warsaw'));
}

/**
 * Data waznosci: 12 miesiecy kalendarzowych od dnia zakupu (= dnia zaksiegowania platnosci), format d.m.Y.
 * 10.12.2026 -> 10.12.2027. 29.02 -> 28.02 (bez przeskoku na marzec).
 */
function voucher_valid_until(string $paidAt): string
{
    $tz = new DateTimeZone('Europe/Warsaw');
    try { $d = new DateTime($paidAt, $tz); } catch (Exception $e) { $d = new DateTime('now', $tz); }
    $day = (int) $d->format('d');
    $d->setDate((int) $d->format('Y') + intdiv(VOUCHER_VALID_MONTHS, 12), (int) $d->format('m') + VOUCHER_VALID_MONTHS % 12, 1);
    $d->setDate((int) $d->format('Y'), (int) $d->format('m'), min($day, (int) $d->format('t')));
    return $d->format('d.m.Y');
}

/** Warunki bonu (te same co w regulamin.html#bony) - do maila, czyli na trwalym nosniku. */
function voucher_terms_html(string $email): string
{
    $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    return '<h3 style="font-size:1em;margin:22px 0 6px;">Warunki bonu (regulamin, wersja ' . $e(VOUCHER_TERMS_VERSION) . ')</h3>'
        . '<ol style="font-size:.85em;color:#444;padding-left:18px;margin:0;">'
        . '<li>Sprzedawca: Novelty Space Marcel Hoffman, ul. Kaliny Jędrusik 6/70, 01-748 Warszawa, NIP 6342639783.</li>'
        . '<li>Bon jest kwotowy i ważny 12 miesięcy od dnia zakupu, czyli od dnia zaksięgowania płatności. Data ważności jest na bonie.</li>'
        . '<li>Bon wykorzystuje się w dowolnym wolnym terminie, zgodnie z warunkami rezerwacji z §5 regulaminu, zgłaszając rezerwację telefonicznie lub mailowo i podając kod bonu. Wartość bonu odliczamy od ceny pobytu, a różnicę ponad wartość bonu dopłaca się przy rezerwacji.</li>'
        . '<li>Jeśli pobyt kosztuje mniej niż wartość bonu, pozostała kwota zostaje do wykorzystania przy kolejnej rezerwacji w okresie ważności. Bon nie podlega wymianie na gotówkę. Bon jest na okaziciela. Sprzedawca prowadzi ewidencję wykorzystania bonu, a po zwrocie wpłaty bon traci ważność.</li>'
        . '<li>Zasady rezerwacji z §5 regulaminu: termin jest zarezerwowany po zaksięgowaniu wpłaty zaliczki lub pełnej kwoty. Ceny są w złotych i zawierają VAT, zależą od terminu i liczby gości. Odwołanie rezerwacji jest możliwe telefonicznie lub mailowo, a warunki zwrotu zaliczki ustalane są indywidualnie w zależności od terminu odwołania. Przyjazd od 15:00, wyjazd do 12:00, chyba że uzgodniono inaczej.</li>'
        . '</ol>'
        . '<h3 style="font-size:1em;margin:18px 0 6px;">Prawo odstąpienia od umowy</h3>'
        . '<p style="font-size:.85em;color:#444;margin:0;">Jako konsument możesz odstąpić od umowy zakupu bonu bez podawania przyczyny w terminie 14 dni od dnia jej zawarcia, czyli od dnia zakupu. '
        . 'Wystarczy przed upływem terminu wysłać oświadczenie, np. mailem na adres ' . $e($email) . '. Zwrot wpłaty następuje w ciągu 14 dni od otrzymania oświadczenia, tą samą metodą płatności. '
        . 'Z chwilą odstąpienia bon traci ważność. Jeżeli przed odstąpieniem zarezerwowano na podstawie bonu pobyt w oznaczonym terminie, do tej rezerwacji stosuje się zasady anulowania z §5 regulaminu. '
        . 'Pełna treść: willaslonce.pl/regulamin.html, sekcje „Bony prezentowe” w §6 i §9.</p>'
        . '<h3 style="font-size:1em;margin:18px 0 6px;">Wzór formularza odstąpienia od umowy</h3>'
        . '<p style="font-size:.85em;color:#444;margin:0;">(formularz należy wypełnić i odesłać tylko w przypadku chęci odstąpienia od umowy; można też napisać własnymi słowami)<br>'
        . 'Adresat: Novelty Space Marcel Hoffman, ul. Kaliny Jędrusik 6/70, 01-748 Warszawa, ' . $e($email) . '<br>'
        . 'Ja/My(*) niniejszym informuję/informujemy(*) o moim/naszym(*) odstąpieniu od umowy sprzedaży bonu prezentowego o kodzie: ....................<br>'
        . 'Data zawarcia umowy: ....................<br>'
        . 'Imię i nazwisko konsumenta(-ów): ....................<br>'
        . 'Adres konsumenta(-ów): ....................<br>'
        . 'Podpis konsumenta(-ów) (tylko jeżeli formularz jest przesyłany w wersji papierowej): ....................<br>'
        . 'Data: ....................<br>'
        . '(*) Niepotrzebne skreślić.</p>';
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
        . voucher_terms_html($email);
}

/** Strona bonu do druku (A4, jedna strona). */
function voucher_print_html(array $o, string $phone, string $site): string
{
    $e    = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $dla  = trim((string) ($o['dla'] ?? ''));
    $ded  = trim((string) ($o['dedykacja'] ?? ''));
    $saldo = (int) ($o['saldo'] ?? $o['total'] ?? 0);
    $calosc = (int) ($o['total'] ?? 0);
    $stan = '';
    if (($o['voucherStatus'] ?? 'aktywny') === 'uniewazniony') {
        $stan = '<p class="stan">Bon unieważniony (zwrot wpłaty). Nie można go wykorzystać.</p>';
    } elseif ($saldo < $calosc) {
        $stan = '<p class="stan">Do wykorzystania zostało: ' . $e(voucher_zl($saldo)) . '</p>';
    }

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
        . '.foto{overflow:hidden}.foto img{width:100%;height:100%;object-fit:cover;display:block}'
        . '.tresc{padding:7% 8%;display:flex;flex-direction:column;justify-content:center;gap:14px}'
        . '.lab{font-size:12px;letter-spacing:.18em;text-transform:uppercase;color:#C17817;font-weight:600}'
        . 'h1{font-family:"Playfair Display",serif;font-size:clamp(26px,4vw,44px);line-height:1.1}'
        . '.kw{font-family:"Playfair Display",serif;font-size:clamp(30px,5vw,56px);color:#C17817}'
        . '.dla{font-size:18px}.ded{font-style:italic;color:#5a4b3c;line-height:1.45;font-size:15px;overflow-wrap:anywhere}'
        . '.kod{display:inline-block;border:1px dashed #C17817;padding:8px 14px;font-weight:600;letter-spacing:.1em;font-size:18px}'
        . '.mal{font-size:12px;color:#6b5d4f;line-height:1.5}.stan{font-weight:600;color:#9a3412}'
        . '.druk{background:#C17817;color:#fff;border:0;padding:12px 26px;border-radius:30px;font-weight:600;font-size:15px;cursor:pointer}'
        . '@media print{body{background:#fff;padding:0;-webkit-print-color-adjust:exact;print-color-adjust:exact}.druk{display:none}.bon{box-shadow:none;max-width:none;width:297mm;height:210mm;border:0;overflow:hidden;page-break-inside:avoid}.tresc{gap:10px}}'
        . '@media (max-width:700px){.bon{grid-template-columns:1fr;aspect-ratio:auto}.foto{min-height:200px}}'
        . '</style></head><body>'
        . '<button class="druk" onclick="window.print()">Drukuj albo zapisz jako PDF</button>'
        . '<div class="bon"><div class="foto"><img src="' . $e(rtrim($site, '/')) . '/img/ogrod-trawnik-dom.jpg" alt="Willa Słońce w Brennej"></div><div class="tresc">'
        . '<p class="lab">Bon prezentowy</p>'
        . '<h1>Pobyt w Willi Słońce<br>w Brennej</h1>'
        . '<p class="kw">' . $e(voucher_zl((int) ($o['total'] ?? 0))) . '</p>'
        . ($dla !== '' ? '<p class="dla">Dla: <strong>' . $e($dla) . '</strong></p>' : '')
        . ($ded !== '' ? '<p class="ded">„' . $e($ded) . '”</p>' : '')
        . $stan
        . '<p><span class="kod">' . $e($o['code'] ?? '') . '</span></p>'
        . '<p class="mal">Ważny do ' . $e($o['validUntil'] ?? '') . '. Domek z sauną dla maksymalnie 6 osób, Beskid Śląski. '
        . 'Rezerwacja: wybierz wolny termin na willaslonce.pl i zadzwoń (' . $e($phone) . ') albo napisz, podając kod bonu. '
        . 'Wartość bonu odliczamy od ceny pobytu.</p>'
        . '</div></div></body></html>';
}

/** Czy bon jest po terminie waznosci (validUntil d.m.Y wlacznie). */
function voucher_expired(array $o, string $dzisYmd): bool
{
    $v = DateTime::createFromFormat('d.m.Y', (string) ($o['validUntil'] ?? ''));
    return $v ? $dzisYmd > $v->format('Y-m-d') : false;
}

/**
 * Wykorzystanie bonu przy rezerwacji: zmniejsza saldo i dopisuje operacje.
 * Zwraca ['ok'=>true,'order'=>...] albo ['ok'=>false,'error'=>...]. Bez zapisu.
 */
function voucher_apply_use(array $o, $kwota, string $opis, string $teraz): array
{
    if (($o['type'] ?? '') !== 'voucher') return ['ok' => false, 'error' => 'To nie jest bon.'];
    if (($o['status'] ?? '') !== 'paid') return ['ok' => false, 'error' => 'Bon nie jest opłacony.'];
    if (($o['voucherStatus'] ?? 'aktywny') !== 'aktywny') return ['ok' => false, 'error' => 'Bon jest unieważniony.'];
    if (voucher_expired($o, substr($teraz, 0, 10))) return ['ok' => false, 'error' => 'Bon jest po terminie ważności.'];
    if (!is_int($kwota) || $kwota < 1) return ['ok' => false, 'error' => 'Kwota musi być liczbą całkowitą większą od zera.'];
    $saldo = (int) ($o['saldo'] ?? $o['total'] ?? 0);
    if ($kwota > $saldo) return ['ok' => false, 'error' => 'Kwota większa niż saldo bonu (' . $saldo . ' zł).'];
    $o['saldo'] = $saldo - $kwota;
    $o['operacje'][] = ['typ' => 'wykorzystanie', 'kwota' => $kwota, 'saldoPo' => $o['saldo'],
                        'opis' => voucher_clean_line($opis, 200), 'kiedy' => $teraz];
    return ['ok' => true, 'order' => $o];
}

/** Uniewaznienie bonu (np. zwrot wplaty po odstapieniu). Bez zapisu. */
function voucher_apply_cancel(array $o, string $opis, string $teraz): array
{
    if (($o['type'] ?? '') !== 'voucher') return ['ok' => false, 'error' => 'To nie jest bon.'];
    if (($o['voucherStatus'] ?? 'aktywny') === 'uniewazniony') return ['ok' => false, 'error' => 'Bon jest już unieważniony.'];
    $o['voucherStatus'] = 'uniewazniony';
    $o['operacje'][] = ['typ' => 'uniewaznienie', 'kwota' => 0, 'saldoPo' => (int) ($o['saldo'] ?? 0),
                        'opis' => voucher_clean_line($opis, 200), 'kiedy' => $teraz];
    return ['ok' => true, 'order' => $o];
}
