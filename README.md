# Lupa — back

API do **Lupa**, um app de finanças pessoais: contas, cartões, lançamentos, faturas, dívidas e investimentos num lugar só, com um painel que mostra para onde o dinheiro está indo. Os dados podem ser digitados à mão ou importados dos bancos pelo **Open Finance**, via [Pluggy](https://pluggy.ai).

Este repositório é só a **API** (sem telas). O front é o repositório `Lupa_front` (React + TypeScript), que conversa com esta API.

## Stack

| Item | Versão / uso |
|---|---|
| PHP | 8.5 |
| Laravel | 13 (API pura, sem Blade nem sessão) |
| Banco de dados | MySQL 8.4, via [Laravel Sail](https://laravel.com/docs/sail) (Docker) |
| Autenticação | Laravel Sanctum, token Bearer que vale 5 horas |
| Fila e agendador | fila no banco (`database`) e `schedule` do Laravel |
| Open Finance | Pluggy (contas, cartões, lançamentos, faturas, empréstimos e investimentos) |
| Testes | Pest (SQLite em memória) |
| Qualidade | Larastan nível 8 e Laravel Pint |

## Como rodar

Pré-requisitos: Docker, PHP 8.5 e Composer na máquina (para o primeiro `composer install`).

```bash
git clone <url-do-repositorio> lupa-back
cd lupa-back

cp .env.example .env
composer install

./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed
```

O `--seed` cria o **administrador** (com os dados `ADMIN_*` do `.env`), os **bancos** e as **categorias**.

A API fica em `http://localhost:8000`, com todas as rotas em `/v1`.

Para a importação da Pluggy e as rotinas agendadas funcionarem, deixe rodando também, em terminais separados:

```bash
./vendor/bin/sail artisan queue:work      # fila: sincronização e importação da Pluggy
./vendor/bin/sail artisan schedule:work   # agendador: rotinas diárias (veja abaixo)
```

A fila carrega o código uma vez e continua rodando. **Depois de trocar de branch ou mesclar um PR, reinicie a fila** (`./vendor/bin/sail artisan queue:restart` e suba o `queue:work` de novo), para ela não rodar código antigo.

### Variáveis do `.env` que você precisa preencher

Os valores ficam só no seu `.env` (que não vai para o Git). Nunca coloque valores reais no `.env.example`.

| Variável | Para quê |
|---|---|
| `ADMIN_NAME`, `ADMIN_USERNAME`, `ADMIN_PASSWORD` | o primeiro administrador, criado pelo seeder |
| `PLUGGY_CLIENT_ID`, `PLUGGY_CLIENT_SECRET` | credenciais da aplicação no painel da Pluggy |
| `PLUGGY_WEBHOOK_SECRET` | segredo do webhook da Pluggy (vazio = o webhook recusa tudo) |
| `CORS_ALLOWED_ORIGINS` | origem do front (padrão: `http://localhost:5174`) |
| `SANCTUM_EXPIRATION` | validade do token em minutos (padrão: `300`, 5 horas) |

## Testes e qualidade

```bash
php artisan test --compact          # todos os testes (Pest)
vendor/bin/pint --dirty             # formatação
vendor/bin/phpstan analyse          # análise estática (nível 8)
```

Os testes rodam em SQLite em memória e **nunca chamam a Pluggy de verdade** (as respostas são simuladas com `Http::fake()`).

## A API

### Autenticação

1. `POST /v1/auth/login` com `{ "username", "password" }` devolve `{ "data": { "token", "tipo": "Bearer", "expira_em", "usuario" } }`.
2. Nas outras rotas, mande o header `Authorization: Bearer <token>` e `Accept: application/json`.
3. O token vale **5 horas**. Trocar a senha encerra as sessões dos outros aparelhos.

Não há cadastro público: **só o administrador cadastra usuários**. Login errado e usuário desativado respondem igual (`401 CREDENCIAIS_INVALIDAS`).

### Formato dos erros

| Status | Quando | Corpo |
|---|---|---|
| `401` | sem token, token vencido ou login errado | `{ "message" }` ou `{ "message", "code": "CREDENCIAIS_INVALIDAS" }` |
| `403` | rota só de administrador | `{ "message" }` |
| `404` | registro que não existe, foi apagado ou é de outro usuário; filtro sem dados no painel | `{ "message", "code" }` (ex.: `LANCAMENTO_NAO_ENCONTRADO`) |
| `409` | conflito (ex.: apagar cartão com compras) | `{ "message", "code" }` |
| `422` | validação | `{ "message", "errors": { "campo": ["..."] } }`, mensagens em português |
| `429` | limite de requisições | `{ "message" }` e o header `Retry-After` |
| `503` | a Pluggy não respondeu | `{ "message", "code": "PLUGGY_INDISPONIVEL" }` |

### Limites de requisição

| Rotas | Limite |
|---|---|
| login | 5 por minuto |
| rotas autenticadas | 120 por minuto por usuário |
| painel (`/v1/painel/*`) | 120 por minuto |
| troca de senha | 5 por minuto |
| sincronizar uma conexão | 5 por minuto |

### Convenções

- **Dinheiro em centavos**, sempre inteiro (`123456` = R$ 1.234,56). Gastos e saídas são negativos.
- **Datas** `YYYY-MM-DD`, **mês** `YYYY-MM`, data e hora em ISO 8601.
- **Banco e categoria pelo slug** (`?banco=c6`, `categoria: "mercado"`). Um banco que não existe no filtro responde `404 BANCO_NAO_ENCONTRADO`.
- **Painel sem dados responde `404`** com um código próprio (ex.: `CONTAS_NAO_ENCONTRADAS`). As listas de cadastro respondem `200` com `data: []`.
- **Toda conta é feita no back:** totais, percentuais, faturas, mês da fatura (competência), parcelas e próximo vencimento já vêm prontos.
- **`origem`** (`manual` ou `pluggy`) em contas, cartões, lançamentos, dívidas e investimentos. Os campos que vêm do banco não podem ser editados à mão (`422`).
- **Paginação** em lançamentos, dívidas e usuários: `?page=` e `?per_page=` (até 100).

### Rotas

Todas começam com `/v1`. Menos as marcadas como **públicas**, todas exigem o token.

#### Autenticação e perfil

| Método | Rota | O que faz |
|---|---|---|
| `POST` | `/auth/login` | **pública** — entra e devolve o token (5 por minuto) |
| `POST` | `/auth/logout` | apaga o token atual |
| `POST` | `/auth/cadastro` | **admin** — cadastra um usuário |
| `GET` | `/perfil` | o usuário logado |
| `PATCH` | `/perfil/senha` | troca a própria senha e encerra os outros aparelhos |

#### Usuários (só administrador)

| Método | Rota | O que faz |
|---|---|---|
| `GET` | `/usuarios` | lista paginada (filtros `busca`, `situacao`: `ativos`, `desativados`, `todos`) |
| `GET` | `/usuarios/{id}` | detalhe |
| `PATCH` | `/usuarios/{id}` | muda nome, papel, ativo ou define uma senha nova |

O administrador não pode se desativar, tirar o próprio papel de admin nem desativar ou rebaixar o último admin ativo.

#### Listas de apoio

| Método | Rota | O que faz |
|---|---|---|
| `GET` | `/bancos` | bancos (`slug`, `nome`, `cor`) |
| `GET` | `/categorias` | categorias (`slug`, `nome`, `cor`, `icone`) |

#### Painel

Todas aceitam `?banco=<slug>`; as marcadas com mês aceitam `?mes=YYYY-MM` (padrão: o mês atual).

| Método | Rota | O que faz |
|---|---|---|
| `GET` | `/painel/saldos` | saldo total, por tipo de conta e por banco, com percentuais |
| `GET` | `/painel/resumo` | (mês) gastos (no cartão e fora dele), transferências, guardado, faturas pagas, receitas e saldo |
| `GET` | `/painel/gastos-mensais` | (mês) série de 12 meses até o mês, por banco; `?filtro=` escolhe o que somar |
| `GET` | `/painel/categorias` | (mês) gastos por categoria |
| `GET` | `/painel/cartoes` | (mês) fatura de cada cartão no mês |
| `GET` | `/painel/quanto-devo` | faturas em aberto (calculadas ou do banco) e dívidas |

#### Contas

| Método | Rota | O que faz |
|---|---|---|
| `GET` | `/contas` | contas (filtro `banco`) |
| `POST` | `/contas` | cria (uma conta de cada tipo por banco) |
| `GET` | `/contas/{id}` | detalhe |
| `PATCH` | `/contas/{id}` | muda o saldo (contas da Pluggy não) |
| `DELETE` | `/contas/{id}` | apaga (soft delete) |

#### Cartões e números

| Método | Rota | O que faz |
|---|---|---|
| `GET` | `/cartoes` | cartões com os números, pelo nome |
| `POST` | `/cartoes` | cria o cartão, com os números |
| `GET` | `/cartoes/{id}` | detalhe |
| `PATCH` | `/cartoes/{id}` | edita; mudar o fechamento recalcula o mês das compras |
| `DELETE` | `/cartoes/{id}` | apaga (`409` se tiver compras) |
| `POST` | `/cartoes/{id}/finais` | adiciona um número (físico ou virtual) |
| `PATCH` | `/cartoes/{id}/finais/{final}` | muda apelido ou se é virtual |
| `DELETE` | `/cartoes/{id}/finais/{final}` | apaga o número (`409` se tiver compras) |

#### Lançamentos e compras parceladas

| Método | Rota | O que faz |
|---|---|---|
| `GET` | `/lancamentos` | lista paginada (filtros `mes`, `banco`, `natureza`, `cartao`, `categoria`, `busca`) |
| `POST` | `/lancamentos` | cria; com `parcelas` cria a compra parcelada; pagamento de fatura com `fatura_paga` |
| `GET` | `/lancamentos/{id}` | detalhe |
| `PATCH` | `/lancamentos/{id}` | edita (uma parcela só pela rota do parcelamento) |
| `DELETE` | `/lancamentos/{id}` | apaga (soft delete) |
| `GET` | `/parcelamentos/{uuid}` | a compra parcelada com todas as parcelas |
| `PATCH` | `/parcelamentos/{uuid}` | edita a compra e refaz as parcelas |
| `DELETE` | `/parcelamentos/{uuid}` | apaga todas as parcelas |

#### Dívidas

| Método | Rota | O que faz |
|---|---|---|
| `GET` | `/dividas` | lista paginada (filtros `banco`, `situacao`: `abertas`, `quitadas`, `todas`) |
| `POST` | `/dividas` | cria |
| `GET` | `/dividas/{id}` | detalhe, com próximo vencimento e percentual pago |
| `PATCH` | `/dividas/{id}` | edita (campos que vêm do banco não) |
| `DELETE` | `/dividas/{id}` | apaga (soft delete) |

#### Investimentos (só leitura, vindos da Pluggy)

| Método | Rota | O que faz |
|---|---|---|
| `GET` | `/investimentos` | lista e totais por tipo e por banco (filtros `banco`, `tipo`, `situacao`) |
| `GET` | `/investimentos/{id}` | detalhe |

#### Conexões com os bancos (Pluggy)

| Método | Rota | O que faz |
|---|---|---|
| `POST` | `/conexoes/token` | token para abrir o widget da Pluggy (com `conexao`, para reconectar) |
| `GET` | `/conexoes` | conexões do usuário |
| `POST` | `/conexoes` | registra o item que o widget criou e começa a importar |
| `GET` | `/conexoes/{id}` | detalhe |
| `PATCH` | `/conexoes/{id}` | escolhe o banco do Lupa da conexão e leva os dados junto |
| `POST` | `/conexoes/{id}/sincronizar` | pede uma sincronização (`409` se precisar reconectar) |
| `DELETE` | `/conexoes/{id}` | desconecta na Pluggy; os dados ficam no Lupa, como manuais |
| `POST` | `/pluggy/webhook` | **pública** — recebe os avisos da Pluggy (protegida pelo segredo no header) |

## Pluggy (Open Finance)

Ao conectar um banco pelo widget, o Lupa importa, nesta ordem: **contas e cartões**, **faturas** (que acertam os dias do cartão), **lançamentos** (com compras parceladas e pagamentos de fatura), **empréstimos** (viram dívidas) e **investimentos**. Reimportar atualiza, sem duplicar, e o que você já tinha digitado à mão é ligado ao dado do banco.

A importação acontece:

- ao **conectar** e ao **sincronizar** (o back confere a Pluggy a cada 2 minutos, por até 30, até ela terminar);
- **toda madrugada, às 03:00** (horário de São Paulo), para todas as conexões ativas (`pluggy:sincronizar`).

Conexões do **Meu Pluggy** se atualizam sozinhas uma vez por dia (não aceitam sincronização manual): o Lupa só lê e importa. O banco de verdade delas é descoberto pelo nome da conta.

O **webhook** da Pluggy está pronto para receber avisos, mas só vai ser configurado na produção. Até lá, a conferência a cada 2 minutos e a rotina da madrugada mantêm os dados atualizados.

### Rotinas agendadas

| Quando | Comando | O que faz |
|---|---|---|
| todo dia, 00:00 (UTC) | `sanctum:prune-expired --hours=24` | apaga os tokens vencidos |
| todo dia, 03:00 (São Paulo) | `pluggy:sincronizar` | sincroniza todas as conexões ativas |

## Arquitetura

```
app/
├── Http/Controllers/Api/V1/   um controller invocável por ação (ex.: Conta/StoreController)
├── Http/Requests/             validação de entrada (mensagens em português)
├── Http/Resources/            formato das respostas
├── Actions/                   uma operação de negócio por classe (ex.: CriarContaAction)
├── Services/                  regras compartilhadas e leitura (ex.: CompetenciaService, PluggyService)
├── DTOs/                      dados de entrada imutáveis
├── Models/  Policies/  Enums/
├── Exceptions/Domain/         erros de negócio com o seu código (ex.: CONTA_NAO_ENCONTRADA)
└── Jobs/  Console/Commands/   sincronização da Pluggy
```

O caminho de uma requisição é: **rota → controller → request (validação) → action ou service (regra) → model → resource (resposta)**. As regras de arquitetura são conferidas em `tests/ArchTest.php` (controllers invocáveis e sem acesso direto ao banco, actions finais e sem HTTP, sufixos de cada pasta).

## Fluxo de trabalho

1. Cada mudança começa numa **issue**.
2. A branch sai da `develop` com o nome `lupa-<número da issue>-<nome>` (ex.: `lupa-42-readme`).
3. Os commits começam com o prefixo da branch (ex.: `lupa-42: ...`), conferido pelo hook `commit-msg` (Husky).
4. O PR vai para a `develop`, com `Closes #<issue>`.
