<?php
/**
 * Cria (ou redefine a senha de) um administrador da CENTRAL DE CONTROLE.
 *
 *   php database/seed_central.php voce@email.com "Seu Nome"
 *
 * A senha é gerada na hora e mostrada UMA vez aqui no terminal (nada de senha padrão no código).
 * Para trocar a senha de quem já existe, rode de novo com o mesmo e-mail.
 * Celular perdido (2FA):   php database/seed_central.php voce@email.com --reset-2fa   (só desliga o 2FA; a senha não muda)
 */
require_once __DIR__ . '/../src/Repositories/CentralRepository.php';
require_once __DIR__ . '/../src/Services/PasswordService.php';

$email = mb_strtolower(trim($argv[1] ?? ''));
if (in_array('--reset-2fa', $argv, true)) {
    $a = CentralRepository::adminPorEmail($email);
    if (!$a) { fwrite(STDERR, "Administrador não encontrado.\n"); exit(1); }
    CentralRepository::totpDesativar((int) $a['id_admin']);
    CentralRepository::registrarAuditoria((int) $a['id_admin'], null, '2fa_resetado', 'Via terminal do servidor', null);
    echo "2FA desligado para {$email}. No próximo login ele será obrigado a configurar de novo." . PHP_EOL;
    exit(0);
}
$nome  = trim($argv[2] ?? 'Administrador');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Uso: php database/seed_central.php voce@email.com \"Seu Nome\"\n");
    exit(1);
}

$alfabeto = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
$senha = '';
for ($i = 0; $i < 14; $i++) {
    $senha .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
}

$existente = CentralRepository::adminPorEmail($email);
if ($existente) {
    CentralRepository::atualizarSenhaAdmin((int) $existente['id_admin'], PasswordService::hash($senha));
    echo "Senha redefinida para {$email}." . PHP_EOL;
} else {
    CentralRepository::criarAdmin($nome, $email, PasswordService::hash($senha));
    echo "Administrador criado: {$nome} <{$email}>" . PHP_EOL;
}
echo "Senha (anote agora, não será mostrada de novo): {$senha}" . PHP_EOL;
echo "Entrar em: http://localhost/foodhub/public/central/login.php" . PHP_EOL;
