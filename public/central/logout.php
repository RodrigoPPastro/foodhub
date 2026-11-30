<?php
require_once __DIR__ . '/../../src/Services/CentralSessao.php';
CentralSessao::iniciar();
if (CentralSessao::logado()) {
    CentralSessao::auditar(null, 'logout');
}
CentralSessao::sair();
header('Location: login.php');
exit;
