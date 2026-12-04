<?php
/**
 * Conexão PDO com MySQL 8 (prepared statements reais, exceções, utf8mb4).
 */
declare(strict_types=1);

final class BancoIndisponivelException extends RuntimeException
{
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = config('db');
    if ($cfg['socket'] !== '') {
        $dsn = sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $cfg['socket'], $cfg['name']);
    } else {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['host'], $cfg['port'], $cfg['name']);
    }

    try {
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
            PDO::ATTR_TIMEOUT            => 5,
        ]);
        $pdo->exec("SET time_zone = '" . (new DateTime('now', new DateTimeZone(config('app.timezone'))))->format('P') . "'");
    } catch (PDOException $e) {
        // Nunca propagar detalhes (host, usuário) para a interface.
        registrar_log('erro', 'Falha de conexão com o MySQL: ' . $e->getMessage());
        throw new BancoIndisponivelException('Banco de dados indisponível.', 0, $e);
    }

    return $pdo;
}
