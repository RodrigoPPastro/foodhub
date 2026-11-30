<?php
require_once __DIR__ . '/../../src/Services/CentralSessao.php';
CentralSessao::iniciar();
if (CentralSessao::logado()) {
    header('Location: index.php');
    exit;
}
$erro = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['codigo'])) {
        $r = CentralSessao::verificarCodigo((string) $_POST['codigo']);
        $msgInvalido = 'Código incorreto. Use o código atual do app autenticador.';
    } elseif (isset($_POST['cancelar'])) {
        unset($_SESSION['central_pre_id'], $_SESSION['central_pre_ate']);
        header('Location: login.php');
        exit;
    } else {
        $r = CentralSessao::entrar((string) ($_POST['email'] ?? ''), (string) ($_POST['senha'] ?? ''));
        $msgInvalido = 'E-mail ou senha inválidos.';
    }
    if ($r === 'ok') {
        header('Location: index.php');
        exit;
    }
    if ($r !== '2fa') {
        $erro = $r === 'bloqueado' ? 'Muitas tentativas. Aguarde alguns minutos e tente de novo.'
            : ($r === 'expirou' ? 'O tempo para digitar o código acabou. Entre de novo.' : $msgInvalido);
    }
}
$pedirCodigo = CentralSessao::aguardandoCodigo();
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
    <title>Central FOOD HUB — Entrar</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>body{background:#16213a;min-height:100vh;display:flex;align-items:center;justify-content:center}.cx{background:#fff;border-radius:1rem;padding:2rem;width:100%;max-width:380px}</style>
</head>
<body>
<form class="cx" method="post" autocomplete="off">
    <h1 class="h4 mb-1">Central FOOD HUB</h1>
    <p class="text-muted small mb-3">Acesso restrito à equipe da plataforma.</p>
    <?php if ($erro): ?><div class="alert alert-danger py-2" role="alert"><?= htmlspecialchars($erro) ?></div><?php endif; ?>
<?php if ($pedirCodigo): ?>
    <label class="form-label" for="codigo">Código do app autenticador (6 dígitos)</label>
    <input class="form-control mb-3" id="codigo" name="codigo" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus autocomplete="one-time-code">
    <button class="btn btn-danger w-100" type="submit">Confirmar</button>
    <button class="btn btn-link w-100 mt-1" name="cancelar" value="1" formnovalidate>Voltar</button>
<?php else: ?>
    <label class="form-label" for="email">E-mail</label>
    <input class="form-control mb-3" id="email" name="email" type="email" required autofocus>
    <label class="form-label" for="senha">Senha</label>
    <input class="form-control mb-3" id="senha" name="senha" type="password" required>
    <button class="btn btn-danger w-100" type="submit">Entrar</button>
<?php endif; ?>
</form>
</body>
</html>
