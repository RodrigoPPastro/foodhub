<?php

require_once __DIR__ . '/../Repositories/CentralRepository.php';
require_once __DIR__ . '/PasswordService.php';

/**
 * Sessão da CENTRAL DE CONTROLE. Fica em um cookie PRÓPRIO (FHCENTRAL), separado do cookie do
 * sistema das empresas: quem está na Central não está logado em nenhuma empresa, e vice-versa.
 */
class CentralSessao
{
    public const NOME_COOKIE = 'FHCENTRAL';
    private const INATIVIDADE = 1800;      // 30 min
    private const MAX_FALHAS = 5;
    private const BLOQUEIO_SEG = 300;      // 5 min

    public static function iniciar(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name(self::NOME_COOKIE);
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'path' => '/']);
        session_start();
        if (isset($_SESSION['central_ultimo']) && time() - $_SESSION['central_ultimo'] > self::INATIVIDADE) {
            self::sair();
            session_name(self::NOME_COOKIE);
            session_start();
        }
        if (isset($_SESSION['central_admin_id'])) {
            $_SESSION['central_ultimo'] = time();
        }
    }

    public static function logado(): bool
    {
        return isset($_SESSION['central_admin_id']);
    }

    public static function exigirLogin(): void
    {
        self::iniciar();
        if (!self::logado()) {
            header('Location: /foodhub/public/central/login.php');
            exit;
        }
        // administrador desativado perde o acesso na hora
        $admin = CentralRepository::adminPorId((int) $_SESSION['central_admin_id']);
        if ($admin === null || !(int) $admin['ativo']) {
            self::sair();
            header('Location: /foodhub/public/central/login.php');
            exit;
        }
    }

    public static function adminId(): int
    {
        return (int) ($_SESSION['central_admin_id'] ?? 0);
    }

    public static function adminNome(): string
    {
        return (string) ($_SESSION['central_admin_nome'] ?? '');
    }

    /** @return string 'ok' | 'invalido' | 'bloqueado' */
    public static function entrar(string $email, string $senha): string
    {
        self::iniciar();
        if (($_SESSION['central_bloqueado_ate'] ?? 0) > time()) {
            return 'bloqueado';
        }
        $admin = CentralRepository::adminPorEmail(mb_strtolower(trim($email)));
        // password_verify sempre roda (mesmo sem usuário) para não revelar por tempo se o e-mail existe
        $hash = $admin['senha_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ0123.';
        $ok = PasswordService::verify($senha, $hash) && $admin !== null && (int) $admin['ativo'] === 1;
        if (!$ok) {
            $_SESSION['central_falhas'] = ($_SESSION['central_falhas'] ?? 0) + 1;
            if ($_SESSION['central_falhas'] >= self::MAX_FALHAS) {
                $_SESSION['central_bloqueado_ate'] = time() + self::BLOQUEIO_SEG;
                $_SESSION['central_falhas'] = 0;
                CentralRepository::registrarAuditoria(null, null, 'login_bloqueado', 'Muitas tentativas para ' . mb_substr($email, 0, 120), self::ip());
                return 'bloqueado';
            }
            usleep(400000);
            return 'invalido';
        }
        session_regenerate_id(true);
        $_SESSION['central_admin_id'] = (int) $admin['id_admin'];
        $_SESSION['central_admin_nome'] = $admin['nome'];
        $_SESSION['central_ultimo'] = time();
        $_SESSION['central_falhas'] = 0;
        CentralRepository::registrarAcessoAdmin((int) $admin['id_admin']);
        CentralRepository::registrarAuditoria((int) $admin['id_admin'], null, 'login', null, self::ip());
        return 'ok';
    }

    public static function sair(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_name(self::NOME_COOKIE);
            session_start();
        }
        $_SESSION = [];
        $p = session_get_cookie_params();
        setcookie(self::NOME_COOKIE, '', time() - 42000, $p['path'], $p['domain']);
        session_destroy();
    }

    /* ── CSRF: todo formulário que altera algo leva este token ─────── */

    public static function csrf(): string
    {
        if (empty($_SESSION['central_csrf'])) {
            $_SESSION['central_csrf'] = bin2hex(random_bytes(24));
        }
        return $_SESSION['central_csrf'];
    }

    public static function campoCsrf(): string
    {
        return '<input type="hidden" name="csrf" value="' . htmlspecialchars(self::csrf(), ENT_QUOTES) . '">';
    }

    /** Aborta com 403 se a requisição não for POST com token válido. */
    public static function exigirPostComCsrf(): void
    {
        $token = (string) ($_POST['csrf'] ?? '');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(self::csrf(), $token)) {
            http_response_code(403);
            exit('Requisição inválida (token de segurança). Volte e tente de novo.');
        }
    }

    public static function ip(): ?string
    {
        return $_SERVER['REMOTE_ADDR'] ?? null;
    }

    public static function auditar(?int $idEmpresa, string $acao, ?string $detalhe = null): void
    {
        CentralRepository::registrarAuditoria(self::adminId() ?: null, $idEmpresa, $acao, $detalhe, self::ip());
    }

    /* ── Mensagem de uma só exibição (flash) ───────────────────────── */

    public static function flash(string $tipo, string $msg): void
    {
        $_SESSION['central_flash'] = ['tipo' => $tipo, 'msg' => $msg];
    }

    public static function pegarFlash(): ?array
    {
        $f = $_SESSION['central_flash'] ?? null;
        unset($_SESSION['central_flash']);
        return $f;
    }
}
