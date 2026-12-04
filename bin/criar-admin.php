<?php
/**
 * Cadastra (ou redefine a senha de) um administrador do painel.
 * Uso: php bin/criar-admin.php "Nome Completo" email@dominio.org.br
 * A senha é digitada de forma oculta (mínimo 10 caracteres).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/includes/bootstrap.php';

$nome = trim((string) ($argv[1] ?? ''));
$email = email_normalizar((string) ($argv[2] ?? ''));
if ($nome === '' || !email_valido($email)) {
    fwrite(STDERR, "Uso: php bin/criar-admin.php \"Nome Completo\" email@dominio.org.br\n");
    exit(1);
}

function ler_senha(string $rotulo): string
{
    $senha = getenv('ADMIN_SENHA');
    if ($senha !== false && $senha !== '') {
        return $senha; // útil em automações; prefira a digitação interativa
    }
    fwrite(STDOUT, $rotulo);
    $tty = stripos(PHP_OS_FAMILY, 'Windows') === false && posix_isatty_safe();
    if ($tty) {
        shell_exec('stty -echo');
    }
    $valor = rtrim((string) fgets(STDIN), "\r\n");
    if ($tty) {
        shell_exec('stty echo');
        fwrite(STDOUT, PHP_EOL);
    }
    return $valor;
}

function posix_isatty_safe(): bool
{
    return function_exists('posix_isatty') ? @posix_isatty(STDIN) : true;
}

$senha = ler_senha('Senha (mín. 10 caracteres): ');
if (mb_strlen($senha) < 10) {
    fwrite(STDERR, "Senha muito curta. Use pelo menos 10 caracteres.\n");
    exit(1);
}
if (getenv('ADMIN_SENHA') === false && ler_senha('Confirme a senha: ') !== $senha) {
    fwrite(STDERR, "As senhas não conferem.\n");
    exit(1);
}

$hash = password_hash($senha, PASSWORD_DEFAULT);
$st = db()->prepare('INSERT INTO administradores (nome, email, senha_hash, ativo) VALUES (?, ?, ?, 1)
                     ON DUPLICATE KEY UPDATE nome = VALUES(nome), senha_hash = VALUES(senha_hash), ativo = 1');
$st->execute([$nome, $email, $hash]);
echo ($st->rowCount() === 1 ? 'Administrador criado: ' : 'Administrador atualizado: ') . $email . PHP_EOL;
