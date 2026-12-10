<?php
// Test przeplywu ITN dla bonu: wysylka, awaria maila i ponowienie, limit prob, rownolegle ITN, zla kwota.
// Uruchom: php payment/tests/test-voucher-itn.php   (maile ida do atrapy sendmail w katalogu tymczasowym)
require __DIR__ . '/../p24-config.php';

$pass = 0; $fail = 0;
function check(string $name, $cond): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "PASS  $name\n"; } else { $fail++; echo "FAIL  $name\n"; }
}

$tmp = sys_get_temp_dir() . '/itn-test-' . bin2hex(random_bytes(3));
mkdir($tmp);
$fake = "$tmp/sendmail.sh";
file_put_contents($fake, "#!/bin/bash\ncat > \"$tmp/mail-\$\$-\$RANDOM.eml\"\nsleep \${FAKE_SLEEP:-0}\nexit \${FAKE_EXIT:-0}\n");
chmod($fake, 0755);
$buyer = 'kupujacy-test@example.com';

function buyer_mails(string $tmp, string $buyer): int {
    $n = 0;
    foreach (glob("$tmp/mail-*.eml") as $f) {
        $t = file_get_contents($f);
        if (preg_match('/^To: ' . preg_quote($buyer, '/') . '/mi', $t)) $n++;
    }
    return $n;
}
function all_mails(string $tmp): array { return glob("$tmp/mail-*.eml"); }
function run_itn(string $id, string $amount, int $exit = 0, int $sleep = 0, bool $bg = false, string $cur = 'PLN', string $st = 'SUCCESS') {
    global $fake;
    $cmd = 'FAKE_EXIT=' . $exit . ' FAKE_SLEEP=' . $sleep . ' ' . escapeshellarg(PHP_BINARY)
         . ' -d sendmail_path=' . escapeshellarg($fake) . ' ' . escapeshellarg(__DIR__ . '/itn-helper.php')
         . ' ' . escapeshellarg($id) . ' ' . escapeshellarg($amount) . ' ' . escapeshellarg($cur) . ' ' . escapeshellarg($st);
    if ($bg) { $proc = proc_open($cmd, [1 => ['pipe', 'w']], $pipes); return [$proc, $pipes]; }
    return trim((string) shell_exec($cmd));
}
function new_order(string $id, string $buyer): void {
    save_order_checked($id, ['type' => 'voucher', 'sessionId' => $id, 'email' => $buyer, 'name' => 'Test',
        'imie' => 'Test', 'nazwisko' => '', 'phone' => '', 'code' => 'WS-TEST-TEST', 'token' => str_repeat('a', 32),
        'total' => 500, 'items' => [], 'status' => 'pending', 'saldo' => 500, 'voucherStatus' => 'aktywny',
        'operacje' => [], 'mailStatus' => 'oczekuje', 'mailProby' => 0, 'created' => date('Y-m-d H:i:s')]);
}
function cleanup(string $id): void {
    @unlink(ORDERS_DIR . "/$id.json"); @unlink(ORDERS_DIR . "/$id.lock");
}
function reset_mails(string $tmp): void { foreach (glob("$tmp/mail-*.eml") as $f) unlink($f); }

// A. Normalna sciezka + powtorzony ITN
$id = 'BON-TEST-A-' . bin2hex(random_bytes(3)); new_order($id, $buyer);
check('A: pierwszy ITN -> CONFIRMED', run_itn($id, '500.00') === 'CONFIRMED');
$o = load_order($id);
check('A: status paid, mail wyslany, waznosc ustawiona', $o['status'] === 'paid' && $o['mailStatus'] === 'wyslany' && $o['validUntil'] !== '');
check('A: jeden mail do kupujacego', buyer_mails($tmp, $buyer) === 1);
$maxLinia = 0;
foreach (all_mails($tmp) as $f) foreach (preg_split('/\r?\n/', (string) file_get_contents($f)) as $l) $maxLinia = max($maxLinia, strlen($l));
check('A: kazda linia maila <= 998 znakow (RFC 5322, inaczej Gmail odrzuca), max=' . $maxLinia, $maxLinia <= 998);
$adminMail = '';
foreach (all_mails($tmp) as $f) { $t = (string) file_get_contents($f); if (preg_match('/^To: marcelhoffman@gmail\.com/mi', $t) && str_contains(base64_decode(preg_replace('/^.*?\r?\n\r?\n/s', '', $t, 1)), 'Kod bonu')) $adminMail = $t; }
check('A: mail do wlasciciela zawiera kod bonu', $adminMail !== '');
$maxSlowo = 0;
foreach (all_mails($tmp) as $f) { preg_match_all('/=\?UTF-8\?B\?[A-Za-z0-9+\/=]*\?=/', (string) file_get_contents($f), $m); foreach ($m[0] as $w) $maxSlowo = max($maxSlowo, strlen($w)); }
check('A: zakodowane fragmenty tematu <= 75 znakow (RFC 2047), max=' . $maxSlowo, $maxSlowo > 0 && $maxSlowo <= 75);
$przed = count(all_mails($tmp));
check('A: powtorzony ITN -> CONFIRMED', run_itn($id, '500.00') === 'CONFIRMED');
check('A: powtorzony ITN nie wysyla nic', count(all_mails($tmp)) === $przed);
cleanup($id); reset_mails($tmp);

