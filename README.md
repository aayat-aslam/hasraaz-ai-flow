# Hasraaz AI Flow

AI workflow automation: a Laravel API in `backend/` and a React app in `frontend/`.

## Start

You only need [Docker](https://docs.docker.com/get-docker/) and Git.

```sh
docker compose up -d
```

The first start downloads and installs everything, so it takes a few minutes.
It also creates the `.env` files, the database tables and the user roles. The
frontend may need a little longer; follow it with `docker compose logs -f frontend`.

| Address | What |
|---|---|
| http://localhost:5173 | The app |
| http://localhost:8000/api/v1 | The API |
| http://localhost:8000/horizon | The queues, with [a login of its own](#horizon-login) |
| http://localhost:8081 | Adminer, to look into the database |

Register in the app, or add test data with `docker compose exec backend php artisan demo:data`
and sign in as `owner@demo.test` with the password `demo-password`.

## On a phone or another computer

The app also opens on other devices in the same Wi-Fi or network. Find the
address of this computer:

```sh
ipconfig getifaddr en0       # macOS
hostname -I                  # Linux
ipconfig                     # Windows, "IPv4 Address"
```

and open it with the port of the app, such as `http://192.168.1.10:5173`. On
most devices `http://<name of the computer>.local:5173` works too. The address
can change when the computer joins the network again.

If it doesn't open, check that both devices are in the same network, that it is
not a guest network, which often separates devices, and that the firewall of
the computer allows the ports 5173, 8000 and 8080.

Everyone in the network can open the app, so only do this in networks you
trust. Payments and app sign-in, such as Google or Slack, return to `localhost`,
so use those on the computer itself.

## What runs

| Service | Work |
|---|---|
| `setup` | Prepares everything on each start, then stops |
| `backend` | The API |
| `queue` | Horizon, which runs workflows, live updates and billing jobs |
| `scheduler` | Scheduled workflows and regular clean-up |
| `reverb` | Live updates in the browser |
| `frontend` | The React app |
| `postgres`, `redis`, `adminer` | Database, queue and cache storage, database viewer |

## Every day

```sh
docker compose up -d              # start, also after pulling new code
docker compose ps -a              # what is running
docker compose logs -f            # all logs, or add a service, such as "queue"
docker compose stop               # stop
docker compose down               # stop and remove the containers, the data stays
```

`docker compose down -v` also **deletes the database**.

Changes in the code show up at once, with two exceptions:

```sh
# After changing PHP code or backend/.env: these keep the old code in memory
docker compose restart queue scheduler reverb

# After changing something in infrastructure/docker
docker compose up -d --build
```

## Commands

```sh
# Database
docker compose exec backend php artisan migrate
docker compose exec backend php artisan migrate:status
docker compose exec backend php artisan demo:data            # add test data
docker compose exec backend php artisan demo:data --remove   # and remove it
docker compose exec postgres psql -U hasraaz hasraaz_ai_flow

# Health and queue
docker compose exec backend php artisan monitoring:health
docker compose exec backend php artisan horizon:status
docker compose exec backend php artisan queue:failed

# Tests and code style. The tests never use your data: their database is in memory,
# or a temporary one that they remove themselves.
docker compose exec backend php artisan test
docker compose exec backend vendor/bin/pint
docker compose exec frontend npm test
docker compose exec frontend npm run lint
docker compose exec frontend npm run build

# Packages
docker compose exec backend composer require vendor/package
docker compose exec frontend npm install package
```

## Settings

Settings are in `backend/.env` and `frontend/.env`. Every setting is listed in
the `.env.example` beside it. The first start fills in the keys and passwords
the app can't work without. API keys for payments and for signing in to
other apps are optional and are added by hand.

The addresses of the database, Redis and Reverb in `backend/.env` are for
running PHP without Docker. Inside Docker, `docker-compose.yml` replaces them.

### Horizon login

Make a password hash and put it in `backend/.env` between single quotes, as
`HORIZON_OPERATOR_PASSWORD_HASH`. The username is `HORIZON_OPERATOR_USERNAME`.

```sh
docker compose exec backend php -r 'echo password_hash(readline("Password: "), PASSWORD_BCRYPT), "\n";'
```

## Without Docker for the code

PHP 8.4 and Node 24 can also run on your own computer, with only the storage in
Docker. Use one way at a time, as both need the ports 8000, 8080 and 5173.

```sh
docker compose up -d postgres redis adminer

# In backend/, each in its own terminal
php artisan serve
php artisan horizon
php artisan schedule:work
php artisan reverb:start

# In frontend/
npm run dev
```

## Problems

- **"port is already allocated" or "address already in use":** another program
  uses the port, often `php artisan serve` or `npm run dev`. Stop it and start again.
- **Something doesn't start:** `docker compose logs setup` shows what went wrong
  while preparing.
- **"password authentication failed":** `DB_PASSWORD` in `backend/.env` is not
  the password the database was created with.

This setup is for development. A live server needs a separate one, with HTTPS,
a real web server and built files.
