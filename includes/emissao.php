<?php
/**
 * Emissão automática de certificados.
 *
 * Modelo VISUAL (funciona em qualquer hospedagem): arte do certificado como imagem de fundo (JPG, PNG ou PDF
 * convertido no navegador) + caixas de texto com campos {CAMPO}. O PDF é gerado em PHP puro (includes/pdf.php),
 * sem programas externos.
 * 4. O PDF é salvo em CERTIFICADOS_PATH/<curso>/<turma>/ e já fica vinculado ao aluno.
 * 5. O certificado pode ser enviado por e-mail (anexo + link do portal), individualmente ou por turma.
 */
declare(strict_types=1);


/** Dados do aluno disponíveis para os campos do modelo. */
const EMISSAO_DADOS = [
    'nome'                  => 'Nome completo',
    'nome_maiusculo'        => 'Nome em MAIÚSCULAS',
    'cpf'                   => 'CPF (000.000.000-00)',
    'email'                 => 'E-mail',
    'matricula'             => 'Matrícula',
    'curso'                 => 'Curso (nome por extenso)',
    'curso_codigo'          => 'Código do curso',
    'turma'                 => 'Turma',
    'empresa'               => 'Empresa',
    'polo'                  => 'Polo (ex.: Ilhéus)',
    'local'                 => 'Local / cidade da emissão (ex.: Ilhéus)',
    'conteudo_programatico' => 'Conteúdo programático do curso (um tópico por linha)',
    'instrutor'             => 'Instrutor(a) do curso — nome',
    'instrutor_cargo'       => 'Instrutor(a) — cargo (ex.: Instrutora)',
    'instrutor_titulacao'   => 'Instrutor(a) — titulação',
    'instrutor_registro'    => 'Instrutor(a) — registro (ex.: MTE 0013645/BA)',
    'carga_horaria'         => 'Carga horária (só o número)',
    'carga_horaria_texto'   => 'Carga horária (“24 horas”)',
    'dia_periodo'           => '“dia” ou “período de” (automático)',
    'periodo'               => 'Data ou período do curso (“10/11/2026 a 25/11/2026”)',
    'data_inicio'           => 'Data de início (dd/mm/aaaa)',
    'data_conclusao'        => 'Data de conclusão (dd/mm/aaaa)',
    'data_emissao'          => 'Data de emissão (dd/mm/aaaa)',
    'data_emissao_extenso'  => 'Data de emissão por extenso (“25 de novembro de 2026”)',
    'data_emissao_dia_mes'  => 'Dia e mês da emissão (“25 de novembro de”)',
    'ano_emissao'           => 'Ano da emissão (“2026”)',
];

/** Nomes de campo do Word reconhecidos automaticamente (normalizados). */
const EMISSAO_ALIASES = [
    'nome' => 'nome', 'nome_aluno' => 'nome', 'aluno' => 'nome', 'participante' => 'nome', 'nome_completo' => 'nome',
    'nome_maiusculo' => 'nome_maiusculo',
    'cpf' => 'cpf', 'email' => 'email', 'e_mail' => 'email', 'matricula' => 'matricula',
    'curso' => 'curso', 'treinamento' => 'curso', 'nome_curso' => 'curso', 'evento' => 'curso',
    'codigo_curso' => 'curso_codigo', 'cod_curso' => 'curso_codigo', 'turma' => 'turma', 'empresa' => 'empresa',
    'conteudo_programatico' => 'conteudo_programatico', 'conteudo' => 'conteudo_programatico', 'programa' => 'conteudo_programatico',
    'instrutor' => 'instrutor', 'instrutora' => 'instrutor', 'nome_instrutor' => 'instrutor', 'instrutor_nome' => 'instrutor',
    'instrutor_cargo' => 'instrutor_cargo', 'cargo_instrutor' => 'instrutor_cargo',
    'instrutor_titulacao' => 'instrutor_titulacao', 'titulacao_instrutor' => 'instrutor_titulacao',
    'instrutor_registro' => 'instrutor_registro', 'registro_instrutor' => 'instrutor_registro',
    'polo' => 'polo', 'polo_sesi' => 'polo', 'unidade' => 'polo', 'local' => 'local', 'cidade' => 'local', 'municipio' => 'local', 'local_emissao' => 'local',
    'carga_horaria' => 'carga_horaria_texto', 'ch' => 'carga_horaria_texto', 'carga' => 'carga_horaria_texto',
    'diaperiodo' => 'dia_periodo', 'dia_periodo' => 'dia_periodo',
    'data_treinamento' => 'periodo', 'periodo' => 'periodo', 'data_curso' => 'periodo', 'data' => 'periodo',
    'data_inicio' => 'data_inicio', 'data_conclusao' => 'data_conclusao', 'data_fim' => 'data_conclusao',
    'data_emissao' => 'data_emissao_dia_mes', 'emissao' => 'ano_emissao', 'ano' => 'ano_emissao',
    'data_extenso' => 'data_emissao_extenso', 'data_emissao_extenso' => 'data_emissao_extenso',
];

/** Colunas da planilha que nunca são guardadas como extras (minimização de dados — LGPD). */
const EXTRAS_PROIBIDOS = ['telefone', 'celular', 'fone', 'whatsapp', 'rg', 'endereco', 'cep', 'nascimento', 'data_nascimento',
    'sexo', 'genero', 'idade', 'nome_mae', 'mae', 'pai', 'renda', 'raca', 'cor', 'deficiencia', 'senha'];

const MESES_PT = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

final class EmissaoException extends RuntimeException
{
}

function chave_campo(string $nome): string
{
    return str_replace(' ', '_', texto_normalizar($nome));
}

/* ================================================================== */
/* Configuração e ambiente                                             */
/* ================================================================== */

function emissao_pasta_temp(): string
{
    $base = (string) config('emissao.temp');
    if ($base === '') {
        $base = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'portal-certificados-sesi';
    }
    if (!is_dir($base) && !@mkdir($base, 0750, true) && !is_dir($base)) {
        throw new EmissaoException('Não foi possível criar a pasta temporária de emissão: ' . $base);
    }
    return rtrim($base, '\\/');
}

function modelos_pasta(): string
{
    $p = rtrim((string) config('emissao.modelos_pasta'), '\\/');
    if (!is_dir($p) && !@mkdir($p, 0750, true) && !is_dir($p)) {
        throw new EmissaoException('Não foi possível criar a pasta de modelos: ' . $p);
    }
    return $p;
}

/** Diagnóstico exibido no painel. */
function emissao_diagnostico(): array
{
    return [
        'pasta'       => certificados_repositorio()->disponivel(),
        'gd'          => function_exists('imagecreatefromstring'),
        // Modelo visual: só precisa de zlib + mbstring/iconv (presentes em qualquer hospedagem PHP)
        'visual'      => function_exists('gzcompress') && function_exists('mb_convert_encoding'),
        'pronto'      => function_exists('gzcompress') && function_exists('mb_convert_encoding'),
    ];
}

/* ================================================================== */
/* Campos do modelo                                                    */
/* ================================================================== */

