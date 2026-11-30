<?php

require_once __DIR__ . '/../Repositories/CentralRepository.php';
require_once __DIR__ . '/PasswordService.php';
require_once __DIR__ . '/RegraNegocioException.php';

/**
 * Gestão das pessoas que mexem na Central (você e sua equipe).
 * Cada uma tem login e senha próprios, então a auditoria diz quem fez o quê.
 *   papel "completo"  → vê e altera tudo
 *   papel "consulta"  → só visualiza (não altera empresas, planos, administradores nem entra em modo suporte)
 * Regras: ninguém muda o próprio papel nem se desativa; sempre sobra pelo menos um completo ativo.
 */
class AdminCentralService
{
    public const PAPEIS = ['completo' => 'Completo (altera tudo)', 'consulta' => 'Consulta (só visualiza)'];
    private const MIN_SENHA = 12;

    private static function gerarSenha(): string
    {
        $alfabeto = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $senha = '';
        for ($i = 0; $i < 14; $i++) {
            $senha .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
        }
        return $senha;
    }

    private static function alvo(int $id): array
    {
        $a = CentralRepository::adminPorId($id);
        if ($a === null) {
            throw new RegraNegocioException('Administrador não encontrado.');
        }
        return $a;
    }

    private static function auditar(int $porAdmin, string $acao, string $detalhe): void
    {
        CentralRepository::registrarAuditoria($porAdmin, null, $acao, $detalhe, $_SERVER['REMOTE_ADDR'] ?? null);
    }

    /** @return array{id:int,senha:string} a senha temporária só existe aqui: mostre uma vez */
    public static function criar(string $nome, string $email, string $papel, int $porAdmin): array
    {
        $nome = trim($nome);
        $email = mb_strtolower(trim($email));
        if ($nome === '' || mb_strlen($nome) > 80) {
            throw new RegraNegocioException('Informe o nome (até 80 caracteres).');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
            throw new RegraNegocioException('E-mail inválido.');
        }
        if (!isset(self::PAPEIS[$papel])) {
            throw new RegraNegocioException('Escolha o papel do administrador.');
        }
        if (CentralRepository::adminPorEmail($email) !== null) {
            throw new RegraNegocioException('Já existe um administrador com esse e-mail.');
        }
        $senha = self::gerarSenha();
        $id = CentralRepository::criarAdmin($nome, $email, PasswordService::hash($senha), $papel, true);
        self::auditar($porAdmin, 'admin_criado', "$nome <$email> ($papel)");
        return ['id' => $id, 'senha' => $senha];
    }

    public static function alterarPapel(int $id, string $papel, int $porAdmin): void
    {
        if (!isset(self::PAPEIS[$papel])) {
            throw new RegraNegocioException('Papel inválido.');
        }
        $a = self::alvo($id);
        if ($id === $porAdmin) {
            throw new RegraNegocioException('Você não pode mudar o seu próprio papel.');
        }
        if ($papel !== 'completo' && (int) $a['ativo'] === 1 && $a['papel'] === 'completo' && CentralRepository::contarAdminsCompletosAtivos($id) < 1) {
            throw new RegraNegocioException('Precisa sobrar pelo menos um administrador completo ativo.');
        }
        CentralRepository::definirPapelAdmin($id, $papel);
        self::auditar($porAdmin, 'admin_papel', $a['email'] . ' → ' . $papel);
    }

    public static function alterarAtivo(int $id, bool $ativo, int $porAdmin): void
    {
        $a = self::alvo($id);
        if ($id === $porAdmin && !$ativo) {
            throw new RegraNegocioException('Você não pode desativar a si mesmo.');
        }
        if (!$ativo && (int) $a['ativo'] === 1 && $a['papel'] === 'completo' && CentralRepository::contarAdminsCompletosAtivos($id) < 1) {
            throw new RegraNegocioException('Precisa sobrar pelo menos um administrador completo ativo.');
        }
        CentralRepository::definirAtivoAdmin($id, $ativo);
        self::auditar($porAdmin, $ativo ? 'admin_ativado' : 'admin_desativado', $a['email']);
    }

    /** Gera nova senha temporária (a pessoa troca no próximo acesso). @return string a senha, para mostrar uma vez */
    public static function resetarSenha(int $id, int $porAdmin): string
    {
        $a = self::alvo($id);
        $senha = self::gerarSenha();
        CentralRepository::definirSenhaAdmin($id, PasswordService::hash($senha), true);
        self::auditar($porAdmin, 'admin_senha_reset', $a['email']);
        return $senha;
    }

    /** Celular perdido: a pessoa precisará configurar o app de novo no próximo login. */
    public static function resetar2fa(int $id, int $porAdmin): void
    {
        $a = self::alvo($id);
        CentralRepository::totpDesativar($id);
        self::auditar($porAdmin, '2fa_resetado', $a['email'] . ' (pela Central)');
    }

    /** A própria pessoa troca a senha (exige a atual). */
    public static function trocarPropriaSenha(int $id, string $atual, string $nova, string $confirmar): void
    {
        $a = self::alvo($id);
        if (!PasswordService::verify($atual, $a['senha_hash'])) {
            throw new RegraNegocioException('A senha atual não confere.');
        }
        if ($nova !== $confirmar) {
            throw new RegraNegocioException('A confirmação não é igual à nova senha.');
        }
        if (mb_strlen($nova) < self::MIN_SENHA) {
            throw new RegraNegocioException('A nova senha precisa ter pelo menos ' . self::MIN_SENHA . ' caracteres.');
        }
        if ($nova === $atual) {
            throw new RegraNegocioException('Escolha uma senha diferente da atual.');
        }
        CentralRepository::definirSenhaAdmin($id, PasswordService::hash($nova), false);
        self::auditar($id, 'senha_alterada', $a['email']);
    }
}
