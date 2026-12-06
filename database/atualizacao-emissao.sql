-- =====================================================================
-- ATUALIZAÇÃO: emissão automática de certificados + modelo visual (PDF em PHP puro) + polo e local.
--
-- Pode ser executado em QUALQUER situação e QUANTAS VEZES quiser:
-- o script verifica o que já existe e só cria o que falta.
-- phpMyAdmin: selecione o banco portal_certificados_sesi › Importar › este arquivo.
-- Instalação nova: não é necessário (já está no schema.sql).
-- =====================================================================

-- 1) Novas colunas da tabela certificados
SET NAMES utf8mb4; -- textos com acento corretos em qualquer cliente (phpMyAdmin, linha de comando)

SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'extras') = 0,
  'ALTER TABLE certificados ADD COLUMN extras TEXT NULL COMMENT ''JSON: colunas extras da planilha (ex.: POLO, LOCAL)'' AFTER status', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'modelo_id') = 0,
  'ALTER TABLE certificados ADD COLUMN modelo_id INT UNSIGNED NULL COMMENT ''Modelo usado na última geração automática'' AFTER extras', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'gerado_em') = 0,
  'ALTER TABLE certificados ADD COLUMN gerado_em DATETIME NULL COMMENT ''Última geração automática do PDF'' AFTER modelo_id', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'email_enviado_em') = 0,
  'ALTER TABLE certificados ADD COLUMN email_enviado_em DATETIME NULL COMMENT ''Último envio do certificado por e-mail'' AFTER gerado_em', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'email_envios') = 0,
  'ALTER TABLE certificados ADD COLUMN email_envios INT UNSIGNED NOT NULL DEFAULT 0 AFTER email_enviado_em', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND INDEX_NAME = 'idx_certificados_email_enviado') = 0,
  'ALTER TABLE certificados ADD KEY idx_certificados_email_enviado (email_enviado_em)', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;

-- 2) Tabelas de modelos e de tarefas em lote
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

-- 3) Colunas do modelo visual (para quem criou modelos_certificado na versão anterior)
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'modelos_certificado' AND COLUMN_NAME = 'tipo') = 0,
  'ALTER TABLE modelos_certificado ADD COLUMN tipo ENUM(''visual'',''docx'') NOT NULL DEFAULT ''docx'' COMMENT ''visual = PHP puro (qualquer hospedagem); docx = Word + LibreOffice'' AFTER nome', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'modelos_certificado' AND COLUMN_NAME = 'layout') = 0,
  'ALTER TABLE modelos_certificado ADD COLUMN layout MEDIUMTEXT NULL COMMENT ''JSON do modelo visual: fundos e caixas de texto'' AFTER tipo', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;

-- 4) Polo e local como colunas padrão (saem no certificado: "Polo Ilhéus", "Ilhéus, 25 de novembro de 2026")
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'polo') = 0,
  'ALTER TABLE certificados ADD COLUMN polo VARCHAR(120) NULL COMMENT ''Polo/unidade SESI impresso no certificado (ex.: Ilhéus)'' AFTER empresa', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'local') = 0,
  'ALTER TABLE certificados ADD COLUMN local VARCHAR(120) NULL COMMENT ''Cidade da emissão impressa no certificado (ex.: Ilhéus)'' AFTER polo', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
-- Traz POLO/LOCAL que tenham sido importados antes como colunas extras
UPDATE certificados SET polo = JSON_UNQUOTE(JSON_EXTRACT(extras, '$.POLO'))
 WHERE (polo IS NULL OR polo = '') AND extras IS NOT NULL AND JSON_VALID(extras) AND JSON_EXTRACT(extras, '$.POLO') IS NOT NULL;
UPDATE certificados SET local = JSON_UNQUOTE(JSON_EXTRACT(extras, '$.LOCAL'))
 WHERE (local IS NULL OR local = '') AND extras IS NOT NULL AND JSON_VALID(extras) AND JSON_EXTRACT(extras, '$.LOCAL') IS NOT NULL;

-- 5) Configurações pelo painel (pasta dos certificados etc.) e administrador padrão
CREATE TABLE IF NOT EXISTS configuracoes (
  chave          VARCHAR(80)  NOT NULL,
  valor          TEXT         NULL,
  atualizado_por INT UNSIGNED NULL,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (chave)
) ENGINE=InnoDB;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'administradores' AND COLUMN_NAME = 'trocar_senha') = 0,
  'ALTER TABLE administradores ADD COLUMN trocar_senha TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = deve trocar a senha no próximo acesso'' AFTER ativo', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
-- Administrador padrão: admin@sesi.local / SesiAdmin@2026 (troca de senha obrigatória no primeiro acesso)
INSERT IGNORE INTO administradores (nome, email, senha_hash, ativo, trocar_senha)
VALUES ('Administrador SESI', 'admin@sesi.local', '$2y$12$wieNGmdPN6xI3Nij2p8B0eETGHZ/sZBtqy04NfqD.ZJqdnCwEqO8G', 1, 1);

