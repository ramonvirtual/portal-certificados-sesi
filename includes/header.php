<?php
/**
 * Cabeçalho comum.
 * Variáveis opcionais: $titulo (string), $areaAdmin (bool), $classeBody (string)
 */
declare(strict_types=1);

$titulo = $titulo ?? config('app.nome');
$areaAdmin = $areaAdmin ?? false;
$classeBody = $classeBody ?? '';
$adminAtual = $areaAdmin ? ($_SESSION['admin'] ?? null) : null;
$logoUrl = (string) config('app.logo_url') ?: asset('img/logo-sesi.png');
$paginaAtual = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$suportePendentes = $adminAtual ? suporte_pendentes() : 0;
$ativo = static fn (string ...$pgs) => in_array($paginaAtual, $pgs, true) ? 'aria-current="page"' : '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="robots" content="<?= $areaAdmin || !empty($naoIndexar) ? 'noindex, nofollow' : 'index, follow' ?>">
    <meta name="description" content="Consulte e faça o download do seu certificado <?= e(config('app.instituicao')) ?>.">
    <meta name="theme-color" content="#0f4194">
    <title><?= e($titulo) ?> · <?= e(config('app.instituicao')) ?></title>
    <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('vendor/fontawesome/css/fontawesome.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/fontawesome/css/solid.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/fontawesome/css/regular.min.css')) ?>">
    <?php if ($areaAdmin): ?><link rel="stylesheet" href="<?= e(asset('vendor/sweetalert2/sweetalert2.min.css')) ?>"><?php endif; ?>
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<?php if ($areaAdmin && $adminAtual):
    $iniciais = mb_strtoupper(implode('', array_map(static fn ($p) => mb_substr($p, 0, 1), array_slice(preg_split('/\s+/', trim((string) $adminAtual['nome'])) ?: ['A'], 0, 2))));
    $item = static function (string $href, string $icone, string $rotulo, array $paginas, int $contador = 0) use ($ativo): string {
        return '<a href="' . e(url($href)) . '" ' . $ativo(...$paginas) . '><i class="fa-solid ' . $icone . '" aria-hidden="true"></i><span>' . e($rotulo) . '</span>'
            . ($contador ? '<span class="contador" aria-label="' . $contador . ' pendentes">' . $contador . '</span>' : '') . '</a>';
    };
?>
<body class="<?= e(trim('area-admin layout-painel ' . $classeBody)) ?>">
<a class="pular-conteudo" href="#conteudo">Pular para o conteúdo</a>
<div class="painel" id="painel">
    <aside class="lateral" id="menu-lateral" aria-label="Menu administrativo">
        <a class="lateral-marca" href="<?= e(url('admin/dashboard.php')) ?>" aria-label="Painel — início">
            <img src="<?= e(asset('img/logo-sesi-branco.png')) ?>" alt="<?= e(config('app.instituicao')) ?>" width="92" height="34">
            <span><strong>Certificados</strong><small>Área administrativa</small></span>
        </a>
        <nav class="lateral-nav">
            <p class="lateral-grupo">Visão geral</p>
            <?= $item('admin/dashboard.php', 'fa-gauge-high', 'Painel', ['dashboard.php']) ?>
            <p class="lateral-grupo">Alunos</p>
            <?= $item('admin/certificados.php', 'fa-user-graduate', 'Alunos e certificados', ['certificados.php', 'editar.php']) ?>
            <?= $item('admin/importar.php', 'fa-file-csv', 'Importar planilha', ['importar.php']) ?>
            <p class="lateral-grupo">Emissão</p>
            <?= $item('admin/emissao.php', 'fa-paper-plane', 'Gerar e enviar', ['emissao.php', 'tarefa.php']) ?>
            <?= $item('admin/modelos.php', 'fa-palette', 'Modelos de certificado', ['modelos.php']) ?>
            <?= $item('admin/cursos.php', 'fa-book-open', 'Cursos e conteúdos', ['cursos.php']) ?>
            <?= $item('admin/validacao.php', 'fa-shield-halved', 'Validação de certificados', ['validacao.php']) ?>
            <?= $item('admin/sincronizar.php', 'fa-arrows-rotate', 'Sincronizar pasta', ['sincronizar.php']) ?>
            <p class="lateral-grupo">Atendimento</p>
            <?= $item('admin/suporte.php', 'fa-headset', 'Suporte', ['suporte.php'], $suportePendentes) ?>
            <p class="lateral-grupo">Sistema</p>
            <?= $item('admin/configuracoes.php', 'fa-gear', 'Configurações', ['configuracoes.php']) ?>
            <?= $item('admin/administradores.php', 'fa-user-shield', 'Administradores', ['administradores.php']) ?>
        </nav>
        <div class="lateral-usuario">
            <span class="avatar" aria-hidden="true"><?= e($iniciais) ?></span>
            <span class="lateral-usuario-info"><strong><?= e($adminAtual['nome']) ?></strong><small><?= e($adminAtual['email']) ?></small></span>
            <a class="lateral-sair" href="<?= e(url('admin/senha.php')) ?>" title="Minha senha" aria-label="Minha senha"><i class="fa-solid fa-key" aria-hidden="true"></i></a>
            <form method="post" action="<?= e(url('admin/logout.php')) ?>" data-confirmar="Deseja sair da área administrativa?" data-confirmar-ok="Sair">
                <?= csrf_campo() ?>
                <button type="submit" class="lateral-sair" title="Sair" aria-label="Sair"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i></button>
            </form>
        </div>
    </aside>
    <div class="lateral-fundo" data-fechar-menu hidden></div>
    <div class="painel-principal">
        <header class="barra-topo">
            <button type="button" class="topo-menu" data-abrir-menu aria-controls="menu-lateral" aria-expanded="false" aria-label="Abrir menu"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>
            <p class="topo-trilha"><span>Área administrativa</span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i><strong><?= e($titulo) ?></strong></p>
            <div class="topo-acoes">
                <a class="topo-icone" href="<?= e(url('admin/suporte.php')) ?>" title="Suporte<?= $suportePendentes ? ' — ' . $suportePendentes . ' pendente(s)' : '' ?>" aria-label="Suporte">
                    <i class="fa-regular fa-bell" aria-hidden="true"></i><?php if ($suportePendentes): ?><span class="ponto" aria-hidden="true"></span><?php endif; ?>
                </a>
                <a class="btn btn-claro btn-pequeno" href="<?= e(url('')) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i><span>Ver portal</span></a>
            </div>
        </header>
        <main id="conteudo" class="conteudo-admin" tabindex="-1">
    <?php foreach (flash_consumir() as $f): ?>
        <div class="alerta alerta-<?= e($f['tipo']) ?>" data-flash="<?= e($f['tipo']) ?>" role="<?= $f['tipo'] === 'erro' ? 'alert' : 'status' ?>"><span class="alerta-icone" aria-hidden="true"><i class="fa-solid <?= ['sucesso' => 'fa-check', 'erro' => 'fa-xmark', 'aviso' => 'fa-exclamation'][$f['tipo']] ?? 'fa-info' ?>"></i></span><p><?= e($f['mensagem']) ?></p></div>
    <?php endforeach; ?>
