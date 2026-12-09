<?php
// Testy bonow prezentowych. Uruchom: php payment/tests/test-voucher.php
require __DIR__ . '/../voucher-lib.php';

$pass = 0; $fail = 0;
function check(string $name, $cond): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "PASS  $name\n"; } else { $fail++; echo "FAIL  $name\n"; }
}

check('kwota 500 ok', voucher_amount_valid(500));
check('kwota "1000" (tekst cyfr) ok', voucher_amount_valid('1000'));
check('kwota 299 za mala', !voucher_amount_valid(299));
check('kwota 5001 za duza', !voucher_amount_valid(5001));
check('kwota 500.5 odrzucona', !voucher_amount_valid(500.5));
check('kwota "500zl" odrzucona', !voucher_amount_valid('500zl'));
check('kwota null odrzucona', !voucher_amount_valid(null));
check('kwota ujemna odrzucona', !voucher_amount_valid(-500));

$k = voucher_code();
check('kod w formacie WS-XXXX-XXXX', (bool) preg_match('/^WS-[A-HJKMNP-Z2-9]{4}-[A-HJKMNP-Z2-9]{4}$/', $k));
check('kody rozne', voucher_code() !== voucher_code());
$t = voucher_token();
check('token 32 hex', voucher_token_valid($t));
check('token z kropkami odrzucony', !voucher_token_valid('../../etc/passwd'));
check('waznosc 12 mies.: 10.12.2026 -> 10.12.2027', voucher_valid_until('2026-12-10 12:00:00') === '10.12.2027');
check('waznosc 12 mies.: 29.02.2028 -> 28.02.2029', voucher_valid_until('2028-02-29 09:00:00') === '28.02.2029');
check('waznosc 12 mies.: 31.01.2027 -> 31.01.2028', voucher_valid_until('2027-01-31 23:59:00') === '31.01.2028');
check('czyszczenie linii: bez nowych linii', voucher_clean_line("Ala\r\nBcc: x", 60) === 'Ala Bcc: x');
check('czyszczenie linii: limit', mb_strlen(voucher_clean_line(str_repeat('ż', 300), 200)) === 200);
check('zl: 1500 z twarda spacja', voucher_zl(1500) === "1\u{00A0}500\u{00A0}zł");

$o = ['code' => 'WS-ABCD-EFGH', 'token' => $t, 'total' => 1000, 'validUntil' => '10.12.2027',
      'dla' => '<b>Ania</b>', 'dedykacja' => 'Wszystkiego "dobrego" <script>'];
$m = voucher_mail_inner($o, 'https://willaslonce.pl', '+48 690 300 359', 'x@example.com');
check('mail: kod', str_contains($m, 'WS-ABCD-EFGH'));
check('mail: link do druku', str_contains($m, 'https://willaslonce.pl/payment/bon.php?k=' . $t));
check('mail: escapowanie', !str_contains($m, '<b>Ania</b>') && str_contains($m, '&lt;b&gt;Ania'));
$h = voucher_print_html($o, '+48 690 300 359', 'https://willaslonce.pl');
check('druk: kod i kwota', str_contains($h, 'WS-ABCD-EFGH') && str_contains($h, "1\u{00A0}000\u{00A0}zł"));
check('druk: brak surowego script', !str_contains($h, '<script>'));
check('druk: noindex', str_contains($h, 'noindex'));
check('druk: bez dedykacji nie ma pustego cudzyslowu', !str_contains(voucher_print_html(['code'=>'X','total'=>500,'validUntil'=>'1'], '1', 'https://x'), 'class="ded"'));

// Warunki i pouczenie w mailu (trwaly nosnik)
check('mail: warunki z wersja', str_contains($m, 'wersja ' . VOUCHER_TERMS_VERSION));
check('mail: pouczenie o odstapieniu 14 dni', str_contains($m, 'Prawo odstąpienia') && str_contains($m, '14 dni od dnia jej zawarcia'));
check('mail: dane sprzedawcy', str_contains($m, 'NIP 6342639783'));
check('druk: zdjecie jako img', str_contains($h, '<img src="https://willaslonce.pl/img/ogrod-trawnik-dom.jpg"'));

// Saldo i uniewaznienie
$b = ['type' => 'voucher', 'status' => 'paid', 'total' => 1000, 'saldo' => 1000, 'voucherStatus' => 'aktywny',
      'validUntil' => '10.12.2027', 'operacje' => []];
$r = voucher_apply_use($b, 600, 'pobyt 10-12.01', '2027-01-05 10:00:00');
check('wykorzystanie 600: ok, saldo 400', $r['ok'] && $r['order']['saldo'] === 400 && count($r['order']['operacje']) === 1);
$r2 = voucher_apply_use($r['order'], 500, 'x', '2027-02-01 10:00:00');
check('wykorzystanie ponad saldo: odmowa', !$r2['ok']);
check('wykorzystanie kwota 0: odmowa', !voucher_apply_use($b, 0, '', '2027-01-05 10:00:00')['ok']);
check('wykorzystanie kwota tekst: odmowa', !voucher_apply_use($b, '100', '', '2027-01-05 10:00:00')['ok']);
check('wykorzystanie po terminie: odmowa', !voucher_apply_use($b, 100, '', '2027-12-11 10:00:00')['ok']);
check('wykorzystanie w ostatnim dniu: ok', voucher_apply_use($b, 100, '', '2027-12-10 22:00:00')['ok']);
check('wykorzystanie nieoplaconego: odmowa', !voucher_apply_use(['status' => 'pending'] + $b, 100, '', '2027-01-05 10:00:00')['ok']);
$c = voucher_apply_cancel($b, 'odstąpienie', '2026-12-15 10:00:00');
check('uniewaznienie: ok', $c['ok'] && $c['order']['voucherStatus'] === 'uniewazniony');
check('uniewaznionego nie da sie wykorzystac', !voucher_apply_use($c['order'], 100, '', '2026-12-16 10:00:00')['ok']);
check('podwojne uniewaznienie: odmowa', !voucher_apply_cancel($c['order'], '', '2026-12-16 10:00:00')['ok']);
check('druk: uniewazniony bon ma komunikat', str_contains(voucher_print_html($c['order'] + ['code' => 'X'], '1', 'https://x'), 'unieważniony'));
check('druk: saldo po czesciowym wykorzystaniu', str_contains(voucher_print_html($r['order'] + ['code' => 'X'], '1', 'https://x'), "Do wykorzystania zostało: 400\u{00A0}zł"));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
