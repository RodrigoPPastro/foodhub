<?php

require_once __DIR__ . '/../../config/database.php';

/**
 * Acesso a dados da CENTRAL DE CONTROLE (a plataforma, acima das empresas).
 * Diferente dos demais Repositories, aqui NÃO se usa TenantContext: a Central enxerga
 * todas as empresas e sempre informa o id da empresa de forma explícita.
 * Só é chamado por telas de public/central/ (login próprio) e pelo LimiteService.
 */
class CentralRepository
{
    private static function pdo(): PDO
    {
        return Database::getConnection();
    }

    private static function consulta(string $sql, array $p = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($p);
        return $st;
    }

    /* ── Administradores da plataforma ─────────────────────────────── */

    public static function adminPorEmail(string $email): ?array
    {
        return self::consulta('SELECT * FROM usuario_plataforma WHERE email = :e', ['e' => $email])->fetch() ?: null;
    }

    public static function adminPorId(int $id): ?array
    {
        return self::consulta('SELECT * FROM usuario_plataforma WHERE id_admin = :i', ['i' => $id])->fetch() ?: null;
    }

    public static function criarAdmin(string $nome, string $email, string $hash, string $papel = 'completo', bool $trocarSenha = false): int
    {
        self::consulta('INSERT INTO usuario_plataforma (nome, email, senha_hash, papel, trocar_senha) VALUES (:n, :e, :h, :p, :t)',
            ['n' => $nome, 'e' => $email, 'h' => $hash, 'p' => $papel, 't' => $trocarSenha ? 1 : 0]);
        return (int) self::pdo()->lastInsertId();
    }

    public static function listarAdmins(): array
    {
        return self::consulta('SELECT id_admin, nome, email, ativo, papel, trocar_senha, totp_ativo, ultimo_acesso, data_criacao FROM usuario_plataforma ORDER BY ativo DESC, nome')->fetchAll();
    }

    public static function contarAdminsCompletosAtivos(int $ignorarId = 0): int
    {
        return (int) self::consulta("SELECT COUNT(*) FROM usuario_plataforma WHERE ativo = 1 AND papel = 'completo' AND id_admin <> :i", ['i' => $ignorarId])->fetchColumn();
    }

    public static function definirPapelAdmin(int $id, string $papel): void
    {
        self::consulta('UPDATE usuario_plataforma SET papel = :p WHERE id_admin = :i', ['p' => $papel, 'i' => $id]);
    }

    public static function definirAtivoAdmin(int $id, bool $ativo): void
    {
        self::consulta('UPDATE usuario_plataforma SET ativo = :a WHERE id_admin = :i', ['a' => $ativo ? 1 : 0, 'i' => $id]);
    }

    public static function definirSenhaAdmin(int $id, string $hash, bool $trocar): void
    {
        self::consulta('UPDATE usuario_plataforma SET senha_hash = :h, trocar_senha = :t WHERE id_admin = :i', ['h' => $hash, 't' => $trocar ? 1 : 0, 'i' => $id]);
    }

    public static function registrarAcessoAdmin(int $id): void
    {
        self::consulta('UPDATE usuario_plataforma SET ultimo_acesso = NOW() WHERE id_admin = :i', ['i' => $id]);
    }

    public static function atualizarSenhaAdmin(int $id, string $hash): void
    {
        self::consulta('UPDATE usuario_plataforma SET senha_hash = :h WHERE id_admin = :i', ['h' => $hash, 'i' => $id]);
    }

    public static function totpGuardarSegredo(int $id, string $segredo): void
    {
        self::consulta('UPDATE usuario_plataforma SET totp_segredo = :s, totp_ativo = 0, totp_ultimo_passo = 0 WHERE id_admin = :i', ['s' => $segredo, 'i' => $id]);
    }

    public static function totpAtivar(int $id, int $passo): void
    {
        self::consulta('UPDATE usuario_plataforma SET totp_ativo = 1, totp_ultimo_passo = :p WHERE id_admin = :i', ['p' => $passo, 'i' => $id]);
    }

    public static function totpRegistrarPasso(int $id, int $passo): void
    {
        self::consulta('UPDATE usuario_plataforma SET totp_ultimo_passo = :p WHERE id_admin = :i', ['p' => $passo, 'i' => $id]);
    }

    /** Recuperação (celular perdido): feita só pelo terminal do servidor, com seed_central.php --reset-2fa. */
    public static function totpDesativar(int $id): void
    {
        self::consulta('UPDATE usuario_plataforma SET totp_segredo = NULL, totp_ativo = 0, totp_ultimo_passo = 0 WHERE id_admin = :i', ['i' => $id]);
    }

