-- ============================================================================
-- FOOD HUB — MIGRAÇÃO PARA MULTIEMPRESA (SaaS)
-- Para bancos criados ANTES do multiempresa. Não perde nenhum dado: tudo o que já
-- existe passa a pertencer à empresa 1.
--
-- Como usar:   mysql -u root foodhub < database/migracao_multiempresa.sql
-- Pode ser executada mais de uma vez (IF NOT EXISTS / IF EXISTS). Faça backup antes:
--              mysqldump -u root foodhub > backup_antes_multiempresa.sql
-- Requer MariaDB (XAMPP). Banco novo? Use só foodhub_completo.sql.
-- ============================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS empresa (
    id_empresa    INT AUTO_INCREMENT PRIMARY KEY,
    nome          VARCHAR(100) NOT NULL,
    slug          VARCHAR(40)  NOT NULL UNIQUE,
    cnpj          CHAR(14)     NULL,
    email_contato VARCHAR(120) NULL,
    telefone      VARCHAR(20)  NULL,
    status        ENUM('ativa','suspensa','cancelada') NOT NULL DEFAULT 'ativa',
    data_criacao  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO empresa (id_empresa, nome, slug) VALUES (1, 'FOOD HUB Demonstração', 'demo');

-- 1) coluna id_empresa (os dados atuais caem na empresa 1 pelo DEFAULT) -----------------------
ALTER TABLE usuario            ADD COLUMN IF NOT EXISTS id_empresa INT NOT NULL DEFAULT 1 AFTER id_usuario;
ALTER TABLE categoria          ADD COLUMN IF NOT EXISTS id_empresa INT NOT NULL DEFAULT 1 AFTER id_categoria;
ALTER TABLE produto            ADD COLUMN IF NOT EXISTS id_empresa INT NOT NULL DEFAULT 1 AFTER id_produto;
ALTER TABLE insumo             ADD COLUMN IF NOT EXISTS id_empresa INT NOT NULL DEFAULT 1 AFTER id_insumo;
ALTER TABLE movimento_estoque  ADD COLUMN IF NOT EXISTS id_empresa INT NOT NULL DEFAULT 1 AFTER id_movimento;
ALTER TABLE mesa               ADD COLUMN IF NOT EXISTS id_empresa INT NOT NULL DEFAULT 1 AFTER id_mesa;
ALTER TABLE entregador         ADD COLUMN IF NOT EXISTS id_empresa INT NOT NULL DEFAULT 1 AFTER id_entregador;
ALTER TABLE pedido             ADD COLUMN IF NOT EXISTS id_empresa INT NOT NULL DEFAULT 1 AFTER id_pedido;
ALTER TABLE garcom             ADD COLUMN IF NOT EXISTS id_empresa INT NOT NULL DEFAULT 1 AFTER id_garcom;
ALTER TABLE taxa_servico       ADD COLUMN IF NOT EXISTS id_empresa INT NOT NULL DEFAULT 1 AFTER id_taxa;
ALTER TABLE fechamento_caixa   ADD COLUMN IF NOT EXISTS id_empresa INT NOT NULL DEFAULT 1 AFTER id_fechamento;
ALTER TABLE conta_financeira   ADD COLUMN IF NOT EXISTS id_empresa INT NOT NULL DEFAULT 1 AFTER id_conta;

-- Garantia: linhas que já existiam (ou entraram com NULL/0) ficam na empresa 1.
UPDATE usuario SET id_empresa = 1 WHERE id_empresa IS NULL OR id_empresa = 0;

-- 2) o DEFAULT 1 só serve para a migração; depois disso a empresa tem que ser informada sempre
ALTER TABLE usuario            ALTER COLUMN id_empresa DROP DEFAULT;
ALTER TABLE categoria          ALTER COLUMN id_empresa DROP DEFAULT;
ALTER TABLE produto            ALTER COLUMN id_empresa DROP DEFAULT;
ALTER TABLE insumo             ALTER COLUMN id_empresa DROP DEFAULT;
ALTER TABLE movimento_estoque  ALTER COLUMN id_empresa DROP DEFAULT;
ALTER TABLE mesa               ALTER COLUMN id_empresa DROP DEFAULT;
ALTER TABLE entregador         ALTER COLUMN id_empresa DROP DEFAULT;
ALTER TABLE pedido             ALTER COLUMN id_empresa DROP DEFAULT;
ALTER TABLE garcom             ALTER COLUMN id_empresa DROP DEFAULT;
ALTER TABLE taxa_servico       ALTER COLUMN id_empresa DROP DEFAULT;
ALTER TABLE fechamento_caixa   ALTER COLUMN id_empresa DROP DEFAULT;
ALTER TABLE conta_financeira   ALTER COLUMN id_empresa DROP DEFAULT;

