<?php
/**
 * Solicitação de suporte pelo participante (ex.: não encontrou o certificado).
 */
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

$erros = [];
$mensagemErro = '';
$v = [
    'assunto' => (string) ($_GET['assunto'] ?? 'nao_encontrado'),
    'nome' => '', 'email' => '', 'cpf' => '', 'telefone' => '', 'curso' => '', 'data_curso' => '', 'mensagem' => '', 'consentimento' => '',
];

if (metodo_post()) {
    exigir_csrf();
    foreach (array_keys($v) as $k) {
        $v[$k] = mb_substr((string) ($_POST[$k] ?? ''), 0, $k === 'mensagem' ? 3000 : 255);
    }
    try {
        $r = suporte_criar($_POST, $_FILES['anexos'] ?? null);
        suporte_liberar_sessao(['id' => $r['id'], 'protocolo' => $r['protocolo']]);
        $_SESSION['suporte_novo'] = $r['protocolo'];
        redirecionar(url('acompanhar.php') . '?p=' . rawurlencode($r['protocolo']));
    } catch (ValidacaoException $e) {
        $erros = $e->erros;
        $mensagemErro = $e->getMessage();
    }
}
if (!isset(SUPORTE_ASSUNTOS[$v['assunto']])) {
    $v['assunto'] = 'nao_encontrado';
}

$campoErro = static fn (string $c) => isset($erros[$c])
    ? ' aria-invalid="true" aria-describedby="erro-' . $c . '"' : '';
$msgErro = static fn (string $c) => isset($erros[$c])
    ? '<p class="erro-campo" id="erro-' . $c . '">' . e($erros[$c]) . '</p>' : '';

$titulo = 'Solicitar suporte';
$scripts = ['app.js', 'admin.js'];
require BASE_PATH . '/includes/header.php';
?>
<section class="hero hero-compacto">
    <div class="container estreito-medio">
        <span class="hero-selo">Atendimento ao participante</span>
        <h1>Precisa de ajuda com seu certificado?</h1>
        <p class="subtitulo">Envie sua solicitação. Você receberá um protocolo por e-mail e poderá acompanhar a resposta da nossa equipe por aqui.</p>
    </div>
</section>

<div class="container estreito-medio">
    <section class="card card-elevado card-sobreposto">
        <?php if ($mensagemErro): ?>
            <div class="alerta alerta-erro" role="alert"><span class="alerta-icone" aria-hidden="true">!</span><p><?= e($mensagemErro) ?></p></div>
        <?php endif; ?>

        <form method="post" class="form-suporte" enctype="multipart/form-data" novalidate data-carregando>
            <?= csrf_campo() ?>
            <div class="campo-oculto" aria-hidden="true">
                <label for="site">Não preencha este campo</label>
                <input type="text" id="site" name="site" tabindex="-1" autocomplete="off">
            </div>

            <fieldset>
                <legend class="legenda-secao"><span>1</span> Sobre o que você precisa de ajuda?</legend>
                <div class="grade-assuntos">
                    <?php foreach (SUPORTE_ASSUNTOS as $chave => $rotulo): ?>
                        <label class="opcao-cartao">
                            <input type="radio" name="assunto" value="<?= e($chave) ?>" <?= $v['assunto'] === $chave ? 'checked' : '' ?> required>
                            <span><?= e($rotulo) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <?= $msgErro('assunto') ?>
            </fieldset>

            <fieldset>
                <legend class="legenda-secao"><span>2</span> Seus dados</legend>
                <div class="grade-campos">
                    <div class="campo campo-largo">
                        <label for="nome">Nome completo <span class="obrigatorio">*</span></label>
                        <input type="text" id="nome" name="nome" value="<?= e($v['nome']) ?>" maxlength="150" autocomplete="name" required<?= $campoErro('nome') ?>>
                        <?= $msgErro('nome') ?>
                    </div>
                    <div class="campo">
                        <label for="email">E-mail para resposta <span class="obrigatorio">*</span></label>
                        <input type="email" id="email" name="email" value="<?= e($v['email']) ?>" maxlength="254" autocomplete="email" required<?= $campoErro('email') ?>>
                        <?= $msgErro('email') ?>
                    </div>
                    <div class="campo">
                        <label for="cpf">CPF <span class="opcional">(recomendado)</span></label>
                        <input type="text" id="cpf" name="cpf" value="<?= e($v['cpf']) ?>" inputmode="numeric" maxlength="14" placeholder="000.000.000-00" data-mascara="cpf"<?= $campoErro('cpf') ?>>
                        <?= $msgErro('cpf') ?>
                    </div>
                    <div class="campo">
                        <label for="telefone">Telefone / WhatsApp <span class="opcional">(opcional)</span></label>
                        <input type="text" id="telefone" name="telefone" value="<?= e($v['telefone']) ?>" inputmode="tel" maxlength="15" placeholder="(71) 90000-0000" data-mascara="telefone"<?= $campoErro('telefone') ?>>
                        <?= $msgErro('telefone') ?>
                    </div>
                </div>
            </fieldset>

            <fieldset>
                <legend class="legenda-secao"><span>3</span> Curso e mensagem</legend>
                <div class="grade-campos">
                    <div class="campo">
                        <label for="curso">Curso ou evento</label>
                        <input type="text" id="curso" name="curso" value="<?= e($v['curso']) ?>" maxlength="255" placeholder="Ex.: Prevenção e Combate ao Assédio"<?= $campoErro('curso') ?>>
                        <?= $msgErro('curso') ?>
                    </div>
                    <div class="campo">
                        <label for="data_curso">Data ou período do curso</label>
                        <input type="text" id="data_curso" name="data_curso" value="<?= e($v['data_curso']) ?>" maxlength="60" placeholder="Ex.: 25/11/2026">
                    </div>
                    <div class="campo campo-largo">
                        <label for="mensagem">Mensagem <span class="obrigatorio">*</span></label>
                        <textarea id="mensagem" name="mensagem" rows="5" maxlength="3000" required data-contador
                                  placeholder="Conte o que aconteceu. Ex.: consultei com meu CPF e e-mail, mas não recebi o código."<?= $campoErro('mensagem') ?>><?= e($v['mensagem']) ?></textarea>
                        <p class="ajuda"><span data-contador-de="mensagem">0</span>/3000 caracteres</p>
                        <?= $msgErro('mensagem') ?>
                    </div>
                    <div class="campo-largo">
                        <?= suporte_campo_anexos('anexos', $erros) ?>
                        <p class="ajuda">Ex.: comprovante de inscrição, lista de presença ou o certificado com dados incorretos.</p>
                    </div>
                </div>
            </fieldset>

            <label class="consentimento">
                <input type="checkbox" name="consentimento" value="1" <?= $v['consentimento'] ? 'checked' : '' ?> required<?= $campoErro('consentimento') ?>>
                <span>Autorizo o uso destes dados exclusivamente para atendimento desta solicitação, conforme a
                    <a href="<?= e(url('privacidade.php')) ?>" target="_blank" rel="noopener">Política de Privacidade</a>.</span>
            </label>
            <?= $msgErro('consentimento') ?>

            <button type="submit" class="btn btn-destaque btn-bloco btn-grande">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/></svg>
                <span>Enviar solicitação</span>
            </button>
            <p class="texto-suave texto-pequeno espaco-topo">Já tem um protocolo? <a href="<?= e(url('acompanhar.php')) ?>">Acompanhe sua solicitação</a>.</p>
        </form>
    </section>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
