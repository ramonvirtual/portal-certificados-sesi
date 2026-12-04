<?php
/**
 * Autenticação do painel administrativo.
 */
declare(strict_types=1);

function admin_logado(): ?array
{
    $a = $_SESSION['admin'] ?? null;
    if (!$a) {
        return null;
    }
    $agora = time();
    $inatividade = (int) config('admin.sessao_inativa_min') * 60;
    $maximo = (int) config('admin.sessao_max_horas') * 3600;
    if ($agora - $a['ultimo_acesso'] > $inatividade || $agora - $a['login_em'] > $maximo) {
        admin_sair();
        flash('aviso', 'Sua sessão expirou. Entre novamente.');
        return null;
    }
    $_SESSION['admin']['ultimo_acesso'] = $agora;
    return $_SESSION['admin'];
}

/** Interrompe o acesso a páginas do painel para quem não está autenticado. */
function exigir_admin(): array
{
    $admin = admin_logado();
    if ($admin === null) {
        if (!isset($_SESSION['flash'])) {
            registrar_log('aviso', 'Acesso não autorizado ao painel: ' . ($_SERVER['REQUEST_URI'] ?? '') . ' IP ' . ip_cliente());
        }
        redirecionar(url('admin/login.php'));
    }
    header('Cache-Control: no-store');
    // Senha provisória (ex.: administrador padrão): só libera o painel depois da troca.
    if (!empty($admin['trocar_senha']) && !in_array(basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')), ['senha.php', 'logout.php'], true)) {
        flash('aviso', 'Por segurança, defina uma nova senha antes de continuar.');
        redirecionar(url('admin/senha.php'));
    }
    return $admin;
}

/** Retorna true em caso de sucesso; mensagens de erro são genéricas (não revelam se o e-mail existe). */
function admin_autenticar(string $email, string $senha): bool|string
{
    $email = email_normalizar($email);
    $cfg = config('admin');
    $ip = ip_cliente();

    if (limite_atingido('login_ip', $ip, $cfg['limite_login'] * 4) || limite_atingido('login_email', $email, $cfg['limite_login'])) {
        auditar('login_bloqueado', 'Tentativas excessivas');
        return 'Muitas tentativas de acesso. Aguarde ' . $cfg['janela_login_min'] . ' minutos e tente novamente.';
    }

    try {
        $st = db()->prepare('SELECT id, nome, email, senha_hash, ativo, trocar_senha FROM administradores WHERE email = ? LIMIT 1');
    } catch (PDOException) {
        // Banco ainda sem a coluna trocar_senha (atualização pendente)
        $st = db()->prepare('SELECT id, nome, email, senha_hash, ativo, 0 AS trocar_senha FROM administradores WHERE email = ? LIMIT 1');
    }
    $st->execute([$email]);
    $adm = $st->fetch();

    // Executa password_verify mesmo sem usuário para equalizar o tempo de resposta.
    $hash = $adm['senha_hash'] ?? '$2y$10$FAbAT0SSFfXLT./baEAoVOFMzan0OkdsYBHy.rJGzog.ssWeUyCX.';
    $ok = password_verify($senha, $hash) && $adm && (int) $adm['ativo'] === 1;

    if (!$ok) {
        $janela = $cfg['janela_login_min'] * 60;
        limite_registrar('login_ip', $ip, PHP_INT_MAX, $janela);
        limite_registrar('login_email', $email, PHP_INT_MAX, $janela);
        auditar('login_falhou', 'E-mail informado: ' . email_mascarar($email));
        return 'E-mail ou senha inválidos.';
    }

    if (password_needs_rehash($adm['senha_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE administradores SET senha_hash = ? WHERE id = ?')->execute([password_hash($senha, PASSWORD_DEFAULT), $adm['id']]);
    }

    limite_zerar('login_email', $email);
    session_regenerate_id(true);
    unset($_SESSION['consulta'], $_SESSION['desafio']);
    $_SESSION['_csrf'] = token_aleatorio(32);
    $_SESSION['admin'] = [
        'id'            => (int) $adm['id'],
        'nome'          => $adm['nome'],
        'email'         => $adm['email'],
        'login_em'      => time(),
        'ultimo_acesso' => time(),
        'trocar_senha'  => (int) ($adm['trocar_senha'] ?? 0) === 1,
    ];
    db()->prepare('UPDATE administradores SET ultimo_login = NOW() WHERE id = ?')->execute([$adm['id']]);
    auditar('login', 'Login realizado');
    return true;
}

function admin_sair(): void
{
    unset($_SESSION['admin']);
    session_regenerate_id(true);
    $_SESSION['_csrf'] = token_aleatorio(32);
}

/** Regras de senha do painel. Retorna a mensagem de erro ou null. */
function senha_problema(string $senha, ?string $repeticao = null): ?string
{
    if (mb_strlen($senha) < 10) {
        return 'A senha deve ter pelo menos 10 caracteres.';
    }
    if (!preg_match('/[A-Za-z]/', $senha) || !preg_match('/\d/', $senha)) {
        return 'Use letras e números na senha.';
    }
    if (in_array(mb_strtolower($senha), ['sesiadmin@2026', 'senha12345', '1234567890', 'administrador'], true)) {
        return 'Escolha uma senha diferente da senha inicial e de senhas óbvias.';
    }
    if ($repeticao !== null && $senha !== $repeticao) {
        return 'A confirmação não confere com a nova senha.';
    }
    return null;
}

/** Confere a senha atual do administrador logado (para ações sensíveis). */
function admin_confere_senha(int $id, string $senha): bool
{
    $st = db()->prepare('SELECT senha_hash FROM administradores WHERE id = ? AND ativo = 1');
    $st->execute([$id]);
    $hash = (string) $st->fetchColumn();
    return $hash !== '' && password_verify($senha, $hash);
}
