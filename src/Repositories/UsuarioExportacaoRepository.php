<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../Services/TenantContext.php';

/**
 * RF26 — leitura dos usuários para exportação. Repositório separado para não
 * mexer no UsuarioRepository do módulo de autenticação (evita conflito de merge).
 * NUNCA seleciona senha_hash nem dados sensíveis desnecessários.
 */
class UsuarioExportacaoRepository
{
    public static function listarTodos(): array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT nome_completo, login, email, telefone_celular, cpf, perfil, data_cadastro
             FROM usuario
             WHERE id_empresa = :emp
             ORDER BY nome_completo'
        );
        $stmt->execute(['emp' => TenantContext::id()]);
        return $stmt->fetchAll();
    }
}
