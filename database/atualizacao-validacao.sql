-- =====================================================================
-- Portal de Certificados SESI — Módulo de VALIDAÇÃO E AUTENTICIDADE
-- Pode ser executado mais de uma vez (idempotente). Só acrescenta colunas e tabelas.
--
-- ANTES DE RODAR, FAÇA BACKUP: phpMyAdmin › selecione o banco › Exportar › Executar.
-- Para desfazer (reverter), veja database/reverter-validacao.sql.
-- Depois de rodar: Painel › Validação › "Gerar códigos dos certificados anteriores".
-- =====================================================================
SET NAMES utf8mb4;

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

SELECT 'Validação de certificados instalada.' AS resultado;
