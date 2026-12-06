<?php
/**
 * Rodapé institucional comum.
 * Variável opcional: $scripts (lista de arquivos JS em assets/js)
 */
declare(strict_types=1);

$scripts = $scripts ?? [];
$contatoEmail = (string) config('contato.email');
$contatoTelefone = (string) config('contato.telefone');
if (!empty($areaAdmin) && !empty($_SESSION['admin'])): ?>
        </main>
        <footer class="rodape-painel">
            <span>© <?= date('Y') ?> <?= e(config('app.instituicao')) ?> · <?= e(config('app.nome')) ?></span>
            <a href="<?= e(url('privacidade.php')) ?>" target="_blank" rel="noopener">Privacidade (LGPD)</a>
        </footer>
    </div>
</div>
<script src="<?= e(asset('vendor/sweetalert2/sweetalert2.min.js')) ?>" defer></script>
<?php foreach ($scripts as $s): ?>
<script src="<?= e(asset('js/' . $s)) ?>"<?= str_ends_with($s, '.module.js') ? ' type="module"' : ' defer' ?>></script>
<?php endforeach; ?>
</body>
</html>
<?php return; endif; ?>
</main>
<footer class="rodape">
    <div class="rodape-faixa" aria-hidden="true"></div>
    <div class="container rodape-interno">
        <div class="rodape-marca">
            <img src="<?= e(asset('img/logo-sesi-branco.png')) ?>" alt="<?= e(config('app.instituicao')) ?>" width="96" height="36">
            <p>Serviço Social da Indústria<br><?= e(config('app.nome')) ?></p>
        </div>
        <div class="rodape-links">
            <strong>Atendimento</strong>
            <a href="<?= e(url('suporte.php')) ?>">Solicitar suporte</a>
            <a href="<?= e(url('acompanhar.php')) ?>">Acompanhar solicitação</a>
            <?php if ($contatoEmail !== ''): ?><a href="mailto:<?= e($contatoEmail) ?>"><?= e($contatoEmail) ?></a><?php endif; ?>
            <?php if ($contatoTelefone !== ''): ?><span><?= e($contatoTelefone) ?></span><?php endif; ?>
        </div>
        <div class="rodape-links">
            <strong>Privacidade</strong>
            <a href="<?= e(url('privacidade.php')) ?>">Política de Privacidade (LGPD)</a>
            <span>Seus dados são usados apenas para emissão e atendimento.</span>
        </div>
        <p class="rodape-copy">© <?= date('Y') ?> <?= e(config('app.instituicao')) ?>. Todos os direitos reservados.</p>
    </div>
</footer>
<?php foreach ($scripts as $s): ?>
<script src="<?= e(asset('js/' . $s)) ?>"<?= str_ends_with($s, '.module.js') ? ' type="module"' : ' defer' ?>></script>
<?php endforeach; ?>
</body>
</html>