// B. Awaria maila -> ITN i tak CONFIRMED (platnosc zapisana), wysylka ponawiana osobno
$id = 'BON-TEST-B-' . bin2hex(random_bytes(3)); new_order($id, $buyer);
check('B: mail nie wychodzi -> CONFIRMED (platnosc zweryfikowana i zapisana)', run_itn($id, '500.00', 1) === 'CONFIRMED');
$o = load_order($id);
check('B: platnosc zapisana, stan wysylki blad, 1 proba', $o['status'] === 'paid' && $o['mailStatus'] === 'blad' && $o['mailProby'] === 1);
check('B: alarm zapisany w zamowieniu (widoczny w panelu)', is_array($o['alarm'] ?? null) && $o['alarm']['mail'] === 'blad');
$przed = count(all_mails($tmp));
check('B: powtorzony ITN, mail dziala -> CONFIRMED', run_itn($id, '500.00', 0) === 'CONFIRMED');
$o = load_order($id);
check('B: bon wyslany przy drugiej probie', $o['mailStatus'] === 'wyslany' && $o['mailProby'] === 2);
check('B: mail do wlasciciela o platnosci nie powtorzony (tylko bon + kopia)', count(all_mails($tmp)) - $przed === 2);
cleanup($id); reset_mails($tmp);

// C. Limit automatycznych prob (5) -> potem automat nie probuje
$id = 'BON-TEST-C-' . bin2hex(random_bytes(3)); new_order($id, $buyer);
for ($i = 0; $i < 7; $i++) run_itn($id, '500.00', 1);
$o = load_order($id);
check('C: po 7 ITN tylko 5 prob wysylki, stan blad', $o['mailProby'] === 5 && $o['mailStatus'] === 'blad');
cleanup($id); reset_mails($tmp);

// G. Przerwana wysylka (stan "wysylam") -> automat nie wysyla drugi raz, stan do sprawdzenia
$id = 'BON-TEST-G-' . bin2hex(random_bytes(3)); new_order($id, $buyer);
$o = load_order($id); $o['status'] = 'paid'; $o['validUntil'] = '10.12.2027'; $o['mailStatus'] = 'wysylam'; $o['mailProby'] = 1;
save_order_checked($id, $o);
check('G: ITN po przerwanej wysylce -> CONFIRMED', run_itn($id, '500.00') === 'CONFIRMED');
check('G: zero maili do kupujacego, stan do-sprawdzenia', buyer_mails($tmp, $buyer) === 0 && load_order($id)['mailStatus'] === 'do-sprawdzenia');
cleanup($id); reset_mails($tmp);

// H. Zla waluta
$id = 'BON-TEST-H-' . bin2hex(random_bytes(3)); new_order($id, $buyer);
check('H: waluta EUR -> NOTCONFIRMED, zamowienie pending', run_itn($id, '500.00', 0, 0, false, 'EUR') === 'NOTCONFIRMED' && load_order($id)['status'] === 'pending');
cleanup($id); reset_mails($tmp);

// I. FAILURE ze zla kwota nie zmienia stanu
$id = 'BON-TEST-I-' . bin2hex(random_bytes(3)); new_order($id, $buyer);
check('I: FAILURE z obca kwota -> NOTCONFIRMED, dalej pending', run_itn($id, '1.00', 0, 0, false, 'PLN', 'FAILURE') === 'NOTCONFIRMED' && load_order($id)['status'] === 'pending');
check('I: FAILURE z wlasciwa kwota -> CONFIRMED, failed', run_itn($id, '500.00', 0, 0, false, 'PLN', 'FAILURE') === 'CONFIRMED' && load_order($id)['status'] === 'failed');
cleanup($id); reset_mails($tmp);

