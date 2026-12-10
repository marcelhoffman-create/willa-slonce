<?php
// TYMCZASOWY test poczty - usunac zaraz po uzyciu
header('Content-Type: text/plain; charset=utf-8');
$znak = preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['z'] ?? 'x'));
$h = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: Willa Slonce <noreply@willaslonce.pl>\r\n";
$ok1 = mail('marcelhoffman@gmail.com', 'Test poczty Willa ' . $znak . ' A', '<p>Test A (From noreply)</p>', $h);
$ok2 = mail('marcelhoffman@gmail.com', 'Test poczty Willa ' . $znak . ' B', '<p>Test B (bez From)</p>', "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n");
echo "A=", var_export($ok1, true), " B=", var_export($ok2, true), "\n";
