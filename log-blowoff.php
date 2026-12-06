<?php
// Appends one line per blow-off warning to logs/blowoff-warnings.log, to compare against Jay's recaps.
header('Content-Type: application/json');

$data   = json_decode(file_get_contents('php://input'), true);
$symbol = strtoupper(trim($data['symbol'] ?? ''));
$level  = (($data['level'] ?? '') === 'modal') ? 'modal' : 'flag';
$text   = trim((string) ($data['text'] ?? ''));

if (!preg_match('/^[A-Z0-9.]{1,10}$/', $symbol) || $text === '') {
    echo json_encode(['ok' => false]);
    exit;
}

$text = preg_replace('/[\r\n\t]+/', ' ', substr($text, 0, 500));
$now  = new DateTime('now', new DateTimeZone('America/New_York'));
$line = $now->format('Y-m-d H:i') . " ET\t" . $symbol . "\t" . $level . "\t" . $text . "\n";

$ok = @file_put_contents(__DIR__ . '/logs/blowoff-warnings.log', $line, FILE_APPEND | LOCK_EX) !== false;
echo json_encode(['ok' => $ok]);