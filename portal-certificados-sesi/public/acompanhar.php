<?php
/**
 * Acompanhamento da solicitação de suporte pelo participante.
 * Acesso: link do e-mail (protocolo + token) ou protocolo + e-mail informado.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

$protocolo = suporte_normalizar_protocolo((string) ($_GET['p'] ?? $_POST['protocolo'] ?? ''));
$erroAcesso = '';
$erroResposta = '';
$aviso = '';

// Link do e-mail: valida o token e remove-o da barra de endereço.
if (!metodo_post() && isset($_GET['t'])) {
    if (suporte_entrar_por_token($protocolo, (string) $_GET['t'])) {
        redirecionar(url('acompanhar.php') . '?p=' . rawurlencode($protocolo));
    }
    $erroAcesso = 'Este link expirou ou não é válido. Informe o protocolo e o e-mail para acessar.';
}

if (metodo_post()) {
    exigir_csrf();
    $acao = (string) ($_POST['acao'] ?? '');
    if ($acao === 'entrar') {
        $r = suporte_entrar_por_email($protocolo, mb_substr((string) ($_POST['email'] ?? ''), 0, 254));
        if (is_array($r)) {
            redirecionar(url('acompanhar.php') . '?p=' . rawurlencode($r['protocolo']));
        }
        $erroAcesso = $r;
    } elseif ($acao === 'responder') {
        $chamado = suporte_chamado_da_sessao($protocolo);
        if (!$chamado) {
            $erroAcesso = 'Sua sessão expirou. Informe novamente o protocolo e o e-mail.';
        } else {
            try {
                suporte_responder_participante($chamado, (string) ($_POST['mensagem'] ?? ''), $_FILES['anexos'] ?? null);
                $_SESSION['suporte_aviso'] = 'Mensagem enviada. A equipe foi avisada.';
                redirecionar(url('acompanhar.php') . '?p=' . rawurlencode($protocolo) . '#conversa');
            } catch (ValidacaoException $e) {
                $erroResposta = $e->erros['anexos'] ?? $e->erros['mensagem'] ?? $e->getMessage();
            }
        }
    }
}

$chamado = $protocolo !== '' ? suporte_chamado_da_sessao($protocolo) : null;
$mensagens = $chamado ? suporte_mensagens((int) $chamado['id']) : [];
$anexos = $chamado ? suporte_anexos_do_chamado((int) $chamado['id']) : [];
$novo = $chamado && ($_SESSION['suporte_novo'] ?? '') === $chamado['protocolo'];
unset($_SESSION['suporte_novo']);
$aviso = (string) ($_SESSION['suporte_aviso'] ?? '');
unset($_SESSION['suporte_aviso']);

$titulo = 'Acompanhar solicitação';
$scripts = ['app.js', 'admin.js'];
require BASE_PATH . '/includes/header.php';
?>
<section class="hero hero-compacto">
    <div class="container estreito-medio">
        <span class="hero-selo">Atendimento ao participante</span>
        <h1><?= $chamado ? 'Solicitação ' . e($chamado['protocolo']) : 'Acompanhar solicitação' ?></h1>
        <p class="subtitulo"><?= $chamado ? 'Veja a situação e as respostas da equipe.' : 'Informe o protocolo e o e-mail usados na solicitação.' ?></p>
    </div>
</section>

<div class="container estreito-medio">
<?php if (!$chamado): ?>
    <section class="card card-elevado card-sobreposto card-acesso">
        <?php if ($erroAcesso): ?>
            <div class="alerta alerta-erro" role="alert"><span class="alerta-icone" aria-hidden="true">!</span><p><?= e($erroAcesso) ?></p></div>
        <?php endif; ?>
        <form method="post" novalidate data-carregando>
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="entrar">
            <div class="campo">
                <label for="protocolo">Número do protocolo</label>
                <input type="text" id="protocolo" name="protocolo" value="<?= e($protocolo) ?>" placeholder="SUP-<?= date('Y') ?>-000000" maxlength="20" required autocomplete="off" class="input-protocolo">
            </div>
            <div class="campo">
                <label for="email">E-mail informado na solicitação</label>
                <input type="email" id="email" name="email" required autocomplete="email" maxlength="254">
            </div>
            <button type="submit" class="btn btn-primario btn-bloco">
                <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <span>Acompanhar</span>
            </button>
        </form>
        <p class="texto-suave texto-pequeno espaco-topo">Ainda não abriu uma solicitação? <a href="<?= e(url('suporte.php')) ?>">Solicitar suporte</a></p>
    </section>
<?php else: ?>
    <section class="card card-elevado card-sobreposto">
        <?php if ($novo): ?>
            <div class="sucesso-destaque" role="status">
                <div class="sucesso-icone" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m5 12 5 5 9-10"/></svg></div>
                <h2>Solicitação enviada!</h2>
                <p>Guarde o seu protocolo. Também enviamos uma confirmação para <strong><?= e(email_mascarar($chamado['email'])) ?></strong>.</p>
                <p class="protocolo-grande"><?= e($chamado['protocolo']) ?></p>
            </div>
        <?php endif; ?>
        <?php if ($aviso): ?>
            <div class="alerta alerta-sucesso" role="status"><span class="alerta-icone" aria-hidden="true">✓</span><p><?= e($aviso) ?></p></div>
        <?php endif; ?>

        <div class="resumo-chamado">
            <div><span>Protocolo</span><strong class="mono"><?= e($chamado['protocolo']) ?></strong></div>
            <div><span>Assunto</span><strong><?= e(SUPORTE_ASSUNTOS[$chamado['assunto']] ?? $chamado['assunto']) ?></strong></div>
            <div><span>Aberta em</span><strong><?= e(data_hora_br($chamado['created_at'])) ?></strong></div>
            <div><span>Situação</span><strong><span class="selo <?= suporte_status_classe($chamado['status']) ?>"><?= e(SUPORTE_STATUS[$chamado['status']]) ?></span></strong></div>
        </div>

        <ol class="etapas-status" aria-label="Andamento">
            <?php
            $ordem = ['aberto' => 1, 'em_andamento' => 2, 'respondido' => 3, 'resolvido' => 4];
            $atual = $ordem[$chamado['status']] ?? 1;
            foreach (['Recebida', 'Em análise', 'Respondida', 'Concluída'] as $i => $rot): ?>
                <li class="<?= ($i + 1) <= $atual ? 'feito' : '' ?>"><span></span><?= e($rot) ?></li>
            <?php endforeach; ?>
        </ol>

        <h2 id="conversa" class="titulo-secao">Conversa</h2>
        <div class="conversa">
            <?php foreach ($mensagens as $m): ?>
                <article class="mensagem mensagem-<?= e($m['autor']) ?>">
                    <header>
                        <strong><?= $m['autor'] === 'equipe' ? 'Equipe ' . e(config('app.instituicao')) : e($chamado['nome']) ?></strong>
                        <time><?= e(data_hora_br($m['created_at'])) ?></time>
                    </header>
                    <p><?= nl2br(e($m['mensagem'])) ?></p>
                    <?= suporte_anexos_html($anexos[(int) $m['id']] ?? []) ?>
                </article>
            <?php endforeach; ?>
        </div>

        <form method="post" class="form-resposta" enctype="multipart/form-data" novalidate data-carregando>
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="responder">
            <input type="hidden" name="protocolo" value="<?= e($chamado['protocolo']) ?>">
            <div class="campo">
                <label for="mensagem"><?= $chamado['status'] === 'resolvido' ? 'Ainda precisa de ajuda? Escreva para reabrir' : 'Enviar nova mensagem' ?></label>
                <textarea id="mensagem" name="mensagem" rows="3" maxlength="3000" required<?= $erroResposta ? ' aria-invalid="true"' : '' ?>></textarea>
                <?php if ($erroResposta): ?><p class="erro-campo"><?= e($erroResposta) ?></p><?php endif; ?>
            </div>
            <?= suporte_campo_anexos('anexos') ?>
            <button type="submit" class="btn btn-primario">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/></svg>
                <span>Enviar mensagem</span>
            </button>
        </form>
    </section>
    <p class="centro espaco-topo"><a class="btn btn-claro" href="<?= e(url('')) ?>">Voltar à consulta de certificados</a></p>
<?php endif; ?>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
