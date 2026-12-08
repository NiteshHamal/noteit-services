# noteit-services

Microservices for [NoteIt](../NoteIt) (notes + to-dos + calendar). They add **reminders**: shortly before a to-do
falls due or an event starts, the user gets a notification on their NoteIt dashboard (and, optionally, in a
team chat through a webhook).

| Service | Tech | Port | Job |
|---|---|---|---|
| `gateway` | nginx | 8080 | single public entry point in front of core: rate limits, `X-Request-ID`, blocks `/api/internal/*` |
| `scheduler` | NestJS | 3001 | polls core for what is coming up and publishes `reminder.due` messages |
| `notifier` | NestJS | 3002 | consumes `reminder.due`, stores one notification per user + reminder, serves the feed core shows |

Core is the NoteIt Laravel app (`../NoteIt`). It stays the owner of users, to-dos and events; the notifier owns
its own `notifier` database (database-per-service).

```
            ┌─────────┐        ┌──────────────────────┐
browser ──▶ │ gateway │ ─────▶ │ core (Laravel)       │ ◀── GET /api/internal/v1/reminders ──┐
            └─────────┘        │  /api/v1/notifications ── GET /notifications ──┐             │
                               └──────────────────────┘                        │             │
                                                                         ┌─────▼─────┐  ┌────┴──────┐
                                         RabbitMQ / Service Bus          │ notifier  │  │ scheduler │
                                   [reminders] ◀── reminder.due ─────────┤  + MySQL  │◀─┤           │
                                                                         └───────────┘  └───────────┘
```

## How a reminder travels

1. Every `SCHEDULER_POLL_SECONDS` (60) the **scheduler** asks core for everything due in
   `(cursor, now + REMINDER_LEAD_MINUTES]`: open to-dos falling due and event occurrences starting
   (recurring events are expanded by core). It sends `Authorization: Bearer $NOTEIT_INTERNAL_TOKEN` and an `X-Request-ID`.
2. For each item it publishes a versioned envelope on the `reminders` queue:

   ```json
   { "id": "…", "type": "reminder.due", "version": 1, "occurredAt": "…", "correlationId": "…",
     "data": { "key": "todo:12:2026-12-08T09:00:00Z", "userId": 1, "kind": "todo", "refId": 12,
               "title": "Submit coursework", "at": "2026-12-08T09:00:00.000Z" } }
   ```

   Only after every publish succeeds does the cursor move on. If core or the broker is down, the same window is
   asked for again on the next poll; after a long outage it catches up in capped windows.
3. The **notifier** inserts the notification with a unique `(user_id, reminder_key)`. A redelivered or
   re-published message hits that key and is ignored, so at-least-once delivery never shows a reminder twice.
   Then it posts to `REMINDER_WEBHOOK_URL` if one is set (best effort: a failure only marks it undelivered).
4. Core's `GET /api/v1/notifications` calls the notifier's `GET /notifications?user_id=…` with the same internal
   token, and the dashboard shows a **🔔 Reminders** section.

## Reliability patterns

* **Port and adapters messaging**: `MessageBroker` with RabbitMQ (compose), Azure Service Bus (cloud) and
  in-memory (tests) drivers, all with the same at-least-once semantics.
* **Retries and dead-lettering**: a failing handler is retried with exponential backoff (1 s, 2 s, 4 s … max 30 s);
  after `BROKER_MAX_DELIVERIES` (5) or on a `PermanentFailure` (malformed message) it goes to `reminders.dlq`
  (RabbitMQ quorum queue) or the Service Bus dead-letter sub-queue.
* **Idempotent consumer**: unique key per user + reminder.
* **Circuit breaker** around core: after 3 consecutive failures the scheduler stops calling core for 30 s, then
  lets one probe through.
* **Timeouts everywhere**: core calls 5 s, webhook 5 s; core's own call to the notifier 2 s, after which the
  dashboard just shows no reminders.
* **Correlation IDs**: `X-Request-ID` from the gateway is passed to core; each scheduler poll gets one ID that
  goes on every message it publishes and into the notifier's log lines and stored row.
