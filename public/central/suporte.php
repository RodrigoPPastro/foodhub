<?php
/**
 * "Entrar como suporte": a equipe da plataforma abre o sistema de uma empresa como o Master dela,
 * para ajudar o cliente. Exige login na Central + token CSRF, só vale para empresa ATIVA e fica
 * registrado na auditoria (entrada e saída). O sistema mostra uma faixa vermelha durante o modo suporte.
 */
require_once __DIR__ . '/../../src/Services/CentralSessao.php';
require_once __DIR__ . '/../../src/Services/SessionService.php';
CentralSessao::exigirLogin();
CentralSessao::exigirPostComCsrf();

$id = (int) ($_POST['id'] ?? 0);
$empresa = CentralRepository::empresa($id);
$master = $empresa ? CentralRepository::masterDaEmpresa($id) : null;
if ($empresa === null || $empresa['status'] !== 'ativa' || $master === null) {
    CentralSessao::flash('erro', 'Não foi possível entrar: empresa inativa ou sem Master.');
    header('Location: empresa.php?id=' . $id);
    exit;
}

$adminId = CentralSessao::adminId();
$adminNome = CentralSessao::adminNome();
CentralSessao::auditar($id, 'suporte_entrada', 'Entrou como ' . $master['nome_completo'] . ' (' . $master['login'] . ')');

// Fecha a sessão da Central e abre a do sistema das empresas (cookie diferente).
session_write_close();
session_name('PHPSESSID');
session_id('');
SessionService::start();
SessionService::autenticarUsuario($master);
$_SESSION['mostrar_avisos'] = false;
$_SESSION['suporte_admin_id'] = $adminId;
$_SESSION['suporte_admin_nome'] = $adminNome;
$_SESSION['suporte_empresa_nome'] = $empresa['nome'];

header('Location: /foodhub/public/dashboard.php');
exit;
