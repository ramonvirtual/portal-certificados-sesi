<?php
/**
 * Administradores do painel: cadastrar, redefinir senha, ativar/desativar.
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
$admin = exigir_admin();
$pdo = db();
$erros = [];
$v = ['nome' => '', 'email' => ''];

if (metodo_post()) {
    exigir_csrf();
    $acao = (string) ($_POST['acao'] ?? '');
    $alvo = (int) ($_POST['id'] ?? 0);
    try {
        if ($acao === 'criar') {
            $v['nome'] = trim(mb_substr((string) ($_POST['nome'] ?? ''), 0, 150));
            $v['email'] = email_normalizar((string) ($_POST['email'] ?? ''));
            $senha = (string) ($_POST['senha'] ?? '');
            if (mb_strlen($v['nome']) < 3) {
                $erros['nome'] = 'Informe o nome completo.';
            }
            if (!email_valido($v['email'])) {
                $erros['email'] = 'Informe um e-mail válido.';
            } else {
                $st = $pdo->prepare('SELECT COUNT(*) FROM administradores WHERE email = ?');
                $st->execute([$v['email']]);
                if ((int) $st->fetchColumn() > 0) {
                    $erros['email'] = 'Já existe um administrador com este e-mail.';
                }
            }
            if ($p = senha_problema($senha)) {
                $erros['senha'] = $p;
            }
            if (!$erros) {
                $pdo->prepare('INSERT INTO administradores (nome, email, senha_hash, ativo, trocar_senha) VALUES (?, ?, ?, 1, ?)')
                    ->execute([$v['nome'], $v['email'], password_hash($senha, PASSWORD_DEFAULT), !empty($_POST['trocar']) ? 1 : 0]);
                auditar('admin_criado', 'Administrador ' . email_mascarar($v['email']) . ' cadastrado');
                flash('sucesso', "Administrador {$v['nome']} cadastrado." . (!empty($_POST['trocar']) ? ' Ele vai definir a própria senha no primeiro acesso.' : ''));
                redirecionar(url('admin/administradores.php'));
            }
        }
        if ($acao === 'redefinir' && $alvo) {
            $senha = (string) ($_POST['senha'] ?? '');
            if ($p = senha_problema($senha)) {
                throw new ValidacaoException(['senha' => $p]);
            }
            $pdo->prepare('UPDATE administradores SET senha_hash = ?, trocar_senha = 1 WHERE id = ?')->execute([password_hash($senha, PASSWORD_DEFAULT), $alvo]);
            auditar('admin_senha_redefinida', "Senha do administrador #{$alvo} redefinida");
            flash('sucesso', 'Senha provisória definida. A pessoa deverá trocá-la no próximo acesso.');
            redirecionar(url('admin/administradores.php'));
        }
        if ($acao === 'alternar' && $alvo) {
            if ($alvo === (int) $admin['id']) {
                throw new ValidacaoException(['id' => 'Você não pode desativar o seu próprio acesso.']);
            }
            $st = $pdo->prepare('SELECT ativo FROM administradores WHERE id = ?');
            $st->execute([$alvo]);
            $ativo = $st->fetchColumn();
            if ($ativo === false) {
                throw new ValidacaoException(['id' => 'Administrador não encontrado.']);
            }
            if ((int) $ativo === 1 && (int) $pdo->query('SELECT COUNT(*) FROM administradores WHERE ativo = 1')->fetchColumn() <= 1) {
                throw new ValidacaoException(['id' => 'É preciso manter pelo menos um administrador ativo.']);
            }
            $pdo->prepare('UPDATE administradores SET ativo = 1 - ativo WHERE id = ?')->execute([$alvo]);
            auditar('admin_' . ((int) $ativo === 1 ? 'desativado' : 'ativado'), "Administrador #{$alvo}");
            flash('sucesso', (int) $ativo === 1 ? 'Acesso desativado.' : 'Acesso reativado.');
            redirecionar(url('admin/administradores.php'));
        }
    } catch (ValidacaoException $e) {
        flash('aviso', implode(' ', $e->erros));
        redirecionar(url('admin/administradores.php'));
    }
}

$lista = $pdo->query('SELECT id, nome, email, ativo, trocar_senha, ultimo_login, created_at FROM administradores ORDER BY ativo DESC, nome')->fetchAll();
$padraoAtivo = (bool) array_filter($lista, static fn ($a) => $a['email'] === 'admin@sesi.local' && (int) $a['ativo'] === 1);

$titulo = 'Administradores';
$areaAdmin = true;
$scripts = ['admin.js'];
require BASE_PATH . '/includes/header.php';
?>
<div class="cabecalho-pagina">
    <div>
        <h1><i class="fa-solid fa-user-shield titulo-icone" aria-hidden="true"></i>Administradores</h1>
        <p>Quem pode acessar o painel. Cada pessoa da equipe deve ter o próprio acesso.</p>
    </div>
</div>

<?php if ($padraoAtivo && count($lista) > 1): ?>
    <div class="alerta alerta-aviso" role="status"><span class="alerta-icone" aria-hidden="true"><i class="fa-solid fa-exclamation"></i></span>
        <p>O <strong>administrador padrão</strong> (admin@sesi.local) ainda está ativo. Depois de conferir que os acessos da equipe funcionam, desative-o.</p></div>
<?php endif; ?>

<div class="grade-admins">
    <section class="card">
        <div class="card-cabecalho"><h2><i class="fa-solid fa-users" aria-hidden="true"></i>Acessos cadastrados</h2><span class="texto-pequeno"><?= count($lista) ?> no total</span></div>
        <ul class="lista-admins">
            <?php foreach ($lista as $a):
                $eu = (int) $a['id'] === (int) $admin['id'];
                $ini = mb_strtoupper(implode('', array_map(static fn ($p) => mb_substr($p, 0, 1), array_slice(preg_split('/\s+/', trim($a['nome'])) ?: ['A'], 0, 2)))); ?>
                <li class="<?= (int) $a['ativo'] ? '' : 'inativo' ?>">
                    <span class="avatar <?= (int) $a['ativo'] ? '' : 'cinza' ?>" aria-hidden="true"><?= e($ini) ?></span>
                    <div class="admin-info">
                        <strong><?= e($a['nome']) ?><?= $eu ? ' <span class="selo selo-info">você</span>' : '' ?></strong>
                        <span><?= e($a['email']) ?></span>
                        <small>
                            <?= (int) $a['ativo'] ? '<span class="selo selo-ok">Ativo</span>' : '<span class="selo selo-inativo">Desativado</span>' ?>
                            <?= (int) $a['trocar_senha'] ? '<span class="selo selo-pendente">Senha provisória</span>' : '' ?>
                            Último acesso: <?= $a['ultimo_login'] ? e(data_hora_br($a['ultimo_login'])) : 'nunca' ?>
                        </small>
                    </div>
                    <div class="admin-acoes">
                        <details class="menu-acao">
                            <summary class="btn btn-claro btn-pequeno"><i class="fa-solid fa-key" aria-hidden="true"></i><span>Nova senha</span></summary>
                            <form method="post" class="menu-acao-corpo">
                                <?= csrf_campo() ?><input type="hidden" name="acao" value="redefinir"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                <label for="s<?= (int) $a['id'] ?>">Senha provisória para <?= e(explode(' ', $a['nome'])[0]) ?></label>
                                <input type="text" id="s<?= (int) $a['id'] ?>" name="senha" minlength="10" required autocomplete="off">
                                <button type="submit" class="btn btn-primario btn-pequeno"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span>Definir</span></button>
                            </form>
                        </details>
                        <?php if (!$eu): ?>
                            <form method="post" data-confirmar="<?= (int) $a['ativo'] ? 'Desativar o acesso de ' . e($a['nome']) . '?' : 'Reativar o acesso de ' . e($a['nome']) . '?' ?>">
                                <?= csrf_campo() ?><input type="hidden" name="acao" value="alternar"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                <button type="submit" class="btn btn-pequeno <?= (int) $a['ativo'] ? 'btn-perigo' : 'btn-secundario' ?>"><i class="fa-solid fa-power-off" aria-hidden="true"></i><span><?= (int) $a['ativo'] ? 'Desativar' : 'Reativar' ?></span></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="card">
        <div class="card-cabecalho"><h2><i class="fa-solid fa-user-plus" aria-hidden="true"></i>Novo administrador</h2></div>
        <form method="post" autocomplete="off">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="criar">
            <div class="campo">
                <label for="nome">Nome completo</label>
                <input type="text" id="nome" name="nome" value="<?= e($v['nome']) ?>" maxlength="150" required<?= isset($erros['nome']) ? ' aria-invalid="true"' : '' ?>>
                <?php if (isset($erros['nome'])): ?><p class="erro-campo"><?= e($erros['nome']) ?></p><?php endif; ?>
            </div>
            <div class="campo">
                <label for="email">E-mail (login)</label>
                <input type="email" id="email" name="email" value="<?= e($v['email']) ?>" maxlength="254" required<?= isset($erros['email']) ? ' aria-invalid="true"' : '' ?>>
                <?php if (isset($erros['email'])): ?><p class="erro-campo"><?= e($erros['email']) ?></p><?php endif; ?>
            </div>
            <div class="campo">
                <label for="senha">Senha provisória</label>
                <input type="text" id="senha" name="senha" minlength="10" required autocomplete="off"<?= isset($erros['senha']) ? ' aria-invalid="true"' : '' ?>>
                <?php if (isset($erros['senha'])): ?><p class="erro-campo"><?= e($erros['senha']) ?></p><?php endif; ?>
                <p class="ajuda">Pelo menos 10 caracteres, com letras e números. Passe-a à pessoa por um canal seguro.</p>
            </div>
            <label class="check-inline espaco-baixo"><input type="checkbox" name="trocar" value="1" checked> Exigir que a pessoa troque a senha no primeiro acesso</label>
            <button type="submit" class="btn btn-destaque btn-bloco"><i class="fa-solid fa-user-plus" aria-hidden="true"></i><span>Cadastrar administrador</span></button>
        </form>
    </section>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
