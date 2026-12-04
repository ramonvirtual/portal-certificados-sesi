<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

if (admin_logado()) {
    redirecionar(url('admin/dashboard.php'));
}

$erro = null;
$email = '';
if (metodo_post()) {
    exigir_csrf();
    $email = mb_substr((string) ($_POST['email'] ?? ''), 0, 255);
    $senha = mb_substr((string) ($_POST['senha'] ?? ''), 0, 1024);
    if ($email === '' || $senha === '') {
        $erro = 'Informe e-mail e senha.';
    } else {
        $r = admin_autenticar($email, $senha);
        if ($r === true) {
            redirecionar(url('admin/dashboard.php'));
        }
        $erro = $r;
    }
}

$titulo = 'Acesso administrativo';
$areaAdmin = true;
$classeBody = 'pagina-login';
require BASE_PATH . '/includes/header.php';
?>
<div class="container">
    <section class="card card-login">
        <div class="etapa-icone" aria-hidden="true">
            <svg viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
        </div>
        <h1>Área administrativa</h1>
        <?php if ($erro): ?>
            <div class="alerta alerta-erro" role="alert"><span class="alerta-icone" aria-hidden="true">!</span><p><?= e($erro) ?></p></div>
        <?php endif; ?>
        <form method="post" autocomplete="on">
            <?= csrf_campo() ?>
            <div class="campo">
                <label for="email">E-mail</label>
                <input type="email" id="email" name="email" value="<?= e($email) ?>" required autocomplete="username" autofocus>
            </div>
            <div class="campo">
                <label for="senha">Senha</label>
                <input type="password" id="senha" name="senha" required autocomplete="current-password">
            </div>
            <button type="submit" class="btn btn-primario btn-bloco"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i><span>Entrar</span></button>
        </form>
        <p class="texto-suave texto-pequeno espaco-topo"><a href="<?= e(url('')) ?>">Voltar ao portal</a></p>
    </section>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
