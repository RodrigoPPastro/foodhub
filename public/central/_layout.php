<?php
/**
 * Layout da CENTRAL DE CONTROLE. Cada página faz:
 *   require_once __DIR__ . '/../../src/Services/CentralSessao.php';
 *   CentralSessao::exigirLogin();
 *   $tituloCentral = 'Empresas'; $ativoCentral = 'empresas';
 *   require __DIR__ . '/_layout.php';
 *   ... conteúdo ...
 *   require __DIR__ . '/_layout_fim.php';
 */
require_once __DIR__ . '/../../src/Services/CentralSessao.php';
date_default_timezone_set('America/Sao_Paulo');

if (!function_exists('h')) {
    function h($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('brl')) {
    function brl($v): string { return 'R$ ' . number_format((float) $v, 2, ',', '.'); }
}
if (!function_exists('dataBr')) {
    function dataBr(?string $d): string { return $d ? (new DateTimeImmutable($d))->format('d/m/Y' . (strlen($d) > 10 ? ' H:i' : '')) : '—'; }
}
$tituloCentral = $tituloCentral ?? 'Central';
$ativoCentral  = $ativoCentral ?? '';
$flash = CentralSessao::pegarFlash();
$itens = ['empresas' => ['index.php', 'Empresas'], 'nova' => ['empresa_nova.php', 'Nova empresa'], 'planos' => ['planos.php', 'Planos'], 'auditoria' => ['auditoria.php', 'Auditoria'], 'admins' => ['administradores.php', 'Administradores'], 'seguranca' => ['2fa_config.php', 'Segurança (2FA)'], 'senha' => ['minha_senha.php', 'Minha senha']];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= h($tituloCentral) ?> — Central FOOD HUB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root { --c-azul:#16213a; --c-azul2:#22304f; --c-verm:#b3161b; --c-fundo:#f3f5f9; }
        body { background: var(--c-fundo); font-family: system-ui, -apple-system, "Segoe UI", sans-serif; }
        .c-side { width:230px; min-height:100vh; background:var(--c-azul); color:#cfd7ea; position:fixed; inset:0 auto 0 0; padding:1.2rem .9rem; }
        .c-side h1 { font-size:1.05rem; color:#fff; letter-spacing:.04em; margin:0 0 .15rem; }
        .c-side small { color:#8fa0c4; }
        .c-side a { display:block; color:#cfd7ea; text-decoration:none; padding:.55rem .75rem; border-radius:.5rem; margin-top:.25rem; }
        .c-side a:hover, .c-side a.ativo { background:var(--c-azul2); color:#fff; }
        .c-main { margin-left:230px; padding:1.6rem 2rem 3rem; }
        .c-kpi { background:#fff; border-radius:.8rem; padding:1rem 1.2rem; box-shadow:0 1px 3px rgba(20,30,60,.08); height:100%; }
        .c-kpi .n { font-size:1.7rem; font-weight:700; color:var(--c-azul); line-height:1.1; }
        .c-kpi .r { color:#6b7794; font-size:.82rem; text-transform:uppercase; letter-spacing:.04em; }
        .c-card { background:#fff; border-radius:.8rem; padding:1.2rem 1.4rem; box-shadow:0 1px 3px rgba(20,30,60,.08); }
        .btn-c { background:var(--c-verm); border-color:var(--c-verm); color:#fff; } .btn-c:hover { background:#8f1015; color:#fff; }
        .tag { display:inline-block; padding:.12rem .55rem; border-radius:99px; font-size:.75rem; font-weight:600; }
        .tag-ativa,.tag-ok { background:#dcf3e3; color:#146c2e; } .tag-teste { background:#e1ecff; color:#1e4fb3; }
        .tag-suspensa,.tag-inadimplente { background:#fff0d6; color:#8a5a00; } .tag-cancelada { background:#ececec; color:#555; }
        table.table td, table.table th { vertical-align: middle; }
        @media (max-width: 800px) { .c-side { position:static; width:auto; min-height:0; } .c-main { margin-left:0; padding:1rem; } }
    </style>
</head>
<body>
<aside class="c-side">
    <h1>FOOD HUB · Central</h1>
    <small>Olá, <?= h(CentralSessao::adminNome()) ?></small>
    <nav class="mt-3" aria-label="Navegação da Central">
        <?php foreach ($itens as $k => [$url, $rot]): ?>
            <a href="<?= h($url) ?>" class="<?= $ativoCentral === $k ? 'ativo' : '' ?>"><?= h($rot) ?></a>
        <?php endforeach; ?>
        <a href="logout.php" class="mt-4">Sair</a>
    </nav>
</aside>
<main class="c-main">
<?php if (CentralSessao::somenteConsulta()): ?>
    <div class="alert alert-warning py-2" role="status">Acesso somente de <strong>consulta</strong>: você pode ver tudo, mas não alterar.</div>
<?php endif; ?>
<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['tipo'] === 'erro' ? 'danger' : 'success' ?>" role="alert"><?= h($flash['msg']) ?></div>
<?php endif; ?>
