<?php
/**
 * Teste de ISOLAMENTO entre empresas (multiempresa / SaaS), contra MySQL/MariaDB REAL
 * (banco descartável "foodhub_teste_iso"). A pergunta que ele responde:
 *
 *     "A empresa B consegue VER, ALTERAR ou APAGAR algo da empresa A?"   → tem que ser NÃO.
 *
 *   php tests/isolamento_test.php
 */
putenv('FOODHUB_DB_NAME=foodhub_teste_iso');
define('FOODHUB_TESTE', true);

$host = getenv('FOODHUB_DB_HOST') ?: '127.0.0.1';
$raiz = new PDO("mysql:host=$host;port=" . (getenv('FOODHUB_DB_PORT') ?: '3306') . ';charset=utf8mb4',
    getenv('FOODHUB_DB_USER') ?: 'root', getenv('FOODHUB_DB_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$raiz->exec('DROP DATABASE IF EXISTS foodhub_teste_iso');
$sql = file_get_contents(__DIR__ . '/../database/foodhub_completo.sql');
$sql = preg_replace('/CREATE DATABASE IF NOT EXISTS foodhub /', 'CREATE DATABASE IF NOT EXISTS foodhub_teste_iso ', $sql, 1);
$sql = preg_replace('/^USE foodhub;/m', 'USE foodhub_teste_iso;', $sql, 1);
$raiz->exec($sql);

require_once __DIR__ . '/../src/Services/TenantContext.php';
require_once __DIR__ . '/../src/Repositories/EmpresaRepository.php';
require_once __DIR__ . '/../src/Repositories/UsuarioRepository.php';
require_once __DIR__ . '/../src/Services/AuthService.php';
require_once __DIR__ . '/../src/Controllers/CategoriaController.php';
require_once __DIR__ . '/../src/Controllers/ProdutoController.php';
require_once __DIR__ . '/../src/Controllers/InsumoController.php';
require_once __DIR__ . '/../src/Controllers/PedidoController.php';
require_once __DIR__ . '/../src/Controllers/PagamentoController.php';
require_once __DIR__ . '/../src/Controllers/GorjetaController.php';
require_once __DIR__ . '/../src/Controllers/DashboardController.php';
require_once __DIR__ . '/../src/Controllers/FechamentoCaixaController.php';
require_once __DIR__ . '/../src/Controllers/ContaController.php';
require_once __DIR__ . '/../src/Controllers/RelatorioController.php';
require_once __DIR__ . '/../src/Controllers/UsuarioExportacaoController.php';
require_once __DIR__ . '/../src/Services/UsuarioService.php';
require_once __DIR__ . '/../src/Services/AvisoService.php';
require_once __DIR__ . '/../src/Services/PermissaoService.php';

$falhou = false;
function check($cond, string $label): void { global $falhou; echo ($cond ? '[OK]   ' : '[FALHA] ') . $label . PHP_EOL; if (!$cond) { $falhou = true; } }

$pdo = Database::getConnection();
$q = fn(string $sql, array $p = []) => (function () use ($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return $s; })();
$conta = fn(string $tabela, string $where = '1=1', array $p = []) => (int) $q("SELECT COUNT(*) FROM $tabela WHERE $where", $p)->fetchColumn();

echo "== Preparação: empresa A (id 1, com dados de exemplo) e empresa B (id 2, vazia) ==" . PHP_EOL;
TenantContext::definir(1);
$MASTER_A = (int) $q("SELECT id_usuario FROM usuario WHERE login = 'master'")->fetchColumn();
$CLIENTE_A = (int) $q("SELECT id_usuario FROM usuario WHERE login = 'client'")->fetchColumn();
$r = PedidoController::criarManual(['canal' => 'balcao', 'itens' => [['id_produto' => 1, 'quantidade' => 2]], 'nome_cliente' => 'Cliente da A', 'telefone_cliente' => '(+55)21-988887777'], $MASTER_A);
check($r['sucesso'], 'A cria um pedido'); $PEDIDO_A = (int) $r['dados']['id_pedido'];
$r = PagamentoController::registrar(['id_pedido' => $PEDIDO_A, 'pagamentos' => [['forma' => 'pix', 'valor' => 20]]]);
check($r['sucesso'], 'A registra um pagamento parcial');
$r = InsumoController::movimentar(['id_insumo' => 1, 'tipo' => 'entrada', 'quantidade' => 5], $MASTER_A);
check($r['sucesso'], 'A movimenta o estoque');
$r = ContaController::salvar(['tipo' => 'pagar', 'descricao' => 'Aluguel da A', 'categoria' => 'outros', 'valor' => '1000', 'data_vencimento' => date('Y-m-d', strtotime('+3 days'))]);
check($r['sucesso'], 'A cria uma conta a pagar'); $CONTA_A = (int) ($r['dados']['id_conta'] ?? 0);
$estoqueA = (float) $q('SELECT estoque_atual FROM insumo WHERE id_insumo = 1')->fetchColumn();
$pedidosA = $conta('pedido', 'id_empresa = 1');

$idB = EmpresaRepository::inserir(['nome' => 'Restaurante B', 'slug' => 'rest-b']);
check($idB === 2, 'empresa B criada com id 2');
$q("INSERT INTO usuario (id_empresa, nome_completo, data_nascimento, sexo, nome_materno, cpf, email, telefone_celular, endereco_completo, login, senha_hash, perfil)
    VALUES (2,'Dono do Restaurante B','1990-01-01','x','x','00000000000','master@b.com','(+55)21-999999999','Rua B','mastrb','x','master')");
$MASTER_B = (int) $pdo->lastInsertId();

echo "== B logada: não enxerga NADA da A ==" . PHP_EOL;
TenantContext::definir(2);
check(CategoriaController::listar()['dados'] === [], 'categorias: B vê lista vazia');
check(ProdutoController::listar([])['dados'] === [], 'produtos: B vê lista vazia');
check(ProdutoController::cardapio()['dados'] === [], 'cardápio: B vê vazio');
check(InsumoController::listar([])['dados']['insumos'] === [], 'insumos: B vê vazio');
check(InsumoController::movimentos([])['dados'] === [], 'movimentos de estoque: B vê vazio');
check(PedidoController::mesas()['dados'] === [], 'mesas: B vê vazio');
check(PedidoController::entregadores()['dados'] === [], 'entregadores: B vê vazio');
check(GorjetaController::garcons(false)['dados'] === [], 'garçons: B vê vazio');
check(PedidoController::recentes()['dados'] === [], 'pedidos recentes: B vê vazio');
check(PedidoController::notificacoes()['dados'] === [], 'notificações: B vê vazio');
check(count(UsuarioService::consultarPorNome('Cliente')) === 0, 'consulta de usuários: B não acha o cliente da A');
check(count(UsuarioExportacaoRepository::listarTodos()) === 1, 'exportação de usuários: B só tem o próprio dono');
check(UsuarioRepository::buscarPorId($CLIENTE_A) === null, 'buscar usuário da A pelo id: nulo');
check(PedidoController::buscar(['id_pedido' => $PEDIDO_A])['sucesso'] === false, 'abrir pedido da A pelo id: recusado');
check(ContaController::listar(['tipo' => 'pagar'])['dados']['contas'] === [], 'contas a pagar: B vê vazio');
$av = AvisoService::pendencias();
check($av['tudo_em_dia'] === true, 'avisos (estoque/contas): B não recebe os alertas da A');
$d = DashboardController::indicadores();
check($d['sucesso'] && $d['dados']['indicadores']['vendas_hoje']['valor'] == 0 && $d['dados']['indicadores']['pedidos_em_aberto'] === 0, 'dashboard da B: zerado');
$fc = FechamentoCaixaController::consultar(['data' => date('Y-m-d')]);
check($fc['sucesso'] && (float) $fc['dados']['total_geral'] == 0, 'caixa do dia da B: zero (a venda da A não entra)');

echo "== B tenta MEXER em coisas da A (ids conhecidos) ==" . PHP_EOL;
check(!PagamentoController::registrar(['id_pedido' => $PEDIDO_A, 'pagamentos' => [['forma' => 'pix', 'valor' => 5]]])['sucesso'], 'pagar pedido da A: recusado');
check($conta('pagamento', 'id_pedido = ?', [$PEDIDO_A]) === 1, '... e nenhum pagamento novo apareceu na A');
check(!PedidoController::mudarStatus(['id_pedido' => $PEDIDO_A, 'status' => 'em preparo'], $MASTER_B)['sucesso'], 'mudar status do pedido da A: recusado');
check($q('SELECT status FROM pedido WHERE id_pedido = ?', [$PEDIDO_A])->fetchColumn() === 'novo', '... status do pedido da A intacto');
check(!PedidoController::criarManual(['canal' => 'balcao', 'itens' => [['id_produto' => 1, 'quantidade' => 1]]], $MASTER_B)['sucesso'], 'vender produto da A: recusado');
check(!InsumoController::movimentar(['id_insumo' => 1, 'tipo' => 'saida', 'quantidade' => 1], $MASTER_B)['sucesso'], 'baixar insumo da A: recusado');
check((float) $q('SELECT estoque_atual FROM insumo WHERE id_insumo = 1')->fetchColumn() === $estoqueA, '... estoque da A intacto');
check(!InsumoController::excluir(['id_insumo' => 1])['sucesso'], 'excluir insumo da A: recusado');
check($conta('insumo', 'id_insumo = 1') === 1, '... insumo da A continua existindo');
check(!CategoriaController::excluir(['id_categoria' => 5])['sucesso'] && $conta('categoria', 'id_categoria = 5') === 1, 'excluir categoria da A: recusado');
CategoriaController::salvar(['id_categoria' => 5, 'nome' => 'Invadida']);
check($q('SELECT nome FROM categoria WHERE id_categoria = 5')->fetchColumn() === 'Sobremesas', 'renomear categoria da A: nada muda');
ProdutoController::salvar(['id_produto' => 1, 'nome' => 'Produto invadido', 'id_categoria' => 1, 'preco_venda' => '1']);
check($q('SELECT nome FROM produto WHERE id_produto = 1')->fetchColumn() === 'X-Burger Clássico', 'editar produto da A: nada muda');
ProdutoController::definirAtivo(['id_produto' => 1, 'ativo' => 0]);
check((int) $q('SELECT ativo FROM produto WHERE id_produto = 1')->fetchColumn() === 1, 'desativar produto da A: nada muda');
check(!ProdutoController::excluir(['id_produto' => 12])['sucesso'] && $conta('produto', 'id_produto = 12') === 1, 'excluir produto da A: recusado');
check(!PedidoController::excluirMesa(['id_mesa' => 1])['sucesso'] && $conta('mesa', 'id_mesa = 1') === 1, 'excluir mesa da A: recusado');
check(!PedidoController::excluirEntregador(['id_entregador' => 1])['sucesso'] && $conta('entregador', 'id_entregador = 1') === 1, 'excluir entregador da A: recusado');
check(!PedidoController::fecharContaMesa(['id_mesa' => 3, 'pagamentos' => [['forma' => 'pix', 'valor' => 10]]], $MASTER_B)['sucesso'], 'fechar conta de mesa da A: recusado');
check(!ContaController::cancelar(['id_conta' => $CONTA_A])['sucesso'], 'cancelar conta da A: recusado');
check($q('SELECT status FROM conta_financeira WHERE id_conta = ?', [$CONTA_A])->fetchColumn() === 'aberta', '... conta da A continua aberta');
check(UsuarioRepository::excluir($CLIENTE_A) === false && $conta('usuario', 'id_usuario = ?', [$CLIENTE_A]) === 1, 'excluir cliente da A: recusado');
check(UsuarioRepository::atualizarSenha($CLIENTE_A, 'hack') === false, 'trocar senha de usuário da A: recusado');
check(!GorjetaController::salvarGarcom(['id_garcom' => 1, 'nome' => 'Hackeado', 'ativo' => 0])['sucesso'] || $q('SELECT nome FROM garcom WHERE id_garcom = 1')->fetchColumn() === 'Marcos Lima', 'editar garçom da A: nada muda');
check($conta('pedido', 'id_empresa = 1') === $pedidosA && $conta('pedido', 'id_empresa = 2') === 0, 'nenhum pedido novo vazou entre as empresas');

echo "== B referencia dados da A ao criar os dela (mistura de empresas) ==" . PHP_EOL;
$r = CategoriaController::salvar(['nome' => 'Lanches da B']);
check($r['sucesso'], 'B cria categoria'); $catB = (int) $r['dados']['id_categoria'];
check(!ProdutoController::salvar(['nome' => 'Produto misto', 'id_categoria' => 1, 'preco_venda' => '9'])['sucesso'] && $conta('produto', 'id_empresa = 2') === 0, 'produto da B com categoria da A: recusado');
$r = ProdutoController::salvar(['nome' => 'Burger da B', 'id_categoria' => $catB, 'preco_venda' => '30', 'ativo' => 1]);
check($r['sucesso'], 'B cria produto na própria categoria'); $prodB = (int) $r['dados']['id_produto'];
check(!ProdutoController::salvarFicha(['id_produto' => $prodB, 'itens' => [['id_insumo' => 1, 'quantidade' => 1]]])['sucesso'], 'ficha da B com insumo da A: recusada');
check(!ProdutoController::salvarFicha(['id_produto' => 1, 'itens' => [['id_insumo' => 1, 'quantidade' => 9]]])['sucesso'], 'B alterar ficha técnica de produto da A: recusado');
check($conta('produto_insumo', 'id_produto = 1') > 0, '... ficha da A continua');
check(!PedidoController::criarManual(['canal' => 'mesa', 'id_mesa' => 1, 'itens' => [['id_produto' => $prodB, 'quantidade' => 1]]], $MASTER_B)['sucesso'], 'pedido da B em mesa da A: recusado');
check(!PedidoController::criarManual(['canal' => 'mesa', 'id_mesa' => 0, 'itens' => [['id_produto' => $prodB, 'quantidade' => 1]]], $MASTER_B)['sucesso'], 'pedido de mesa sem mesa: recusado');

echo "== Mesmos nomes/números em empresas diferentes são PERMITIDOS ==" . PHP_EOL;
check(PedidoController::salvarMesa(['numero' => 1, 'capacidade' => 4])['sucesso'], 'B pode ter a mesa 1 (a A também tem)');
check(CategoriaController::salvar(['nome' => 'Hambúrgueres'])['sucesso'], 'B pode ter a categoria "Hambúrgueres"');
check(InsumoController::salvar(['nome' => 'Pão brioche', 'unidade_medida' => 'un', 'estoque_atual' => 10, 'estoque_minimo' => 1, 'custo_unitario' => 1], $MASTER_B)['sucesso'], 'B pode ter o insumo "Pão brioche"');
check(!CategoriaController::salvar(['nome' => 'hambúrgueres'])['sucesso'], '... mas dentro da B continua proibido repetir');
check(UsuarioRepository::cpfJaExiste('00000000000') && !UsuarioRepository::cpfJaExiste('52998224725'), 'CPF é verificado só dentro da própria empresa');
$mesaB = (int) $q('SELECT id_mesa FROM mesa WHERE id_empresa = 2 AND numero = 1')->fetchColumn();
$r = PedidoController::criarManual(['canal' => 'mesa', 'id_mesa' => $mesaB, 'itens' => [['id_produto' => $prodB, 'quantidade' => 1]]], $MASTER_B);
check($r['sucesso'], 'B vende o próprio produto na própria mesa' . ($r['sucesso'] ? '' : ' → ' . ($r['mensagem'] ?? ''))); $pedB = (int) $r['dados']['id_pedido'];
check(PagamentoController::registrar(['id_pedido' => $pedB, 'pagamentos' => [['forma' => 'pix', 'valor' => 30]]])['sucesso'], 'B recebe o pagamento do próprio pedido');
$caixaB = FechamentoCaixaController::fechar($MASTER_B, ['data' => date('Y-m-d')]);
check($caixaB['sucesso'], 'B fecha o caixa do dia');
TenantContext::definir(1);
check(PagamentoController::registrar(['id_pedido' => $PEDIDO_A, 'pagamentos' => [['forma' => 'dinheiro', 'valor' => '29,80']]])['sucesso'], 'A quita o pedido dela');
$caixaA = FechamentoCaixaController::fechar($MASTER_A, ['data' => date('Y-m-d')]);
check($caixaA['sucesso'], 'A também fecha o caixa do mesmo dia (1 por dia POR EMPRESA)' . ($caixaA['sucesso'] ? '' : ' → ' . ($caixaA['mensagem'] ?? '')));
check(round((float) $caixaA['dados']['total_geral'], 2) === 49.8 && round((float) $caixaB['dados']['total_geral'], 2) === 30.0, 'cada caixa soma só as vendas da própria empresa (A=49,80 / B=30,00)');

echo "== A continua enxergando só o que é dela ==" . PHP_EOL;
check($q('SELECT COUNT(*) FROM produto')->fetchColumn() >= 12 && count(ProdutoController::listar([])['dados']) === 12, 'A vê os 12 produtos dela (não o da B)');
check(count(PedidoController::mesas()['dados']) === 8, 'A vê as 8 mesas dela');
$rel = RelatorioController::gerar(['relatorio' => 'vendas', 'inicio' => date('Y-m-d'), 'fim' => date('Y-m-d')]);
check($rel['sucesso'] && round((float) $rel['dados']['totais']['total'], 2) === 49.8 && (int) $rel['dados']['totais']['pedidos'] === 1, 'relatório de vendas da A soma só a venda dela (1 pedido, R$ 49,80; a da B não entra)');

echo "== Empresa suspensa não entra; login resolve a empresa pelo usuário ==" . PHP_EOL;
TenantContext::limpar();
$res = AuthService::autenticar('mastrb', 'x');
check($res['status'] === 'credenciais_invalidas', 'senha errada continua sendo credencial inválida');
EmpresaRepository::atualizarStatus(2, 'suspensa');
$q("UPDATE usuario SET senha_hash = ? WHERE login = 'mastrb'", [PasswordService::hash('Abcdefgh')]);
$res = AuthService::autenticar('mastrb', 'Abcdefgh');
check($res['status'] === 'empresa_inativa', 'empresa suspensa: login recusado mesmo com a senha certa');
EmpresaRepository::atualizarStatus(2, 'ativa');
$res = AuthService::autenticar('mastrb', 'Abcdefgh');
check($res['status'] !== 'empresa_inativa' && $res['status'] !== 'credenciais_invalidas', 'empresa reativada: login volta a passar da senha');
check(($_SESSION['id_empresa'] ?? null) === 2, 'a empresa da sessão vem do usuário (B = 2)');

echo "== Falha fechada: sem empresa definida o sistema não devolve dados ==" . PHP_EOL;
TenantContext::limpar();
unset($_SESSION['id_empresa']);
$caiu = false;
try { ProdutoRepository::listar([]); } catch (RuntimeException $e) { $caiu = true; }
check($caiu, 'consulta sem empresa lança exceção (em vez de listar tudo)');
$r = ProdutoController::listar([]);
check($r['sucesso'] === false, 'a API devolve erro, não dados');

echo PHP_EOL . ($falhou ? 'HOUVE FALHAS.' : 'TODOS OS TESTES DE ISOLAMENTO PASSARAM.') . PHP_EOL;
$raiz->exec('DROP DATABASE IF EXISTS foodhub_teste_iso');
exit($falhou ? 1 : 0);
