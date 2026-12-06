-- =====================================================================
-- Portal de Consulta de Certificados SESI — MySQL 8
-- Execute: mysql -u root -p < database/schema.sql
-- =====================================================================

SET NAMES utf8mb4; -- textos com acento corretos em qualquer cliente (phpMyAdmin, linha de comando)

CREATE DATABASE IF NOT EXISTS portal_certificados_sesi
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE portal_certificados_sesi;

-- ---------------------------------------------------------------------
-- Cursos (código -> nome exibido ao participante)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cursos (
  codigo      VARCHAR(50)  NOT NULL,
  nome        VARCHAR(255) NOT NULL,
  conteudo_programatico TEXT NULL COMMENT 'Um tópico por linha (página 2 do certificado)',
  instrutor_nome        VARCHAR(150) NULL,
  instrutor_cargo       VARCHAR(80)  NULL COMMENT 'Ex.: Instrutora',
  instrutor_titulacao   VARCHAR(150) NULL COMMENT 'Ex.: Técnica de Segurança do Trabalho',
  instrutor_registro    VARCHAR(80)  NULL COMMENT 'Ex.: MTE 0013645/BA',
  instrutor_assinatura  VARCHAR(80)  NULL COMMENT 'Imagem PNG da assinatura (pasta dos modelos)',
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (codigo)
) ENGINE=InnoDB;

INSERT INTO cursos (codigo, nome, conteudo_programatico, instrutor_nome, instrutor_cargo, instrutor_titulacao, instrutor_registro) VALUES
  ('SESIBA001', 'Prevenção e Combate ao Assédio: Decisões que Transformam o Ambiente de Trabalho',
   'Aplicação: Quando usar EPI;\nResponsabilidades do empregado e do empregador;\nTipos de EPI (Ênfase na especificidade da empresa);\nUso correto e manutenção do EPI.',
   'Juliana Santos da Silva', 'Instrutora', 'Técnica de Segurança do Trabalho', 'MTE 0013645/BA')
ON DUPLICATE KEY UPDATE nome = VALUES(nome);