    /* ── Planos ────────────────────────────────────────────────────── */

    public static function planos(bool $soAtivos = false): array
    {
        return self::consulta('SELECT * FROM plano' . ($soAtivos ? ' WHERE ativo = 1' : '') . ' ORDER BY preco_mensal, id_plano')->fetchAll();
    }

    public static function plano(int $id): ?array
    {
        return self::consulta('SELECT * FROM plano WHERE id_plano = :i', ['i' => $id])->fetch() ?: null;
    }

    public static function planoPorCodigo(string $codigo): ?array
    {
        return self::consulta('SELECT * FROM plano WHERE codigo = :c', ['c' => $codigo])->fetch() ?: null;
    }

    public static function atualizarPlano(int $id, string $nome, string $preco, ?int $limFunc, ?int $limMesas, bool $ativo): void
    {
        self::consulta(
            'UPDATE plano SET nome = :n, preco_mensal = :p, limite_funcionarios = :lf, limite_mesas = :lm, ativo = :a WHERE id_plano = :i',
            ['n' => $nome, 'p' => $preco, 'lf' => $limFunc, 'lm' => $limMesas, 'a' => $ativo ? 1 : 0, 'i' => $id]
        );
    }

    public static function inserirPlano(string $codigo, string $nome, string $preco, ?int $limFunc, ?int $limMesas): int
    {
        self::consulta('INSERT INTO plano (codigo, nome, preco_mensal, limite_funcionarios, limite_mesas) VALUES (:c, :n, :p, :lf, :lm)',
            ['c' => $codigo, 'n' => $nome, 'p' => $preco, 'lf' => $limFunc, 'lm' => $limMesas]);
        return (int) self::pdo()->lastInsertId();
    }

    /* ── Empresas (visão da plataforma) ────────────────────────────── */

    private const SQL_EMPRESAS =
        "SELECT e.*, a.status AS assin_status, a.valor_mensal, a.data_vencimento, a.id_plano, p.nome AS plano_nome,
                (SELECT COUNT(*) FROM usuario u WHERE u.id_empresa = e.id_empresa AND u.perfil IN ('master','funcionario')) AS equipe,
                (SELECT COUNT(*) FROM usuario u WHERE u.id_empresa = e.id_empresa AND u.perfil = 'comum') AS clientes,
                (SELECT COUNT(*) FROM pedido pd WHERE pd.id_empresa = e.id_empresa AND pd.data_hora >= (NOW() - INTERVAL 30 DAY)) AS pedidos_30d,
                (SELECT MAX(pd.data_hora) FROM pedido pd WHERE pd.id_empresa = e.id_empresa) AS ultimo_pedido
         FROM empresa e
         LEFT JOIN assinatura a ON a.id_empresa = e.id_empresa
         LEFT JOIN plano p ON p.id_plano = a.id_plano";

