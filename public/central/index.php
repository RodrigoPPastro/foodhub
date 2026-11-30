<?php
require_once __DIR__ . '/../../src/Services/CentralSessao.php';
CentralSessao::exigirLogin();
$tituloCentral = 'Empresas'; $ativoCentral = 'empresas';

$busca = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
if (!in_array($status, ['', 'ativa', 'suspensa', 'cancelada'], true)) { $status = ''; }
$ind = CentralRepository::indicadores();
$empresas = CentralRepository::empresas($busca, $status);
require __DIR__ . '/_layout.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 m-0">Empresas</h1>
    <a class="btn btn-c" href="empresa_nova.php">+ Nova empresa</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="c-kpi"><div class="r">Empresas ativas</div><div class="n"><?= (int) $ind['ativas'] ?></div></div></div>
    <div class="col-6 col-lg-3"><div class="c-kpi"><div class="r">Em teste grátis</div><div class="n"><?= (int) $ind['em_teste'] ?></div></div></div>
    <div class="col-6 col-lg-3"><div class="c-kpi"><div class="r">Receita mensal (MRR)</div><div class="n"><?= h(brl($ind['mrr'])) ?></div></div></div>
    <div class="col-6 col-lg-3"><div class="c-kpi"><div class="r">Vencem em 7 dias</div><div class="n"><?= (int) $ind['vencendo_7d'] ?></div><small class="text-muted"><?= (int) $ind['inadimplentes'] ?> inadimplente(s) · <?= (int) $ind['suspensas'] ?> suspensa(s)</small></div></div>
</div>

<form class="row g-2 mb-3" method="get">
    <div class="col-md-5"><input class="form-control" name="q" value="<?= h($busca) ?>" placeholder="Buscar por nome, endereço ou e-mail"></div>
    <div class="col-md-3">
        <select class="form-select" name="status" aria-label="Situação">
            <option value="">Todas as situações</option>
            <?php foreach (['ativa' => 'Ativas', 'suspensa' => 'Suspensas', 'cancelada' => 'Canceladas'] as $k => $r): ?>
                <option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $r ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto"><button class="btn btn-outline-secondary">Filtrar</button></div>
</form>

<div class="c-card p-0 table-responsive">
<table class="table table-hover mb-0">
    <thead><tr><th>Empresa</th><th>Plano</th><th>Assinatura</th><th>Vence</th><th class="text-end">Equipe</th><th class="text-end">Pedidos 30d</th><th>Último pedido</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($empresas as $e): ?>
        <tr>
            <td><a href="empresa.php?id=<?= (int) $e['id_empresa'] ?>" class="fw-semibold text-decoration-none"><?= h($e['nome']) ?></a>
                <div class="small text-muted"><?= h($e['slug']) ?> <span class="tag tag-<?= h($e['status']) ?>"><?= h($e['status']) ?></span></div></td>
            <td><?= h($e['plano_nome'] ?? '—') ?></td>
            <td><span class="tag tag-<?= h($e['assin_status'] ?? 'cancelada') ?>"><?= h($e['assin_status'] ?? 'sem assinatura') ?></span><div class="small text-muted"><?= h(brl($e['valor_mensal'] ?? 0)) ?>/mês</div></td>
            <td><?php
                $v = $e['data_vencimento'];
                $dias = $v ? (int) (new DateTimeImmutable('today'))->diff(new DateTimeImmutable($v))->format('%r%a') : null;
                echo h(dataBr($v));
                if ($dias !== null && in_array($e['assin_status'], ['teste', 'ativa'], true)) {
                    echo $dias < 0 ? ' <span class="tag tag-inadimplente">vencida</span>' : ($dias <= 7 ? ' <span class="tag tag-teste">' . $dias . ' d</span>' : '');
                }
            ?></td>
            <td class="text-end"><?= (int) $e['equipe'] ?></td>
            <td class="text-end"><?= (int) $e['pedidos_30d'] ?></td>
            <td><?= h(dataBr($e['ultimo_pedido'])) ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="empresa.php?id=<?= (int) $e['id_empresa'] ?>">Abrir</a></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$empresas): ?><tr><td colspan="8" class="text-center text-muted py-4">Nenhuma empresa encontrada.</td></tr><?php endif; ?>
    </tbody>
</table>
</div>
<?php require __DIR__ . '/_layout_fim.php';
