-- ============================================================================
-- FOOD HUB — MIGRAÇÃO: CENTRAL DE CONTROLE (Fase 2 do SaaS)
-- Cria usuario_plataforma, plano, assinatura e auditoria_plataforma.
-- Rode DEPOIS de migracao_multiempresa.sql (precisa da tabela empresa). Repetível:
--   mysql -u root foodhub < database/migracao_central.sql
-- Depois crie o primeiro administrador da central:
--   php database/seed_central.php voce@email.com "Seu Nome"
-- ============================================================================
SET NAMES utf8mb4;

-- ── 0b. CENTRAL DE CONTROLE (plataforma) ─────────────────────────────────────
-- Quem administra o SaaS (você e sua equipe). Totalmente separado de `usuario`:
-- um login da central NÃO entra no sistema de uma empresa, e vice-versa.
CREATE TABLE IF NOT EXISTS usuario_plataforma (
    id_admin      INT AUTO_INCREMENT PRIMARY KEY,
    nome          VARCHAR(80)  NOT NULL,
    email         VARCHAR(120) NOT NULL UNIQUE,
    senha_hash    VARCHAR(255) NOT NULL,
    ativo         TINYINT(1)   NOT NULL DEFAULT 1,
    papel         ENUM('completo','consulta') NOT NULL DEFAULT 'completo',   -- consulta = só visualiza
    trocar_senha  TINYINT(1)   NOT NULL DEFAULT 0,                           -- senha temporária: obriga a trocar no 1º acesso
    ultimo_acesso DATETIME     NULL,
    data_criacao  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Planos vendidos. Limite NULL = ilimitado. Valores de exemplo: ajuste na Central > Planos.
CREATE TABLE IF NOT EXISTS plano (
    id_plano            INT AUTO_INCREMENT PRIMARY KEY,
    codigo              VARCHAR(30)   NOT NULL UNIQUE,
    nome                VARCHAR(60)   NOT NULL,
    preco_mensal        DECIMAL(10,2) NOT NULL DEFAULT 0,
    limite_funcionarios INT           NULL,
    limite_mesas        INT           NULL,
    ativo               TINYINT(1)    NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO plano (codigo, nome, preco_mensal, limite_funcionarios, limite_mesas) VALUES
    ('basico',       'Básico',       99.90,  3,  10),
    ('profissional', 'Profissional', 199.90, 10, 40),
    ('completo',     'Completo',     349.90, NULL, NULL);

-- Uma assinatura por empresa. 'teste' = período grátis; data_vencimento = fim do teste ou próxima cobrança.
CREATE TABLE IF NOT EXISTS assinatura (
    id_assinatura   INT AUTO_INCREMENT PRIMARY KEY,
    id_empresa      INT           NOT NULL UNIQUE,
    id_plano        INT           NOT NULL,
    status          ENUM('teste','ativa','inadimplente','cancelada') NOT NULL DEFAULT 'teste',
    valor_mensal    DECIMAL(10,2) NOT NULL DEFAULT 0,          -- preço combinado (pode diferir da tabela)
    data_inicio     DATE          NOT NULL,
    data_vencimento DATE          NULL,
    observacao      VARCHAR(255)  NULL,
    CONSTRAINT fk_assin_empresa FOREIGN KEY (id_empresa) REFERENCES empresa(id_empresa) ON DELETE CASCADE,
    CONSTRAINT fk_assin_plano   FOREIGN KEY (id_plano)   REFERENCES plano(id_plano)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO assinatura (id_empresa, id_plano, status, valor_mensal, data_inicio, observacao)
SELECT 1, id_plano, 'ativa', 0, CURRENT_DATE, 'Empresa de demonstração (interna)' FROM plano WHERE codigo = 'completo';

-- Trilha de auditoria: tudo que a equipe da plataforma faz em empresas de clientes.
CREATE TABLE IF NOT EXISTS auditoria_plataforma (
    id_auditoria INT AUTO_INCREMENT PRIMARY KEY,
    id_admin     INT          NULL,
    id_empresa   INT          NULL,
    acao         VARCHAR(40)  NOT NULL,
    detalhe      VARCHAR(300) NULL,
    ip           VARCHAR(45)  NULL,
    data_hora    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_admin   FOREIGN KEY (id_admin)   REFERENCES usuario_plataforma(id_admin) ON DELETE SET NULL,
    CONSTRAINT fk_audit_empresa FOREIGN KEY (id_empresa) REFERENCES empresa(id_empresa) ON DELETE SET NULL,
    INDEX idx_audit_data (data_hora)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 2FA (app autenticador) dos administradores da Central — para bancos que já tinham a Central sem ele.
ALTER TABLE usuario_plataforma ADD COLUMN IF NOT EXISTS totp_segredo VARCHAR(64) NULL AFTER ultimo_acesso;
ALTER TABLE usuario_plataforma ADD COLUMN IF NOT EXISTS totp_ativo TINYINT(1) NOT NULL DEFAULT 0 AFTER totp_segredo;
ALTER TABLE usuario_plataforma ADD COLUMN IF NOT EXISTS totp_ultimo_passo BIGINT NOT NULL DEFAULT 0 AFTER totp_ativo;

-- Papéis e troca obrigatória de senha (tela Administradores) — para bancos que já tinham a Central.
ALTER TABLE usuario_plataforma ADD COLUMN IF NOT EXISTS papel ENUM('completo','consulta') NOT NULL DEFAULT 'completo' AFTER ativo;
ALTER TABLE usuario_plataforma ADD COLUMN IF NOT EXISTS trocar_senha TINYINT(1) NOT NULL DEFAULT 0 AFTER papel;