    public static function empresas(string $busca = '', string $status = ''): array
    {
        $where = [];
        $p = [];
        if ($busca !== '') {
            $where[] = '(e.nome LIKE :b1 OR e.slug LIKE :b2 OR e.email_contato LIKE :b3)';
            $like = '%' . addcslashes($busca, '%_\\') . '%';
            $p += ['b1' => $like, 'b2' => $like, 'b3' => $like];
        }
        if ($status !== '') {
            $where[] = 'e.status = :s';
            $p['s'] = $status;
        }
        return self::consulta(self::SQL_EMPRESAS . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY e.nome', $p)->fetchAll();
    }

    public static function empresa(int $id): ?array
    {
        return self::consulta(self::SQL_EMPRESAS . ' WHERE e.id_empresa = :i', ['i' => $id])->fetch() ?: null;
    }

    public static function atualizarDadosEmpresa(int $id, array $d): void
    {
        self::consulta('UPDATE empresa SET nome = :n, cnpj = :c, email_contato = :e, telefone = :t WHERE id_empresa = :i',
            ['n' => $d['nome'], 'c' => $d['cnpj'], 'e' => $d['email_contato'], 't' => $d['telefone'], 'i' => $id]);
    }

    /** Dono (primeiro Master) da empresa — usado no "entrar como suporte". */
    public static function masterDaEmpresa(int $idEmpresa): ?array
    {
        return self::consulta("SELECT * FROM usuario WHERE id_empresa = :e AND perfil = 'master' ORDER BY id_usuario LIMIT 1", ['e' => $idEmpresa])->fetch() ?: null;
    }

    public static function loginExiste(string $login): bool
    {
        return (int) self::consulta('SELECT COUNT(*) FROM usuario WHERE login = :l', ['l' => $login])->fetchColumn() > 0;
    }

    /* ── Assinaturas e indicadores ─────────────────────────────────── */

    public static function assinatura(int $idEmpresa): ?array
    {
        return self::consulta('SELECT * FROM assinatura WHERE id_empresa = :e', ['e' => $idEmpresa])->fetch() ?: null;
    }

    public static function salvarAssinatura(int $idEmpresa, int $idPlano, string $status, string $valor, ?string $vencimento, ?string $obs): void
    {
        if (self::assinatura($idEmpresa) === null) {
            self::consulta('INSERT INTO assinatura (id_empresa, id_plano, status, valor_mensal, data_inicio, data_vencimento, observacao)
                            VALUES (:e, :p, :s, :v, CURRENT_DATE, :d, :o)',
                ['e' => $idEmpresa, 'p' => $idPlano, 's' => $status, 'v' => $valor, 'd' => $vencimento, 'o' => $obs]);
            return;
        }
        self::consulta('UPDATE assinatura SET id_plano = :p, status = :s, valor_mensal = :v, data_vencimento = :d, observacao = :o WHERE id_empresa = :e',
            ['e' => $idEmpresa, 'p' => $idPlano, 's' => $status, 'v' => $valor, 'd' => $vencimento, 'o' => $obs]);
    }

    public static function atualizarStatusEmpresa(int $id, string $status): void
    {
        self::consulta('UPDATE empresa SET status = :s WHERE id_empresa = :i', ['s' => $status, 'i' => $id]);
    }

    /** Números do topo da Central. MRR = soma das mensalidades de empresas ativas com assinatura ativa. */
    public static function indicadores(): array
    {
        $r = self::consulta(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(e.status = 'ativa'), 0) AS ativas,
                    COALESCE(SUM(e.status = 'suspensa'), 0) AS suspensas,
                    COALESCE(SUM(e.status = 'cancelada'), 0) AS canceladas,
                    COALESCE(SUM(e.status = 'ativa' AND a.status = 'teste'), 0) AS em_teste,
                    COALESCE(SUM(e.status = 'ativa' AND a.status = 'inadimplente'), 0) AS inadimplentes,
                    COALESCE(SUM(CASE WHEN e.status = 'ativa' AND a.status = 'ativa' THEN a.valor_mensal END), 0) AS mrr,
                    COALESCE(SUM(e.status = 'ativa' AND a.data_vencimento IS NOT NULL AND a.data_vencimento <= (CURRENT_DATE + INTERVAL 7 DAY) AND a.status IN ('teste','ativa')), 0) AS vencendo_7d
             FROM empresa e LEFT JOIN assinatura a ON a.id_empresa = e.id_empresa"
        )->fetch();
        return array_map(fn($v) => is_numeric($v) ? $v + 0 : $v, $r);
    }

    /** Uso atual da empresa (para conferir os limites do plano). */
    public static function uso(int $idEmpresa): array
    {
        $f = (int) self::consulta("SELECT COUNT(*) FROM usuario WHERE id_empresa = :e AND perfil = 'funcionario'", ['e' => $idEmpresa])->fetchColumn();
        $m = (int) self::consulta('SELECT COUNT(*) FROM mesa WHERE id_empresa = :e', ['e' => $idEmpresa])->fetchColumn();
        return ['funcionarios' => $f, 'mesas' => $m];
    }

    /* ── Auditoria ─────────────────────────────────────────────────── */

    public static function registrarAuditoria(?int $idAdmin, ?int $idEmpresa, string $acao, ?string $detalhe, ?string $ip): void
    {
        self::consulta('INSERT INTO auditoria_plataforma (id_admin, id_empresa, acao, detalhe, ip) VALUES (:a, :e, :ac, :d, :ip)',
            ['a' => $idAdmin, 'e' => $idEmpresa, 'ac' => $acao, 'd' => $detalhe !== null ? mb_substr($detalhe, 0, 300) : null, 'ip' => $ip]);
    }

    public static function auditoria(int $limite = 200, int $idEmpresa = 0): array
    {
        $sql = 'SELECT au.*, ad.nome AS admin_nome, e.nome AS empresa_nome
                FROM auditoria_plataforma au
                LEFT JOIN usuario_plataforma ad ON ad.id_admin = au.id_admin
                LEFT JOIN empresa e ON e.id_empresa = au.id_empresa'
            . ($idEmpresa > 0 ? ' WHERE au.id_empresa = :e' : '') . ' ORDER BY au.data_hora DESC, au.id_auditoria DESC LIMIT ' . max(1, min($limite, 1000));
        return self::consulta($sql, $idEmpresa > 0 ? ['e' => $idEmpresa] : [])->fetchAll();
    }
}
