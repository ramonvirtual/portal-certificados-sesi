<?php
/**
 * Servidor SMTP de captura para testes: aceita mensagens e grava em tests/tmp/mail/*.eml.
 * Uso: php tests/smtp-sink.php 2525 /caminho/para/pasta
 */
declare(strict_types=1);

$porta = (int) ($argv[1] ?? 2525);
$dir = $argv[2] ?? __DIR__ . '/tmp/mail';
@mkdir($dir, 0777, true);

$srv = stream_socket_server("tcp://127.0.0.1:{$porta}", $errno, $errstr);
if (!$srv) {
    fwrite(STDERR, "Falha: {$errstr}\n");
    exit(1);
}
while ($c = @stream_socket_accept($srv, -1)) {
    fwrite($c, "220 sink ESMTP\r\n");
    $dados = '';
    $emData = false;
    $rcpt = '';
    while (($l = fgets($c)) !== false) {
        if ($emData) {
            if (rtrim($l, "\r\n") === '.') {
                $emData = false;
                file_put_contents($dir . '/' . microtime(true) . '-' . preg_replace('/[^a-z0-9@.]/i', '_', $rcpt) . '.eml', $dados);
                $dados = '';
                fwrite($c, "250 OK queued\r\n");
                continue;
            }
            $dados .= $l;
            continue;
        }
        $cmd = strtoupper(substr(trim($l), 0, 4));
        if ($cmd === 'EHLO' || $cmd === 'HELO') {
            fwrite($c, "250-sink\r\n250 AUTH LOGIN\r\n");
        } elseif ($cmd === 'AUTH') {
            fwrite($c, "334 VXNlcm5hbWU6\r\n");
            fgets($c);
            fwrite($c, "334 UGFzc3dvcmQ6\r\n");
            fgets($c);
            fwrite($c, "235 Authentication successful\r\n");
        } elseif ($cmd === 'MAIL') {
            fwrite($c, "250 OK\r\n");
        } elseif ($cmd === 'RCPT') {
            preg_match('/<([^>]+)>/', $l, $m);
            $rcpt = $m[1] ?? '';
            fwrite($c, "250 OK\r\n");
        } elseif ($cmd === 'DATA') {
            $emData = true;
            fwrite($c, "354 End data with <CR><LF>.<CR><LF>\r\n");
        } elseif ($cmd === 'QUIT') {
            fwrite($c, "221 Bye\r\n");
            break;
        } else {
            fwrite($c, "250 OK\r\n");
        }
    }
    fclose($c);
}
