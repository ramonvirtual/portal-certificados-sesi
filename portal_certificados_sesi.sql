-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Tempo de geração: 06/12/2026 às 01:20
-- Versão do servidor: 10.11.19-MariaDB
-- Versão do PHP: 8.4.28

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Banco de dados: `portal_certificados_sesi`
--

-- --------------------------------------------------------

--
-- Estrutura para tabela `administradores`
--

CREATE TABLE `administradores` (
  `id` int(10) UNSIGNED NOT NULL,
  `nome` varchar(150) NOT NULL,
  `email` varchar(255) NOT NULL,
  `senha_hash` varchar(255) NOT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  `trocar_senha` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = deve trocar a senha no próximo acesso',
  `ultimo_login` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `administradores`
--

INSERT INTO `administradores` (`id`, `nome`, `email`, `senha_hash`, `ativo`, `trocar_senha`, `ultimo_login`, `created_at`, `updated_at`) VALUES
(1, 'Ramon Santos Costa', 'rscosta@uesc.br', '$2y$12$s7tdXMRejEzjmH1aO3JLjOq5B0J6g8nK3MF8/efxxz9Eshe5E7GRS', 1, 0, '2026-12-05 21:17:30', '2026-12-03 20:24:15', '2026-12-05 21:17:30'),
(2, 'Administrador SESI', 'admin@sesi.local', '$2y$12$wieNGmdPN6xI3Nij2p8B0eETGHZ/sZBtqy04NfqD.ZJqdnCwEqO8G', 1, 1, NULL, '2026-12-04 15:16:47', '2026-12-04 15:16:47');

-- --------------------------------------------------------

--
-- Estrutura para tabela `arquivos_sem_correspondencia`
--

CREATE TABLE `arquivos_sem_correspondencia` (
  `id` int(10) UNSIGNED NOT NULL,
  `arquivo_caminho` varchar(500) NOT NULL,
  `nome_arquivo` varchar(255) NOT NULL,
  `motivo` varchar(255) NOT NULL,
  `detectado_em` datetime NOT NULL DEFAULT current_timestamp(),
  `atualizado_em` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `arquivos_sem_correspondencia`
--

INSERT INTO `arquivos_sem_correspondencia` (`id`, `arquivo_caminho`, `nome_arquivo`, `motivo`, `detectado_em`, `atualizado_em`) VALUES
(4, 'Certificados Assédio- Sistema Fieb - 25.11. 2026 Autoria Ead Oficial Teste.pdf.pdf', 'Certificados Assédio- Sistema Fieb - 25.11. 2026 Autoria Ead Oficial Teste.pdf.pdf', 'Nenhum participante cadastrado corresponde ao nome do arquivo', '2026-12-04 08:54:08', '2026-12-04 08:54:08'),
(5, 'Certificados Assédio- Sistema Fieb - 25.11. 2026 Joao Marcelo Sao Mateus Gaffree.pdf.pdf', 'Certificados Assédio- Sistema Fieb - 25.11. 2026 Joao Marcelo Sao Mateus Gaffree.pdf.pdf', 'Nenhum participante cadastrado corresponde ao nome do arquivo', '2026-12-04 08:54:08', '2026-12-04 08:54:08');

-- --------------------------------------------------------

--
-- Estrutura para tabela `auditoria_admin`
--

CREATE TABLE `auditoria_admin` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  `admin_id` int(10) UNSIGNED DEFAULT NULL,
  `acao` varchar(60) NOT NULL,
  `detalhes` varchar(1000) DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `auditoria_admin`
--

INSERT INTO `auditoria_admin` (`id`, `criado_em`, `admin_id`, `acao`, `detalhes`, `ip`) VALUES
(1, '2026-12-03 20:24:44', 1, 'login', 'Login realizado', '::1'),
(2, '2026-12-03 20:25:16', 1, 'importacao_csv', 'Arquivo teste-certificado.csv: 1 inseridos, 0 atualizados, 0 ignorados', '::1'),
(3, '2026-12-03 20:25:35', 1, 'sincronizacao', '1 PDF(s) lido(s); 1 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.', '::1'),
(4, '2026-12-03 20:25:37', 1, 'sincronizacao', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.', '::1'),
(5, '2026-12-03 20:25:38', 1, 'sincronizacao', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.', '::1'),
(6, '2026-12-03 20:25:38', 1, 'sincronizacao', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.', '::1'),
(7, '2026-12-03 20:25:45', 1, 'sincronizacao', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.', '::1'),
(8, '2026-12-03 20:25:45', 1, 'sincronizacao', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.', '::1'),
(9, '2026-12-03 20:25:46', 1, 'sincronizacao', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.', '::1'),
(10, '2026-12-03 20:25:46', 1, 'sincronizacao', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.', '::1'),
(11, '2026-12-03 20:25:50', 1, 'sincronizacao', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.', '::1'),
(12, '2026-12-03 20:27:47', 1, 'certificado_desativado', 'Certificado #1', '::1'),
(13, '2026-12-03 20:28:18', 1, 'importacao_csv', 'Arquivo teste-certificado (1).csv: 1 inseridos, 1 atualizados, 0 ignorados', '::1'),
(14, '2026-12-03 20:28:24', 1, 'sincronizacao', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.', '::1'),
(15, '2026-12-03 20:30:39', 1, 'sincronizacao', '2 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 1 sem correspondência.', '::1'),
(16, '2026-12-03 20:30:53', 1, 'sincronizacao', '2 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 1 sem correspondência.', '::1'),
(17, '2026-12-03 20:30:54', 1, 'sincronizacao', '2 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 1 sem correspondência.', '::1'),
(18, '2026-12-03 20:39:48', 1, 'sincronizacao', '2 PDF(s) lido(s); 2 novo(s) vínculo(s); 0 atualizado(s); 1 removido(s) da pasta; 0 sem correspondência.', '::1'),
(19, '2026-12-03 20:39:49', 1, 'sincronizacao', '2 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.', '::1'),
(20, '2026-12-03 20:47:03', 1, 'importacao_csv', 'Arquivo teste-certificado (3).csv: 1 inseridos, 2 atualizados, 0 ignorados', '::1'),
(21, '2026-12-03 20:47:05', 1, 'sincronizacao', '3 PDF(s) lido(s); 1 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.', '::1'),
(22, '2026-12-03 20:48:39', 1, 'sincronizacao', '3 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.', '::1'),
(23, '2026-12-03 21:09:08', 1, 'suporte_resposta', 'Protocolo SUP-2026-000001 → respondido (e-mail enviado)', '::1'),
(24, '2026-12-03 21:35:33', 1, 'sincronizacao', '3 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.', '::1'),
(25, '2026-12-03 21:37:35', 1, 'certificado_editado', 'Certificado #3 — Autoria Ead Oficial Teste1', '::1'),
(26, '2026-12-03 21:37:44', 1, 'certificado_editado', 'Certificado #3 — Autoria Ead Oficial Teste', '::1'),
(27, '2026-12-03 21:37:57', 1, 'exportacao_csv', 'Filtros: {\"q\":\"\",\"status\":\"\",\"arquivo\":\"\",\"curso\":\"\",\"turma\":\"\"}', '::1'),
(28, '2026-12-03 23:25:35', 1, 'login', 'Login realizado', '::1'),
(29, '2026-12-03 23:26:20', 1, 'modelo_enviado', 'Modelo #1 (SESI SST 2026, visual) instalado', '::1'),
(30, '2026-12-03 23:35:10', 1, 'modelo_editado', 'Modelo #1: imagem incluída na página 1', '::1'),
(31, '2026-12-04 08:28:32', NULL, 'login_falhou', 'E-mail informado: r******@uesc.br', '::1'),
(32, '2026-12-04 08:28:47', 1, 'login', 'Login realizado', '::1'),
(33, '2026-12-04 08:30:12', 1, 'tarefa_criada', 'Tarefa #1: gerar — 2 aluno(s) selecionado(s) (2 alunos)', '::1'),
(34, '2026-12-04 08:54:01', 1, 'importacao_csv', 'Arquivo teste-certificado (4).csv: 0 inseridos, 3 atualizados, 0 ignorados', '::1'),
(35, '2026-12-04 08:54:08', 1, 'sincronizacao', '5 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 2 sem correspondência.', '::1'),
(36, '2026-12-04 08:54:13', 1, 'sincronizacao', '5 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 2 sem correspondência.', '::1'),
(37, '2026-12-04 08:54:13', 1, 'sincronizacao', '5 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 2 sem correspondência.', '::1'),
(38, '2026-12-04 09:46:44', NULL, 'login_falhou', 'E-mail informado: r******@uesc.br', '::1'),
(39, '2026-12-04 09:47:03', 1, 'login', 'Login realizado', '::1'),
(40, '2026-12-04 11:37:22', 1, 'login', 'Login realizado', '::1'),
(41, '2026-12-04 11:37:23', 1, 'login', 'Login realizado', '::1'),
(42, '2026-12-04 11:38:27', 1, 'sincronizacao', '5 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 2 sem correspondência.', '::1'),
(43, '2026-12-04 14:56:25', 1, 'login', 'Login realizado', '::1'),
(44, '2026-12-04 14:57:04', 1, 'tarefa_criada', 'Tarefa #2: gerar — SESIBA001 · turma 2026-12-T1 (2 alunos)', '::1'),
(45, '2026-12-04 15:21:03', 1, 'modelo_editado', 'Modelo #1: página 2 editável (conteúdo do curso)', '::1'),
(46, '2026-12-04 15:21:44', 1, 'curso_salvo', 'Curso SESIBA001 atualizado', '::1'),
(47, '2026-12-04 15:22:05', 1, 'tarefa_criada', 'Tarefa #3: gerar — SESIBA001 · turma 2026-12-T1 (2 alunos)', '::1'),
(48, '2026-12-04 15:55:15', 1, 'importacao_csv', 'Arquivo modelo_importacao_alunos.csv: 3 inseridos, 0 atualizados, 0 ignorados', '::1'),
(49, '2026-12-04 15:55:48', 1, 'sincronizacao_erro', 'Nenhum PDF foi encontrado na pasta de certificados. Verifique CERTIFICADOS_PATH e se a pasta está acessível (unidade de rede montada, permissões). Nenhuma alteração foi feita.', '::1'),
(50, '2026-12-04 15:57:43', 1, 'tarefa_criada', 'Tarefa #4: gerar — SESIBA001 · turma 2026-11-A (2 alunos)', '::1'),
(51, '2026-12-04 16:07:32', 1, 'tarefa_criada', 'Tarefa #5: gerar — 5 aluno(s) selecionado(s) (5 alunos)', '::1'),
(52, '2026-12-04 16:09:14', 1, 'tarefa_criada', 'Tarefa #6: enviar — 1 aluno(s) selecionado(s) (1 alunos)', '::1'),
(53, '2026-12-04 16:17:25', 1, 'certificado_editado', 'Certificado #6 — Ana Beatriz Rocha', '::1'),
(54, '2026-12-04 16:18:38', 1, 'suporte_resposta', 'Protocolo SUP-2026-000002 → respondido (e-mail enviado)', '::1'),
(55, '2026-12-04 16:18:49', 1, 'suporte_resposta', 'Protocolo SUP-2026-000002 → resolvido (e-mail enviado)', '::1'),
(56, '2026-12-04 17:08:36', 1, 'login', 'Login realizado', '::1'),
(57, '2026-12-04 17:11:32', 1, 'modelo_editado', 'Modelo #1: assinatura padrão do responsável técnico', '::1'),
(58, '2026-12-04 17:12:34', 1, 'modelo_enviado', 'Modelo #2 (Word) cadastrado', '::1'),
(59, '2026-12-04 17:14:20', 1, 'modelo_excluido', 'Modelo #2 (Modelo Cerficado - Mala Direta 2026) excluído', '::1'),
(60, '2026-12-04 18:09:36', 1, 'login', 'Login realizado', '::1'),
(61, '2026-12-05 00:11:46', 1, 'login', 'Login realizado', '::1'),
(62, '2026-12-05 00:12:33', 1, 'tarefa_criada', 'Tarefa #7: gerar — 5 aluno(s) selecionado(s) (5 alunos)', '::1'),
(63, '2026-12-05 21:17:30', 1, 'login', 'Login realizado', '::1');

-- --------------------------------------------------------

--
-- Estrutura para tabela `certificados`
--

CREATE TABLE `certificados` (
  `id` int(10) UNSIGNED NOT NULL,
  `nome` varchar(255) NOT NULL,
  `nome_normalizado` varchar(255) NOT NULL COMMENT 'Nome sem acentos/minúsculo, usado na associação com os PDFs',
  `cpf` varchar(11) DEFAULT NULL COMMENT 'Somente dígitos',
  `email` varchar(255) DEFAULT NULL COMMENT 'Minúsculo e sem espaços',
  `matricula` varchar(50) DEFAULT NULL,
  `curso` varchar(255) NOT NULL COMMENT 'Código ou nome do curso/evento',
  `turma` varchar(100) DEFAULT NULL COMMENT 'Turma/classe (opcional)',
  `carga_horaria` varchar(20) DEFAULT NULL,
  `empresa` varchar(255) DEFAULT NULL,
  `polo` varchar(120) DEFAULT NULL COMMENT 'Polo/unidade SESI impresso no certificado (ex.: Ilhéus)',
  `local` varchar(120) DEFAULT NULL COMMENT 'Cidade da emissão impressa no certificado (ex.: Ilhéus)',
  `data_inicio` date DEFAULT NULL,
  `data_conclusao` date DEFAULT NULL,
  `data_emissao` date DEFAULT NULL,
  `arquivo_esperado` varchar(255) DEFAULT NULL COMMENT 'Nome do PDF informado na planilha (opcional)',
  `arquivo_caminho` varchar(500) DEFAULT NULL COMMENT 'Caminho do PDF relativo à pasta CERTIFICADOS_PATH',
  `nome_arquivo` varchar(255) DEFAULT NULL,
  `mime_type` varchar(100) DEFAULT NULL,
  `status` enum('ativo','inativo') NOT NULL DEFAULT 'ativo',
  `extras` text DEFAULT NULL COMMENT 'JSON: colunas extras da planilha (ex.: POLO, LOCAL)',
  `modelo_id` int(10) UNSIGNED DEFAULT NULL COMMENT 'Modelo usado na última geração automática',
  `gerado_em` datetime DEFAULT NULL COMMENT 'Última geração automática do PDF',
  `email_enviado_em` datetime DEFAULT NULL COMMENT 'Último envio do certificado por e-mail',
  `email_envios` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `codigo_validacao` varchar(40) DEFAULT NULL COMMENT 'Código público de validação (aleatório, permanente)',
  `data_validacao` datetime DEFAULT NULL COMMENT 'Quando o código de validação foi gerado',
  `status_validacao` enum('valido','cancelado') NOT NULL DEFAULT 'valido',
  `hash_pdf` char(64) DEFAULT NULL COMMENT 'SHA-256 do PDF final (integridade)',
  `hash_em` datetime DEFAULT NULL,
  `validacao_no_pdf` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = o PDF atual traz o código e o QR Code',
  `cancelado_em` datetime DEFAULT NULL,
  `cancelado_por` int(10) UNSIGNED DEFAULT NULL COMMENT 'Administrador que cancelou',
  `cancelamento_motivo` varchar(500) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `certificados`
--

INSERT INTO `certificados` (`id`, `nome`, `nome_normalizado`, `cpf`, `email`, `matricula`, `curso`, `turma`, `carga_horaria`, `empresa`, `polo`, `local`, `data_inicio`, `data_conclusao`, `data_emissao`, `arquivo_esperado`, `arquivo_caminho`, `nome_arquivo`, `mime_type`, `status`, `extras`, `modelo_id`, `gerado_em`, `email_enviado_em`, `email_envios`, `created_at`, `updated_at`, `codigo_validacao`, `data_validacao`, `status_validacao`, `hash_pdf`, `hash_em`, `validacao_no_pdf`, `cancelado_em`, `cancelado_por`, `cancelamento_motivo`) VALUES
(1, 'Ramon Santos Costa', 'ramon santos costa', '52998224725', 'rscosta@uesc.br', '2026001', 'SESIBA001', '2026-12-T1', '24', 'EMPRESA EXEMPLO LTDA', 'Salvador', 'Salvador', '2026-11-10', '2026-11-25', '2026-12-04', NULL, 'Certificados Assédio- Sistema Fieb - 25.11. 2026 Ramon Santos Costa.pdf.pdf', 'Certificados Assédio- Sistema Fieb - 25.11. 2026 Ramon Santos Costa.pdf.pdf', 'application/pdf', 'inativo', '{\"POLO\":\"Salvador\",\"LOCAL\":\"Salvador\"}', NULL, NULL, NULL, 0, '2026-12-03 20:25:16', '2026-12-04 09:46:18', NULL, NULL, 'valido', NULL, NULL, 0, NULL, NULL, NULL),
(2, 'Joao Marcelo Sao Mateus Gaffree', 'joao marcelo sao mateus gaffree', '11144477735', 'professor.rscosta@gmail.com', '2026003', 'SESIBA001', '2026-12-T1', '2', 'SISTEMA FIEB', 'Salvador', 'Salvador', '2026-11-25', '2026-11-25', '2026-12-04', NULL, 'SESIBA001/2026-12-T1/Certificado - Joao Marcelo Sao Mateus Gaffree.pdf', 'Certificado - Joao Marcelo Sao Mateus Gaffree.pdf', 'application/pdf', 'ativo', '{\"POLO\":\"Salvador\",\"LOCAL\":\"Salvador\"}', 1, '2026-12-05 00:12:33', NULL, 0, '2026-12-03 20:28:18', '2026-12-05 00:12:33', 'RSC-SESI-2026-048365922B4C', '2026-12-05 00:12:33', 'valido', 'ea5100292aad552a3bb462b3afdf50be4f3f1ef51c3546e87e794d6b536605e3', '2026-12-05 00:12:33', 1, NULL, NULL, NULL),
(3, 'Autoria Ead Oficial Teste', 'autoria ead oficial teste', '39053344705', 'autoriaead.oficial@gmail.com', '2026004', 'SESIBA001', '2026-12-T1', '2', 'EMPRESA EXEMPLO LTDA', 'Ilhéus', 'Ilhéus', '2026-11-25', '2026-11-25', '2026-12-04', NULL, 'SESIBA001/2026-12-T1/Certificado - Autoria Ead Oficial Teste.pdf', 'Certificado - Autoria Ead Oficial Teste.pdf', 'application/pdf', 'ativo', '{\"POLO\":\"Ilhéus\",\"LOCAL\":\"Ilhéus\"}', 1, '2026-12-05 00:12:33', NULL, 0, '2026-12-03 20:47:03', '2026-12-05 00:12:33', 'RSC-SESI-2026-C3711E90A25F', '2026-12-05 00:12:33', 'valido', '000564c0e30574503ba1e4752b72bd77dbbb32db8990e7b174d07a479000f49a', '2026-12-05 00:12:33', 1, NULL, NULL, NULL),
(4, 'Jacqueline Louise Carvalho Nascimento', 'jacqueline louise carvalho nascimento', '52998224725', 'jacqueline@fieb.org.br', '2026001', 'SESIBA001', '2026-11-A', '24', 'EMPRESA EXEMPLO LTDA', 'Salvador', 'Salvador', '2026-11-10', '2026-11-25', '2026-11-25', NULL, 'SESIBA001/2026-11-A/Certificado - Jacqueline Louise Carvalho Nascimento.pdf', 'Certificado - Jacqueline Louise Carvalho Nascimento.pdf', 'application/pdf', 'ativo', NULL, 1, '2026-12-05 00:12:33', '2026-12-04 16:09:24', 1, '2026-12-04 15:55:15', '2026-12-05 00:12:33', 'RSC-SESI-2026-4E09D7C962E8', '2026-12-05 00:12:33', 'valido', '6012bf2d3b76887524520ab1196de20311f351c3ac921bb3962688e4c987e629', '2026-12-05 00:12:33', 1, NULL, NULL, NULL),
(5, 'João Pedro Lima', 'joao pedro lima', '11144477735', 'autoriaead.oficial@gmail.com', '2026002', 'SESIBA001', '2026-11-A', '24', 'EMPRESA EXEMPLO LTDA', 'Salvador', 'Salvador', '2026-11-10', '2026-11-25', '2026-11-25', NULL, 'SESIBA001/2026-11-A/Certificado - João Pedro Lima.pdf', 'Certificado - João Pedro Lima.pdf', 'application/pdf', 'ativo', NULL, 1, '2026-12-05 00:12:33', NULL, 0, '2026-12-04 15:55:15', '2026-12-05 00:12:33', 'RSC-SESI-2026-DF4580735FED', '2026-12-05 00:12:33', 'valido', '7b0c746385dae076b535f9a8800f0cb8ebbdd4b6d680259c69ee23f78dba65e3', '2026-12-05 00:12:33', 1, NULL, NULL, NULL),
(6, 'Ana Beatriz Rocha', 'ana beatriz rocha', '39053344705', 'professor.rscosta@gmail.com', '2026003', 'SESIBA001', '2026-11-B', '2', 'CONSTRUTORA EXEMPLO S.A.', 'Ilhéus', 'Ilhéus', '2026-11-25', '2026-11-25', '2026-11-25', NULL, 'SESIBA001/2026-11-B/Certificado - Ana Beatriz Rocha.pdf', 'Certificado - Ana Beatriz Rocha.pdf', 'application/pdf', 'ativo', NULL, 1, '2026-12-05 00:12:33', NULL, 0, '2026-12-04 15:55:15', '2026-12-05 00:12:33', 'RSC-SESI-2026-B2B11943F4D7', '2026-12-05 00:12:33', 'valido', 'c48ed745e5f8921ef5689ccbd40d0f0ceae2f3ad5a6f893ce2a9e2c6caed047e', '2026-12-05 00:12:33', 1, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Estrutura para tabela `codigos_verificacao`
--

CREATE TABLE `codigos_verificacao` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `desafio_hash` char(64) NOT NULL,
  `identificador_hash` char(64) NOT NULL,
  `codigo_hash` char(64) DEFAULT NULL COMMENT 'NULL = consulta sem correspondência (nunca valida)',
  `tentativas` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `expira_em` datetime NOT NULL,
  `usado_em` datetime DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `codigos_verificacao`
--

INSERT INTO `codigos_verificacao` (`id`, `desafio_hash`, `identificador_hash`, `codigo_hash`, `tentativas`, `expira_em`, `usado_em`, `criado_em`) VALUES
(12, 'eb13ec46468977aeb326521118cab5126470d101eee91e86976c0ec82bc3d4fb', 'bdb868d276b65c22771c6193155e6ead068e6fa876fada557549aec0a3cb77ed', NULL, 0, '2026-12-04 16:02:23', NULL, '2026-12-04 15:52:23'),
(13, '6862e104406a11b24404d8bc820369806db965e8e5b1e9e3ec4cbe04f6c12620', 'bdb868d276b65c22771c6193155e6ead068e6fa876fada557549aec0a3cb77ed', '2b0ae6fd548a063d3b8898a2df00f92b2d2895f6f7ca5e29191c0f4084632ca2', 0, '2026-12-04 16:12:25', '2026-12-04 16:03:04', '2026-12-04 16:02:25');

-- --------------------------------------------------------

--
-- Estrutura para tabela `configuracoes`
--

CREATE TABLE `configuracoes` (
  `chave` varchar(80) NOT NULL,
  `valor` text DEFAULT NULL,
  `atualizado_por` int(10) UNSIGNED DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `cursos`
--

CREATE TABLE `cursos` (
  `codigo` varchar(50) NOT NULL,
  `nome` varchar(255) NOT NULL,
  `conteudo_programatico` text DEFAULT NULL COMMENT 'Um tópico por linha (página 2 do certificado)',
  `instrutor_nome` varchar(150) DEFAULT NULL,
  `instrutor_cargo` varchar(80) DEFAULT NULL COMMENT 'Ex.: Instrutora',
  `instrutor_titulacao` varchar(150) DEFAULT NULL,
  `instrutor_registro` varchar(80) DEFAULT NULL COMMENT 'Ex.: MTE 0013645/BA',
  `instrutor_assinatura` varchar(80) DEFAULT NULL COMMENT 'Imagem PNG da assinatura (pasta dos modelos)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `cursos`
--

INSERT INTO `cursos` (`codigo`, `nome`, `conteudo_programatico`, `instrutor_nome`, `instrutor_cargo`, `instrutor_titulacao`, `instrutor_registro`, `instrutor_assinatura`, `created_at`, `updated_at`) VALUES
('SESIBA001', 'Prevenção e Combate ao Assédio: Decisões que Transformam o Ambiente de Trabalho', 'Aplicação: Quando usar EPI;\nResponsabilidades do empregado e do empregador;\nTipos de EPI (Ênfase na especificidade da empresa);\nUso correto e manutenção do EPI.', 'Juliana Santos da Silva', 'Instrutora', 'Técnica de Segurança do Trabalho', 'MTE 0013645/BA', NULL, '2026-12-03 17:33:53', '2026-12-04 15:16:47');

-- --------------------------------------------------------

--
-- Estrutura para tabela `limites_tentativas`
--

CREATE TABLE `limites_tentativas` (
  `chave` char(64) NOT NULL,
  `contador` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `janela_inicio` datetime NOT NULL,
  `expira_em` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `limites_tentativas`
--

INSERT INTO `limites_tentativas` (`chave`, `contador`, `janela_inicio`, `expira_em`) VALUES
('2609a62c4a17396028b4f8bb000d047e3e9190403f8b7f55939b380f8a9e598f', 1, '2026-12-04 16:15:55', '2026-12-05 16:15:55'),
('59bed737155f1b57fafbbe88ccf205a7fe5f9b9e8756a5943892f0fb915b981b', 2, '2026-12-05 00:12:49', '2026-12-05 00:27:49');

-- --------------------------------------------------------

--
-- Estrutura para tabela `logs_consultas`
--

CREATE TABLE `logs_consultas` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  `tipo_consulta` enum('cpf','email','codigo','visualizar','download') NOT NULL,
  `resultado` varchar(30) NOT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `certificado_id` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `logs_consultas`
--

INSERT INTO `logs_consultas` (`id`, `criado_em`, `tipo_consulta`, `resultado`, `ip`, `certificado_id`) VALUES
(1, '2026-12-03 20:26:14', 'cpf', 'codigo_enviado', '::1', 1),
(2, '2026-12-03 20:29:28', 'cpf', 'codigo_enviado', '::1', 2),
(3, '2026-12-03 20:31:02', 'cpf', 'codigo_enviado', '::1', 2),
(4, '2026-12-03 20:38:32', 'cpf', 'codigo_enviado', '::1', 2),
(5, '2026-12-03 20:38:46', 'codigo', 'verificado', '::1', 2),
(6, '2026-12-03 20:40:04', 'cpf', 'inativo', '::1', 1),
(7, '2026-12-03 20:41:52', 'cpf', 'inativo', '::1', 1),
(8, '2026-12-03 20:42:19', 'email', 'inativo', '::1', 1),
(9, '2026-12-03 20:42:48', 'email', 'codigo_enviado', '::1', 2),
(10, '2026-12-03 20:42:57', 'codigo', 'verificado', '::1', 2),
(11, '2026-12-03 20:43:07', 'download', 'sucesso', '::1', 2),
(12, '2026-12-03 20:47:20', 'cpf', 'codigo_enviado', '::1', 3),
(13, '2026-12-03 20:47:33', 'codigo', 'verificado', '::1', 3),
(14, '2026-12-03 20:47:34', 'download', 'sucesso', '::1', 3),
(15, '2026-12-03 21:07:10', 'codigo', 'suporte_aberto', '::1', NULL),
(16, '2026-12-03 21:09:44', 'cpf', 'codigo_enviado', '::1', 3),
(17, '2026-12-03 21:10:00', 'codigo', 'verificado', '::1', 3),
(18, '2026-12-03 21:10:02', 'download', 'sucesso', '::1', 3),
(19, '2026-12-03 21:39:32', 'cpf', 'codigo_enviado', '::1', 3),
(20, '2026-12-03 21:40:22', 'codigo', 'verificado', '::1', 3),
(21, '2026-12-03 21:40:46', 'download', 'sucesso', '::1', 3),
(22, '2026-12-04 15:52:23', 'cpf', 'inativo', '::1', 1),
(23, '2026-12-04 16:02:25', 'cpf', 'codigo_enviado', '::1', 1),
(24, '2026-12-04 16:03:04', 'codigo', 'verificado', '::1', 4),
(25, '2026-12-04 16:03:26', 'download', 'sucesso', '::1', 4),
(26, '2026-12-04 16:03:51', 'download', 'sucesso', '::1', 4),
(27, '2026-12-04 16:04:52', 'visualizar', 'sucesso', '::1', 4),
(28, '2026-12-04 16:15:59', 'codigo', 'suporte_aberto', '::1', NULL);

-- --------------------------------------------------------

--
-- Estrutura para tabela `modelos_certificado`
--

CREATE TABLE `modelos_certificado` (
  `id` int(10) UNSIGNED NOT NULL,
  `nome` varchar(150) NOT NULL,
  `tipo` enum('visual','docx') NOT NULL DEFAULT 'docx' COMMENT 'visual = PHP puro (qualquer hospedagem); docx = Word + LibreOffice',
  `layout` mediumtext DEFAULT NULL COMMENT 'JSON do modelo visual: fundos e caixas de texto',
  `arquivo` varchar(80) NOT NULL COMMENT 'Nome aleatório na pasta MODELOS_PATH',
  `nome_original` varchar(255) NOT NULL,
  `campos` text NOT NULL COMMENT 'JSON: campos encontrados no Word',
  `mapeamento` text NOT NULL COMMENT 'JSON: campo -> origem do valor',
  `cursos` varchar(500) DEFAULT NULL COMMENT 'Códigos de curso que usam este modelo (separados por vírgula)',
  `padrao` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `modelos_certificado`
--

INSERT INTO `modelos_certificado` (`id`, `nome`, `tipo`, `layout`, `arquivo`, `nome_original`, `campos`, `mapeamento`, `cursos`, `padrao`, `created_at`, `updated_at`) VALUES
(1, 'Certificado SESI SST 2026', 'visual', '{\"pagina\":{\"largura\":297,\"altura\":210.02},\"paginas\":[{\"fundo\":\"a9f76aee7aaccce18af6275b4d8e1fe0-89a3ddba.jpg\",\"elementos\":[{\"tipo\":\"imagem\",\"arquivo\":\"a9f76aee7aaccce18af6275b4d8e1fe0-ffabe7ad.png\",\"x\":130.35,\"y\":130.4,\"l\":24,\"a\":25.24,\"rotulo\":\"Assinatura do responsável técnico\"},{\"tipo\":\"texto\",\"texto\":\"Certificamos que **{NOME|maiusculas},** participou do curso de **{TREINAMENTO}**, promovido pela **Escola SESI de Gestão em SST – {POLO},** em parceria com a empresa **{EMPRESA}**, realizado no {DIAPERIODO} **{DATA_TREINAMENTO}**, com carga horária de **{CARGA_HORÁRIA}**, tendo alcançado desempenho satisfatório.\",\"x\":23.92,\"y\":88.84,\"l\":249.17,\"a\":41,\"fonte\":\"Carlito\",\"tamanho\":18,\"entrelinha\":1.47,\"cor\":\"#000000\",\"alinhamento\":\"justificado\"},{\"tipo\":\"texto\",\"texto\":\"{LOCAL}, {DATA_EMISSÃO} {EMISSÃO}\",\"x\":150,\"y\":132.33,\"l\":119.73,\"a\":0,\"fonte\":\"Carlito\",\"tamanho\":15.48,\"entrelinha\":1.2,\"cor\":\"#000000\",\"alinhamento\":\"direita\"},{\"tipo\":\"texto\",\"texto\":\"**{RESPONSÁVEL_TÉCNICO}**\\n*Responsável Técnico*\\n{TITULAÇÃO}\\n{CREA}\",\"x\":87.35,\"y\":155.24,\"l\":110,\"a\":0,\"fonte\":\"Carlito\",\"tamanho\":13.56,\"entrelinha\":1.21,\"cor\":\"#000000\",\"alinhamento\":\"centro\"}]},{\"fundo\":\"a9f76aee7aaccce18af6275b4d8e1fe0-6d7f85ae.jpg\",\"elementos\":[{\"tipo\":\"texto\",\"texto\":\"**CONTEÚDO PROGRAMÁTICO**\",\"x\":28,\"y\":21,\"l\":241,\"a\":0,\"fonte\":\"Carlito\",\"tamanho\":22,\"entrelinha\":1.25,\"cor\":\"#0f4194\",\"alinhamento\":\"centro\"},{\"tipo\":\"texto\",\"texto\":\"{TREINAMENTO}\\nCarga horária: **{CARGA_HORÁRIA}**\",\"x\":40,\"y\":32.5,\"l\":217,\"a\":14,\"fonte\":\"Carlito\",\"tamanho\":12,\"entrelinha\":1.25,\"cor\":\"#4a5b76\",\"alinhamento\":\"centro\"},{\"tipo\":\"texto\",\"texto\":\"{CONTEUDO_PROGRAMATICO|lista}\",\"x\":40,\"y\":63,\"l\":218,\"a\":80,\"fonte\":\"Carlito\",\"tamanho\":15,\"entrelinha\":1.75,\"cor\":\"#1f2a3d\",\"alinhamento\":\"esquerda\"},{\"tipo\":\"imagem\",\"arquivo\":\"{ASSINATURA_INSTRUTOR}\",\"x\":195,\"y\":149,\"l\":50,\"a\":18,\"rotulo\":\"Assinatura do(a) instrutor(a)\"},{\"tipo\":\"texto\",\"texto\":\"**{NOME}**\\n*Participante*\",\"x\":33,\"y\":170,\"l\":90,\"a\":0,\"fonte\":\"Carlito\",\"tamanho\":11,\"entrelinha\":1.3,\"cor\":\"#1f2a3d\",\"alinhamento\":\"centro\"},{\"tipo\":\"texto\",\"texto\":\"**{INSTRUTOR}**\\n*{INSTRUTOR_CARGO}*\\n{INSTRUTOR_TITULACAO}\\n{INSTRUTOR_REGISTRO}\",\"x\":175,\"y\":170,\"l\":90,\"a\":0,\"fonte\":\"Carlito\",\"tamanho\":11,\"entrelinha\":1.3,\"cor\":\"#1f2a3d\",\"alinhamento\":\"centro\"}],\"exigir\":\"CONTEUDO_PROGRAMATICO\"}]}', 'a9f76aee7aaccce18af6275b4d8e1fe0.visual', 'Modelo_Cerficado_-_Mala_Direta_2026', '[\"NOME\",\"TREINAMENTO\",\"POLO\",\"EMPRESA\",\"DIAPERIODO\",\"DATA_TREINAMENTO\",\"CARGA_HORÁRIA\",\"LOCAL\",\"DATA_EMISSÃO\",\"EMISSÃO\",\"RESPONSÁVEL_TÉCNICO\",\"TITULAÇÃO\",\"CREA\",\"CONTEUDO_PROGRAMATICO\",\"INSTRUTOR\",\"INSTRUTOR_CARGO\",\"INSTRUTOR_TITULACAO\",\"INSTRUTOR_REGISTRO\"]', '{\"nome\":{\"tipo\":\"dado\",\"valor\":\"nome\"},\"treinamento\":{\"tipo\":\"dado\",\"valor\":\"curso\"},\"polo\":{\"tipo\":\"extra\",\"valor\":\"POLO\"},\"empresa\":{\"tipo\":\"dado\",\"valor\":\"empresa\"},\"diaperiodo\":{\"tipo\":\"dado\",\"valor\":\"dia_periodo\"},\"data_treinamento\":{\"tipo\":\"dado\",\"valor\":\"periodo\"},\"carga_horaria\":{\"tipo\":\"dado\",\"valor\":\"carga_horaria_texto\"},\"local\":{\"tipo\":\"extra\",\"valor\":\"LOCAL\"},\"data_emissao\":{\"tipo\":\"dado\",\"valor\":\"data_emissao_dia_mes\"},\"emissao\":{\"tipo\":\"dado\",\"valor\":\"ano_emissao\"},\"responsavel_tecnico\":{\"tipo\":\"fixo\",\"valor\":\"Paulo Cézar Santos Silva Júnior\"},\"titulacao\":{\"tipo\":\"fixo\",\"valor\":\"Técnico de Segurança do Trabalho\"},\"crea\":{\"tipo\":\"fixo\",\"valor\":\"MTE 19901\\/BA\"},\"conteudo_programatico\":{\"tipo\":\"dado\",\"valor\":\"conteudo_programatico\"},\"instrutor\":{\"tipo\":\"dado\",\"valor\":\"instrutor\"},\"instrutor_cargo\":{\"tipo\":\"dado\",\"valor\":\"instrutor_cargo\"},\"instrutor_titulacao\":{\"tipo\":\"dado\",\"valor\":\"instrutor_titulacao\"},\"instrutor_registro\":{\"tipo\":\"dado\",\"valor\":\"instrutor_registro\"}}', NULL, 1, '2026-12-03 23:26:20', '2026-12-04 17:11:32');

-- --------------------------------------------------------

--
-- Estrutura para tabela `sincronizacoes`
--

CREATE TABLE `sincronizacoes` (
  `id` int(10) UNSIGNED NOT NULL,
  `iniciado_em` datetime NOT NULL DEFAULT current_timestamp(),
  `finalizado_em` datetime DEFAULT NULL,
  `origem` enum('painel','cli') NOT NULL DEFAULT 'painel',
  `admin_id` int(10) UNSIGNED DEFAULT NULL,
  `arquivos_lidos` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `novos` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `atualizados` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `removidos` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `sem_correspondencia` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `status` enum('executando','sucesso','erro') NOT NULL DEFAULT 'executando',
  `mensagem` varchar(500) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `sincronizacoes`
--

INSERT INTO `sincronizacoes` (`id`, `iniciado_em`, `finalizado_em`, `origem`, `admin_id`, `arquivos_lidos`, `novos`, `atualizados`, `removidos`, `sem_correspondencia`, `status`, `mensagem`) VALUES
(1, '2026-12-03 20:25:35', '2026-12-03 20:25:35', 'painel', 1, 1, 1, 0, 0, 0, 'sucesso', '1 PDF(s) lido(s); 1 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.'),
(2, '2026-12-03 20:25:37', '2026-12-03 20:25:37', 'painel', 1, 1, 0, 0, 0, 0, 'sucesso', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.'),
(3, '2026-12-03 20:25:38', '2026-12-03 20:25:38', 'painel', 1, 1, 0, 0, 0, 0, 'sucesso', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.'),
(4, '2026-12-03 20:25:38', '2026-12-03 20:25:38', 'painel', 1, 1, 0, 0, 0, 0, 'sucesso', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.'),
(5, '2026-12-03 20:25:45', '2026-12-03 20:25:45', 'painel', 1, 1, 0, 0, 0, 0, 'sucesso', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.'),
(6, '2026-12-03 20:25:45', '2026-12-03 20:25:45', 'painel', 1, 1, 0, 0, 0, 0, 'sucesso', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.'),
(7, '2026-12-03 20:25:46', '2026-12-03 20:25:46', 'painel', 1, 1, 0, 0, 0, 0, 'sucesso', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.'),
(8, '2026-12-03 20:25:46', '2026-12-03 20:25:46', 'painel', 1, 1, 0, 0, 0, 0, 'sucesso', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.'),
(9, '2026-12-03 20:25:50', '2026-12-03 20:25:50', 'painel', 1, 1, 0, 0, 0, 0, 'sucesso', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.'),
(10, '2026-12-03 20:28:24', '2026-12-03 20:28:24', 'painel', 1, 1, 0, 0, 0, 0, 'sucesso', '1 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.'),
(11, '2026-12-03 20:30:39', '2026-12-03 20:30:39', 'painel', 1, 2, 0, 0, 0, 1, 'sucesso', '2 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 1 sem correspondência.'),
(12, '2026-12-03 20:30:53', '2026-12-03 20:30:53', 'painel', 1, 2, 0, 0, 0, 1, 'sucesso', '2 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 1 sem correspondência.'),
(13, '2026-12-03 20:30:54', '2026-12-03 20:30:54', 'painel', 1, 2, 0, 0, 0, 1, 'sucesso', '2 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 1 sem correspondência.'),
(14, '2026-12-03 20:39:48', '2026-12-03 20:39:48', 'painel', 1, 2, 2, 0, 1, 0, 'sucesso', '2 PDF(s) lido(s); 2 novo(s) vínculo(s); 0 atualizado(s); 1 removido(s) da pasta; 0 sem correspondência.'),
(15, '2026-12-03 20:39:49', '2026-12-03 20:39:49', 'painel', 1, 2, 0, 0, 0, 0, 'sucesso', '2 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.'),
(16, '2026-12-03 20:47:05', '2026-12-03 20:47:05', 'painel', 1, 3, 1, 0, 0, 0, 'sucesso', '3 PDF(s) lido(s); 1 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.'),
(17, '2026-12-03 20:48:39', '2026-12-03 20:48:39', 'painel', 1, 3, 0, 0, 0, 0, 'sucesso', '3 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.'),
(18, '2026-12-03 21:35:33', '2026-12-03 21:35:33', 'painel', 1, 3, 0, 0, 0, 0, 'sucesso', '3 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 0 sem correspondência.'),
(19, '2026-12-04 08:54:08', '2026-12-04 08:54:08', 'painel', 1, 5, 0, 0, 0, 2, 'sucesso', '5 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 2 sem correspondência.'),
(20, '2026-12-04 08:54:13', '2026-12-04 08:54:13', 'painel', 1, 5, 0, 0, 0, 2, 'sucesso', '5 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 2 sem correspondência.'),
(21, '2026-12-04 08:54:13', '2026-12-04 08:54:13', 'painel', 1, 5, 0, 0, 0, 2, 'sucesso', '5 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 2 sem correspondência.'),
(22, '2026-12-04 11:38:27', '2026-12-04 11:38:27', 'painel', 1, 5, 0, 0, 0, 2, 'sucesso', '5 PDF(s) lido(s); 0 novo(s) vínculo(s); 0 atualizado(s); 0 removido(s) da pasta; 2 sem correspondência.'),
(23, '2026-12-04 15:55:48', '2026-12-04 15:55:48', 'painel', 1, 0, 0, 0, 0, 0, 'erro', 'Nenhum PDF foi encontrado na pasta de certificados. Verifique CERTIFICADOS_PATH e se a pasta está acessível (unidade de rede montada, permissões). Nenhuma alteração foi feita.');

-- --------------------------------------------------------

--
-- Estrutura para tabela `suporte_anexos`
--

CREATE TABLE `suporte_anexos` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `chamado_id` int(10) UNSIGNED NOT NULL,
  `mensagem_id` bigint(20) UNSIGNED NOT NULL,
  `nome_original` varchar(255) NOT NULL,
  `arquivo` varchar(80) NOT NULL COMMENT 'Nome aleatório na pasta SUPORTE_ANEXOS_PATH',
  `tamanho` int(10) UNSIGNED NOT NULL,
  `sha256` char(64) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `suporte_anexos`
--

INSERT INTO `suporte_anexos` (`id`, `chamado_id`, `mensagem_id`, `nome_original`, `arquivo`, `tamanho`, `sha256`, `created_at`) VALUES
(1, 2, 4, 'Certificado_Autoria_Ead_Oficial_Teste_SESI (2).pdf', '2026-12/863bd0c7109fe4dbdfd4bac3303ab03f.pdf', 241157, 'd7b4e4030a529037fe30e2bf5c492a5cef9d12aadb9a06110e995f7dc40549a5', '2026-12-04 16:18:34');

-- --------------------------------------------------------

--
-- Estrutura para tabela `suporte_chamados`
--

CREATE TABLE `suporte_chamados` (
  `id` int(10) UNSIGNED NOT NULL,
  `protocolo` varchar(20) DEFAULT NULL,
  `token_hash` char(64) NOT NULL COMMENT 'HMAC do token do link de acompanhamento',
  `assunto` varchar(30) NOT NULL,
  `nome` varchar(150) NOT NULL,
  `email` varchar(255) NOT NULL,
  `cpf` varchar(11) DEFAULT NULL,
  `telefone` varchar(20) DEFAULT NULL,
  `curso` varchar(255) DEFAULT NULL,
  `data_curso` varchar(60) DEFAULT NULL,
  `status` enum('aberto','em_andamento','respondido','resolvido') NOT NULL DEFAULT 'aberto',
  `ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `suporte_chamados`
--

INSERT INTO `suporte_chamados` (`id`, `protocolo`, `token_hash`, `assunto`, `nome`, `email`, `cpf`, `telefone`, `curso`, `data_curso`, `status`, `ip`, `created_at`, `updated_at`) VALUES
(1, 'SUP-2026-000001', '1880a5c2af12c0f9d1c8fb3dec565ab49af85156d940e278ff146c543abecaba', 'nao_encontrado', 'Ramon Santos Costa', 'rscosta@uesc.br', '02335805576', '73991311894', 'SESI 1', '2026', 'respondido', '::1', '2026-12-03 21:07:06', '2026-12-03 21:09:04'),
(2, 'SUP-2026-000002', '1df1c44698b5600257d9aae5df242fbc8517290cbfc4c97570d09b7583eed23d', 'nao_encontrado', 'RENATO SILVA', 'autoriaead.oficial@gmail.com', '02335805576', '73991311894', 'Curso Assédio', '20/01/2026', 'resolvido', '::1', '2026-12-04 16:15:55', '2026-12-04 16:18:45');

-- --------------------------------------------------------

--
-- Estrutura para tabela `suporte_mensagens`
--

CREATE TABLE `suporte_mensagens` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `chamado_id` int(10) UNSIGNED NOT NULL,
  `autor` enum('participante','equipe') NOT NULL,
  `admin_id` int(10) UNSIGNED DEFAULT NULL,
  `mensagem` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `suporte_mensagens`
--

INSERT INTO `suporte_mensagens` (`id`, `chamado_id`, `autor`, `admin_id`, `mensagem`, `created_at`) VALUES
(1, 1, 'participante', NULL, 'nao consigo acessar o certificado', '2026-12-03 21:07:06'),
(2, 1, 'equipe', 1, 'certificado atualizado.', '2026-12-03 21:09:04'),
(3, 2, 'participante', NULL, 'Solicito o envio do certificado.', '2026-12-04 16:15:55'),
(4, 2, 'equipe', 1, 'Solicitacao antendida. Dados atualizados....pode consultar.', '2026-12-04 16:18:34'),
(5, 2, 'equipe', 1, 'ok', '2026-12-04 16:18:45');

-- --------------------------------------------------------

--
-- Estrutura para tabela `tarefas`
--

CREATE TABLE `tarefas` (
  `id` int(10) UNSIGNED NOT NULL,
  `tipo` enum('gerar','enviar') NOT NULL,
  `descricao` varchar(255) NOT NULL,
  `parametros` text NOT NULL COMMENT 'JSON',
  `total` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `processados` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `sucesso` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `falhas` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `status` enum('pendente','processando','concluida','cancelada') NOT NULL DEFAULT 'pendente',
  `admin_id` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `concluida_em` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `tarefas`
--

INSERT INTO `tarefas` (`id`, `tipo`, `descricao`, `parametros`, `total`, `processados`, `sucesso`, `falhas`, `status`, `admin_id`, `created_at`, `updated_at`, `concluida_em`) VALUES
(1, 'gerar', 'Gerar certificados — 2 aluno(s) selecionado(s)', '{\"modelo_id\":null,\"somente_sem_pdf\":false}', 2, 2, 2, 0, 'concluida', 1, '2026-12-04 08:30:12', '2026-12-04 08:30:15', '2026-12-04 08:30:15'),
(2, 'gerar', 'Gerar certificados — SESIBA001 · turma 2026-12-T1', '{\"modelo_id\":null,\"somente_sem_pdf\":false}', 2, 2, 2, 0, 'concluida', 1, '2026-12-04 14:57:04', '2026-12-04 14:57:06', '2026-12-04 14:57:06'),
(3, 'gerar', 'Gerar certificados — SESIBA001 · turma 2026-12-T1', '{\"modelo_id\":1,\"somente_sem_pdf\":false}', 2, 2, 2, 0, 'concluida', 1, '2026-12-04 15:22:05', '2026-12-04 15:22:06', '2026-12-04 15:22:06'),
(4, 'gerar', 'Gerar certificados — SESIBA001 · turma 2026-11-A', '{\"modelo_id\":1,\"somente_sem_pdf\":false}', 2, 2, 2, 0, 'concluida', 1, '2026-12-04 15:57:43', '2026-12-04 15:57:45', '2026-12-04 15:57:45'),
(5, 'gerar', 'Gerar certificados — 5 aluno(s) selecionado(s)', '{\"modelo_id\":null,\"somente_sem_pdf\":false}', 5, 5, 5, 0, 'concluida', 1, '2026-12-04 16:07:32', '2026-12-04 16:07:35', '2026-12-04 16:07:35'),
(6, 'enviar', 'Enviar por e-mail — 1 aluno(s) selecionado(s)', '{\"assunto\":\"Certificado do curso {curso}\",\"mensagem\":\"Olá, {primeiro_nome}!\\r\\n\\r\\nParabéns pela conclusão do curso {curso}. Seu certificado segue em anexo.\\r\\n\\r\\nVocê também pode consultar e baixar o certificado quando quiser no Portal de Certificados:\\r\\n{link_portal}\\r\\n\\r\\nAtenciosamente,\\r\\nEquipe SESI\",\"somente_nao_enviados\":false}', 1, 1, 1, 0, 'concluida', 1, '2026-12-04 16:09:14', '2026-12-04 16:09:24', '2026-12-04 16:09:24'),
(7, 'gerar', 'Gerar certificados — 5 aluno(s) selecionado(s)', '{\"modelo_id\":null,\"somente_sem_pdf\":false}', 5, 5, 5, 0, 'concluida', 1, '2026-12-05 00:12:33', '2026-12-05 00:12:33', '2026-12-05 00:12:33');

-- --------------------------------------------------------

--
-- Estrutura para tabela `tarefa_itens`
--

CREATE TABLE `tarefa_itens` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `tarefa_id` int(10) UNSIGNED NOT NULL,
  `certificado_id` int(10) UNSIGNED NOT NULL,
  `status` enum('pendente','ok','erro','ignorado') NOT NULL DEFAULT 'pendente',
  `mensagem` varchar(500) DEFAULT NULL,
  `processado_em` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `tarefa_itens`
--

INSERT INTO `tarefa_itens` (`id`, `tarefa_id`, `certificado_id`, `status`, `mensagem`, `processado_em`) VALUES
(1, 1, 3, 'ok', 'SESIBA001/sem-turma/Certificado - Autoria Ead Oficial Teste.pdf', '2026-12-04 08:30:15'),
(2, 1, 2, 'ok', 'SESIBA001/sem-turma/Certificado - Joao Marcelo Sao Mateus Gaffree.pdf', '2026-12-04 08:30:15'),
(3, 2, 3, 'ok', 'SESIBA001/2026-12-T1/Certificado - Autoria Ead Oficial Teste.pdf', '2026-12-04 14:57:06'),
(4, 2, 2, 'ok', 'SESIBA001/2026-12-T1/Certificado - Joao Marcelo Sao Mateus Gaffree.pdf', '2026-12-04 14:57:06'),
(5, 3, 3, 'ok', 'SESIBA001/2026-12-T1/Certificado - Autoria Ead Oficial Teste.pdf', '2026-12-04 15:22:06'),
(6, 3, 2, 'ok', 'SESIBA001/2026-12-T1/Certificado - Joao Marcelo Sao Mateus Gaffree.pdf', '2026-12-04 15:22:06'),
(7, 4, 4, 'ok', 'SESIBA001/2026-11-A/Certificado - Jacqueline Louise Carvalho Nascimento.pdf', '2026-12-04 15:57:45'),
(8, 4, 5, 'ok', 'SESIBA001/2026-11-A/Certificado - João Pedro Lima.pdf', '2026-12-04 15:57:45'),
(9, 5, 6, 'ok', 'SESIBA001/2026-11-B/Certificado - Ana Beatriz Rocha.pdf', '2026-12-04 16:07:35'),
(10, 5, 3, 'ok', 'SESIBA001/2026-12-T1/Certificado - Autoria Ead Oficial Teste.pdf', '2026-12-04 16:07:35'),
(11, 5, 4, 'ok', 'SESIBA001/2026-11-A/Certificado - Jacqueline Louise Carvalho Nascimento.pdf', '2026-12-04 16:07:35'),
(12, 5, 2, 'ok', 'SESIBA001/2026-12-T1/Certificado - Joao Marcelo Sao Mateus Gaffree.pdf', '2026-12-04 16:07:35'),
(13, 5, 5, 'ok', 'SESIBA001/2026-11-A/Certificado - João Pedro Lima.pdf', '2026-12-04 16:07:35'),
(14, 6, 4, 'ok', 'Enviado para jacqueline@fieb.org.br', '2026-12-04 16:09:24'),
(15, 7, 6, 'ok', 'SESIBA001/2026-11-B/Certificado - Ana Beatriz Rocha.pdf', '2026-12-05 00:12:33'),
(16, 7, 3, 'ok', 'SESIBA001/2026-12-T1/Certificado - Autoria Ead Oficial Teste.pdf', '2026-12-05 00:12:33'),
(17, 7, 4, 'ok', 'SESIBA001/2026-11-A/Certificado - Jacqueline Louise Carvalho Nascimento.pdf', '2026-12-05 00:12:33'),
(18, 7, 2, 'ok', 'SESIBA001/2026-12-T1/Certificado - Joao Marcelo Sao Mateus Gaffree.pdf', '2026-12-05 00:12:33'),
(19, 7, 5, 'ok', 'SESIBA001/2026-11-A/Certificado - João Pedro Lima.pdf', '2026-12-05 00:12:33');

-- --------------------------------------------------------

--
-- Estrutura para tabela `validacao_consultas`
--

CREATE TABLE `validacao_consultas` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `codigo` varchar(40) NOT NULL COMMENT 'Código consultado (normalizado)',
  `certificado_id` int(10) UNSIGNED DEFAULT NULL,
  `resultado` enum('valido','cancelado','nao_encontrado','invalido') NOT NULL,
  `origem` enum('qrcode','digitado') NOT NULL DEFAULT 'digitado',
  `consultado_em` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Consultas públicas de validação (sem IP; retenção em VALIDACAO_RETENCAO_DIAS)';

--
-- Despejando dados para a tabela `validacao_consultas`
--

INSERT INTO `validacao_consultas` (`id`, `codigo`, `certificado_id`, `resultado`, `origem`, `consultado_em`) VALUES
(1, 'RSC-SESI-2026-B2B11943F4D7', 6, 'valido', 'qrcode', '2026-12-05 00:12:49'),
(2, 'RSC-SESI-2026-B2B11943F4D7', 6, 'valido', 'digitado', '2026-12-05 00:12:54');

-- --------------------------------------------------------

--
-- Estrutura para tabela `validacao_eventos`
--

CREATE TABLE `validacao_eventos` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `certificado_id` int(10) UNSIGNED NOT NULL,
  `acao` enum('codigo_gerado','pdf_emitido','cancelado','reativado') NOT NULL,
  `detalhe` varchar(500) DEFAULT NULL,
  `admin_id` int(10) UNSIGNED DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Histórico de cada certificado: código, emissão, cancelamento e reativação';

--
-- Despejando dados para a tabela `validacao_eventos`
--

INSERT INTO `validacao_eventos` (`id`, `certificado_id`, `acao`, `detalhe`, `admin_id`, `criado_em`) VALUES
(1, 6, 'codigo_gerado', 'RSC-SESI-2026-B2B11943F4D7', 1, '2026-12-05 00:12:33'),
(2, 6, 'pdf_emitido', 'PDF com código e QR Code', 1, '2026-12-05 00:12:33'),
(3, 3, 'codigo_gerado', 'RSC-SESI-2026-C3711E90A25F', 1, '2026-12-05 00:12:33'),
(4, 3, 'pdf_emitido', 'PDF com código e QR Code', 1, '2026-12-05 00:12:33'),
(5, 4, 'codigo_gerado', 'RSC-SESI-2026-4E09D7C962E8', 1, '2026-12-05 00:12:33'),
(6, 4, 'pdf_emitido', 'PDF com código e QR Code', 1, '2026-12-05 00:12:33'),
(7, 2, 'codigo_gerado', 'RSC-SESI-2026-048365922B4C', 1, '2026-12-05 00:12:33'),
(8, 2, 'pdf_emitido', 'PDF com código e QR Code', 1, '2026-12-05 00:12:33'),
(9, 5, 'codigo_gerado', 'RSC-SESI-2026-DF4580735FED', 1, '2026-12-05 00:12:33'),
(10, 5, 'pdf_emitido', 'PDF com código e QR Code', 1, '2026-12-05 00:12:33');

--
-- Índices para tabelas despejadas
--

--
-- Índices de tabela `administradores`
--
ALTER TABLE `administradores`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_administradores_email` (`email`);

--
-- Índices de tabela `arquivos_sem_correspondencia`
--
ALTER TABLE `arquivos_sem_correspondencia`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_orfaos_arquivo_caminho` (`arquivo_caminho`);

--
-- Índices de tabela `auditoria_admin`
--
ALTER TABLE `auditoria_admin`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_auditoria_data` (`criado_em`),
  ADD KEY `idx_auditoria_admin` (`admin_id`);

--
-- Índices de tabela `certificados`
--
ALTER TABLE `certificados`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_certificados_arquivo_caminho` (`arquivo_caminho`),
  ADD UNIQUE KEY `uq_certificados_codigo_validacao` (`codigo_validacao`),
  ADD KEY `idx_certificados_cpf` (`cpf`),
  ADD KEY `idx_certificados_email` (`email`),
  ADD KEY `idx_certificados_nome_norm` (`nome_normalizado`),
  ADD KEY `idx_certificados_status` (`status`),
  ADD KEY `idx_certificados_nome` (`nome`),
  ADD KEY `idx_certificados_curso_turma` (`curso`,`turma`),
  ADD KEY `idx_certificados_turma` (`turma`),
  ADD KEY `idx_certificados_cpf_curso_turma` (`cpf`,`curso`,`turma`),
  ADD KEY `idx_certificados_matricula` (`matricula`),
  ADD KEY `idx_certificados_email_enviado` (`email_enviado_em`),
  ADD KEY `idx_certificados_status_validacao` (`status_validacao`);

--
-- Índices de tabela `codigos_verificacao`
--
ALTER TABLE `codigos_verificacao`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_codigos_desafio` (`desafio_hash`),
  ADD KEY `idx_codigos_identificador` (`identificador_hash`,`criado_em`),
  ADD KEY `idx_codigos_expira` (`expira_em`);

--
-- Índices de tabela `configuracoes`
--
ALTER TABLE `configuracoes`
  ADD PRIMARY KEY (`chave`);

--
-- Índices de tabela `cursos`
--
ALTER TABLE `cursos`
  ADD PRIMARY KEY (`codigo`);

--
-- Índices de tabela `limites_tentativas`
--
ALTER TABLE `limites_tentativas`
  ADD PRIMARY KEY (`chave`),
  ADD KEY `idx_limites_expira` (`expira_em`);

--
-- Índices de tabela `logs_consultas`
--
ALTER TABLE `logs_consultas`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_logs_consultas_data` (`criado_em`),
  ADD KEY `idx_logs_consultas_cert` (`certificado_id`);

--
-- Índices de tabela `modelos_certificado`
--
ALTER TABLE `modelos_certificado`
  ADD PRIMARY KEY (`id`);

--
-- Índices de tabela `sincronizacoes`
--
ALTER TABLE `sincronizacoes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sincronizacoes_data` (`iniciado_em`);

--
-- Índices de tabela `suporte_anexos`
--
ALTER TABLE `suporte_anexos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_suporte_anexo_arquivo` (`arquivo`),
  ADD KEY `idx_suporte_anexo_msg` (`mensagem_id`),
  ADD KEY `idx_suporte_anexo_chamado` (`chamado_id`);

--
-- Índices de tabela `suporte_chamados`
--
ALTER TABLE `suporte_chamados`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_suporte_protocolo` (`protocolo`),
  ADD KEY `idx_suporte_status` (`status`,`updated_at`),
  ADD KEY `idx_suporte_email` (`email`),
  ADD KEY `idx_suporte_cpf` (`cpf`);

--
-- Índices de tabela `suporte_mensagens`
--
ALTER TABLE `suporte_mensagens`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_suporte_msg_chamado` (`chamado_id`,`id`);

--
-- Índices de tabela `tarefas`
--
ALTER TABLE `tarefas`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tarefas_status` (`status`,`id`);

--
-- Índices de tabela `tarefa_itens`
--
ALTER TABLE `tarefa_itens`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_itens_tarefa_status` (`tarefa_id`,`status`,`id`);

--
-- Índices de tabela `validacao_consultas`
--
ALTER TABLE `validacao_consultas`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_valcons_data` (`consultado_em`),
  ADD KEY `idx_valcons_cert` (`certificado_id`),
  ADD KEY `idx_valcons_codigo` (`codigo`),
  ADD KEY `idx_valcons_resultado` (`resultado`);

--
-- Índices de tabela `validacao_eventos`
--
ALTER TABLE `validacao_eventos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_valev_cert` (`certificado_id`,`criado_em`);

--
-- AUTO_INCREMENT para tabelas despejadas
--

--
-- AUTO_INCREMENT de tabela `administradores`
--
ALTER TABLE `administradores`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de tabela `arquivos_sem_correspondencia`
--
ALTER TABLE `arquivos_sem_correspondencia`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT de tabela `auditoria_admin`
--
ALTER TABLE `auditoria_admin`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=64;

--
-- AUTO_INCREMENT de tabela `certificados`
--
ALTER TABLE `certificados`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT de tabela `codigos_verificacao`
--
ALTER TABLE `codigos_verificacao`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT de tabela `logs_consultas`
--
ALTER TABLE `logs_consultas`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=29;

--
-- AUTO_INCREMENT de tabela `modelos_certificado`
--
ALTER TABLE `modelos_certificado`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de tabela `sincronizacoes`
--
ALTER TABLE `sincronizacoes`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

--
-- AUTO_INCREMENT de tabela `suporte_anexos`
--
ALTER TABLE `suporte_anexos`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de tabela `suporte_chamados`
--
ALTER TABLE `suporte_chamados`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de tabela `suporte_mensagens`
--
ALTER TABLE `suporte_mensagens`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT de tabela `tarefas`
--
ALTER TABLE `tarefas`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT de tabela `tarefa_itens`
--
ALTER TABLE `tarefa_itens`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT de tabela `validacao_consultas`
--
ALTER TABLE `validacao_consultas`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de tabela `validacao_eventos`
--
ALTER TABLE `validacao_eventos`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- Restrições para tabelas despejadas
--

--
-- Restrições para tabelas `suporte_anexos`
--
ALTER TABLE `suporte_anexos`
  ADD CONSTRAINT `fk_suporte_anexo_chamado` FOREIGN KEY (`chamado_id`) REFERENCES `suporte_chamados` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_suporte_anexo_msg` FOREIGN KEY (`mensagem_id`) REFERENCES `suporte_mensagens` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `suporte_mensagens`
--
ALTER TABLE `suporte_mensagens`
  ADD CONSTRAINT `fk_suporte_msg_chamado` FOREIGN KEY (`chamado_id`) REFERENCES `suporte_chamados` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `tarefa_itens`
--
ALTER TABLE `tarefa_itens`
  ADD CONSTRAINT `fk_itens_tarefa` FOREIGN KEY (`tarefa_id`) REFERENCES `tarefas` (`id`) ON DELETE CASCADE;

--
-- Restrições para tabelas `validacao_consultas`
--
ALTER TABLE `validacao_consultas`
  ADD CONSTRAINT `fk_valcons_cert` FOREIGN KEY (`certificado_id`) REFERENCES `certificados` (`id`) ON DELETE SET NULL;

--
-- Restrições para tabelas `validacao_eventos`
--
ALTER TABLE `validacao_eventos`
  ADD CONSTRAINT `fk_valev_cert` FOREIGN KEY (`certificado_id`) REFERENCES `certificados` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
