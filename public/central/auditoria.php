<?php
require_once __DIR__ . '/../../src/Services/CentralSessao.php';
CentralSessao::exigirLogin();
$tituloCentral = 'Auditoria'; $ativoCentral = 'auditoria';
$linhas = CentralRepository::auditoria(300);
require __DIR__ . '/_layout.php';
?>
<h1 class="h3 mb-1">Auditoria da plataforma</h1>
<p class="text-muted">Tudo o que a equipe da Central fez: logins, mudanças de plano/situação e cada entrada em modo suporte. Não é possível editar nem apagar estes registros pela tela.</p>
<div class="c-card p-0 table-responsive">
<table class="table table-sm table-hover mb-0">
    <thead><tr><th>Quando</th><th>Quem</th><th>Empresa</th><th>Ação</th><th>Detalhe</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($linhas as $a): ?>
        <tr>
            <td class="text-nowrap"><?= h(dataBr($a['data_hora'])) ?></td>
            <td><?= h($a['admin_nome'] ?? '—') ?></td>
            <td><?php if ($a['id_empresa']): ?><a href="empresa.php?id=<?= (int) $a['id_empresa'] ?>"><?= h($a['empresa_nome'] ?? ('#' . $a['id_empresa'])) ?></a><?php else: ?>—<?php endif; ?></td>
            <td><code><?= h($a['acao']) ?></code></td>
            <td><?= h($a['detalhe']) ?></td>
            <td class="text-muted"><?= h($a['ip']) ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$linhas): ?><tr><td colspan="6" class="text-center text-muted py-4">Sem registros.</td></tr><?php endif; ?>
    </tbody>
</table>
</div>
<?php require __DIR__ . '/_layout_fim.php';
