# noteit-services

The NoteIt API: a Laravel 13 JSON service for pages (notes), to-dos and calendar events.
The web client is a separate React app in the [NoteIt](https://github.com/NiteshHamal/NoteIt) repo.

## Run it

Needs PHP 8.3+ and Composer.

```bash
composer setup        # install, create .env, generate the app key, migrate (SQLite by default)
composer dev          # http://localhost:8001
composer test         # PHPUnit
vendor/bin/pint       # code style
```

Then start the React app from the NoteIt repo (`npm run dev`, http://localhost:5180).
Its dev server forwards `/api` and `/sanctum` to this service.

## Signing in

Sign-in uses [Laravel Sanctum](https://laravel.com/docs/sanctum), which supports two kinds of client:

- **The React app** is a first-party origin, listed in `SANCTUM_STATEFUL_DOMAINS`. It calls `GET /sanctum/csrf-cookie`, then `POST /api/v1/auth/login`. That starts a session cookie, and no token is returned. Later requests send the cookie plus the `X-XSRF-TOKEN` header.
- **Other clients** such as Postman, scripts or mobile apps get `{user, token}` from login or register. They send `Authorization: Bearer <token>`.

| Setting | Default | Purpose |
|---|---|---|
| `APP_URL` | `http://localhost:8001` | This service |
| `FRONTEND_URL` | `http://localhost:5180` | Origins allowed by CORS (with credentials), comma-separated |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost:5180,127.0.0.1:5180,localhost:8001` | Hosts that sign in with a session cookie |

## Endpoints

Everything is under `/api/v1`. Every response, including errors, is JSON: a guest gets a `401`, never a redirect.

| Method | Path | |
|---|---|---|
| POST | `/auth/register`, `/auth/login` | Session (React) or `{user, token}` |
| GET | `/auth/me` | Current user |
| POST | `/auth/logout` | Ends the session or revokes the token |
| GET, POST | `/notes` | List (`?parent_id`, `?search`, `?tag`), create |
| GET, PATCH, DELETE | `/notes/{id}` | Page with blocks; deleting a page deletes its sub-pages |
| GET, POST | `/todos` | List (`?status`), create |
| GET, PATCH, DELETE | `/todos/{id}` | |
| GET, POST | `/events` | List, create (with recurrence) |
| GET, PATCH, DELETE | `/events/{id}` | |
| GET | `/calendar?from&to` | Events (recurrences expanded) and due to-dos in a window, with clashes |
| GET | `/search?q` | Pages, to-dos and events |
| GET | `/health`, `/up` | Health checks |

## Layout

- Controllers in `app/Http/Controllers/Api/V1` stay thin. Requests validate the input and Resources shape the output. Repositories only look up records that belong to the signed-in user, so a request for anyone else's record gets a 404.
- `app/Services` holds the business rules: recurrence, clashes, page trees, search.
- `app/Repositories` holds data access behind interfaces, bound in `RepositoryServiceProvider`.
- `php artisan noteit:user {email}` creates an account or resets its password.

CI (`.github/workflows/ci.yml`) runs Pint and the tests on PHP 8.3 and 8.4 against MySQL 8.4.
