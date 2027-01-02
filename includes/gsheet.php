<?php

function gsheet_config(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }

    $local = [];
    $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'db.local.php';
    if (is_file($path)) {
        $loaded = require $path;
        if (is_array($loaded)) {
            $local = $loaded;
        }
    }

    $webhook = isset($local['gsheet_webhook']) && $local['gsheet_webhook'] !== ''
        ? (string)$local['gsheet_webhook']
        : (string)(getenv('GSHEET_WEBHOOK_URL') ?: '');

    $cfg = [
        'webhook' => trim($webhook),
    ];
    return $cfg;
}

function gsheet_send(array $payload): void
{
    $cfg = gsheet_config();
    $url = $cfg['webhook'];
    if ($url === '' || strpos($url, 'https://') !== 0) {
        return;
    }

    $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($body === false) {
        return;
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);
        @curl_exec($ch);
        curl_close($ch);
        return;
    }

    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => $body,
            'timeout' => 4,
            'ignore_errors' => true,
        ],
    ]);
    @file_get_contents($url, false, $ctx);
}

function sync_loan_to_gsheet(int $loanId, string $action = 'upsert', ?string $loanCodeFallback = null): void
{
    $cfg = gsheet_config();
    if ($cfg['webhook'] === '') {
        return;
    }

    if ($action === 'delete') {
        if ($loanCodeFallback !== null && $loanCodeFallback !== '') {
            gsheet_send([
                'action' => 'delete',
                'loan_code' => $loanCodeFallback,
            ]);
        }
        return;
    }

    $st = db()->prepare('
        SELECT l.*, u.name AS borrower, u.unit_kerja, d.name AS device_name, d.code AS device_code
        FROM loans l
        JOIN users u ON u.id = l.user_id
        JOIN devices d ON d.id = l.device_id
        WHERE l.id = ? LIMIT 1
    ');
    $st->execute([$loanId]);
    $r = $st->fetch();
    if (!$r) {
        return;
    }

    $returned = (($r['status'] ?? '') === 'dikembalikan');
    $waktuPinjam = fmt_date($r['borrow_date']);
    if (!empty($r['created_at'])) {
        $ts = strtotime((string)$r['created_at']);
        if ($ts) {
            $waktuPinjam .= ' ' . date('H:i', $ts) . ' WIB';
        }
    }

    $noteParts = [];
    if (!empty($r['purpose'])) {
        $noteParts[] = (string)$r['purpose'];
    }
    if (!empty($r['admin_note'])) {
        $noteParts[] = 'Catatan: ' . (string)$r['admin_note'];
    }

    gsheet_send([
        'action' => 'upsert',
        'loan_code' => (string)$r['loan_code'],
        'borrower' => (string)$r['borrower'] . ' (' . (string)$r['unit_kerja'] . ')',
        'device' => (string)$r['device_name'] . ' [' . (string)$r['device_code'] . '] - ' . (int)$r['qty'] . ' unit',
        'borrowed_at' => $waktuPinjam,
        'due_date' => fmt_date($r['due_date']),
        'return_status' => $returned ? 'Sudah Dikembalikan' : 'Belum Dikembalikan',
        'returned_at' => $returned ? fmt_date($r['return_date']) : '-',
        'note' => $noteParts ? implode(' | ', $noteParts) : '-',
    ]);
}