-- 6) Página 2 do certificado: conteúdo programático e instrutor por curso
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cursos' AND COLUMN_NAME = 'conteudo_programatico') = 0,
  'ALTER TABLE cursos ADD COLUMN conteudo_programatico TEXT NULL COMMENT ''Um tópico por linha (página 2 do certificado)'' AFTER nome', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cursos' AND COLUMN_NAME = 'instrutor_nome') = 0,
  'ALTER TABLE cursos ADD COLUMN instrutor_nome VARCHAR(150) NULL AFTER conteudo_programatico', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cursos' AND COLUMN_NAME = 'instrutor_cargo') = 0,
  'ALTER TABLE cursos ADD COLUMN instrutor_cargo VARCHAR(80) NULL COMMENT ''Ex.: Instrutora'' AFTER instrutor_nome', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cursos' AND COLUMN_NAME = 'instrutor_titulacao') = 0,
  'ALTER TABLE cursos ADD COLUMN instrutor_titulacao VARCHAR(150) NULL AFTER instrutor_cargo', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cursos' AND COLUMN_NAME = 'instrutor_registro') = 0,
  'ALTER TABLE cursos ADD COLUMN instrutor_registro VARCHAR(80) NULL COMMENT ''Ex.: MTE 0013645/BA'' AFTER instrutor_titulacao', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cursos' AND COLUMN_NAME = 'instrutor_assinatura') = 0,
  'ALTER TABLE cursos ADD COLUMN instrutor_assinatura VARCHAR(80) NULL COMMENT ''Imagem PNG da assinatura (pasta dos modelos)'' AFTER instrutor_registro', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
UPDATE cursos SET conteudo_programatico = 'Aplicação: Quando usar EPI;\nResponsabilidades do empregado e do empregador;\nTipos de EPI (Ênfase na especificidade da empresa);\nUso correto e manutenção do EPI.',
       instrutor_nome = 'Juliana Santos da Silva', instrutor_cargo = 'Instrutora', instrutor_titulacao = 'Técnica de Segurança do Trabalho', instrutor_registro = 'MTE 0013645/BA'
 WHERE codigo = 'SESIBA001' AND conteudo_programatico IS NULL AND instrutor_nome IS NULL;

-- 7) Validação de autenticidade: código único, hash do PDF, cancelamento e histórico de consultas
--    Incremental e reversível: só ACRESCENTA colunas e tabelas; nenhum dado existente é apagado ou alterado.
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'codigo_validacao') = 0,
  'ALTER TABLE certificados ADD COLUMN codigo_validacao VARCHAR(40) NULL COMMENT ''Código público de validação (aleatório, permanente)''', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'data_validacao') = 0,
  'ALTER TABLE certificados ADD COLUMN data_validacao DATETIME NULL COMMENT ''Quando o código de validação foi gerado''', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'status_validacao') = 0,
  'ALTER TABLE certificados ADD COLUMN status_validacao ENUM(''valido'',''cancelado'') NOT NULL DEFAULT ''valido''', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'hash_pdf') = 0,
  'ALTER TABLE certificados ADD COLUMN hash_pdf CHAR(64) NULL COMMENT ''SHA-256 do PDF final (integridade)''', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'hash_em') = 0,
  'ALTER TABLE certificados ADD COLUMN hash_em DATETIME NULL', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'validacao_no_pdf') = 0,
  'ALTER TABLE certificados ADD COLUMN validacao_no_pdf TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1 = o PDF atual traz o código e o QR Code''', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'cancelado_em') = 0,
  'ALTER TABLE certificados ADD COLUMN cancelado_em DATETIME NULL', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'cancelado_por') = 0,
  'ALTER TABLE certificados ADD COLUMN cancelado_por INT UNSIGNED NULL COMMENT ''Administrador que cancelou''', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND COLUMN_NAME = 'cancelamento_motivo') = 0,
  'ALTER TABLE certificados ADD COLUMN cancelamento_motivo VARCHAR(500) NULL', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND INDEX_NAME = 'uq_certificados_codigo_validacao') = 0,
  'ALTER TABLE certificados ADD UNIQUE KEY uq_certificados_codigo_validacao (codigo_validacao)', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;
SET @ddl := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificados' AND INDEX_NAME = 'idx_certificados_status_validacao') = 0,
  'ALTER TABLE certificados ADD KEY idx_certificados_status_validacao (status_validacao)', 'DO 0');
PREPARE comando FROM @ddl; EXECUTE comando; DEALLOCATE PREPARE comando;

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

SELECT 'Atualização concluída: emissão e validação de certificados prontas.' AS resultado;
