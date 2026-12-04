<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

$titulo = 'Política de Privacidade';
$controlador = (string) config('lgpd.controlador');
$encNome = (string) config('lgpd.encarregado_nome');
$encEmail = (string) config('lgpd.encarregado_email');
$retencao = (int) config('lgpd.retencao_dias');
require BASE_PATH . '/includes/header.php';
?>
<div class="container estreito">
    <article class="card texto-longo">
        <h1>Política de Privacidade</h1>
        <p>Esta política explica como o <?= e($controlador) ?> trata dados pessoais no <?= e(config('app.nome')) ?>, em conformidade com a Lei nº 13.709/2018 (Lei Geral de Proteção de Dados — LGPD).</p>

        <h2>1. Dados tratados</h2>
        <ul>
            <li><strong>Dados de cadastro do participante:</strong> nome, CPF, e-mail, matrícula, curso, empresa, carga horária e datas do curso — recebidos da equipe organizadora para emissão do certificado.</li>
            <li><strong>Dados informados na consulta:</strong> CPF ou e-mail, usados apenas para localizar o certificado. Não guardamos o CPF ou e-mail digitado no registro de consultas.</li>
            <li><strong>Registros de acesso:</strong> data, hora, tipo de consulta, resultado e endereço IP, para segurança e prevenção de fraudes.</li>
        </ul>

        <h2>2. Finalidade e base legal</h2>
        <p>Os dados são usados exclusivamente para permitir que o próprio participante consulte, visualize e baixe seu certificado, e para proteger o portal contra acessos indevidos. As bases legais são a execução de contrato ou de procedimentos relacionados à participação no curso (art. 7º, V), o legítimo interesse na segurança do serviço (art. 7º, IX) e o cumprimento de obrigação legal de guarda de registros de acesso (art. 7º, II, c/c Marco Civil da Internet).</p>

        <h2>3. Confirmação de identidade</h2>
        <p>Para impedir que terceiros obtenham certificados de outras pessoas, o documento só é liberado depois da confirmação de um código temporário enviado ao e-mail cadastrado. O código vale por <?= (int) config('consulta.codigo_validade_min') ?> minutos e é de uso único.</p>

        <h2>3.1 Solicitações de suporte</h2>
        <p>Ao pedir ajuda pela área de suporte, tratamos nome, e-mail e, se informados, CPF, telefone e dados do curso, apenas para responder à sua solicitação. Você acompanha a conversa pelo número do protocolo.</p>

        <h2>4. Armazenamento e compartilhamento</h2>
        <p>Os arquivos dos certificados ficam em pasta privada no servidor do SESI, fora da área pública do site, e só são entregues pelo portal após a confirmação de identidade. Não há links públicos para os arquivos. Os dados não são vendidos nem compartilhados com terceiros para outras finalidades.</p>

        <h2>5. Retenção</h2>
        <p>Endereços IP dos registros de consulta são anonimizados após <?= $retencao ?> dias. Códigos de verificação expirados são excluídos automaticamente. Os dados do certificado são mantidos enquanto o documento precisar estar disponível ao participante.</p>

        <h2>6. Cookies</h2>
        <p>Usamos apenas um cookie de sessão estritamente necessário, que expira ao fechar o navegador. Não usamos cookies de publicidade nem ferramentas de rastreamento de terceiros.</p>

        <h2>7. Seus direitos</h2>
        <p>Você pode solicitar confirmação de tratamento, acesso, correção, anonimização, eliminação, informações sobre compartilhamento e revisão de decisões, nos termos do art. 18 da LGPD.</p>

        <h2>8. Contato do Encarregado (DPO)</h2>
        <p>
            <?php if ($encNome !== '' || $encEmail !== ''): ?>
                <?= e($encNome) ?><?= ($encNome !== '' && $encEmail !== '') ? ' — ' : '' ?>
                <?php if ($encEmail !== ''): ?><a href="mailto:<?= e($encEmail) ?>"><?= e($encEmail) ?></a><?php endif; ?>
            <?php else: ?>
                Entre em contato pelos canais oficiais do <?= e($controlador) ?>.
            <?php endif; ?>
        </p>
        <p><a class="btn btn-claro" href="<?= e(url('')) ?>">Voltar à consulta</a></p>
    </article>
</div>
<?php require BASE_PATH . '/includes/footer.php'; ?>
