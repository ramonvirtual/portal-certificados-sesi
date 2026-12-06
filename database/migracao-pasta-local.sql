-- =====================================================================
-- Use APENAS se você já criou o banco com a versão anterior (Google Drive).
-- Instalação nova: basta executar database/schema.sql.
-- mysql -u root -p portal_certificados_sesi < database/migracao-pasta-local.sql
-- =====================================================================
SET NAMES utf8mb4; -- textos com acento corretos em qualquer cliente (phpMyAdmin, linha de comando)

ALTER TABLE certificados
  CHANGE drive_file_id arquivo_caminho VARCHAR(500) NULL COMMENT 'Caminho do PDF relativo à pasta CERTIFICADOS_PATH';
ALTER TABLE certificados RENAME INDEX uq_certificados_drive_file_id TO uq_certificados_arquivo_caminho;

ALTER TABLE arquivos_sem_correspondencia
  CHANGE drive_file_id arquivo_caminho VARCHAR(500) NOT NULL;
ALTER TABLE arquivos_sem_correspondencia RENAME INDEX uq_orfaos_drive_file_id TO uq_orfaos_arquivo_caminho;

-- Os IDs do Google Drive não valem para a pasta local: limpe os vínculos e sincronize novamente pelo painel.
UPDATE certificados SET arquivo_caminho = NULL, mime_type = NULL;
DELETE FROM arquivos_sem_correspondencia;