* **Probes**: `GET /health` (liveness) and `GET /health/ready` (readiness: broker, plus the database for the
  notifier and core's circuit state for the scheduler) on both services; `GET /gateway/health` on the gateway.
* **Retention**: the notifier deletes notifications older than `NOTIFIER_RETENTION_DAYS` (30) every hour.
* **Graceful shutdown**: on SIGTERM the scheduler stops polling and waits for a running poll; both services close their
  broker and database connections (unacknowledged messages are simply redelivered).

## Run the whole stack (Docker)

Clone this repo next to the NoteIt repo, then:

```bash
cp .env.example .env
#   APP_KEY:               (cd ../NoteIt && php artisan key:generate --show)
#   NOTEIT_INTERNAL_TOKEN: openssl rand -hex 32
#   and change the passwords
docker compose up -d --build
```

Open http://localhost:8080 and sign in as `demo@noteit.test` / `password`. Add a to-do due in about 10 minutes;
within a minute it appears under **🔔 Reminders** on the dashboard. RabbitMQ's management UI is on
http://localhost:15672.

Containers: `gateway`, `core`, `core-scheduler` (Laravel's own scheduled jobs), `scheduler`, `notifier`, `mysql`
(core's `noteit` database and the notifier's `notifier` database), `rabbitmq`.

## Develop

Node 24+.

```bash
npm install
npm test            # Vitest: unit tests + Nest e2e tests with supertest (no infrastructure needed)
npm run typecheck
npm run build
```

Run one service against a local NoteIt (`php artisan serve`, with `NOTEIT_INTERNAL_TOKEN` set in its `.env`):

```bash
npm run build
BROKER_DRIVER=memory NOTIFIER_STORE=memory NOTEIT_INTERNAL_TOKEN=… LOG_PRETTY=true npm run start:notifier
```

`BROKER_DRIVER=memory` keeps messages inside one process, so the scheduler and notifier only talk to each other
through RabbitMQ or Service Bus.

## Configuration

| Variable | Service | Default | |
|---|---|---|---|
| `NOTEIT_INTERNAL_TOKEN` | both | – | shared secret with core (required by the scheduler; the notifier's feed answers 404 without it) |
| `BROKER_DRIVER` | both | `rabbitmq` | `rabbitmq`, `servicebus` or `memory` |
| `RABBITMQ_URL` | both | `amqp://guest:guest@localhost:5672` | |
| `SERVICEBUS_NAMESPACE` / `SERVICEBUS_CONNECTION_STRING` | both | – | namespace uses managed identity (preferred) |
| `QUEUE_REMINDERS` | both | `reminders` | |
| `BROKER_MAX_DELIVERIES` | both | `5` | RabbitMQ delivery limit before dead-lettering |
| `PORT` | both | 3001 / 3002 | |
| `LOG_PRETTY` | both | `false` | JSON logs unless true |
| `CORE_URL` | scheduler | `http://core:8080` | |
| `CORE_TIMEOUT_MS` | scheduler | `5000` | |
| `CORE_CIRCUIT_THRESHOLD` / `CORE_CIRCUIT_RESET_MS` | scheduler | `3` / `30000` | |
| `REMINDER_LEAD_MINUTES` | scheduler | `15` | how early reminders go out |
| `SCHEDULER_POLL_SECONDS` | scheduler | `60` | |
| `SCHEDULER_LOOKBACK_MINUTES` | scheduler | `5` | re-checked after a restart |
| `SCHEDULER_MAX_WINDOW_MINUTES` | scheduler | `60` | largest window per call while catching up (core allows 24 h) |
| `NOTIFIER_STORE` | notifier | `mysql` | `mysql` or `memory` |
| `NOTIFIER_DB_HOST` / `_PORT` / `_DATABASE` / `_USERNAME` / `_PASSWORD` | notifier | `localhost` / `3306` / `notifier` / `notifier` / – | |
| `NOTIFIER_DB_SSL_CA` | notifier | – | CA bundle path; turns on verified TLS (Azure Database for MySQL) |
| `NOTIFIER_DB_CREATE` | notifier | `false` | create the database if missing |
| `NOTIFIER_DB_ALLOW_PUBLIC_KEY_RETRIEVAL` | notifier | `false` | MySQL 8 auth over plain TCP; only on a private network such as compose |
| `NOTIFIER_RETENTION_DAYS` | notifier | `30` | `0` keeps everything |
| `NOTIFIER_CONCURRENCY` | notifier | `5` | messages handled in parallel |
| `REMINDER_WEBHOOK_URL` | notifier | – | optional shared webhook (one channel for all users: for demos and operations) |

Gateway: `CORE_UPSTREAM`, `GATEWAY_RATE_LIMIT` (20r/s), `GATEWAY_RATE_BURST` (40), `GATEWAY_AUTH_RATE_LIMIT`
(10r/m for login/register), `GATEWAY_AUTH_RATE_BURST` (5), `GATEWAY_TRUSTED_PROXIES`, `NGINX_RESOLVER`.

## CI/CD

`.github/workflows/ci.yml`: type-check, tests and build; then one image per service (`noteit-gateway`,
`noteit-scheduler`, `noteit-notifier`) from a matrix. Each image is smoke-tested (`nginx -t` for the gateway;
boot + probes + feed auth for the services) and scanned with Trivy (report only). On `main` and `v*` tags they are
pushed to `ghcr.io/<owner>/…`.

## Layout

```
src/common/        bootstrap, env helpers, correlation IDs, circuit breaker, internal-token guard
src/messaging/     envelope contracts, MessageBroker port, RabbitMQ / Service Bus / in-memory adapters
src/core-client/   typed client for core's internal API (timeouts, circuit breaker)
src/scheduler/     ReminderScheduler (poll → publish), health
src/notifier/      RemindersConsumer, NotificationStore (MySQL / in-memory), webhook channel, feed API, retention
test/              Nest e2e tests (supertest)
gateway/           nginx template + Dockerfile
docker/mysql/      creates the notifier's database and user on first start
```

## Known limits

* Run one scheduler replica. Two would both publish (harmless thanks to the notifier's unique key, but wasteful);
  scaling out would need a lease.
* A reminder is tied to the item's due time: moving a to-do's due date creates a new reminder, and a reminder
  already sent for the old time stays in the feed.
* Per-user delivery (email or push) is not built; the webhook is a single shared channel.
