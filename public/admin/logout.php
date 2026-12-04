<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

if (!metodo_post()) {
    redirecionar(url('admin/dashboard.php'));
}
exigir_csrf();
if (admin_logado()) {
    auditar('logout', 'Logout realizado');
}
admin_sair();
flash('sucesso', 'Você saiu do painel.');
redirecionar(url('admin/login.php'));
