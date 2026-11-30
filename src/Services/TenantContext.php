<?php

/**
 * Empresa (cliente do SaaS) da requisição atual.
 *
 * Regra de ouro do multiempresa: o id da empresa vem SEMPRE da sessão do usuário
 * logado (ou é fixado por código no login/testes) — nunca de formulário, URL ou JSON.
 * Todo Repository usa TenantContext::id() para filtrar e gravar. Sem empresa definida
 * o sistema falha fechado (exceção), em vez de devolver dados de todo mundo.
 */
final class TenantContext
{
    private static ?int $id = null;

    /** Fixa a empresa da requisição (login, scripts CLI e testes). */
    public static function definir(int $idEmpresa): void
    {
        if ($idEmpresa <= 0) {
            throw new InvalidArgumentException('Empresa inválida.');
        }
        self::$id = $idEmpresa;
    }

    public static function limpar(): void
    {
        self::$id = null;
    }

    public static function definida(): bool
    {
        return self::$id !== null
            || (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['id_empresa']));
    }

    public static function id(): int
    {
        if (self::$id !== null) {
            return self::$id;
        }
        if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['id_empresa'])) {
            return (int) $_SESSION['id_empresa'];
        }
        throw new RuntimeException('Nenhuma empresa definida para esta requisição.');
    }
}
