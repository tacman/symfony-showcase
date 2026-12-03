# Conferences, a Symfony 8.2 showcase

A conference app (call for papers, reviews, tickets, back office and API) written to
exercise the features of Symfony 8.2 the way an application would use them. The
`symfony-8.1` and `symfony-7.4` branches are the same app on Symfony 8.1 and 7.4, and
[docs/8.2-vs-8.1.md](docs/8.2-vs-8.1.md) shows what 8.2 saves, feature by feature, and what 8.0
and 8.1 saved before it. What building
it found, bugs and rough edges of 8.2 included, is listed in [LEDGER.md](LEDGER.md) with
the pull requests that fix them. The Symfony ones are all in Symfony 8.2.0.

## Running it

Requirements: PHP 8.5 with the `intl`, `pdo_pgsql`, `amqp` and `sodium` extensions, the
[Symfony CLI](https://symfony.com/download) and Docker.

```bash
composer install
docker compose up -d --wait   # Postgres, Mailpit, Keycloak, RabbitMQ
symfony console doctrine:migrations:migrate -n
symfony console doctrine:fixtures:load -n
symfony serve -d --no-tls --port=8124
```

Use the port 8124: the Keycloak realm in `docker/keycloak` redirects there. The Symfony CLI
exposes the containers to the app and starts the Messenger worker declared in
`.symfony.local.yaml`; run the commands through it (`symfony console`, `symfony php`).
Mailpit shows the emails at the URL `symfony open:local:webmail` opens.

In the dev environment, the "Symfony 8.2" panel of the web profiler lists the 8.2 features each
request uses, with links to their code, to their documentation and to the commits of the
`symfony-8.1` and `symfony-7.4` branches that do without them.

| Who | Logs in with | Can |
|---|---|---|
| `admin@example.com` / `admin` | the login form | everything, impersonate users |
| `organizer@example.com` / `organizer` | the login form | edit conferences, see sales and failed messages |
| `reviewer@example.com` / `reviewer` | the login form | review and decide on proposals |
| `alice` / `alice`, `carol` / `carol` | Keycloak | submit proposals, buy tickets |

The API takes access tokens of Keycloak, e.g. with the `showcase-cli` client:

```bash
TOKEN=$(curl -s -d grant_type=password -d client_id=showcase-cli -d username=carol -d password=carol \
    -d 'scope=openid proposals:write' http://localhost:8180/realms/showcase/protocol/openid-connect/token | jq -r .access_token)
curl -H "Authorization: Bearer $TOKEN" http://127.0.0.1:8124/api/conferences/symfonylive-lille
```

`/.well-known/api-catalog` lists the endpoints, and `/api/docs` describes them.

### Without Docker (the `tac` branch)

On a machine that already runs Postgres and RabbitMQ (here under podman, from `~/sites/docker`),
skip `docker compose` and point the app at those services in `.env.local`:

```dotenv
DATABASE_URL="postgresql://USER:PASSWORD@127.0.0.1:5432/symfony_showcase?serverVersion=19&charset=utf8"
RABBITMQ_DSN=amqp://USER:PASSWORD@127.0.0.1:5672
# browse through the Symfony proxy; the travel agency stays on 127.0.0.1, PHP calls it itself
DEFAULT_URI=http://conference.wip
PAYMENT_CHECKOUT_URL=http://conference.wip/_fake/payments/checkout
```

- PHP needs the `amqp` extension (Homebrew: `brew install shivammathur/extensions/amqp@8.5`).
- `config/packages/messenger.yaml` sends the events to the vhost `/`. A shared broker that gives
  each app its own vhost may not have it:
  `rabbitmqctl add_vhost / && rabbitmqctl set_permissions -p / USER '.*' '.*' '.*'`.
- Then create the database and the transports, and load the data:

```bash
symfony console doctrine:database:create --if-not-exists
symfony console doctrine:migrations:migrate -n
symfony console messenger:setup-transports
symfony console doctrine:fixtures:load -n
symfony proxy:domain:attach conference
symfony serve -d --no-tls --port=8124   # http://conference.wip
```

Keycloak runs from this project's compose file, on its own:

```bash
# the Mailpit of the other services isn't the "mailer" of this compose file: reach it on the host
KC_SMTP_HOST=host.docker.internal podman compose up -d --wait keycloak   # http://localhost:8180, admin / admin
```

It imports `docker/keycloak/showcase-realm.json` on its first start only (its data lives in the
container, not in a volume): after changing the realm, `podman compose rm -sf keycloak` and start it
again. The realm accepts `http://conference.wip/*` as a redirect URI, and Keycloak reaches the
backchannel logout at `host.docker.internal`, which podman also defines.

Speakers can register themselves: the Keycloak sign-in page has a "Register" link, and Keycloak sends
the address verification to Mailpit (`smtpServer` in the realm, `${KC_SMTP_HOST:mailer}`, read at
import time). Following the link ends the login, and the app creates the user on their first visit,
as for `alice` and `carol`. The app never handles a registration or a password itself.

The emails go to a Mailpit running beside the other services (SMTP on 1025, its web UI on any free
port, e.g. 18025 when `symfony serve` holds 8025): `MAILER_DSN=smtp://127.0.0.1:1025` in `.env.local`,
then restart the server so that the Messenger worker sends with it.

Loading the fixtures again gives the proposals new ids (UUID v7), so links to old ones return 404.

## Tests

```bash
symfony php bin/phpunit
```

The exchanges with the travel agency are replayed from `tests/Travel`; record them again
with `SYMFONY_HTTP_RECORDER=record` while the server runs.

## Where to look

| Feature | Code |
|---|---|
| Component bundles configured at their root keys, schema-checked configuration | `config/packages`, `config/schema.json` |
| Workflow declared with attributes, enum places, in-class listeners | `src/Workflow/ProposalWorkflow.php` |
| `#[AsFormType]` data classes, multi-step form flow, polymorphic collection | `src/Cfp`, `src/Form/ProposalFlowType.php` |
| `BoundsType` ranges of `DatePoint` dates | `src/Admin/ConferenceData.php` |
| Collection entries named with `entry_name`, `Unique` on objects | `src/Admin/ScheduleData.php` |
| OIDC login, recent authentication, POST logout and impersonation | `config/packages/security.yaml`, `src/Security` |
| Outbox, identity stamps, chained messages, dispatch on failure | `config/packages/messenger.yaml`, `src/MessageHandler` |
| Scheduler tasks, stateful schedule | `src/Scheduler`, `config/packages/scheduler.yaml` |
| `#[Lock]`, `#[RateLimit]`, signed and expiring links | `src/Controller/TicketController.php`, `templates/_macros.html.twig` |
| Standard Webhooks, remote event consumers | `src/RemoteEvent`, `src/Controller/FakePaymentProviderController.php` |
| ObjectMapper and JsonStreamer through `#[Serialize]`, `Link-Template`, api-catalog | `src/Api`, `src/Controller/Api` |
| Access tokens with scopes, protected resource metadata | `config/packages/security.yaml`, `src/Controller/Api/ProposalApiController.php` |
| Sub-commands, `InputFile[]`, enum list options | `src/Command/ConferenceCommands.php` |
| Columns encrypted with KeyManagement | `src/Entity/Speaker.php`, `config/packages/key_management.yaml` |
| HTTP cache with `Cache-Status` | `config/packages/framework.yaml` |
| `configure_container`, recorded HTTP exchanges, `MessengerAssertionsTrait`, `sendWebhook()`, `loginUser()` on the API firewall | `tests` |
