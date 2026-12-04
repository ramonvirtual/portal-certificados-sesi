<?php
/**
 * Minha senha: troca da senha do administrador logado (obrigatória no primeiro acesso do administrador padrão).
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$admin = exigir_admin();
$erro = null;

if (metodo_post()) {
    exigir_csrf();
    $atual = (string) ($_POST['senha_atual'] ?? '');
    $nova = (string) ($_POST['senha_nova'] ?? '');
    $conf = (string) ($_POST['senha_confirmacao'] ?? '');
    if (!admin_confere_senha((int) $admin['id'], $atual)) {
        $erro = 'A senha atual não confere.';
        auditar('senha_troca_falhou', 'Senha atual incorreta');
    } elseif ($atual === $nova) {
        $erro = 'A nova senha deve ser diferente da atual.';
    } else {
        $erro = senha_problema($nova, $conf);
    }
    if ($erro === null) {
        db()->prepare('UPDATE administradores SET senha_hash = ?, trocar_senha = 0 WHERE id = ?')
            ->execute([password_hash($nova, PASSWORD_DEFAULT), $admin['id']]);
        $_SESSION['admin']['trocar_senha'] = false;
        session_regenerate_id(true);
        auditar('senha_trocada', 'Senha do próprio usuário alterada');
        flash('sucesso', 'Senha alterada com sucesso.');
        redirecionar(url('admin/dashboard.php'));
    }
}

$titulo = 'Minha senha';
$areaAdmin = true;
$scripts = ['admin.js'];
require BASE_PATH . '/includes/header.php';
?>
<div class="cabecalho-pagina">
    <div>
        <h1><i class="fa-solid fa-key titulo-icone" aria-hidden="true"></i>Minha senha</h1>
        <p><?= !empty($admin['trocar_senha']) ? 'Você entrou com uma senha provisória. Defina sua senha pessoal para liberar o painel.' : 'Altere a senha de acesso ao painel.' ?></p>
    </div>
</div>

<div class="grade-2">
    <section class="card">
        <?php if ($erro): ?>
            <div class="alerta alerta-erro" role="alert"><span class="alerta-icone" aria-hidden="true"><i class="fa-solid fa-xmark"></i></span><p><?= e($erro) ?></p></div>
        <?php endif; ?>
        <form method="post" autocomplete="off">
            <?= csrf_campo() ?>
            <div class="campo">
                <label for="senha_atual">Senha atual</label>
                <input type="password" id="senha_atual" name="senha_atual" required autocomplete="current-password">
            </div>
            <div class="campo">
                <label for="senha_nova">Nova senha</label>
                <input type="password" id="senha_nova" name="senha_nova" required minlength="10" autocomplete="new-password">
                <p class="ajuda">Pelo menos 10 caracteres, com letras e números.</p>
            </div>
            <div class="campo">
                <label for="senha_confirmacao">Confirme a nova senha</label>
                <input type="password" id="senha_confirmacao" name="senha_confirmacao" required minlength="10" autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-primario"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span>Salvar nova senha</span></button>
        </form>
    </section>
    <section class="card dica-card">
        <h2><i class="fa-solid fa-shield-halved titulo-icone" aria-hidden="true"></i>Boas práticas</h2>
        <ul class="lista-dicas">
            <li>Use uma senha só sua, que você não usa em outros sites.</li>
            <li>Cada pessoa da equipe deve ter o próprio acesso, em <strong>Sistema › Administradores</strong>.</li>
            <li>Depois de criar os acessos da equipe, <strong>desative o administrador padrão</strong> (admin@sesi.local).</li>
        </ul>
    </section>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
