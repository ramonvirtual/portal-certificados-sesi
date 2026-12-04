<?php
/**
 * Endpoint JSON da consulta pública.
 * Ações (POST): buscar | verificar | reenviar | resultado | encerrar
 */
declare(strict_types=1);

const RESPOSTA_JSON = true;
require dirname(__DIR__) . '/includes/bootstrap.php';

if (!metodo_post()) {
    header('Allow: POST');
    resposta_json(['ok' => false, 'mensagem' => 'Método não permitido.'], 405);
}
if (!csrf_valido() || !origem_valida()) {
    resposta_json(['ok' => false, 'recarregar' => true, 'mensagem' => 'Sua sessão expirou. Recarregue a página e tente novamente.'], 419);
}

$acao = (string) ($_POST['acao'] ?? '');

switch ($acao) {
    case 'buscar':
        $tipo = (string) ($_POST['tipo'] ?? '');
        $valor = mb_substr((string) ($_POST['valor'] ?? ''), 0, 254);
        [$status, $dados, $tarefa] = consulta_iniciar($tipo, $valor);
        responder_e_continuar($status, $dados, $tarefa);

    case 'reenviar':
        [$status, $dados, $tarefa] = consulta_reenviar();
        responder_e_continuar($status, $dados, $tarefa);

    case 'verificar':
        [$status, $dados] = consulta_verificar(mb_substr((string) ($_POST['codigo'] ?? ''), 0, 20));
        resposta_json($dados, $status);

    case 'resultado':
        resposta_json(consulta_resultado());

    case 'encerrar':
        consulta_encerrar();
        resposta_json(['ok' => true, 'etapa' => 'busca', 'csrf' => csrf_token()]);

    default:
        resposta_json(['ok' => false, 'mensagem' => 'Ação inválida.'], 400);
}