-- ---------------------------------------------------------------------
-- Certificados (índice de consulta; o PDF fica na pasta local CERTIFICADOS_PATH)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS certificados (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome              VARCHAR(255) NOT NULL,
  nome_normalizado  VARCHAR(255) NOT NULL COMMENT 'Nome sem acentos/minúsculo, usado na associação com os PDFs',
  cpf               VARCHAR(11)  NULL     COMMENT 'Somente dígitos',
  email             VARCHAR(255) NULL     COMMENT 'Minúsculo e sem espaços',
  matricula         VARCHAR(50)  NULL,
  curso             VARCHAR(255) NOT NULL COMMENT 'Código ou nome do curso/evento',
  turma             VARCHAR(100) NULL     COMMENT 'Turma/classe (opcional)',
  carga_horaria     VARCHAR(20)  NULL,
  empresa           VARCHAR(255) NULL,
  polo              VARCHAR(120) NULL COMMENT 'Polo/unidade SESI impresso no certificado (ex.: Ilhéus)',
  local             VARCHAR(120) NULL COMMENT 'Cidade da emissão impressa no certificado (ex.: Ilhéus)',
  data_inicio       DATE         NULL,
  data_conclusao    DATE         NULL,
  data_emissao      DATE         NULL,
  arquivo_esperado  VARCHAR(255) NULL     COMMENT 'Nome do PDF informado na planilha (opcional)',
  arquivo_caminho   VARCHAR(500) NULL     COMMENT 'Caminho do PDF relativo à pasta CERTIFICADOS_PATH',
  nome_arquivo      VARCHAR(255) NULL,
  mime_type         VARCHAR(100) NULL,
  status            ENUM('ativo','inativo') NOT NULL DEFAULT 'ativo',
  extras            TEXT         NULL     COMMENT 'JSON: colunas extras da planilha (ex.: POLO, LOCAL)',
  modelo_id         INT UNSIGNED NULL     COMMENT 'Modelo usado na última geração automática',
  gerado_em         DATETIME     NULL     COMMENT 'Última geração automática do PDF',
  email_enviado_em  DATETIME     NULL     COMMENT 'Último envio do certificado por e-mail',
  email_envios      INT UNSIGNED NOT NULL DEFAULT 0,
  codigo_validacao  VARCHAR(40)  NULL     COMMENT 'Código público de validação (aleatório, permanente)',
  data_validacao    DATETIME     NULL     COMMENT 'Quando o código de validação foi gerado',
  status_validacao  ENUM('valido','cancelado') NOT NULL DEFAULT 'valido',
  hash_pdf          CHAR(64)     NULL     COMMENT 'SHA-256 do PDF final (integridade)',
  hash_em           DATETIME     NULL,
  validacao_no_pdf  TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = o PDF atual traz o código e o QR Code',
  cancelado_em      DATETIME     NULL,
  cancelado_por     INT UNSIGNED NULL     COMMENT 'Administrador que cancelou',
  cancelamento_motivo VARCHAR(500) NULL,
  created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_certificados_arquivo_caminho (arquivo_caminho),
  KEY idx_certificados_email_enviado (email_enviado_em),
  KEY idx_certificados_cpf (cpf),
  KEY idx_certificados_email (email),
  KEY idx_certificados_nome_norm (nome_normalizado),
  KEY idx_certificados_status (status),
  KEY idx_certificados_nome (nome),
  KEY idx_certificados_curso_turma (curso, turma),
  KEY idx_certificados_turma (turma),
  KEY idx_certificados_cpf_curso_turma (cpf, curso, turma),
  KEY idx_certificados_matricula (matricula),
  UNIQUE KEY uq_certificados_codigo_validacao (codigo_validacao),
  KEY idx_certificados_status_validacao (status_validacao)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Logs de consultas públicas (não armazena o CPF/e-mail pesquisado)
-- O IP é apagado após LOG_RETENCAO_DIAS (bin/limpeza.php).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS logs_consultas (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  criado_em       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  tipo_consulta   ENUM('cpf','email','codigo','visualizar','download') NOT NULL,
  resultado       VARCHAR(30)  NOT NULL,
  ip              VARCHAR(45)  NULL,
  certificado_id  INT UNSIGNED NULL,
  PRIMARY KEY (id),
  KEY idx_logs_consultas_data (criado_em),
  KEY idx_logs_consultas_cert (certificado_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Códigos temporários de confirmação (segundo fator por e-mail)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS codigos_verificacao (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  desafio_hash        CHAR(64)    NOT NULL,
  identificador_hash  CHAR(64)    NOT NULL,
  codigo_hash         CHAR(64)    NULL COMMENT 'NULL = consulta sem correspondência (nunca valida)',
  tentativas          TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expira_em           DATETIME    NOT NULL,
  usado_em            DATETIME    NULL,
  criado_em           DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_codigos_desafio (desafio_hash),
  KEY idx_codigos_identificador (identificador_hash, criado_em),
  KEY idx_codigos_expira (expira_em)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Limitação de tentativas (chaves são HMAC; nenhum dado pessoal em claro)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS limites_tentativas (
  chave         CHAR(64)  NOT NULL,
  contador      INT UNSIGNED NOT NULL DEFAULT 0,
  janela_inicio DATETIME  NOT NULL,
  expira_em     DATETIME  NOT NULL,
  PRIMARY KEY (chave),
  KEY idx_limites_expira (expira_em)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Administradores
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS administradores (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome          VARCHAR(150) NOT NULL,
  email         VARCHAR(255) NOT NULL,
  senha_hash    VARCHAR(255) NOT NULL,
  ativo         TINYINT(1)   NOT NULL DEFAULT 1,
  trocar_senha  TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = deve trocar a senha no próximo acesso',
  ultimo_login  DATETIME     NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_administradores_email (email)
) ENGINE=InnoDB;

-- Administrador padrão para o primeiro acesso (a senha DEVE ser trocada no primeiro login).
--   E-mail: admin@sesi.local   Senha inicial: SesiAdmin@2026
-- Depois de entrar, cadastre os administradores reais em Sistema › Administradores e desative este.
INSERT IGNORE INTO administradores (nome, email, senha_hash, ativo, trocar_senha)
VALUES ('Administrador SESI', 'admin@sesi.local', '$2y$12$wieNGmdPN6xI3Nij2p8B0eETGHZ/sZBtqy04NfqD.ZJqdnCwEqO8G', 1, 1);

-- ---------------------------------------------------------------------
-- Configurações alteradas pelo painel (ex.: pasta dos certificados ao mudar de servidor)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS configuracoes (
  chave          VARCHAR(80)  NOT NULL,
  valor          TEXT         NULL,
  atualizado_por INT UNSIGNED NULL,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (chave)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Auditoria das ações administrativas
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS auditoria_admin (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  criado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  admin_id    INT UNSIGNED NULL,
  acao        VARCHAR(60)  NOT NULL,
  detalhes    VARCHAR(1000) NULL,
  ip          VARCHAR(45)  NULL,
  PRIMARY KEY (id),
  KEY idx_auditoria_data (criado_em),
  KEY idx_auditoria_admin (admin_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Registros de sincronização com a pasta de certificados
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sincronizacoes (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  iniciado_em          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finalizado_em        DATETIME     NULL,
  origem               ENUM('painel','cli') NOT NULL DEFAULT 'painel',
  admin_id             INT UNSIGNED NULL,
  arquivos_lidos       INT UNSIGNED NOT NULL DEFAULT 0,
  novos                INT UNSIGNED NOT NULL DEFAULT 0,
  atualizados          INT UNSIGNED NOT NULL DEFAULT 0,
  removidos            INT UNSIGNED NOT NULL DEFAULT 0,
  sem_correspondencia  INT UNSIGNED NOT NULL DEFAULT 0,
  status               ENUM('executando','sucesso','erro') NOT NULL DEFAULT 'executando',
  mensagem             VARCHAR(500) NULL,
  PRIMARY KEY (id),
  KEY idx_sincronizacoes_data (iniciado_em)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- PDFs da pasta sem participante correspondente
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS arquivos_sem_correspondencia (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  arquivo_caminho  VARCHAR(500) NOT NULL,
  nome_arquivo   VARCHAR(255) NOT NULL,
  motivo         VARCHAR(255) NOT NULL,
  detectado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orfaos_arquivo_caminho (arquivo_caminho)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Suporte: solicitações dos participantes e respostas da equipe
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS suporte_chamados (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  protocolo      VARCHAR(20)  NULL,
  token_hash     CHAR(64)     NOT NULL COMMENT 'HMAC do token do link de acompanhamento',
  assunto        VARCHAR(30)  NOT NULL,
  nome           VARCHAR(150) NOT NULL,
  email          VARCHAR(255) NOT NULL,
  cpf            VARCHAR(11)  NULL,
  telefone       VARCHAR(20)  NULL,
  curso          VARCHAR(255) NULL,
  data_curso     VARCHAR(60)  NULL,
  status         ENUM('aberto','em_andamento','respondido','resolvido') NOT NULL DEFAULT 'aberto',
  ip             VARCHAR(45)  NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_suporte_protocolo (protocolo),
  KEY idx_suporte_status (status, updated_at),
  KEY idx_suporte_email (email),
  KEY idx_suporte_cpf (cpf)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS suporte_mensagens (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  chamado_id   INT UNSIGNED NOT NULL,
  autor        ENUM('participante','equipe') NOT NULL,
  admin_id     INT UNSIGNED NULL,
  mensagem     TEXT         NOT NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_suporte_msg_chamado (chamado_id, id),
  CONSTRAINT fk_suporte_msg_chamado FOREIGN KEY (chamado_id) REFERENCES suporte_chamados (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS suporte_anexos (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  chamado_id     INT UNSIGNED NOT NULL,
  mensagem_id    BIGINT UNSIGNED NOT NULL,
  nome_original  VARCHAR(255) NOT NULL,
  arquivo        VARCHAR(80)  NOT NULL COMMENT 'Nome aleatório na pasta SUPORTE_ANEXOS_PATH',
  tamanho        INT UNSIGNED NOT NULL,
  sha256         CHAR(64)     NOT NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_suporte_anexo_arquivo (arquivo),
  KEY idx_suporte_anexo_msg (mensagem_id),
  KEY idx_suporte_anexo_chamado (chamado_id),
  CONSTRAINT fk_suporte_anexo_chamado FOREIGN KEY (chamado_id) REFERENCES suporte_chamados (id) ON DELETE CASCADE,
  CONSTRAINT fk_suporte_anexo_msg FOREIGN KEY (mensagem_id) REFERENCES suporte_mensagens (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Emissão automática: modelos visuais, tarefas em lote (gerar / enviar)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS modelos_certificado (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome          VARCHAR(150) NOT NULL,
  tipo          ENUM('visual','docx') NOT NULL DEFAULT 'visual' COMMENT 'visual = arte + campos, PDF em PHP puro; docx = formato antigo do Word, não é mais usado',
  layout        MEDIUMTEXT   NULL     COMMENT 'JSON do modelo visual: fundos e caixas de texto',
  arquivo       VARCHAR(80)  NOT NULL COMMENT 'Nome aleatório na pasta MODELOS_PATH',
  nome_original VARCHAR(255) NOT NULL,
  campos        TEXT         NOT NULL COMMENT 'JSON: campos usados no modelo',
  mapeamento    TEXT         NOT NULL COMMENT 'JSON: campo -> origem do valor',
  cursos        VARCHAR(500) NULL     COMMENT 'Códigos de curso que usam este modelo (separados por vírgula)',
  padrao        TINYINT(1)   NOT NULL DEFAULT 0,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tarefas (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tipo          ENUM('gerar','enviar') NOT NULL,
  descricao     VARCHAR(255) NOT NULL,
  parametros    TEXT         NOT NULL COMMENT 'JSON',
  total         INT UNSIGNED NOT NULL DEFAULT 0,
  processados   INT UNSIGNED NOT NULL DEFAULT 0,
  sucesso       INT UNSIGNED NOT NULL DEFAULT 0,
  falhas        INT UNSIGNED NOT NULL DEFAULT 0,
  status        ENUM('pendente','processando','concluida','cancelada') NOT NULL DEFAULT 'pendente',
  admin_id      INT UNSIGNED NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  concluida_em  DATETIME     NULL,
  PRIMARY KEY (id),
  KEY idx_tarefas_status (status, id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tarefa_itens (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tarefa_id       INT UNSIGNED NOT NULL,
  certificado_id  INT UNSIGNED NOT NULL,
  status          ENUM('pendente','ok','erro','ignorado') NOT NULL DEFAULT 'pendente',
  mensagem        VARCHAR(500) NULL,
  processado_em   DATETIME     NULL,
  PRIMARY KEY (id),
  KEY idx_itens_tarefa_status (tarefa_id, status, id),
  CONSTRAINT fk_itens_tarefa FOREIGN KEY (tarefa_id) REFERENCES tarefas (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Usuário de aplicação com privilégios mínimos (ajuste a senha!)
-- ---------------------------------------------------------------------
-- CREATE USER IF NOT EXISTS 'portal_sesi'@'localhost' IDENTIFIED BY 'TROQUE_ESTA_SENHA';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON portal_certificados_sesi.* TO 'portal_sesi'@'localhost';
-- FLUSH PRIVILEGES;

-- Validação de autenticidade (consultas públicas e histórico de cada certificado)
CREATE TABLE IF NOT EXISTS validacao_consultas (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo          VARCHAR(40)  NOT NULL COMMENT 'Código consultado (normalizado)',
  certificado_id  INT UNSIGNED NULL,
  resultado       ENUM('valido','cancelado','nao_encontrado','invalido') NOT NULL,
  origem          ENUM('qrcode','digitado') NOT NULL DEFAULT 'digitado',
  consultado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_valcons_data (consultado_em),
  KEY idx_valcons_cert (certificado_id),
  KEY idx_valcons_codigo (codigo),
  KEY idx_valcons_resultado (resultado),
  CONSTRAINT fk_valcons_cert FOREIGN KEY (certificado_id) REFERENCES certificados (id) ON DELETE SET NULL
) ENGINE=InnoDB COMMENT='Consultas públicas de validação (sem IP; retenção em VALIDACAO_RETENCAO_DIAS)';

CREATE TABLE IF NOT EXISTS validacao_eventos (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  certificado_id  INT UNSIGNED NOT NULL,
  acao            ENUM('codigo_gerado','pdf_emitido','cancelado','reativado') NOT NULL,
  detalhe         VARCHAR(500) NULL,
  admin_id        INT UNSIGNED NULL,
  criado_em       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_valev_cert (certificado_id, criado_em),
  CONSTRAINT fk_valev_cert FOREIGN KEY (certificado_id) REFERENCES certificados (id) ON DELETE CASCADE
) ENGINE=InnoDB COMMENT='Histórico de cada certificado: código, emissão, cancelamento e reativação';
