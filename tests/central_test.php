<?php
/**
 * Teste da CENTRAL DE CONTROLE (criar empresa, plano/limites, situação, auditoria),
 * contra MySQL/MariaDB real (banco descartável "foodhub_teste_central").
 *
 *   php tests/central_test.php
 */
putenv('FOODHUB_DB_NAME=foodhub_teste_central');
define('FOODHUB_TESTE', true);

$host = getenv('FOODHUB_DB_HOST') ?: '127.0.0.1';
$raiz = new PDO("mysql:host=$host;port=" . (getenv('FOODHUB_DB_PORT') ?: '3306') . ';charset=utf8mb4',
    getenv('FOODHUB_DB_USER') ?: 'root', getenv('FOODHUB_DB_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$raiz->exec('DROP DATABASE IF EXISTS foodhub_teste_central');
$sql = file_get_contents(__DIR__ . '/../database/foodhub_completo.sql');
$sql = preg_replace('/CREATE DATABASE IF NOT EXISTS foodhub /', 'CREATE DATABASE IF NOT EXISTS foodhub_teste_central ', $sql, 1);
$sql = preg_replace('/^USE foodhub;/m', 'USE foodhub_teste_central;', $sql, 1);
$raiz->exec($sql);

require_once __DIR__ . '/../src/Services/EmpresaService.php';
require_once __DIR__ . '/../src/Services/AuthService.php';
require_once __DIR__ . '/../src/Services/TotpService.php';
require_once __DIR__ . '/../src/Services/TwoFactorService.php';
require_once __DIR__ . '/../src/Services/PermissaoService.php';
require_once __DIR__ . '/../src/Controllers/PedidoController.php';

$falhou = false;
function check($cond, string $label): void { global $falhou; echo ($cond ? '[OK]   ' : '[FALHA] ') . $label . PHP_EOL; if (!$cond) { $falhou = true; } }
$pdo = Database::getConnection();
$q = fn(string $sql, array $p = []) => (function () use ($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return $s; })();
function erroDe(callable $f): ?string { try { $f(); return null; } catch (RegraNegocioException $e) { return $e->getMessage(); } }

$ADMIN = CentralRepository::criarAdmin('Admin Teste', 'a@b.com', PasswordService::hash('senha-forte-123'));
$dados = ['nome' => 'Pizzaria do Zé', 'slug' => '', 'plano' => 'basico', 'copiar_modelo' => '1',
    'dono_nome' => 'José da Silva', 'dono_cpf' => '529.982.247-25', 'dono_telefone' => '(21) 98888-7777', 'dono_email' => 'ze@pizza.com',
    'dono_nome_materno' => 'Maria da Silva', 'dono_nascimento' => '1980-05-20', 'dono_cep' => '20000-000'];

echo "== Criar empresa ==" . PHP_EOL;
check(erroDe(fn() => EmpresaService::criar(['nome' => 'X'] + $dados, $ADMIN)) !== null, 'nome curto é recusado');
check(erroDe(fn() => EmpresaService::criar(['dono_cpf' => '111.111.111-11'] + $dados, $ADMIN)) !== null, 'CPF inválido é recusado');
check(erroDe(fn() => EmpresaService::criar(['plano' => 'inexistente'] + $dados, $ADMIN)) !== null, 'plano inexistente é recusado');
check(erroDe(fn() => EmpresaService::criar(['dono_nascimento' => '31/02/1980'] + $dados, $ADMIN)) !== null, 'data de nascimento inválida é recusada');
check((int) $q('SELECT COUNT(*) FROM empresa')->fetchColumn() === 1, 'validações que falham não deixam empresa pela metade');
$r = EmpresaService::criar($dados, $ADMIN, '127.0.0.1');
$ID = $r['id_empresa'];
check($ID > 1 && $r['slug'] === 'pizzaria-do-ze', 'cria a empresa com endereço gerado do nome (pizzaria-do-ze)');
check(strlen($r['login']) === 6 && strlen($r['senha']) === 8 && ValidationService::validarLogin($r['login']) && ValidationService::validarSenha($r['senha']), 'login (6 letras) e senha (8 letras) seguem a regra do sistema');
check(erroDe(fn() => EmpresaService::criar($dados, $ADMIN)) !== null, 'o mesmo endereço não pode ser usado duas vezes');
$m = $q("SELECT * FROM usuario WHERE id_empresa = ? AND perfil = 'master'", [$ID])->fetch();
check($m && $m['login'] === $r['login'] && $m['telefone_celular'] === '(+55)21-988887777' && $m['senha_hash'] !== $r['senha'], 'Master criado na empresa certa (senha só em hash, telefone normalizado)');
check((int) $q('SELECT COUNT(*) FROM autenticacao_2fa WHERE id_usuario = ?', [$m['id_usuario']])->fetchColumn() === 3, 'Master tem as 3 perguntas de 2FA');
$ass = CentralRepository::assinatura($ID);
check($ass['status'] === 'teste' && $ass['data_vencimento'] === (new DateTimeImmutable('today'))->modify('+14 days')->format('Y-m-d'), 'assinatura nasce em teste grátis de 14 dias');
check((int) $q('SELECT COUNT(*) FROM produto WHERE id_empresa = ?', [$ID])->fetchColumn() === 12
   && (int) $q('SELECT COUNT(*) FROM mesa WHERE id_empresa = ?', [$ID])->fetchColumn() === 8
   && (int) $q('SELECT COUNT(*) FROM insumo WHERE id_empresa = ?', [$ID])->fetchColumn() === 16, 'cardápio, estoque e mesas de exemplo copiados (12 / 16 / 8)');
check((int) $q('SELECT COUNT(*) FROM produto_insumo pi INNER JOIN produto p ON p.id_produto = pi.id_produto WHERE p.id_empresa = ?', [$ID])->fetchColumn()
    === (int) $q('SELECT COUNT(*) FROM produto_insumo pi INNER JOIN produto p ON p.id_produto = pi.id_produto WHERE p.id_empresa = 1')->fetchColumn(), 'fichas técnicas copiadas por inteiro');
check((int) $q('SELECT COUNT(*) FROM produto_insumo pi INNER JOIN produto p ON p.id_produto = pi.id_produto INNER JOIN insumo i ON i.id_insumo = pi.id_insumo WHERE p.id_empresa <> i.id_empresa')->fetchColumn() === 0, 'nenhuma ficha liga produto de uma empresa a insumo de outra');
check((int) $q('SELECT COUNT(*) FROM produto p INNER JOIN categoria c ON c.id_categoria = p.id_categoria WHERE p.id_empresa <> c.id_empresa')->fetchColumn() === 0, 'nenhum produto aponta para categoria de outra empresa');
check((int) $q('SELECT COUNT(*) FROM pedido WHERE id_empresa = ?', [$ID])->fetchColumn() === 0 && (int) $q('SELECT COUNT(*) FROM usuario WHERE id_empresa = ? AND perfil = \'comum\'', [$ID])->fetchColumn() === 0, 'nada de pedido nem cliente da demo vai junto');
check(!TenantContext::definida(), 'criar empresa não deixa empresa "ativa" no processo');
check((int) $q("SELECT COUNT(*) FROM auditoria_plataforma WHERE acao = 'empresa_criada' AND id_empresa = ?", [$ID])->fetchColumn() === 1, 'criação ficou na auditoria');

echo "== Login do novo Master ==" . PHP_EOL;
$res = AuthService::autenticar($r['login'], $r['senha']);
check($res['status'] === '2fa_pendente', 'o Master novo passa da senha e cai no 2FA');
check(($_SESSION['id_empresa'] ?? null) === $ID, 'e a empresa da sessão é a dele');

echo "== Limites do plano (Básico: 3 funcionários, 10 mesas) ==" . PHP_EOL;
TenantContext::definir($ID);
check(PedidoController::salvarMesa(['numero' => 9, 'capacidade' => 4])['sucesso'] && PedidoController::salvarMesa(['numero' => 10, 'capacidade' => 4])['sucesso'], 'cria mesas 9 e 10 (total 10)');
$rr = PedidoController::salvarMesa(['numero' => 11, 'capacidade' => 4]);
check(!$rr['sucesso'] && str_contains($rr['mensagem'], 'plano Básico'), 'a 11ª mesa é barrada pelo plano: ' . ($rr['mensagem'] ?? ''));
check(PedidoController::salvarMesa(['id_mesa' => (int) $q('SELECT id_mesa FROM mesa WHERE id_empresa = ? AND numero = 1', [$ID])->fetchColumn(), 'numero' => 1, 'capacidade' => 6])['sucesso'], 'editar mesa existente continua liberado');
for ($i = 1; $i <= 4; $i++) {
    $q("INSERT INTO usuario (id_empresa, nome_completo, data_nascimento, sexo, nome_materno, cpf, email, telefone_celular, endereco_completo, login, senha_hash, perfil)
        VALUES (?, 'Funcionario $i', '1990-01-01', 'x', 'x', ?, ?, '(+55)21-999999999', 'x', ?, 'x', 'comum')", [$ID, '0000000010' . $i, "f$i@z.com", 'func' . chr(96 + $i) . 'x']);
}
$ids = array_map('intval', $q('SELECT id_usuario FROM usuario WHERE id_empresa = ? AND perfil = \'comum\' ORDER BY id_usuario', [$ID])->fetchAll(PDO::FETCH_COLUMN));
check(PermissaoService::salvar($ids[0], 'funcionario', []) !== null, 'promove 1º funcionário');
PermissaoService::salvar($ids[1], 'funcionario', []);
PermissaoService::salvar($ids[2], 'funcionario', []);
check(erroDe(fn() => PermissaoService::salvar($ids[3], 'funcionario', [])) !== null, 'o 4º funcionário é barrado pelo plano');
check(erroDe(fn() => PermissaoService::salvar($ids[0], 'funcionario', [])) === null, 'reaplicar permissões a quem já é funcionário não conta de novo');
TenantContext::limpar();
EmpresaService::atualizarAssinatura($ID, ['id_plano' => CentralRepository::planoPorCodigo('completo')['id_plano'], 'status' => 'ativa', 'valor_mensal' => '299,90', 'data_vencimento' => '2027-01-10', 'observacao' => 'fechou!'], $ADMIN);
TenantContext::definir($ID);
check(PedidoController::salvarMesa(['numero' => 11, 'capacidade' => 4])['sucesso'] && PermissaoService::salvar($ids[3], 'funcionario', [])['perfil'] === 'funcionario', 'trocando para o plano Completo (ilimitado) os dois limites caem');
TenantContext::limpar();

echo "== Assinatura, situação e indicadores ==" . PHP_EOL;
$a = CentralRepository::assinatura($ID);
check($a['status'] === 'ativa' && $a['valor_mensal'] === '299.90' && $a['data_vencimento'] === '2027-01-10', 'assinatura atualizada (ativa, R$ 299,90, vence 10/01/2027)');
check(erroDe(fn() => EmpresaService::atualizarAssinatura($ID, ['id_plano' => 1, 'status' => 'xxx', 'valor_mensal' => '10'], $ADMIN)) !== null, 'situação inválida é recusada');
check(erroDe(fn() => EmpresaService::atualizarAssinatura($ID, ['id_plano' => 1, 'status' => 'ativa', 'valor_mensal' => '-5'], $ADMIN)) !== null, 'valor negativo é recusado');
$ind = CentralRepository::indicadores();
check($ind['total'] === 2 && $ind['ativas'] === 2 && round($ind['mrr'], 2) === 299.9, 'MRR conta só empresa ativa com assinatura ativa (a demo, R$ 0, não pesa): R$ 299,90');
EmpresaService::alterarStatus($ID, 'suspensa', $ADMIN);
check(AuthService::autenticar($r['login'], $r['senha'])['status'] === 'empresa_inativa', 'empresa suspensa não faz login');
$ind = CentralRepository::indicadores();
check($ind['suspensas'] === 1 && $ind['mrr'] == 0, 'suspensa sai do MRR');
EmpresaService::alterarStatus($ID, 'ativa', $ADMIN);
check(AuthService::autenticar($r['login'], $r['senha'])['status'] === '2fa_pendente', 'reativada volta a entrar');
check(erroDe(fn() => EmpresaService::alterarStatus($ID, 'qualquer', $ADMIN)) !== null, 'situação inválida da empresa é recusada');
EmpresaService::atualizarDados($ID, ['nome' => 'Pizzaria do Zé Ltda', 'cnpj' => '12.345.678/0001-99', 'email_contato' => 'contato@pizza.com', 'telefone' => '21 3333-4444'], $ADMIN);
$e = EmpresaRepository::buscar($ID);
check($e['nome'] === 'Pizzaria do Zé Ltda' && $e['cnpj'] === '12345678000199' && $e['telefone'] === '(+55)21-33334444', 'dados cadastrais atualizados e normalizados');
check(count(CentralRepository::auditoria(50, $ID)) >= 5, 'toda alteração ficou na auditoria da empresa');
$tipos = array_column(CentralRepository::auditoria(50, $ID), 'acao');
check(in_array('assinatura', $tipos, true) && in_array('empresa_status', $tipos, true) && in_array('empresa_dados', $tipos, true), 'auditoria registra assinatura, situação e dados');
echo "== Busca na Central ==" . PHP_EOL;
check(count(CentralRepository::empresas('pizza')) === 1 && count(CentralRepository::empresas('', 'suspensa')) === 0 && count(CentralRepository::empresas()) === 2, 'busca por nome e filtro por situação');
$lista = CentralRepository::empresa($ID);
check((int) $lista['equipe'] === 5 && $lista['plano_nome'] === 'Completo', 'ficha da empresa traz equipe (1 master + 4 func.) e plano');

echo "== 2FA (TOTP) da Central ==" . PHP_EOL;
$seg = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';   // vetor de teste oficial da RFC 6238
check(TotpService::codigo($seg, 59) === '287082' && TotpService::codigo($seg, 1111111109) === '081804', 'gera os códigos oficiais da RFC 6238');
check(TotpService::verificar($seg, '287 082', 0, 59) === 1, 'aceita o código certo (com espaço) no passo certo');
check(TotpService::verificar($seg, '287082', 1, 59) === null, 'o mesmo código não vale duas vezes (anti-repetição)');
check(TotpService::verificar($seg, '287082', 0, 59 + 30) === 1 && TotpService::verificar($seg, '287082', 0, 59 + 90) === null, 'tolerância de 1 passo (30 s), não mais que isso');
check(TotpService::verificar($seg, 'abcdef', 0, 59) === null && TotpService::verificar($seg, '12345', 0, 59) === null, 'lixo e tamanho errado são recusados');
$s1 = TotpService::gerarSegredo();
check(strlen($s1) === 32 && preg_match('/^[A-Z2-7]{32}$/', $s1) && $s1 !== TotpService::gerarSegredo(), 'segredo novo tem 32 letras base32 e muda a cada vez');
CentralRepository::totpGuardarSegredo($ADMIN, $s1);
$p = TotpService::verificar($s1, TotpService::codigo($s1));
CentralRepository::totpAtivar($ADMIN, $p);
$adm = CentralRepository::adminPorId($ADMIN);
check((int) $adm['totp_ativo'] === 1 && (int) $adm['totp_ultimo_passo'] === $p, 'ativação grava segredo, estado e último passo');
CentralRepository::totpDesativar($ADMIN);
$adm = CentralRepository::adminPorId($ADMIN);
check((int) $adm['totp_ativo'] === 0 && $adm['totp_segredo'] === null, 'reset (celular perdido) limpa tudo');

echo "== Administradores da Central (papéis, senha, 2FA) ==" . PHP_EOL;
require_once __DIR__ . '/../src/Services/AdminCentralService.php';
require_once __DIR__ . '/../src/Services/CentralSessao.php';
$ult = fn() => $q('SELECT * FROM auditoria_plataforma ORDER BY id_auditoria DESC LIMIT 1')->fetch();
check(erroDe(fn() => AdminCentralService::criar('', 'x@y.com', 'completo', $ADMIN)) !== null, 'nome vazio é recusado');
check(erroDe(fn() => AdminCentralService::criar('Sócio', 'email-ruim', 'completo', $ADMIN)) !== null, 'e-mail inválido é recusado');
check(erroDe(fn() => AdminCentralService::criar('Sócio', 'socio@x.com', 'dono', $ADMIN)) !== null, 'papel inexistente é recusado');
check(erroDe(fn() => AdminCentralService::criar('Outro', 'A@B.com', 'completo', $ADMIN)) !== null, 'e-mail repetido é recusado (sem diferenciar maiúsculas)');
$n = AdminCentralService::criar('Sócio Consulta', 'Socio@X.com', 'consulta', $ADMIN);
$soc = CentralRepository::adminPorId($n['id']);
check(strlen($n['senha']) >= 12 && $soc['email'] === 'socio@x.com' && $soc['papel'] === 'consulta' && (int) $soc['trocar_senha'] === 1, 'cria com senha temporária, papel e troca obrigatória');
check($soc['senha_hash'] !== $n['senha'] && PasswordService::verify($n['senha'], $soc['senha_hash']), 'senha guardada só como hash');
check($ult()['acao'] === 'admin_criado' && (int) $ult()['id_admin'] === $ADMIN && strpos($ult()['detalhe'], $n['senha']) === false, 'auditoria registra quem criou, sem a senha');

// ninguém se rebaixa/desativa; sempre sobra um completo
check(erroDe(fn() => AdminCentralService::alterarPapel($ADMIN, 'consulta', $ADMIN)) !== null, 'não muda o próprio papel');
check(erroDe(fn() => AdminCentralService::alterarAtivo($ADMIN, false, $ADMIN)) !== null, 'não desativa a si mesmo');
$n2 = AdminCentralService::criar('Segundo Completo', 'seg@x.com', 'completo', $ADMIN);
AdminCentralService::alterarPapel($n['id'], 'completo', $ADMIN);
check(CentralRepository::adminPorId($n['id'])['papel'] === 'completo' && $ult()['acao'] === 'admin_papel', 'muda papel e audita');
AdminCentralService::alterarAtivo($n2['id'], false, $n['id']);
check(erroDe(fn() => AdminCentralService::alterarAtivo($ADMIN, false, $n['id'])) === null, 'outro completo pode desativar o primeiro');
check(erroDe(fn() => AdminCentralService::alterarAtivo($n['id'], false, $n['id'])) !== null, 'o último completo ativo não se desativa');
AdminCentralService::alterarAtivo($ADMIN, true, $n['id']);
check(erroDe(fn() => AdminCentralService::alterarPapel($n['id'], 'consulta', $ADMIN)) === null, 'com dois completos ativos, um pode virar consulta');
AdminCentralService::alterarPapel($n['id'], 'completo', $ADMIN);

// reset de senha e 2FA
$antes = CentralRepository::adminPorId($n['id'])['senha_hash'];
$nova = AdminCentralService::resetarSenha($n['id'], $ADMIN);
$dep = CentralRepository::adminPorId($n['id']);
check($dep['senha_hash'] !== $antes && PasswordService::verify($nova, $dep['senha_hash']) && (int) $dep['trocar_senha'] === 1 && $ult()['acao'] === 'admin_senha_reset', 'reset gera senha temporária nova e audita');
CentralRepository::totpGuardarSegredo($n['id'], TotpService::gerarSegredo());
CentralRepository::totpAtivar($n['id'], 1);
AdminCentralService::resetar2fa($n['id'], $ADMIN);
check((int) CentralRepository::adminPorId($n['id'])['totp_ativo'] === 0 && $ult()['acao'] === '2fa_resetado', 'reset do 2FA pela Central funciona e audita');

// a própria pessoa troca a senha
check(erroDe(fn() => AdminCentralService::trocarPropriaSenha($n['id'], 'errada-errada', 'NovaSenhaForte123', 'NovaSenhaForte123')) !== null, 'senha atual errada é recusada');
check(erroDe(fn() => AdminCentralService::trocarPropriaSenha($n['id'], $nova, 'curta', 'curta')) !== null, 'senha nova curta é recusada');
check(erroDe(fn() => AdminCentralService::trocarPropriaSenha($n['id'], $nova, 'NovaSenhaForte123', 'Diferente123456')) !== null, 'confirmação diferente é recusada');
check(erroDe(fn() => AdminCentralService::trocarPropriaSenha($n['id'], $nova, $nova, $nova)) !== null, 'não reaproveita a senha atual');
AdminCentralService::trocarPropriaSenha($n['id'], $nova, 'NovaSenhaForte123', 'NovaSenhaForte123');
$dep = CentralRepository::adminPorId($n['id']);
check((int) $dep['trocar_senha'] === 0 && PasswordService::verify('NovaSenhaForte123', $dep['senha_hash']) && $ult()['acao'] === 'senha_alterada', 'troca a senha, libera o acesso e audita');

// papel "consulta" não altera nada
$_SESSION = ['central_papel' => 'consulta'];
check(CentralSessao::somenteConsulta(), 'papel consulta é reconhecido como somente leitura');
$_SESSION = ['central_papel' => 'completo'];
check(!CentralSessao::somenteConsulta(), 'papel completo pode alterar');
$_SESSION = [];
check(CentralSessao::somenteConsulta(), 'sem papel na sessão = somente leitura (fecha por padrão)');

echo "== Modo suporte: ações ficam no nome do administrador ==" . PHP_EOL;
require_once __DIR__ . '/../src/Services/SessionService.php';
$contar = fn() => (int) $q("SELECT COUNT(*) FROM auditoria_plataforma WHERE acao = 'suporte_acao'")->fetchColumn();
$_SESSION = ['suporte_admin_id' => $ADMIN, 'id_empresa' => 1];
$_SERVER['SCRIPT_NAME'] = '/foodhub/public/api/pedidos.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$c0 = $contar(); SessionService::auditarSuporte();
check($contar() === $c0, 'consultar (GET) não gera registro');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['acao' => 'status', 'id_pedido' => '7', 'status' => 'cancelado', 'senha' => 'SEGREDO123', 'nome_cliente' => 'Fulano'];
SessionService::auditarSuporte();
$u = $ult();
check($contar() === $c0 + 1 && (int) $u['id_admin'] === $ADMIN && (int) $u['id_empresa'] === 1, 'alteração em modo suporte é gravada com o admin e a empresa');
check(strpos($u['detalhe'], 'pedidos.php') !== false && strpos($u['detalhe'], 'acao=status') !== false && strpos($u['detalhe'], 'id_pedido=7') !== false, 'detalhe diz a página, a ação e os ids');
check(strpos($u['detalhe'], 'SEGREDO123') === false && strpos($u['detalhe'], 'Fulano') === false, 'senhas e dados pessoais NÃO vão para o log');
$_SESSION = ['id_empresa' => 1];
$c1 = $contar(); SessionService::auditarSuporte();
check($contar() === $c1, 'fora do modo suporte nada é registrado');
$_POST = []; $_SESSION = []; $_SERVER['REQUEST_METHOD'] = 'GET';

echo PHP_EOL . ($falhou ? 'HOUVE FALHAS.' : 'TODOS OS TESTES DA CENTRAL PASSARAM.') . PHP_EOL;
$raiz->exec('DROP DATABASE IF EXISTS foodhub_teste_central');
exit($falhou ? 1 : 0);
