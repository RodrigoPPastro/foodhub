# FOOD HUB multiempresa (SaaS) — como funciona e como mexer sem quebrar

## Ideia em uma frase
Um único sistema e um único banco atendem várias empresas; **toda linha de dado tem `id_empresa`** e o
código só enxerga as linhas da empresa do usuário logado.

## Peças
| Peça | Onde | O que faz |
|---|---|---|
| `empresa` | banco | cada cliente do SaaS (nome, slug, situação ativa/suspensa/cancelada) |
| `id_empresa` | 12 tabelas | usuario, categoria, produto, insumo, movimento_estoque, mesa, entregador, pedido, garcom, taxa_servico, fechamento_caixa, conta_financeira |
| tabelas filhas | banco | item_pedido, pagamento, notificacao_cliente, produto_insumo, usuario_permissao, autenticacao_2fa herdam a empresa do pai (sempre via JOIN/validação) |
| globais | banco | `canal_venda`, `forma_pagamento` (catálogos iguais para todos); `empresa_canal` guarda a taxa de iFood/Rappi de cada empresa |
| `TenantContext` | `src/Services/TenantContext.php` | devolve o id da empresa da requisição. Vem da **sessão** (ou fixado em login/testes). Sem empresa → exceção (falha fechada) |
| Repositories | `src/Repositories/*` | **toda** consulta filtra `id_empresa = TenantContext::id()`; todo INSERT grava a empresa |

Login (6 letras) continua único no sistema inteiro: é ele que revela a empresa do usuário.
CPF, e-mail, número de mesa, nome de categoria/insumo/garçom e 1 fechamento de caixa por dia valem **por empresa**.

## Central de controle (Fase 2)
`/foodhub/public/central/` — login próprio (tabela `usuario_plataforma`, cookie `FHCENTRAL` separado),
CSRF em todo POST, bloqueio após 5 tentativas e **2FA obrigatório por app autenticador** (TOTP; sem 2FA ativo o admin só chega na tela de configuração; celular perdido: `php database/seed_central.php email --reset-2fa` no servidor).
- **Empresas**: indicadores (ativas, em teste, MRR, vencendo), busca/filtro, ficha da empresa.
- **Nova empresa**: cria empresa + Master (login/senha provisórios mostrados uma vez + respostas do 2FA) + assinatura em teste de 14 dias; opção de copiar cardápio/estoque/mesas de exemplo.
- **Planos e limites** (`plano`): máx. funcionários e mesas, aplicados pelo `LimiteService`.
- **Assinatura** (`assinatura`): plano, situação (teste/ativa/inadimplente/cancelada), mensalidade, vencimento.
- **Suspender / reativar / cancelar**: empresa suspensa não entra e a sessão aberta cai em até 60 s.
- **Entrar como suporte**: abre o sistema da empresa como o Master dela, com faixa vermelha; entrada e saída ficam na auditoria. Enquanto o modo suporte está ligado, **toda alteração (POST)** feita no sistema da empresa vira um registro `suporte_acao` na auditoria **com o nome do administrador** (página, ação e ids — nunca senhas nem dados pessoais). Hook: `SessionService::auditarSuporte()`.
- **Administradores** (`administradores.php`): cada pessoa tem login, senha e 2FA próprios. Papéis: *completo* (altera tudo) e *consulta* (só visualiza; todo POST da Central é recusado com 403, inclusive entrar em modo suporte). Criar gera senha temporária mostrada uma vez (troca obrigatória no 1º acesso, `minha_senha.php`); também: mudar papel, desativar/reativar (acesso cai na hora), nova senha, resetar 2FA. Regras: ninguém muda o próprio papel nem se desativa; sempre sobra 1 completo ativo. Tudo auditado. Migração: `migracao_central.sql` (colunas `papel`, `trocar_senha`).
- **Auditoria** (`auditoria_plataforma`): logins, mudanças e acessos de suporte.

Primeiro administrador: `php database/seed_central.php voce@email.com "Seu Nome"` (a senha é gerada e mostrada uma vez).

## Regras para quem for programar (leia!)
1. **SQL só em Repository**, e todo Repository usa `TenantContext::id()` — nunca receba `id_empresa` de formulário/JSON/URL.
2. Tabela nova de dados do restaurante ⇒ coluna `id_empresa INT NOT NULL` + FK para `empresa` + unicidade **por empresa** + entrar em `foodhub_completo.sql` **e** numa migração.
3. Ao gravar um registro que aponta para outro (produto→categoria, ficha→insumo, pedido→mesa), valide que o outro é **da mesma empresa** (veja `ProdutoRepository::inserir`).
4. Uma ação que muda um registro pelo id deve levar `AND id_empresa = :emp` (ou JOIN com o pai) — id adivinhado de outra empresa não pode funcionar.
5. Scripts de linha de comando e testes chamam `TenantContext::definir($id)` antes de usar Services.
6. **Rode `php tests/isolamento_test.php`** antes de qualquer merge: ele tenta ler/alterar/apagar dados da empresa A estando logado na B.

## Banco existente (antes do multiempresa)
```
mysqldump -u root foodhub > backup_antes.sql
mysql -u root foodhub < database/migracao_multiempresa.sql   # tudo que existe vira empresa 1
mysql -u root foodhub < database/migracao_central.sql         # tabelas da Central
php database/seed_central.php voce@email.com "Seu Nome"
```
As migrações podem ser repetidas; o banco migrado fica idêntico ao criado por `foodhub_completo.sql`.

## Testes
```
php tests/modulos_test.php       # regras do sistema (empresa 1)
php tests/isolamento_test.php    # A não enxerga/altera B
php tests/central_test.php       # Central: empresa, plano/limites, suspensão, auditoria
php tests/smoke_test.php && php tests/financeiro_smoke_test.php
```

## Ainda não existe (próximas fases)
Cobrança automática (hoje a assinatura é controlada à mão), uma pasta de fotos por empresa,
subdomínio por empresa, backup agendado e a publicação (Oracle Cloud grátis → servidor pago quando fechar o 1º cliente).

## Aviso de "pedido pronto" (som + mensagem)
Quando um pedido lançado pela equipe (tablet/maquininha) fica **pronto**, o **caixa** (permissão *Fechamento de caixa*) e o **Master** recebem o aviso de todos os pedidos; o **garçom/atendente** recebe só os que ele lançou. `pedido.id_usuario_atendente` guarda quem lançou e `pedido.data_hora_pronto` a hora (carimbada em `PedidoRepository::atualizarStatus`). Tela: `assets/js/aviso_pronto.js` consulta `api/avisos_pedidos.php` a cada 8 s, mostra a mensagem e toca um bipe; cada pedido avisa uma vez por navegador. O aviso some quando o pedido é entregue/cancelado ou passa de 1 h. Navegadores só liberam som depois do primeiro toque na tela (há um botão *Som dos avisos* para ligar/desligar). Migração: `database/migracao_aviso_pronto.sql`.