<?php return; endif; ?>
<body class="<?= e(trim(($areaAdmin ? 'area-admin ' : 'area-publica ') . $classeBody)) ?>">
<a class="pular-conteudo" href="#conteudo">Pular para o conteúdo</a>
<header class="topo">
    <div class="container topo-interno">
        <a class="marca" href="<?= e(url($areaAdmin && $adminAtual ? 'admin/dashboard.php' : '')) ?>" aria-label="<?= e(config('app.instituicao')) ?> — início">
            <img src="<?= e($logoUrl) ?>" alt="<?= e(config('app.instituicao')) ?>" class="marca-logo" width="118" height="44">
            <span class="marca-divisor" aria-hidden="true"></span>
            <span class="marca-texto"><strong>Certificados</strong><span><?= $areaAdmin ? 'Área administrativa' : 'Portal do participante' ?></span></span>
        </a>
        <?php if ($areaAdmin && $adminAtual): ?>
            <nav class="menu" aria-label="Menu administrativo">
                <a href="<?= e(url('admin/dashboard.php')) ?>" <?= $ativo('dashboard.php') ?>>Painel</a>
                <a href="<?= e(url('admin/certificados.php')) ?>" <?= $ativo('certificados.php') ?>>Certificados</a>
                <a href="<?= e(url('admin/emissao.php')) ?>" <?= $ativo('emissao.php', 'modelos.php', 'tarefa.php') ?>>Emissão</a>
                <a href="<?= e(url('admin/suporte.php')) ?>" <?= $ativo('suporte.php') ?>>Suporte<?php if ($suportePendentes): ?><span class="contador" aria-label="<?= $suportePendentes ?> pendentes"><?= $suportePendentes ?></span><?php endif; ?></a>
                <a href="<?= e(url('admin/sincronizar.php')) ?>" <?= $ativo('sincronizar.php') ?>>Sincronização</a>
                <a href="<?= e(url('admin/importar.php')) ?>" <?= $ativo('importar.php') ?>>Importar CSV</a>
                <form method="post" action="<?= e(url('admin/logout.php')) ?>" class="form-sair">
                    <?= csrf_campo() ?>
                    <button type="submit" class="link-botao menu-sair" title="Sair (<?= e($adminAtual['email']) ?>)">Sair</button>
                </form>
            </nav>
        <?php elseif (!$areaAdmin): ?>
            <nav class="menu" aria-label="Menu principal">
                <a href="<?= e(url('')) ?>" <?= $ativo('index.php', 'visualizar.php') ?>>Consultar certificado</a>
                <a href="<?= e(url('acompanhar.php')) ?>" <?= $ativo('acompanhar.php') ?>>Acompanhar solicitação</a>
                <a href="<?= e(url('validar.php')) ?>" <?= $ativo('validar.php') ?>>Validar certificado</a>
                <a href="<?= e(url('suporte.php')) ?>" class="menu-destaque" <?= $ativo('suporte.php') ?>>
                    <i class="fa-solid fa-headset" aria-hidden="true"></i>
                    Suporte
                </a>
            </nav>
        <?php endif; ?>
    </div>
</header>
<main id="conteudo" class="<?= $areaAdmin ? 'container conteudo-admin' : '' ?>" tabindex="-1">
<?php if ($areaAdmin): ?>
    <?php foreach (flash_consumir() as $f): ?>
        <div class="alerta alerta-<?= e($f['tipo']) ?>" role="<?= $f['tipo'] === 'erro' ? 'alert' : 'status' ?>"><span class="alerta-icone" aria-hidden="true"><?= $f['tipo'] === 'sucesso' ? '✓' : ($f['tipo'] === 'erro' ? '!' : 'i') ?></span><p><?= e($f['mensagem']) ?></p></div>
    <?php endforeach; ?>
<?php endif; ?>
