<?php

require_once __DIR__ . '/../Repositories/UsuarioRepository.php';
require_once __DIR__ . '/../Repositories/EmpresaRepository.php';
require_once __DIR__ . '/SessionService.php';
require_once __DIR__ . '/PasswordService.php';
require_once __DIR__ . '/TwoFactorService.php';

class AuthService
{
    public static function autenticar(string $login, string $senha): array
    {
        $usuario = UsuarioRepository::buscarPorLogin($login);

        if ($usuario === null) {
            return [
                'status' => 'credenciais_invalidas'
            ];
        }

        if (!PasswordService::verify($senha, $usuario['senha_hash'])) {
            return [
                'status' => 'credenciais_invalidas'
            ];
        }

        // Multiempresa: a empresa do usuário vale para o resto do login (2FA) e fica na sessão.
        $empresa = EmpresaRepository::buscar((int) $usuario['id_empresa']);
        if ($empresa === null || $empresa['status'] !== 'ativa') {
            return ['status' => 'empresa_inativa'];
        }
        SessionService::definirEmpresa((int) $usuario['id_empresa']);

        $pergunta = TwoFactorService::iniciar($usuario);

        if ($pergunta === null) {
            return [
                'status' => '2fa_indisponivel'
            ];
        }

        return [
            'status' => '2fa_pendente',
            'usuario_id' => $usuario['id_usuario'],
            'pergunta' => $pergunta
        ];
    }
}