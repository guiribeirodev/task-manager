# Task Manager

API em PHP e Laravel 12 para usuários, tarefas recorrentes e hábitos.

## Desenvolvimento local

Use PHP 8.2 ou superior, Composer e a extensão `pdo_sqlite`.

```sh
composer install
cp .env.example .env
touch database/database.sqlite
php artisan migrate
php artisan serve
```

Defina `BOT_KEY` no `.env` e envie o mesmo valor no cabeçalho `X-Bot-Api-Key` para acessar `/todos` e `/habits`. A API responde em `http://localhost:8000`, com as rotas diretamente na raiz.

## Docker com PHP e SQLite

Configure `BOT_KEY`, `BOT_TOKEN` e `TELEGRAM_USER_ID` no arquivo `.env`.
Inicie a API e o bot com o Compose PHP:

```sh
docker compose -f compose.php.yaml up --build -d
docker compose -f compose.php.yaml logs -f
```

A API responde em `http://localhost:8000`. O bot inicia depois que a API
estiver pronta. O SQLite fica em `database/database.sqlite`, com a pasta
`database` montada no contêiner para persistir os dados importados.
As migrações são executadas automaticamente ao iniciar a API.

Para encerrar os serviços:

```sh
docker compose -f compose.php.yaml down
```

## Docker e PostgreSQL

Copie `.env.example` para `.env`, preencha `BOT_KEY` e execute `docker compose up --build`. O contêiner executa as migrações na inicialização. Use `http://fastzero_app:8000` como endereço da API para um bot na mesma rede do Compose.

Para executar a API localmente com PostgreSQL, habilite `pdo_pgsql` e configure `DB_CONNECTION=pgsql` e `DB_URL`. URLs legadas no formato `DATABASE_URL=postgresql+psycopg://…` também são aceitas com `DB_CONNECTION=pgsql`.

Para aproveitar um PostgreSQL existente, aponte para o banco onde o Alembic já criou `users`, `todos`, `habits` e `habit_logs`, com `habit_logs.status` do tipo texto. Execute `php artisan migrate --force` para registrar a migração no Laravel. Um esquema parcial deve ser concluído no ambiente legado antes da troca. O Compose mantém o volume `pgdata`.

## Bot do Telegram

O bot usa Nutgram em long polling. Crie o bot no `@BotFather`, configure
`BOT_TOKEN` com o token recebido e preencha `TELEGRAM_USER_ID` com o seu ID
numérico no `.env`. Cadastre um usuário na API com esse mesmo valor no campo
`id` e associe suas tarefas e hábitos a ele pelo campo `user_id`.

```sh
docker compose --profile telegram up --build
```

Envie `/help` em uma conversa privada com o bot para consultar todos os comandos.
Use `/hoje` para tarefas e `/habitos` para hábitos.
A criação guiada está disponível em `/todo` e `/novohabito`, com descrição,
estado, recorrência e seleção dos dias. A agenda permite navegar por datas.
Os botões dos hábitos oferecem check-in, histórico, estatísticas, pausa e exclusão.
Fluxos de criação em andamento são mantidos na memória do processo e expiram
quando o bot reinicia. A data segue `BOT_TIMEZONE`, que tem como
padrão `America/Sao_Paulo`.

Para rodar fora do Docker, inicie a API e execute `php bot/poll.php`. O bot
usa `http://127.0.0.1:8000` por padrão. Você pode definir outra URL com
`API_URL`. Use uma instância de polling por token e desative o webhook no
Telegram caso já exista um configurado para esse bot.

## Rotas

Acesse `/docs` ou `/redoc` para consultar a documentação. O contrato está disponível em `/openapi.json`.

| Método | Caminho | Operação |
| --- | --- | --- |
| GET | `/`, `/exercicio-html` | Saudação |
| POST | `/messages` | Responder à mensagem |
| GET, POST | `/users/` | Listar e criar usuários |
| GET | `/users/{id}` | Consultar usuário |
| GET, POST | `/todos/` | Listar e criar tarefas |
| PATCH, DELETE | `/todos/{id}` | Alterar e excluir tarefas |
| GET | `/todos/schedule` | Consultar agenda por data |
| GET, POST | `/habits/` | Listar e criar hábitos |
| GET, PATCH, DELETE | `/habits/{id}` | Consultar, alterar e excluir hábitos |
| GET | `/habits/daily` | Listar hábitos do dia |
| POST | `/habits/{id}/checkin` | Registrar ou atualizar check-in |
| GET | `/habits/{id}/stats`, `/habits/{id}/logs` | Consultar estatísticas e histórico |

## Testes

```sh
php tests/api.php
php tests/telegram.php
```

Os testes de integração usam SQLite em memória e passam pelo roteamento e pelo middleware do Laravel.
