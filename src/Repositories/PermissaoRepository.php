<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../Services/TenantContext.php';
require_once __DIR__ . '/UsuarioRepository.php';

/** USUARIO_PERMISSAO — o que cada funcionário pode fazer em cada tela. */
class PermissaoRepository
{
    /** @return array<string,array{ver:bool,incluir:bool,alterar:bool,excluir:bool}> */
    public static function doUsuario(int $idUsuario): array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT up.modulo, up.pode_ver, up.pode_incluir, up.pode_alterar, up.pode_excluir FROM usuario_permissao up INNER JOIN usuario us ON us.id_usuario = up.id_usuario
             WHERE up.id_usuario = :u AND us.id_empresa = :emp'
        );
        $stmt->execute(['u' => $idUsuario, 'emp' => TenantContext::id()]);
        $mapa = [];
        foreach ($stmt->fetchAll() as $l) {
            $mapa[$l['modulo']] = [
                'ver' => (bool) $l['pode_ver'], 'incluir' => (bool) $l['pode_incluir'],
                'alterar' => (bool) $l['pode_alterar'], 'excluir' => (bool) $l['pode_excluir'],
            ];
        }
        return $mapa;
    }

    /** Substitui todas as permissões do usuário (chamar dentro de transação). */
    public static function substituir(int $idUsuario, array $permissoes): void
    {
        $pdo = Database::getConnection();
        if (UsuarioRepository::buscarPorId($idUsuario) === null) {
            throw new RuntimeException('Usuário não pertence a esta empresa.');
        }
        $pdo->prepare('DELETE FROM usuario_permissao WHERE id_usuario = :u')->execute(['u' => $idUsuario]);
        $ins = $pdo->prepare(
            'INSERT INTO usuario_permissao (id_usuario, modulo, pode_ver, pode_incluir, pode_alterar, pode_excluir)
             VALUES (:u, :m, :v, :i, :a, :e)'
        );
        foreach ($permissoes as $modulo => $p) {
            $ins->execute(['u' => $idUsuario, 'm' => $modulo, 'v' => (int) $p['ver'], 'i' => (int) $p['incluir'],
                           'a' => (int) $p['alterar'], 'e' => (int) $p['excluir']]);
        }
    }

    public static function definirPerfil(int $idUsuario, string $perfil): void
    {
        Database::getConnection()->prepare("UPDATE usuario SET perfil = :p WHERE id_usuario = :u AND id_empresa = :emp AND perfil <> 'master'")
            ->execute(['p' => $perfil, 'u' => $idUsuario, 'emp' => TenantContext::id()]);
    }

    public static function listarFuncionarios(): array
    {
        $stmt = Database::getConnection()->prepare(
            "SELECT id_usuario, nome_completo, login, email, data_cadastro FROM usuario WHERE id_empresa = :emp AND perfil = 'funcionario' ORDER BY nome_completo"
        );
        $stmt->execute(['emp' => TenantContext::id()]);
        return $stmt->fetchAll();
    }
}