/** Mapeamento sugerido: campo conhecido -> dado do aluno; desconhecido -> coluna da planilha com o mesmo nome. */
function modelo_mapeamento_sugerido(array $campos): array
{
    $map = [];
    foreach ($campos as $c) {
        $k = chave_campo($c);
        $dado = EMISSAO_ALIASES[$k] ?? (isset(EMISSAO_DADOS[$k]) ? $k : null);
        $map[$k] = $dado !== null ? ['tipo' => 'dado', 'valor' => $dado] : ['tipo' => 'extra', 'valor' => $c];
    }
    return $map;
}

/* ================================================================== */
/* Dados do aluno                                                      */
/* ================================================================== */

function data_extenso(?string $ymd): string
{
    if (!$ymd) {
        return '';
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', substr($ymd, 0, 10));
    return $d ? (int) $d->format('d') . ' de ' . MESES_PT[(int) $d->format('n')] . ' de ' . $d->format('Y') : '';
}

/** Todos os dados do aluno no formato usado pelos campos do modelo. */
function emissao_dados(array $c): array
{
    $inicio = $c['data_inicio'] ?? null;
    $fim = $c['data_conclusao'] ?? null;
    $emissao = $c['data_emissao'] ?: ($fim ?: date('Y-m-d'));
    $periodo = ($inicio && $fim && $inicio !== $fim) ? data_br($inicio) . ' a ' . data_br($fim) : data_br($fim ?: $inicio);
    $ch = trim((string) ($c['carga_horaria'] ?? ''));
    $extenso = data_extenso($emissao);
    // Polo e local: colunas próprias; cadastros antigos podem tê-los nos dados extras. Um completa o outro.
    $ex = certificado_extras($c);
    $exPorChave = [];
    foreach ($ex as $kx => $vx) {
        $exPorChave[chave_campo((string) $kx)] = trim((string) $vx);
    }
    $polo = trim((string) ($c['polo'] ?? '')) ?: ($exPorChave['polo'] ?? '');
    $local = trim((string) ($c['local'] ?? '')) ?: ($exPorChave['local'] ?? '');
    $polo = $polo !== '' ? $polo : $local;
    $local = $local !== '' ? $local : $polo;
    return [
        'nome'                 => (string) $c['nome'],
        'nome_maiusculo'       => mb_strtoupper((string) $c['nome']),
        'cpf'                  => cpf_formatar($c['cpf'] ?? ''),
        'email'                => (string) ($c['email'] ?? ''),
        'matricula'            => (string) ($c['matricula'] ?? ''),
        'curso'                => (string) ($c['curso_nome'] ?? $c['curso']),
        'curso_codigo'         => (string) $c['curso'],
        'turma'                => (string) ($c['turma'] ?? ''),
        'empresa'              => (string) ($c['empresa'] ?? ''),
        'conteudo_programatico' => trim((string) ($c['curso_conteudo'] ?? '')),
        'instrutor'            => trim((string) ($c['curso_instrutor'] ?? '')),
        'instrutor_cargo'      => trim((string) ($c['curso_instrutor_cargo'] ?? '')),
        'instrutor_titulacao'  => trim((string) ($c['curso_instrutor_titulacao'] ?? '')),
        'instrutor_registro'   => trim((string) ($c['curso_instrutor_registro'] ?? '')),
        '_assinatura_instrutor' => (string) ($c['curso_instrutor_assinatura'] ?? ''),
        'polo'                 => $polo,
        'local'                => $local,
        'carga_horaria'        => $ch,
        'carga_horaria_texto'  => ctype_digit($ch) ? ($ch === '1' ? '1 hora' : (int) $ch . ' horas') : $ch,
        'dia_periodo'          => ($inicio && $fim && $inicio !== $fim) ? 'período de' : 'dia',
        'periodo'              => $periodo,
        'data_inicio'          => data_br($inicio),
        'data_conclusao'       => data_br($fim),
        'data_emissao'         => data_br($emissao),
        'data_emissao_extenso' => $extenso,
        'data_emissao_dia_mes' => trim((string) preg_replace('/\d{4}$/', '', $extenso)),
        'ano_emissao'          => substr($emissao, 0, 4),
    ];
}

function certificado_extras(array $c): array
{
    $e = json_decode((string) ($c['extras'] ?? ''), true);
    return is_array($e) ? $e : [];
}

/** Resolve o valor de um campo do modelo para um aluno, conforme o mapeamento. */
function emissao_valor(string $campo, array $mapeamento, array $dados, array $extras): string
{
    $k = chave_campo($campo);
    $m = $mapeamento[$k] ?? modelo_mapeamento_sugerido([$campo])[$k];
    return match ($m['tipo'] ?? '') {
        'dado' => (string) ($dados[$m['valor']] ?? ''),
        'fixo' => (string) ($m['valor'] ?? ''),
        'extra' => (static function () use ($m, $extras, $dados): string {
            $alvo = chave_campo((string) $m['valor']);
            foreach ($extras as $nome => $v) {
                if (chave_campo((string) $nome) === $alvo) {
                    return (string) $v;
                }
            }
            // Coluna que virou campo padrão (ex.: POLO, LOCAL): usa o dado do aluno.
            $padrao = EMISSAO_ALIASES[$alvo] ?? (isset(EMISSAO_DADOS[$alvo]) ? $alvo : null);
            return $padrao !== null ? (string) ($dados[$padrao] ?? '') : '';
        })(),
        default => '',
    };
}

/* ================================================================== */
/* Modelos (banco)                                                     */
/* ================================================================== */

function modelos_listar(): array
{
    // Somente modelos visuais: o formato Word (.docx) foi retirado do sistema.
    return db()->query("SELECT * FROM modelos_certificado WHERE tipo = 'visual' ORDER BY padrao DESC, nome")->fetchAll();
}

function modelo_buscar(int $id): ?array
{
    $st = db()->prepare("SELECT * FROM modelos_certificado WHERE id = ? AND tipo = 'visual'");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function modelo_layout(array $modelo): array
{
    $l = json_decode((string) ($modelo['layout'] ?? ''), true);
    $layout = is_array($l) ? layout_normalizar($l, modelo_fundos($modelo), modelo_imagens($modelo)) : layout_novo();
    // Modelos anteriores à validação recebem o selo (código + QR Code) na posição padrão; o editor permite mover.
    return validacao_layout_com_selo($layout);
}

/** Imagens de fundo que pertencem ao modelo (nome = prefixo do modelo + sufixo aleatório). */
function modelo_fundos(array $modelo): array
{
    $prefixo = substr((string) $modelo['arquivo'], 0, 32);
    if (!preg_match('/^[a-f0-9]{32}$/', $prefixo)) {
        return [];
    }
    return array_map('basename', glob(modelos_pasta() . DIRECTORY_SEPARATOR . $prefixo . '-*.jpg') ?: []);
}

/** Assinaturas, carimbos e selos (PNG) que pertencem ao modelo. */
function modelo_imagens(array $modelo): array
{
    $prefixo = substr((string) $modelo['arquivo'], 0, 32);
    if (!preg_match('/^[a-f0-9]{32}$/', $prefixo)) {
        return [];
    }
    return array_map('basename', glob(modelos_pasta() . DIRECTORY_SEPARATOR . $prefixo . '-*.png') ?: []);
}

/**
 * Acrescenta uma assinatura/imagem ao modelo, posicionada logo acima da linha de assinatura
 * (caixa de texto que menciona "Responsável"/"Assinatura"/"Instrutor"), ou no centro da página.
 */
function modelo_incluir_imagem(array $modelo, int $pagina, array $img, bool $removerFundo, string $rotulo): void
{
    $layout = modelo_layout($modelo);
    $pagina = max(0, min(count($layout['paginas']) - 1, $pagina));
    $prefixo = substr((string) $modelo['arquivo'], 0, 32);
    [$arquivo, $w, $h] = assinatura_salvar($img['tmp_name'], (string) $img['name'], modelos_pasta(), $prefixo, $removerFundo);
    $larg = 45.0;
    $alt = round($larg * $h / max(1, $w), 2);
    if ($alt > 22) {
        $alt = 22.0;
        $larg = round($alt * $w / max(1, $h), 2);
    }
    $x = ($layout['pagina']['largura'] - $larg) / 2;
    $y = $layout['pagina']['altura'] * 0.62;
    foreach ($layout['paginas'][$pagina]['elementos'] as $e) {
        if (($e['tipo'] ?? 'texto') === 'texto' && preg_match('/respons|assinatura|instrutor|diretor|coordena/iu', texto_normalizar($e['texto']))) {
            $x = $e['x'] + ($e['l'] - $larg) / 2;
            $y = $e['y'] - $alt - 1.5;
            // Nova assinatura do responsável substitui a assinatura padrão (não fica uma sobre a outra)
            if (preg_match('/respons/iu', texto_normalizar($e['texto']))) {
                $layout['paginas'][$pagina]['elementos'] = array_values(array_filter($layout['paginas'][$pagina]['elementos'],
                    static fn ($o) => !(($o['tipo'] ?? '') === 'imagem' && ($o['rotulo'] ?? '') === 'Assinatura do responsável técnico')));
            }
            break;
        }
    }
    array_unshift($layout['paginas'][$pagina]['elementos'], [
        'tipo' => 'imagem', 'arquivo' => $arquivo, 'x' => round($x, 2), 'y' => round(max(0, $y), 2), 'l' => $larg, 'a' => $alt,
        'rotulo' => $rotulo !== '' ? $rotulo : 'Assinatura',
    ]);
    modelo_salvar_layout($modelo, $layout, []);
}

/** PDF de um modelo visual para os dados informados. */
function modelo_visual_pdf(array $modelo, callable $valor, string $titulo, array $dados = []): string
{
    $assinatura = (string) ($dados['_assinatura_instrutor'] ?? '');
    $imagem = static function () use ($assinatura): ?string {
        return preg_match('/^curso-[a-f0-9]{16}\.png$/', $assinatura) ? modelos_pasta() . DIRECTORY_SEPARATOR . $assinatura : null;
    };
    $selo = isset($dados['_selo']) && is_array($dados['_selo']) ? $dados['_selo'] : null;
    return layout_gerar_pdf(modelo_layout($modelo), modelos_pasta(), $valor, $titulo, $imagem, $selo);
}

/** Selo de exemplo para prévias (código fictício, que não valida nenhum certificado). */
function validacao_selo_exemplo(): array
{
    return validacao_selo(validacao_prefixo() . '-' . date('Y') . '-000000000000');
}

/** Modelo para um curso: o associado ao código do curso, senão o padrão. */
function modelo_para_curso(string $curso, array $modelos): ?array
{
    $alvo = mb_strtolower(trim($curso));
    foreach ($modelos as $m) {
        $lista = array_map(static fn ($x) => mb_strtolower(trim($x)), explode(',', (string) $m['cursos']));
        if ($alvo !== '' && in_array($alvo, $lista, true)) {
            return $m;
        }
    }
    foreach ($modelos as $m) {
        if ((int) $m['padrao'] === 1) {
            return $m;
        }
    }
    return count($modelos) === 1 ? $modelos[0] : null;
}

function cursos_limpar(string $cursos): ?string
{
    $lista = array_unique(array_filter(array_map(static fn ($c) => mb_substr(trim($c), 0, 50), preg_split('/[,;\n]+/', $cursos) ?: [])));
    return $lista ? mb_substr(implode(',', $lista), 0, 500) : null;
}

/* ================================================================== */
/* Geração dos PDFs                                                    */
/* ================================================================== */

function nome_pasta_segura(string $nome, string $padrao): string
{
    $n = trim((string) preg_replace('/[<>:"\/\\\\|?*\x00-\x1F]+/u', '-', $nome));
    $n = trim(mb_substr($n, 0, 80), " .-");
    return $n !== '' ? $n : $padrao;
}

/** Caminho relativo do PDF do aluno: <curso>/<turma>/Certificado - <Nome>.pdf (sem colidir com outro aluno). */
function emissao_caminho_relativo(array $c): string
{
    $pasta = nome_pasta_segura((string) $c['curso'], 'sem-curso') . '/' . nome_pasta_segura((string) ($c['turma'] ?? ''), 'sem-turma');
    $base = 'Certificado - ' . nome_pasta_segura((string) $c['nome'], 'Participante');
    $st = db()->prepare('SELECT id FROM certificados WHERE arquivo_caminho = ? AND id <> ?');
    $caminho = $pasta . '/' . $base . '.pdf';
    $st->execute([$caminho, $c['id']]);
    if ($st->fetchColumn()) {
        $caminho = $pasta . '/' . $base . ' - ' . ($c['matricula'] ? nome_pasta_segura((string) $c['matricula'], (string) $c['id']) : $c['id']) . '.pdf';
    }
    return $caminho;
}

function certificados_para_emissao(array $ids): array
{
    if (!$ids) {
        return [];
    }
    $marc = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT c.*, COALESCE(cu.nome, c.curso) AS curso_nome, cu.conteudo_programatico AS curso_conteudo,
                                cu.instrutor_nome AS curso_instrutor, cu.instrutor_cargo AS curso_instrutor_cargo,
                                cu.instrutor_titulacao AS curso_instrutor_titulacao, cu.instrutor_registro AS curso_instrutor_registro,
                                cu.instrutor_assinatura AS curso_instrutor_assinatura
                           FROM certificados c LEFT JOIN cursos cu ON cu.codigo = c.curso WHERE c.id IN ({$marc})");
    $st->execute(array_values($ids));
    $r = [];
    foreach ($st->fetchAll() as $l) {
        $r[(int) $l['id']] = $l;
    }
    return $r;
}

/** Grava o PDF gerado na pasta <curso>/<turma>/ e vincula ao aluno. Retorna o caminho relativo. */
function emissao_gravar_pdf(string $raiz, array $aluno, int $modeloId, ?string $origem, ?string $conteudo = null): string
{
    $rel = emissao_caminho_relativo($aluno);
    $destino = $raiz . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    if (!is_dir(dirname($destino)) && !@mkdir(dirname($destino), 0750, true) && !is_dir(dirname($destino))) {
        throw new EmissaoException('Não foi possível criar a pasta ' . dirname($rel));
    }
    $ok = $conteudo !== null ? @file_put_contents($destino, $conteudo, LOCK_EX) !== false : @copy((string) $origem, $destino);
    if (!$ok) {
        throw new EmissaoException('Não foi possível gravar o PDF na pasta de certificados');
    }
    db()->prepare("UPDATE certificados SET arquivo_caminho = ?, nome_arquivo = ?, mime_type = 'application/pdf', modelo_id = ?, gerado_em = NOW() WHERE id = ?")
        ->execute([$rel, basename($rel), $modeloId, $aluno['id']]);
    db()->prepare('DELETE FROM arquivos_sem_correspondencia WHERE arquivo_caminho = ?')->execute([$rel]);
    return $rel;
}

/**
 * Gera os PDFs dos alunos informados. Retorna [id => ['status' => ok|erro|ignorado, 'mensagem' => ...]].
 * $modeloId null = modelo automático pelo curso.
 */
function gerar_certificados(array $ids, ?int $modeloId = null, bool $somenteSemPdf = false): array
{
    $res = [];
    $alunos = certificados_para_emissao($ids);
    $modelos = modelos_listar();
    $repo = certificados_repositorio();
    $raiz = rtrim((string) (realpath((string) config('certificados.pasta')) ?: ''), '\\/');
    if ($raiz === '' || !$repo->disponivel()) {
        throw new EmissaoException('A pasta de certificados (CERTIFICADOS_PATH) não está acessível.');
    }

    foreach ($ids as $id) {
        $id = (int) $id;
        $c = $alunos[$id] ?? null;
        if (!$c) {
            $res[$id] = ['status' => 'erro', 'mensagem' => 'Cadastro não encontrado'];
            continue;
        }
        if ($c['status'] !== 'ativo') {
            $res[$id] = ['status' => 'ignorado', 'mensagem' => 'Cadastro inativo'];
            continue;
        }
        if ($somenteSemPdf && $c['arquivo_caminho']) {
            $res[$id] = ['status' => 'ignorado', 'mensagem' => 'Já possui PDF'];
            continue;
        }
        if (($c['status_validacao'] ?? 'valido') === 'cancelado') {
            $res[$id] = ['status' => 'ignorado', 'mensagem' => 'Certificado cancelado (reative em Validação para emitir de novo)'];
            continue;
        }
        $modelo = $modeloId ? null : modelo_para_curso((string) $c['curso'], $modelos);
        if ($modeloId) {
            foreach ($modelos as $m) {
                if ((int) $m['id'] === $modeloId) {
                    $modelo = $m;
                }
            }
        }
        if (!$modelo) {
            $res[$id] = ['status' => 'erro', 'mensagem' => 'Nenhum modelo para o curso ' . $c['curso'] . ' (defina um modelo padrão)'];
            continue;
        }
        try {
            $mapa = json_decode((string) $modelo['mapeamento'], true) ?: [];
            $dados = emissao_dados($c);
            $extras = certificado_extras($c);
            // Validação: código único e permanente (o mesmo em toda nova geração) + QR Code no PDF
            $comSelo = (bool) validacao_config('ativa');
            if ($comSelo) {
                $dados['_selo'] = validacao_selo(validacao_garantir_codigo($id));
            }
            $pdf = modelo_visual_pdf($modelo, static fn (string $campo) => emissao_valor($campo, $mapa, $dados, $extras), 'Certificado - ' . $c['nome'], $dados);
            $res[$id] = ['status' => 'ok', 'mensagem' => emissao_gravar_pdf($raiz, $c, (int) $modelo['id'], null, $pdf)];
            // SHA-256 do arquivo final, para conferir a integridade na validação
            validacao_registrar_pdf($id, $pdf, $comSelo);
        } catch (Throwable $e) {
            $res[$id] = ['status' => 'erro', 'mensagem' => mb_substr($e->getMessage(), 0, 300)];
        }
    }
    return $res;
}

/** Aluno fictício usado nas prévias dos modelos. */
function aluno_exemplo(): array
{
    return [
        'id' => 0, 'nome' => 'Maria Clara Souza', 'cpf' => '52998224725', 'email' => 'maria.clara@exemplo.com', 'matricula' => '2026001',
        'curso' => 'SESIBA001', 'curso_nome' => 'Prevenção e Combate ao Assédio', 'turma' => '2026-11-A', 'empresa' => 'EMPRESA EXEMPLO LTDA',
        'carga_horaria' => '24', 'data_inicio' => '2026-11-10', 'data_conclusao' => '2026-11-25', 'data_emissao' => '2026-11-25', 'extras' => null,
        'polo' => 'Ilhéus', 'local' => 'Ilhéus',
        'curso_conteudo' => "Conceitos e tipos de assédio no ambiente de trabalho;\nComo identificar, prevenir e acolher;\nCanais de denúncia e responsabilidades;\nEstudos de caso e boas práticas.",
        'curso_instrutor' => 'Juliana Santos da Silva', 'curso_instrutor_cargo' => 'Instrutora',
        'curso_instrutor_titulacao' => 'Técnica de Segurança do Trabalho', 'curso_instrutor_registro' => 'MTE 0013645/BA',
    ];
}

/** Aluno de exemplo com o conteúdo e o instrutor de um curso cadastrado (para prévias). */
function aluno_exemplo_do_curso(array $cu): array
{
    $a = aluno_exemplo();
    return array_merge($a, ['curso' => $cu['codigo'], 'curso_nome' => $cu['nome'],
        'curso_conteudo' => (string) $cu['conteudo_programatico'], 'curso_instrutor' => (string) $cu['instrutor_nome'],
        'curso_instrutor_cargo' => (string) $cu['instrutor_cargo'], 'curso_instrutor_titulacao' => (string) $cu['instrutor_titulacao'],
        'curso_instrutor_registro' => (string) $cu['instrutor_registro'], 'curso_instrutor_assinatura' => $cu['instrutor_assinatura']]);
}

function curso_buscar(string $codigo): ?array
{
    $st = db()->prepare('SELECT * FROM cursos WHERE codigo = ?');
    $st->execute([$codigo]);
    return $st->fetch() ?: null;
}

/* ---------- Modelos visuais: criação, instalação do modelo SESI, edição e exclusão ---------- */

/** Cria um modelo visual a partir da(s) imagem(ns) enviada(s) (uma por página). */
function modelo_criar_visual(array $imagens, string $nome, string $cursos, bool $padrao): int
{
    $prefixo = bin2hex(random_bytes(16));
    $paginas = [];
    $tamanho = null;
    foreach ($imagens as $img) {
        [$arquivo, $w, $h] = fundo_salvar($img['tmp_name'], (string) $img['name'], modelos_pasta(), $prefixo);
        $tamanho ??= $w >= $h ? [297, 210] : [210, 297];
        $paginas[] = ['fundo' => $arquivo, 'elementos' => []];
    }
    if (!$paginas) {
        throw new ValidacaoException(['fundo' => 'Envie a imagem da arte do certificado (JPG ou PNG).']);
    }
    $layout = layout_novo($tamanho[0], $tamanho[1]);
    $paginas[0]['elementos'] = $layout['paginas'][0]['elementos'];
    $layout['paginas'] = $paginas;
    return modelo_inserir_visual($nome !== '' ? $nome : 'Modelo visual', $prefixo, $layout, $cursos, $padrao, 'Imagem enviada pelo painel');
}

/**
 * Modelos base para download: a arte SESI sem textos (PDF de 2 páginas e cada página em JPG) e um exemplo preenchido.
 * @return array{0:string,1:string,2:string} [nome do arquivo, content-type, conteúdo]
 */
function modelo_base_arquivo(string $qual): array
{
    $dir = BASE_PATH . '/modelos_exemplo/sesi-sst-2026';
    $layout = json_decode((string) @file_get_contents($dir . '/layout.json'), true);
    if (!is_array($layout)) {
        throw new EmissaoException('Arquivos do modelo SESI não encontrados em modelos_exemplo/sesi-sst-2026.');
    }
    switch ($qual) {
        case 'pagina-1':
        case 'pagina-2':
            $f = $layout['paginas'][$qual === 'pagina-1' ? 0 : 1]['fundo'] ?? '';
            $c = @file_get_contents($dir . '/' . basename((string) $f));
            if ($c === false) {
                throw new EmissaoException('Imagem do modelo base não encontrada.');
            }
            return ['Modelo base SESI - ' . ($qual === 'pagina-1' ? 'pagina 1' : 'pagina 2') . '.jpg', 'image/jpeg', $c];
        case 'arte-pdf':
            foreach ($layout['paginas'] as $i => $p) {
                $layout['paginas'][$i]['elementos'] = [];
                unset($layout['paginas'][$i]['exigir']);
            }
            return ['Modelo base SESI - arte sem textos.pdf', 'application/pdf', layout_gerar_pdf($layout, $dir, static fn () => '', 'Modelo base SESI')];
        case 'exemplo':
            $campos = layout_campos($layout);
            $mapa = modelo_mapeamento_sugerido($campos);
            foreach (SESI_RESPONSAVEL_PADRAO as $campo => $valor) {
                $mapa[chave_campo($campo)] = ['tipo' => 'fixo', 'valor' => $valor];
            }
            $aluno = aluno_exemplo();
            $dados = emissao_dados($aluno);
            $extras = certificado_extras($aluno);
            $assinatura = BASE_PATH . '/public/assets/img/assinatura-exemplo.png';
            return ['Modelo base SESI - exemplo preenchido.pdf', 'application/pdf', layout_gerar_pdf(validacao_layout_com_selo($layout), $dir,
                static fn (string $c) => emissao_valor($c, $mapa, $dados, $extras), 'Exemplo de certificado SESI', static fn () => is_file($assinatura) ? $assinatura : null,
                validacao_config('ativa') ? validacao_selo_exemplo() : null)];
    }
    throw new EmissaoException('Modelo base não encontrado.');
}

/** Instala o modelo SESI SST 2026 pronto (arte + campos já posicionados), da pasta modelos_exemplo/. */
/** Responsável técnico que já vem preenchido no modelo SESI (editável em Modelos › De onde vem cada campo). */
const SESI_RESPONSAVEL_PADRAO = [
    'RESPONSÁVEL_TÉCNICO' => 'Paulo Cézar Santos Silva Júnior',
    'TITULAÇÃO' => 'Técnico de Segurança do Trabalho',
    'CREA' => 'MTE 19901/BA',
];
const SESI_ASSINATURA_RESPONSAVEL = 'assinatura-responsavel.png';

/** Copia uma imagem do modelo de exemplo SESI para a pasta de modelos, com o nome próprio do modelo. */
function modelo_copiar_imagem_sesi(string $prefixo, string $arquivo): string
{
    $novo = $prefixo . '-' . bin2hex(random_bytes(4)) . '.png';
    if (!@copy(BASE_PATH . '/modelos_exemplo/sesi-sst-2026/' . basename($arquivo), modelos_pasta() . DIRECTORY_SEPARATOR . $novo)) {
        throw new EmissaoException('Não foi possível copiar a assinatura do modelo SESI para a pasta de modelos.');
    }
    return $novo;
}

/** Preenche como texto fixo os dados do responsável técnico, sem apagar o que a equipe já tiver preenchido. */
function modelo_mapa_responsavel_padrao(int $id): void
{
    $m = modelo_buscar($id);
    if (!$m) {
        return;
    }
    $mapa = json_decode((string) $m['mapeamento'], true) ?: [];
    foreach (SESI_RESPONSAVEL_PADRAO as $campo => $valor) {
        $k = chave_campo($campo);
        if (!array_key_exists($k, $mapa)) {
            continue;
        }
        $atual = $mapa[$k];
        if (($atual['tipo'] ?? '') === 'fixo' && trim((string) ($atual['valor'] ?? '')) !== '') {
            continue;
        }
        $mapa[$k] = ['tipo' => 'fixo', 'valor' => $valor];
    }
    db()->prepare('UPDATE modelos_certificado SET mapeamento = ? WHERE id = ?')->execute([json_encode($mapa, JSON_UNESCAPED_UNICODE), $id]);
}

/**
 * Coloca no modelo a assinatura padrão do responsável técnico (Paulo Cézar Santos Silva Júnior) sobre a linha da página 1
 * e preenche nome, titulação e registro. Tudo continua editável: a imagem pode ser movida, trocada ou removida.
 */
function modelo_responsavel_padrao(array $modelo): void
{
    $ref = json_decode((string) @file_get_contents(BASE_PATH . '/modelos_exemplo/sesi-sst-2026/layout.json'), true);
    $img = null;
    foreach ($ref['paginas'][0]['elementos'] ?? [] as $e) {
        if (($e['tipo'] ?? '') === 'imagem' && $e['arquivo'] === SESI_ASSINATURA_RESPONSAVEL) {
            $img = $e;
        }
    }
    if (!$img) {
        throw new EmissaoException('Assinatura padrão não encontrada em modelos_exemplo/sesi-sst-2026.');
    }
    $layout = modelo_layout($modelo);
    // Imagens que já estão sobre a linha do responsável técnico (ou marcadas como dele) são trocadas pela padrão.
    $resp = null;
    foreach ($layout['paginas'][0]['elementos'] as $e) {
        if (($e['tipo'] ?? 'texto') === 'texto' && preg_match('/respons/iu', texto_normalizar((string) $e['texto']))) {
            $resp = $e;
            break;
        }
    }
    foreach ($layout['paginas'][0]['elementos'] as $i => $e) {
        if (($e['tipo'] ?? '') !== 'imagem' || ($e['arquivo'] === IMAGEM_ASSINATURA_INSTRUTOR || $e['arquivo'] === IMAGEM_SELO_VALIDACAO)) {
            continue;
        }
        $marcada = (bool) preg_match('/respons/iu', texto_normalizar((string) ($e['rotulo'] ?? '')));
        $sobreLinha = $resp && $e['x'] < $resp['x'] + $resp['l'] && $e['x'] + $e['l'] > $resp['x']
            && $e['y'] + $e['a'] >= $resp['y'] - 30 && $e['y'] + $e['a'] <= $resp['y'] + 8;
        if ($marcada || $sobreLinha) {
            unset($layout['paginas'][0]['elementos'][$i]);
        }
    }
    if ($resp) {
        $img['x'] = round($resp['x'] + ($resp['l'] - $img['l']) / 2, 2);
    }
    $img['arquivo'] = modelo_copiar_imagem_sesi(substr((string) $modelo['arquivo'], 0, 32), SESI_ASSINATURA_RESPONSAVEL);
    array_unshift($layout['paginas'][0]['elementos'], $img);
    $layout['paginas'][0]['elementos'] = array_values($layout['paginas'][0]['elementos']);
    modelo_salvar_layout($modelo, $layout, []);
    modelo_mapa_responsavel_padrao((int) $modelo['id']);
}

/** O modelo já recebeu a assinatura e os dados padrão do responsável técnico? */
function modelo_tem_responsavel_padrao(array $modelo): bool
{
    $mapa = json_decode((string) $modelo['mapeamento'], true) ?: [];
    $m = $mapa[chave_campo('RESPONSÁVEL_TÉCNICO')] ?? null;
    if ($m === null) {
        return true; // modelo sem o campo do responsável: nada a oferecer
    }
    return ($m['tipo'] ?? '') === 'fixo' && trim((string) ($m['valor'] ?? '')) !== '';
}

/** O modelo ainda não tem nenhuma assinatura/imagem na página 1? */
function modelo_sem_assinatura_responsavel(array $modelo): bool
{
    foreach (modelo_layout($modelo)['paginas'][0]['elementos'] ?? [] as $e) {
        if (($e['tipo'] ?? '') === 'imagem' && $e['arquivo'] !== IMAGEM_ASSINATURA_INSTRUTOR && $e['arquivo'] !== IMAGEM_SELO_VALIDACAO) {
            return false;
        }
    }
    return true;
}

function modelo_instalar_sesi(): int
{
    $dir = BASE_PATH . '/modelos_exemplo/sesi-sst-2026';
    $layout = json_decode((string) @file_get_contents($dir . '/layout.json'), true);
    if (!is_array($layout)) {
        throw new EmissaoException('Arquivos do modelo SESI não encontrados em modelos_exemplo/sesi-sst-2026.');
    }
    $prefixo = bin2hex(random_bytes(16));
    foreach ($layout['paginas'] as $i => $p) {
        if (!empty($p['fundo'])) {
            $novo = $prefixo . '-' . bin2hex(random_bytes(4)) . '.jpg';
            if (!@copy($dir . '/' . basename((string) $p['fundo']), modelos_pasta() . DIRECTORY_SEPARATOR . $novo)) {
                throw new EmissaoException('Não foi possível copiar a arte do modelo SESI para a pasta de modelos.');
            }
            $layout['paginas'][$i]['fundo'] = $novo;
        }
        foreach ($p['elementos'] as $j => $e) {
            if (($e['tipo'] ?? '') === 'imagem' && $e['arquivo'] !== IMAGEM_ASSINATURA_INSTRUTOR && $e['arquivo'] !== IMAGEM_SELO_VALIDACAO) {
                $layout['paginas'][$i]['elementos'][$j]['arquivo'] = modelo_copiar_imagem_sesi($prefixo, (string) $e['arquivo']);
            }
        }
    }
    $semPadrao = !(int) db()->query('SELECT COUNT(*) FROM modelos_certificado WHERE padrao = 1')->fetchColumn();
    $id = modelo_inserir_visual('Certificado SESI SST 2026', $prefixo, $layout, '', $semPadrao, 'Modelo_Cerficado_-_Mala_Direta_2026');
    modelo_mapa_responsavel_padrao($id);
    return $id;
}

/**
 * Troca a página 2 de um modelo pela página editável do SESI (conteúdo programático e instrutor vindos do cadastro do curso).
 * Útil para modelos instalados antes desta versão, em que a página 2 era uma imagem fixa.
 */
function modelo_pagina2_editavel(array $modelo): void
{
    $dir = BASE_PATH . '/modelos_exemplo/sesi-sst-2026';
    $ref = json_decode((string) @file_get_contents($dir . '/layout.json'), true);
    $pagina = $ref['paginas'][1] ?? null;
    if (!$pagina) {
        throw new EmissaoException('Arquivos do modelo SESI não encontrados em modelos_exemplo/sesi-sst-2026.');
    }
    $prefixo = substr((string) $modelo['arquivo'], 0, 32);
    $novo = $prefixo . '-' . bin2hex(random_bytes(4)) . '.jpg';
    if (!@copy($dir . '/' . basename((string) $pagina['fundo']), modelos_pasta() . DIRECTORY_SEPARATOR . $novo)) {
        throw new EmissaoException('Não foi possível copiar a arte da página 2 para a pasta de modelos.');
    }
    $pagina['fundo'] = $novo;
    $layout = modelo_layout($modelo);
    $layout['paginas'][1] = $pagina;
    $layout['paginas'] = array_values($layout['paginas']);
    modelo_salvar_layout($modelo, $layout, []);
}

function modelo_inserir_visual(string $nome, string $prefixo, array $layout, string $cursos, bool $padrao, string $origem): int
{
    $fundos = array_values(array_filter(array_column($layout['paginas'], 'fundo')));
    $imagens = [];
    foreach ($layout['paginas'] as $p) {
        foreach ($p['elementos'] ?? [] as $e) {
            if (($e['tipo'] ?? '') === 'imagem' && preg_match('/^' . preg_quote($prefixo, '/') . '-[a-f0-9]{8}\.png$/', (string) $e['arquivo'])) {
                $imagens[] = $e['arquivo'];
            }
        }
    }
    $layout = layout_normalizar($layout, $fundos, $imagens);
    $campos = layout_campos($layout);
    $pdo = db();
    if ($padrao) {
        $pdo->exec('UPDATE modelos_certificado SET padrao = 0');
    }
    $pdo->prepare("INSERT INTO modelos_certificado (nome, tipo, layout, arquivo, nome_original, campos, mapeamento, cursos, padrao)
                   VALUES (?, 'visual', ?, ?, ?, ?, ?, ?, ?)")
        ->execute([mb_substr($nome, 0, 150), json_encode($layout, JSON_UNESCAPED_UNICODE), $prefixo . '.visual', mb_substr($origem, 0, 255),
            json_encode($campos, JSON_UNESCAPED_UNICODE), json_encode(modelo_mapeamento_sugerido($campos), JSON_UNESCAPED_UNICODE),
            cursos_limpar($cursos), $padrao ? 1 : 0]);
    return (int) $pdo->lastInsertId();
}

/** Salva o layout editado; campos novos ganham mapeamento sugerido, os já mapeados são mantidos. */
function modelo_salvar_layout(array $modelo, array $layout, array $mapaEnviado): void
{
    $layout = layout_normalizar($layout, modelo_fundos($modelo), modelo_imagens($modelo));
    $campos = layout_campos($layout);
    $sug = modelo_mapeamento_sugerido($campos);
    $atual = json_decode((string) $modelo['mapeamento'], true) ?: [];
    $mapa = [];
    foreach ($campos as $c) {
        $k = chave_campo($c);
        $mapa[$k] = $mapaEnviado[$k] ?? $atual[$k] ?? $sug[$k];
    }
    db()->prepare('UPDATE modelos_certificado SET layout = ?, campos = ?, mapeamento = ? WHERE id = ?')
        ->execute([json_encode($layout, JSON_UNESCAPED_UNICODE), json_encode($campos, JSON_UNESCAPED_UNICODE), json_encode($mapa, JSON_UNESCAPED_UNICODE), $modelo['id']]);
    // Remove imagens que não são mais usadas por nenhuma página
    $usados = array_filter(array_column($layout['paginas'], 'fundo'));
    foreach ($layout['paginas'] as $pg) {
        foreach ($pg['elementos'] as $el) {
            if (($el['tipo'] ?? '') === 'imagem') {
                $usados[] = $el['arquivo'];
            }
        }
    }
    foreach (array_merge(modelo_fundos($modelo), modelo_imagens($modelo)) as $f) {
        if (!in_array($f, $usados, true)) {
            @unlink(modelos_pasta() . DIRECTORY_SEPARATOR . $f);
        }
    }
}

/** Troca (ou acrescenta) a imagem de fundo de uma página do modelo visual. */
function modelo_trocar_fundo(array $modelo, int $pagina, array $img): void
{
    $layout = modelo_layout($modelo);
    $prefixo = substr((string) $modelo['arquivo'], 0, 32);
    [$arquivo] = fundo_salvar($img['tmp_name'], (string) $img['name'], modelos_pasta(), $prefixo);
    if ($pagina >= count($layout['paginas'])) {
        $layout['paginas'][] = ['fundo' => $arquivo, 'elementos' => []];
    } else {
        $layout['paginas'][$pagina]['fundo'] = $arquivo;
    }
    modelo_salvar_layout($modelo, $layout, []);
}

function modelo_excluir(array $modelo): void
{
    $pdo = db();
    $pdo->prepare('UPDATE certificados SET modelo_id = NULL WHERE modelo_id = ?')->execute([$modelo['id']]);
    $pdo->prepare('DELETE FROM modelos_certificado WHERE id = ?')->execute([$modelo['id']]);
    foreach (array_merge(modelo_fundos($modelo), modelo_imagens($modelo)) as $f) {
        @unlink(modelos_pasta() . DIRECTORY_SEPARATOR . $f);
    }
}

/** Prévia em PDF de um modelo (com um aluno real ou dados de exemplo). Retorna o conteúdo do PDF. */
function modelo_previa(array $modelo, ?array $aluno = null, ?array $mapeamento = null): string
{
    if ($aluno === null) {
        $aluno = aluno_exemplo();
        // Mostra na prévia o conteúdo e o instrutor reais de um curso do modelo (ou do primeiro curso cadastrado)
        $lista = array_filter(array_map('trim', explode(',', (string) ($modelo['cursos'] ?? ''))));
        try {
            $sql = 'SELECT * FROM cursos' . ($lista ? ' WHERE codigo IN (' . implode(',', array_fill(0, count($lista), '?')) . ')' : '')
                . ' ORDER BY (conteudo_programatico IS NULL), codigo LIMIT 1';
            $st = db()->prepare($sql);
            $st->execute(array_values($lista));
            if ($cu = $st->fetch()) {
                $aluno = array_merge($aluno, ['curso' => $cu['codigo'], 'curso_nome' => $cu['nome'],
                    'curso_conteudo' => $cu['conteudo_programatico'] ?: $aluno['curso_conteudo'], 'curso_instrutor' => $cu['instrutor_nome'] ?: $aluno['curso_instrutor'],
                    'curso_instrutor_cargo' => $cu['instrutor_cargo'] ?: $aluno['curso_instrutor_cargo'], 'curso_instrutor_titulacao' => $cu['instrutor_titulacao'] ?: $aluno['curso_instrutor_titulacao'],
                    'curso_instrutor_registro' => $cu['instrutor_registro'] ?: $aluno['curso_instrutor_registro'], 'curso_instrutor_assinatura' => $cu['instrutor_assinatura']]);
            }
        } catch (Throwable) {
        }
    }
    $mapa = $mapeamento ?? (json_decode((string) $modelo['mapeamento'], true) ?: []);
    $dados = emissao_dados($aluno);
    $extras = certificado_extras($aluno);
    if (($modelo['tipo'] ?? '') !== 'visual') {
        throw new EmissaoException('Modelos do Word não são mais usados. Crie um modelo visual (imagem ou PDF da arte).');
    }
    if (validacao_config('ativa')) {
        $dados['_selo'] = validacao_selo_exemplo();
    }
    return modelo_visual_pdf($modelo, static fn (string $campo) => emissao_valor($campo, $mapa, $dados, $extras), 'Prévia do certificado', $dados);
}

/* ================================================================== */
/* Envio por e-mail                                                    */
/* ================================================================== */

const EMAIL_CERT_ASSUNTO = 'Certificado do curso {curso}';
const EMAIL_CERT_MENSAGEM = "Olá, {primeiro_nome}!\n\nParabéns pela conclusão do curso {curso}. Seu certificado segue em anexo.\n\n"
    . "Você também pode consultar e baixar o certificado quando quiser no Portal de Certificados:\n{link_portal}\n\nAtenciosamente,\nEquipe SESI";

/** Últimos textos usados no envio (ou os padrões). */
function email_cert_textos(): array
{
    $st = db()->query("SELECT parametros FROM tarefas WHERE tipo = 'enviar' ORDER BY id DESC LIMIT 1");
    $p = json_decode((string) $st->fetchColumn(), true);
    return [
        'assunto'  => is_array($p) && !empty($p['assunto']) ? (string) $p['assunto'] : EMAIL_CERT_ASSUNTO,
        'mensagem' => is_array($p) && !empty($p['mensagem']) ? (string) $p['mensagem'] : EMAIL_CERT_MENSAGEM,
    ];
}

function email_cert_substituir(string $texto, array $c): string
{
    return strtr($texto, [
        '{nome}' => (string) $c['nome'],
        '{primeiro_nome}' => explode(' ', trim((string) $c['nome']))[0],
        '{curso}' => (string) ($c['curso_nome'] ?? $c['curso']),
        '{turma}' => (string) ($c['turma'] ?? ''),
        '{link_portal}' => url_absoluta(''),
    ]);
}

/** Envia o certificado (PDF anexo + link do portal) ao e-mail cadastrado do aluno. */
function enviar_certificado_email(array $c, ?string $assunto = null, ?string $mensagem = null): void
{
    if ($c['status'] !== 'ativo') {
        throw new EmissaoException('Cadastro inativo');
    }
    if (($c['status_validacao'] ?? 'valido') === 'cancelado') {
        throw new EmissaoException('Certificado cancelado');
    }
    if (!email_valido((string) $c['email'])) {
        throw new EmissaoException('Aluno sem e-mail cadastrado');
    }
    if (!$c['arquivo_caminho']) {
        throw new EmissaoException('Certificado ainda sem PDF (gere ou sincronize antes)');
    }
    $arq = certificados_repositorio()->arquivoValidado((string) $c['arquivo_caminho']);
    if ($arq['tamanho'] > 15 * 1024 * 1024) {
        throw new EmissaoException('PDF grande demais para anexar (máx. 15 MB)');
    }
    $padrao = email_cert_textos();
    $assuntoFinal = email_cert_substituir($assunto ?? $padrao['assunto'], $c);
    $texto = email_cert_substituir($mensagem ?? $padrao['mensagem'], $c);
    $html = email_html('Seu certificado está disponível',
        '<div style="white-space:pre-wrap;margin:0 0 8px">' . e($texto) . '</div>'
        . email_botao('Acessar o Portal de Certificados', url_absoluta('')));
    mailer()->enviar((string) $c['email'], $assuntoFinal, $texto, $html, [[
        'caminho' => $arq['caminho'],
        'nome' => nome_arquivo_certificado((string) $c['nome']),
        'tipo' => 'application/pdf',
    ]]);
    db()->prepare('UPDATE certificados SET email_enviado_em = NOW(), email_envios = email_envios + 1 WHERE id = ?')->execute([$c['id']]);
}

/* ================================================================== */
/* Tarefas em lote (com barra de progresso)                            */
/* ================================================================== */

function tarefa_criar(string $tipo, string $descricao, array $parametros, array $ids, ?int $adminId): int
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) {
        throw new ValidacaoException(['filtro' => 'Nenhum aluno encontrado com os filtros escolhidos.']);
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO tarefas (tipo, descricao, parametros, total, admin_id) VALUES (?, ?, ?, ?, ?)')
            ->execute([$tipo, mb_substr($descricao, 0, 255), json_encode($parametros, JSON_UNESCAPED_UNICODE), count($ids), $adminId]);
        $tid = (int) $pdo->lastInsertId();
        foreach (array_chunk($ids, 500) as $lote) {
            $marc = implode(',', array_fill(0, count($lote), '(?, ?)'));
            $vals = [];
            foreach ($lote as $id) {
                array_push($vals, $tid, $id);
            }
            $pdo->prepare("INSERT INTO tarefa_itens (tarefa_id, certificado_id) VALUES {$marc}")->execute($vals);
        }
        $pdo->commit();
        return $tid;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function tarefa_buscar(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM tarefas WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function tarefa_atualizar_contagem(int $id): array
{
    $pdo = db();
    $st = $pdo->prepare("SELECT SUM(status <> 'pendente') AS proc, SUM(status IN ('ok')) AS ok, SUM(status = 'erro') AS erro,
                                SUM(status = 'pendente') AS pend FROM tarefa_itens WHERE tarefa_id = ?");
    $st->execute([$id]);
    $c = $st->fetch();
    $fim = (int) $c['pend'] === 0;
    $pdo->prepare("UPDATE tarefas SET processados = ?, sucesso = ?, falhas = ?,
                   status = IF(status = 'cancelada', status, ?), concluida_em = IF(? AND concluida_em IS NULL, NOW(), concluida_em) WHERE id = ?")
        ->execute([(int) $c['proc'], (int) $c['ok'], (int) $c['erro'], $fim ? 'concluida' : 'processando', $fim ? 1 : 0, $id]);
    return tarefa_buscar($id) ?? [];
}

/** Processa itens pendentes por até $segundos. Chamado em sequência pela barra de progresso ou pelo agendador. */
function tarefa_processar(int $id, int $segundos = 20): array
{
    $t = tarefa_buscar($id);
    if (!$t || in_array($t['status'], ['concluida', 'cancelada'], true)) {
        return $t ?? [];
    }
    $pdo = db();
    if ((int) $pdo->query("SELECT GET_LOCK('portal_sesi_tarefa_{$id}', 0)")->fetchColumn() !== 1) {
        return tarefa_buscar($id) ?? [];
    }
    try {
        @set_time_limit($segundos + 120);
        $p = json_decode((string) $t['parametros'], true) ?: [];
        $limite = microtime(true) + $segundos;
        $marcar = $pdo->prepare('UPDATE tarefa_itens SET status = ?, mensagem = ?, processado_em = NOW() WHERE id = ?');
        do {
            $tam = $t['tipo'] === 'gerar' ? max(1, (int) config('emissao.lote')) : 5;
            $st = $pdo->prepare("SELECT id, certificado_id FROM tarefa_itens WHERE tarefa_id = ? AND status = 'pendente' ORDER BY id LIMIT {$tam}");
            $st->execute([$id]);
            $itens = $st->fetchAll();
            if (!$itens) {
                break;
            }
            if ($t['tipo'] === 'gerar') {
                $ids = array_map(static fn ($i) => (int) $i['certificado_id'], $itens);
                try {
                    $res = gerar_certificados($ids, !empty($p['modelo_id']) ? (int) $p['modelo_id'] : null, !empty($p['somente_sem_pdf']));
                } catch (Throwable $e) {
                    $res = array_fill_keys($ids, ['status' => 'erro', 'mensagem' => $e->getMessage()]);
                }
                foreach ($itens as $i) {
                    $r = $res[(int) $i['certificado_id']] ?? ['status' => 'erro', 'mensagem' => 'Sem resultado'];
                    $marcar->execute([$r['status'], mb_substr((string) $r['mensagem'], 0, 500), $i['id']]);
                }
            } else {
                $alunos = certificados_para_emissao(array_map(static fn ($i) => (int) $i['certificado_id'], $itens));
                foreach ($itens as $i) {
                    $c = $alunos[(int) $i['certificado_id']] ?? null;
                    try {
                        if (!$c) {
                            throw new EmissaoException('Cadastro não encontrado');
                        }
                        if (!empty($p['somente_nao_enviados']) && $c['email_enviado_em']) {
                            $marcar->execute(['ignorado', 'Já enviado em ' . data_hora_br($c['email_enviado_em']), $i['id']]);
                            continue;
                        }
                        enviar_certificado_email($c, $p['assunto'] ?? null, $p['mensagem'] ?? null);
                        $marcar->execute(['ok', 'Enviado para ' . $c['email'], $i['id']]);
                    } catch (Throwable $e) {
                        $marcar->execute(['erro', mb_substr($e->getMessage(), 0, 500), $i['id']]);
                    }
                    if (microtime(true) > $limite) {
                        break;
                    }
                }
            }
            $t = tarefa_atualizar_contagem($id);
        } while (microtime(true) < $limite && $t['status'] === 'processando');
        return tarefa_atualizar_contagem($id);
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('portal_sesi_tarefa_{$id}')");
    }
}