-- 3) chaves estrangeiras para empresa ------------------------------------------------------
ALTER TABLE usuario           ADD FOREIGN KEY IF NOT EXISTS fk_usuario_empresa (id_empresa) REFERENCES empresa(id_empresa);
ALTER TABLE categoria         ADD FOREIGN KEY IF NOT EXISTS fk_categoria_empresa (id_empresa) REFERENCES empresa(id_empresa);
ALTER TABLE produto           ADD FOREIGN KEY IF NOT EXISTS fk_produto_empresa (id_empresa) REFERENCES empresa(id_empresa);
ALTER TABLE insumo            ADD FOREIGN KEY IF NOT EXISTS fk_insumo_empresa (id_empresa) REFERENCES empresa(id_empresa);
ALTER TABLE movimento_estoque ADD FOREIGN KEY IF NOT EXISTS fk_mov_empresa (id_empresa) REFERENCES empresa(id_empresa);
ALTER TABLE mesa              ADD FOREIGN KEY IF NOT EXISTS fk_mesa_empresa (id_empresa) REFERENCES empresa(id_empresa);
ALTER TABLE entregador        ADD FOREIGN KEY IF NOT EXISTS fk_entregador_empresa (id_empresa) REFERENCES empresa(id_empresa);
ALTER TABLE pedido            ADD FOREIGN KEY IF NOT EXISTS fk_pedido_empresa (id_empresa) REFERENCES empresa(id_empresa);
ALTER TABLE garcom            ADD FOREIGN KEY IF NOT EXISTS fk_garcom_empresa (id_empresa) REFERENCES empresa(id_empresa);
ALTER TABLE taxa_servico      ADD FOREIGN KEY IF NOT EXISTS fk_taxa_empresa (id_empresa) REFERENCES empresa(id_empresa);
ALTER TABLE fechamento_caixa  ADD FOREIGN KEY IF NOT EXISTS fk_fech_empresa (id_empresa) REFERENCES empresa(id_empresa);
ALTER TABLE conta_financeira  ADD FOREIGN KEY IF NOT EXISTS fk_conta_empresa (id_empresa) REFERENCES empresa(id_empresa);

-- 4) unicidade passa a valer POR EMPRESA (duas empresas podem ter a mesa 1 e o insumo "Tomate") -----
-- (a FK de empresa usa o novo índice composto; o índice antigo é removido depois de criado o novo)
ALTER TABLE usuario ADD UNIQUE INDEX IF NOT EXISTS uq_usuario_cpf   (id_empresa, cpf);
ALTER TABLE usuario ADD UNIQUE INDEX IF NOT EXISTS uq_usuario_email (id_empresa, email);
ALTER TABLE usuario DROP INDEX IF EXISTS cpf;
ALTER TABLE usuario DROP INDEX IF EXISTS email;           -- login continua único no sistema inteiro

ALTER TABLE categoria ADD UNIQUE INDEX IF NOT EXISTS uq_categoria_nome (id_empresa, nome);
ALTER TABLE categoria DROP INDEX IF EXISTS nome;
ALTER TABLE insumo    ADD UNIQUE INDEX IF NOT EXISTS uq_insumo_nome (id_empresa, nome);
ALTER TABLE insumo    DROP INDEX IF EXISTS nome;
ALTER TABLE mesa      ADD UNIQUE INDEX IF NOT EXISTS uq_mesa_numero (id_empresa, numero);
ALTER TABLE mesa      DROP INDEX IF EXISTS numero;
ALTER TABLE garcom    ADD UNIQUE INDEX IF NOT EXISTS uq_garcom_nome (id_empresa, nome);
ALTER TABLE garcom    DROP INDEX IF EXISTS nome;

ALTER TABLE pedido ADD UNIQUE INDEX IF NOT EXISTS uq_pedido_externo_emp (id_empresa, plataforma_externa, id_pedido_externo);
ALTER TABLE pedido DROP INDEX IF EXISTS uq_pedido_externo;
ALTER TABLE pedido ADD INDEX IF NOT EXISTS idx_pedido_empresa_data (id_empresa, data_hora);

ALTER TABLE fechamento_caixa ADD UNIQUE INDEX IF NOT EXISTS uq_fechamento_data_emp (id_empresa, data_referencia);
ALTER TABLE fechamento_caixa DROP INDEX IF EXISTS uq_fechamento_data;

-- 5) taxa de plataforma (iFood/Rappi) agora é da empresa -------------------------------------
CREATE TABLE IF NOT EXISTS empresa_canal (
    id_empresa          INT         NOT NULL,
    codigo              VARCHAR(30) NOT NULL,
    comissao_percentual DECIMAL(5,2) NOT NULL DEFAULT 0,
    prazo_repasse_dias  SMALLINT    NOT NULL DEFAULT 0,
    PRIMARY KEY (id_empresa, codigo),
    CONSTRAINT fk_empcanal_empresa FOREIGN KEY (id_empresa) REFERENCES empresa(id_empresa) ON DELETE CASCADE,
    CONSTRAINT fk_empcanal_canal   FOREIGN KEY (codigo)     REFERENCES canal_venda(codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A empresa 1 herda o que já estava configurado em canal_venda.
INSERT IGNORE INTO empresa_canal (id_empresa, codigo, comissao_percentual, prazo_repasse_dias)
SELECT 1, codigo, comissao_percentual, prazo_repasse_dias FROM canal_venda WHERE externo = 1;
