<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

/**
 * Minimaler SMTP-Server nur für die Tests (nimmt eine Nachricht an und schreibt sie in eine Datei).
 * Aufruf: php fake_smtp.php <port> <ausgabedatei>
 */
if (PHP_SAPI !== 'cli') {
    exit;
}

$port = (int)($argv[1] ?? 0);
$out = (string)($argv[2] ?? '');
$server = @stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $errstr);
if ($server === false || $out === '') {
    fwrite(STDERR, "Start nicht möglich: $errstr\n");
    exit(1);
}

$record = ['auth' => null, 'from' => null, 'to' => null, 'data' => null];
$deadline = time() + 25;

while (time() < $deadline) {
    $conn = @stream_socket_accept($server, 2);
    if ($conn === false) {
        continue;
    }
    stream_set_timeout($conn, 5);
    fwrite($conn, "220 fake ESMTP\r\n");
    $inData = false;
    $data = '';

    while (($line = fgets($conn)) !== false) {
        if ($inData) {
            if ($line === ".\r\n") {
                $inData = false;
                $record['data'] = $data;
                fwrite($conn, "250 queued\r\n");
                continue;
            }
            if (str_starts_with($line, '..')) {
                $line = substr($line, 1);   // Punkte am Zeilenanfang wieder entdoppeln
            }
            $data .= $line;
            continue;
        }

        switch (strtoupper(substr($line, 0, 4))) {
            case 'EHLO':
                fwrite($conn, "250-fake\r\n250-AUTH PLAIN LOGIN\r\n250 8BITMIME\r\n");
                break;
            case 'AUTH':
                $parts = preg_split('/\s+/', trim($line));
                $record['auth'] = base64_decode((string)($parts[2] ?? ''));
                fwrite($conn, "235 ok\r\n");
                break;
            case 'MAIL':
                $record['from'] = trim($line);
                fwrite($conn, "250 ok\r\n");
                break;
            case 'RCPT':
                $record['to'] = trim($line);
                fwrite($conn, "250 ok\r\n");
                break;
            case 'DATA':
                $inData = true;
                fwrite($conn, "354 go ahead\r\n");
                break;
            case 'QUIT':
                fwrite($conn, "221 bye\r\n");
                break 2;
            default:
                fwrite($conn, "500 unknown\r\n");
        }
    }
    fclose($conn);

    if ($record['data'] !== null) {
        file_put_contents($out, json_encode($record));
        break;
    }
}
