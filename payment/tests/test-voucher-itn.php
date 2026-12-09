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
function run_itn(string $id, string $amount, int $exit = 0, int $sleep = 0, bool $bg = false) {
    global $fake;
    $cmd = 'FAKE_EXIT=' . $exit . ' FAKE_SLEEP=' . $sleep . ' ' . escapeshellarg(PHP_BINARY)
         . ' -d sendmail_path=' . escapeshellarg($fake) . ' ' . escapeshellarg(__DIR__ . '/itn-helper.php')
         . ' ' . escapeshellarg($id) . ' ' . escapeshellarg($amount);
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
$przed = count(all_mails($tmp));
check('A: powtorzony ITN -> CONFIRMED', run_itn($id, '500.00') === 'CONFIRMED');
check('A: powtorzony ITN nie wysyla nic', count(all_mails($tmp)) === $przed);
cleanup($id); reset_mails($tmp);

// B. Awaria maila -> NOTCONFIRMED, potem ponowienie
$id = 'BON-TEST-B-' . bin2hex(random_bytes(3)); new_order($id, $buyer);
check('B: mail nie wychodzi -> NOTCONFIRMED (Autopay ponowi)', run_itn($id, '500.00', 1) === 'NOTCONFIRMED');
$o = load_order($id);
check('B: platnosc zapisana mimo bledu maila', $o['status'] === 'paid' && $o['mailStatus'] === 'blad-ponowie' && $o['mailProby'] === 1);
$adminPrzed = count(all_mails($tmp));
check('B: kolejny ITN, mail dziala -> CONFIRMED', run_itn($id, '500.00', 0) === 'CONFIRMED');
$o = load_order($id);
check('B: mail wyslany przy drugiej probie', $o['mailStatus'] === 'wyslany' && $o['mailProby'] === 2);
check('B: mail do wlasciciela o platnosci nie powtorzony (tylko bon + kopia)', count(all_mails($tmp)) - $adminPrzed === 2);
cleanup($id); reset_mails($tmp);

// C. Limit prob -> CONFIRMED + alarm
$id = 'BON-TEST-C-' . bin2hex(random_bytes(3)); new_order($id, $buyer);
$wyn = [];
for ($i = 0; $i < 10; $i++) $wyn[] = run_itn($id, '500.00', 1);
$o = load_order($id);
check('C: 9 x NOTCONFIRMED, 10. CONFIRMED', count(array_filter(array_slice($wyn, 0, 9), fn($w) => $w === 'NOTCONFIRMED')) === 9 && $wyn[9] === 'CONFIRMED');
check('C: stan blad-reczna po 10 probach', $o['mailStatus'] === 'blad-reczna' && $o['mailProby'] === 10);
check('C: 11. ITN nie probuje juz wysylac', run_itn($id, '500.00', 1) === 'CONFIRMED' && load_order($id)['mailProby'] === 10);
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