// J. Uniewazniony bon nie jest wysylany
$id = 'BON-TEST-J-' . bin2hex(random_bytes(3)); new_order($id, $buyer);
$o = load_order($id); $o['status'] = 'paid'; $o['validUntil'] = '10.12.2027'; $o['mailStatus'] = 'blad'; $o['voucherStatus'] = 'uniewazniony';
save_order_checked($id, $o);
run_itn($id, '500.00');
check('J: uniewazniony bon - zero maili', buyer_mails($tmp, $buyer) === 0);
cleanup($id); reset_mails($tmp);

// K. Katalog zamowien tylko do odczytu: znacznika nie da sie zapisac -> bon nie wychodzi, stan na dysku bez "wysylam"
$id = 'BON-TEST-K-' . bin2hex(random_bytes(3)); new_order($id, $buyer);
$o = load_order($id); $o['status'] = 'paid'; $o['validUntil'] = '10.12.2027'; save_order_checked($id, $o);
chmod(ORDERS_DIR, 0555);
$wynikK = run_itn($id, 'deliver');
chmod(ORDERS_DIR, 0755);
$o = load_order($id);
check('K: brak zapisu znacznika -> NOTSENT, zero maili do kupujacego', $wynikK === 'NOTSENT' && buyer_mails($tmp, $buyer) === 0);
check('K: stan na dysku zostaje oczekuje (strona powrotu i ITN ponowia)', ($o['mailStatus'] ?? '') === 'oczekuje');
check('K: po odblokowaniu kolejna proba wysyla bon', run_itn($id, 'deliver') === 'SENT' && buyer_mails($tmp, $buyer) === 1);
cleanup($id); reset_mails($tmp);

// L. Panel: "Wyslij ponownie" przy bonie juz wyslanym wysyla naprawde, automat nie
$id = 'BON-TEST-L-' . bin2hex(random_bytes(3)); new_order($id, $buyer);
run_itn($id, '500.00'); reset_mails($tmp);
check('L: automat przy stanie wyslany nie wysyla', run_itn($id, 'deliver') === 'SENT' && buyer_mails($tmp, $buyer) === 0);
check('L: panel przy stanie wyslany wysyla bon jeszcze raz', run_itn($id, 'resend') === 'SENT' && buyer_mails($tmp, $buyer) === 1);
$o = load_order($id);
check('L: po ponownej wysylce stan wyslany, 2 proby', $o['mailStatus'] === 'wyslany' && $o['mailProby'] === 2);
cleanup($id); reset_mails($tmp);

// D. Dwa rownolegle ITN (wysylka trwa 2 s) -> jeden bon
$id = 'BON-TEST-D-' . bin2hex(random_bytes(3)); new_order($id, $buyer);
$p1 = run_itn($id, '500.00', 0, 2, true); $p2 = run_itn($id, '500.00', 0, 2, true);
$r1 = trim(stream_get_contents($p1[1][1])); $r2 = trim(stream_get_contents($p2[1][1])); proc_close($p1[0]); proc_close($p2[0]);
check('D: oba ITN -> CONFIRMED', $r1 === 'CONFIRMED' && $r2 === 'CONFIRMED');
check('D: dokladnie jeden mail do kupujacego', buyer_mails($tmp, $buyer) === 1);
cleanup($id); reset_mails($tmp);

// E. Zla kwota
$id = 'BON-TEST-E-' . bin2hex(random_bytes(3)); new_order($id, $buyer);
check('E: zla kwota -> NOTCONFIRMED', run_itn($id, '1.00') === 'NOTCONFIRMED');
check('E: zamowienie dalej pending, bez maili', load_order($id)['status'] === 'pending' && count(all_mails($tmp)) === 0);
cleanup($id); reset_mails($tmp);

// F. Zapis atomowy: niezapisywalny katalog -> false
check('F: save_order_checked zwraca true przy udanym zapisie', save_order_checked('BON-TEST-F', ['a' => 1]) && load_order('BON-TEST-F') === ['a' => 1]);
cleanup('BON-TEST-F');

@unlink($fake); @rmdir($tmp);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
