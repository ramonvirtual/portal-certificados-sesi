<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

redirecionar(url(admin_logado() ? 'admin/dashboard.php' : 'admin/login.php'));
