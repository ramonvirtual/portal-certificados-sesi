<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

$titulo = 'Portal de Consulta de Certificados';
$scripts = ['app.js'];
$temSessao = isset($_SESSION['consulta']) && $_SESSION['consulta']['expira'] > time();
$temDesafio = isset($_SESSION['desafio']);
$validade = (int) config('consulta.codigo_validade_min');

require BASE_PATH . '/includes/header.php';
?>
<section class="hero">
    <div class="container estreito">
        <span class="hero-selo">
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5z"/><path d="m9 12 2 2 4-4"/></svg>
            Ambiente seguro · confirmação por e-mail
        </span>
        <h1>Portal de Consulta de Certificados</h1>
        <p class="subtitulo">Consulte e faça o download do seu certificado.</p>
    </div>
</section>

<div class="container estreito">
    <section class="card card-consulta" id="app"
             data-estado="<?= $temSessao ? 'resultado' : ($temDesafio ? 'codigo' : 'busca') ?>"
             data-endpoint="<?= e(url('consultar.php')) ?>"
             data-visualizar="<?= e(url('visualizar.php')) ?>"
             data-download="<?= e(url('download.php')) ?>"
             data-suporte="<?= e(url('suporte.php?assunto=nao_encontrado')) ?>"
             data-validade="<?= $validade ?>"
             data-reenvio="<?= (int) config('consulta.codigo_reenvio_seg') ?>">

        <noscript>
            <div class="alerta alerta-aviso">Para consultar seu certificado, habilite o JavaScript do navegador.</div>
        </noscript>

        <div id="alertas" aria-live="polite" aria-atomic="true"></div>

        <!-- Etapa 1: CPF ou e-mail -->
        <form id="form-busca" class="etapa" novalidate <?= ($temSessao || $temDesafio) ? 'hidden' : '' ?>>
            <fieldset class="seletor-tipo">
                <legend>Consultar por</legend>
                <label class="opcao">
                    <input type="radio" name="tipo" value="cpf" checked>
                    <span><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.6-1.4 1.7-2 3-2s2.4.6 3 2M14 10h4M14 13h3"/></svg> CPF</span>
                </label>
                <label class="opcao">
                    <input type="radio" name="tipo" value="email">
                    <span><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg> E-mail</span>
                </label>
            </fieldset>

            <div class="campo">
                <label for="valor" id="rotulo-valor">CPF do participante</label>
                <input id="valor" name="valor" type="text" inputmode="numeric" autocomplete="off"
                       placeholder="000.000.000-00" maxlength="14" required aria-describedby="ajuda-valor erro-valor">
                <p class="ajuda" id="ajuda-valor">Digite com ou sem pontuação.</p>
                <p class="erro-campo" id="erro-valor" hidden></p>
            </div>

            <button type="submit" class="btn btn-primario btn-bloco">
                <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <span>Consultar Certificado</span>
            </button>
        </form>

        <!-- Etapa 2: código de confirmação -->
        <form id="form-codigo" class="etapa" novalidate <?= ($temDesafio && !$temSessao) ? '' : 'hidden' ?>>
            <div class="etapa-icone" aria-hidden="true">
                <svg viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
            </div>
            <h2>Confirme sua identidade</h2>
            <p id="mensagem-codigo" class="texto-suave">Enviamos um código de 6 dígitos para o e-mail cadastrado.</p>
            <div class="campo">
                <label for="codigo">Código de verificação</label>
                <input id="codigo" name="codigo" type="text" inputmode="numeric" autocomplete="one-time-code"
                       pattern="\d{6}" maxlength="6" class="input-codigo" placeholder="••••••" required aria-describedby="ajuda-codigo erro-codigo">
                <p class="ajuda" id="ajuda-codigo">O código vale por <?= $validade ?> minutos. Verifique também a caixa de spam.</p>
                <p class="erro-campo" id="erro-codigo" hidden></p>
            </div>
            <button type="submit" class="btn btn-primario btn-bloco">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m5 12 5 5 9-10"/></svg>
                <span>Confirmar código</span>
            </button>
            <div class="acoes-secundarias">
                <button type="button" class="link-botao" id="btn-reenviar">Reenviar código</button>
                <button type="button" class="link-botao" data-acao="nova-consulta">Usar outro CPF ou e-mail</button>
            </div>
            <p class="ajuda-codigo">Não recebeu o código em alguns minutos?
                <a href="<?= e(url('suporte.php?assunto=codigo')) ?>">Fale com o suporte</a></p>
        </form>

        <!-- Etapa 3: resultado -->
        <section id="resultado" class="etapa" aria-labelledby="titulo-resultado" <?= $temSessao ? '' : 'hidden' ?>>
            <h2 id="titulo-resultado" class="sr-only">Resultado da consulta</h2>
            <div id="lista-certificados"></div>
            <div class="acoes-secundarias">
                <button type="button" class="link-botao" data-acao="nova-consulta">Fazer nova consulta</button>
            </div>
        </section>
    </section>

    <a class="cta-suporte" href="<?= e(url('suporte.php?assunto=nao_encontrado')) ?>">
        <span class="cta-icone" aria-hidden="true">
            <svg viewBox="0 0 24 24"><path d="M21 12a8 8 0 0 1-11.8 7L4 20l1.1-4.6A8 8 0 1 1 21 12z"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.3 2.4c-.5.2-.8.6-.8 1.1v.5M12 16.5h.01"/></svg>
        </span>
        <span class="cta-texto">
            <strong>Não encontrou seu certificado?</strong>
            <span>Envie uma solicitação para a nossa equipe e acompanhe a resposta pelo protocolo.</span>
        </span>
        <span class="cta-seta" aria-hidden="true">Solicitar suporte <svg viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
    </a>

    <ol class="passos" aria-label="Como funciona">
        <li><span class="passo-num">1</span><div><strong>Informe seus dados</strong><p>CPF ou e-mail usado na inscrição.</p></div></li>
        <li><span class="passo-num">2</span><div><strong>Confirme o código</strong><p>Enviado ao e-mail cadastrado, por segurança.</p></div></li>
        <li><span class="passo-num">3</span><div><strong>Baixe o certificado</strong><p>Visualize ou faça o download em PDF.</p></div></li>
    </ol>
</div>

<template id="tpl-certificado">
    <article class="certificado">
        <div class="certificado-icone" aria-hidden="true">
            <svg viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg>
        </div>
        <div class="certificado-dados">
            <h3 data-campo="nome"></h3>
            <dl>
                <div><dt>Curso / evento</dt><dd data-campo="curso"></dd></div>
                <div data-opcional="turma"><dt>Turma</dt><dd data-campo="turma"></dd></div>
                <div data-opcional="carga_horaria"><dt>Carga horária</dt><dd data-campo="carga_horaria"></dd></div>
                <div data-opcional="data_emissao"><dt>Data de emissão</dt><dd data-campo="data_emissao"></dd></div>
                <div data-opcional="cpf"><dt>CPF</dt><dd data-campo="cpf"></dd></div>
                <div><dt>Situação</dt><dd><span class="selo" data-campo="situacao"></span></dd></div>
            </dl>
            <div class="certificado-acoes">
                <a class="btn btn-secundario" data-link="visualizar">
                    <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                    <span>Visualizar Certificado</span>
                </a>
                <a class="btn btn-primario" data-link="download">
                    <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 3v12m0 0-5-5m5 5 5-5M4 21h16"/></svg>
                    <span>Baixar Certificado PDF</span>
                </a>
            </div>
        </div>
    </article>
</template>
<?php require BASE_PATH . '/includes/footer.php'; ?>
