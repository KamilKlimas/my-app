# Deployment

DuelLab runs on one Linux server as a Docker Compose stack: Caddy (HTTPS, certificates) → nginx → PHP-FPM → PostgreSQL, plus a Python `worker` that parses uploaded demos.
The file is `compose.production.yaml`; it is standalone, not an override of `docker-compose.yaml`.
Every command below that touches the stack uses `docker compose -f compose.production.yaml`.

## What production changes compared with development

- PHP and nginx images are built from the `prod` targets: no dev dependencies, `display_errors` off, `public/` copied into the nginx image. Nothing from the source tree is bind-mounted.
- `APP_ENV: prod` and `SESSION_SECURE: "1"` are literals in the compose file, not read from `.env`, so a forgotten variable can never create the demo accounts or send the session cookie over plain HTTP.
- Caddy publishes ports 80 and 443 (TCP, and UDP 443 for HTTP/3). The database publishes 5432 on the server's loopback (`127.0.0.1`) only, for the SSH tunnel in section 7; nginx and PHP are reachable only inside the Compose network. There is no Mailpit and no pgAdmin.
- Caddy adds `Strict-Transport-Security` (without `includeSubDomains` and `preload`), `X-Content-Type-Options`, `X-Frame-Options` and `Referrer-Policy`, and removes the `Server` header. HSTS is remembered per host, not per port: a browser that visits `https://localhost` from a local production run may afterwards force https on the dev site `http://localhost:8080`. Test a local production run with `curl -k`, not a browser.
- The project name is fixed (`name: duellab`), so volumes are always `duellab_pg-data`, `duellab_demo-storage`, `duellab_caddy-data` and `duellab_caddy-config`. Renaming the project would give a new, empty database.
- `restart: unless-stopped` on every service: the stack comes back after a reboot.
- Migrations run automatically when the `php` container starts (`bin/migrate.php`); with `APP_ENV=prod` the demo accounts are not created.

## 1. Server

Ubuntu 24.04 LTS VPS with a public IP, at least 2 GB RAM and a few GB of disk. Point the domain's `A` record at the server's IP before the first start; Caddy needs it to obtain the certificate.

### SSH key (on your computer)

```bash
ssh-keygen -t ed25519 -C "duellab-deploy"
ssh-copy-id root@SERVER_IP        # or paste ~/.ssh/id_ed25519.pub in the hosting panel
```

### User `deploy` (on the server, as root)

```bash
adduser deploy
usermod -aG sudo deploy
mkdir -p /home/deploy/.ssh
cp ~/.ssh/authorized_keys /home/deploy/.ssh/authorized_keys
chown -R deploy:deploy /home/deploy/.ssh
chmod 700 /home/deploy/.ssh && chmod 600 /home/deploy/.ssh/authorized_keys
```

Open a second terminal and check `ssh deploy@SERVER_IP` works before closing the root session. Optionally set `PermitRootLogin no` and `PasswordAuthentication no` in `/etc/ssh/sshd_config`, then `sudo systemctl restart ssh`.

### Firewall

Allow SSH first, then enable. The other way round cuts your own connection.

```bash
sudo ufw allow OpenSSH
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw allow 443/udp        # HTTP/3
sudo ufw enable
sudo ufw status verbose
```

Docker-published ports bypass UFW (Docker writes its own iptables rules), so UFW is not what protects the database: the protection is that the `db` port is published on `127.0.0.1` only, never on a public address.

### Docker from the official repository

Follow https://docs.docker.com/engine/install/ubuntu/ ("Install using the apt repository"), then:

```bash
sudo usermod -aG docker deploy
```

The `docker` group is effectively root on the server (a member can mount `/` into a container), so add only accounts you trust. Log out and in again. Check: `docker --version` and `docker compose version`.

## 2. First start

```bash
cd ~
git clone <REPOSITORY_URL> duellab
cd duellab
cp .env.example .env
nano .env
```

In `.env` set at least:

| Variable | Value on the server |
|----------|---------------------|
| `DOMAIN` | the domain, e.g. `duellab.example.com` (no `https://`) |
| `POSTGRES_DB`, `POSTGRES_USER` | any names, e.g. `duellab` |
| `POSTGRES_PASSWORD` | **change it from `change-me`** to a long random password (`openssl rand -base64 24`) |

`APP_ENV`, `SESSION_SECURE`, `APP_PORT`, `POSTGRES_PORT`, `MAILPIT_PORT` and the pgAdmin variables are ignored by the production file. Do not commit `.env`; restrict it with `chmod 600 .env`.

```bash
docker compose -f compose.production.yaml up -d --build
docker compose -f compose.production.yaml ps
docker compose -f compose.production.yaml logs php        # "Applied: 001..., 002..., 003..."
docker compose -f compose.production.yaml logs caddy      # certificate obtained
```

Do not set `POSTGRES_PASSWORD` after the first start and expect it to change: Postgres reads it only when it creates an empty data directory. Changing it later needs `ALTER USER` inside the database.

## 3. First ADMIN account

1. Open `https://DOMAIN/register` and create the account (it gets the role USER).
2. Promote it:

```bash
docker compose -f compose.production.yaml exec -T db sh -c \
  'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "UPDATE users SET role = '"'"'ADMIN'"'"' WHERE lower(email) = lower('"'"'you@example.com'"'"')"'
```

3. Refresh the page: the app reads the user from the database on every request, so no re-login is needed. An account for the lecturer is created the same way, with its own password that is not stored in the repository.

## 4. Check

```bash
curl -s -D - -o /dev/null https://DOMAIN/login | grep -iE "^HTTP|set-cookie"   # 200, Secure; HttpOnly; SameSite=Lax
curl -sI http://DOMAIN/login | grep -iE "^HTTP|location"                       # 308 → https
nc -zv SERVER_IP 5432; nc -zv SERVER_IP 5433; nc -zv SERVER_IP 5050; nc -zv SERVER_IP 8025   # refused
```

Run the `nc` lines from your own computer, not on the server: from the server, 5432 is open on loopback by design.

After `sudo reboot` all five containers should be up again without any command.

## 5. Update

Back up first, then pull and rebuild. The `&&` makes a failed `pg_dump` stop the update before `git pull`; `chmod 700` matters because dumps contain password hashes. `--ff-only` refuses to merge, so a diverged server copy is a visible error, not a silent merge.

```bash
cd ~/duellab
mkdir -p ~/backups && chmod 700 ~/backups
docker compose -f compose.production.yaml exec -T db sh -c \
  'pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB"' > ~/backups/duellab-$(date +%F-%H%M).sql \
  && git pull --ff-only
docker compose -f compose.production.yaml up -d --build
docker compose -f compose.production.yaml logs --tail 20 php
```

New migrations are applied when `php` restarts. A failing migration stops the container; the log shows the SQL error and the schema is unchanged (each file runs in one transaction).

A named volume is not a backup: it dies with the disk. Copy dumps off the machine from time to time (`scp deploy@SERVER_IP:backups/<file> .`).

## 5a. Uploads and the worker

Two more services belong to the stack: `php` accepts demo uploads and `worker` (Python, `worker/`) parses them. They share the named volume `duellab_demo-storage`: `php` mounts it at `/app/storage` (read-write), `worker` at `/storage` (read-only).

- **Permissions.** The `prod` PHP image creates an empty `/app/storage` owned by `www-data` (uid 82). Docker copies the image directory's content and owner into a named volume only when the container is created and the volume is empty; an existing volume keeps its owner, so a volume created earlier with another owner stays wrong. PHP stores files as `www-data`: `demos/` is created `0750` (group `www-data`), files are `0644`. The worker image's own user (uid 1000) is not the owner and not in that group, so the compose file adds the group with `group_add: ["82"]`: the worker stays uid 1000 and reads through the `www-data` group (group `r-x` on `demos/`, `r` on files), with no change to PHP code and no `chmod`. The group id does not have to exist in the worker image. If you ever change the PHP base image, check that `www-data` is still 82 (`docker compose -f compose.production.yaml exec php id www-data`). Repair of a volume with the wrong owner:

  ```bash
  docker compose -f compose.production.yaml run --rm --user root php chown -R www-data:www-data /app/storage
  ```
- **Raw demos are not backed up.** A user can upload a demo again, and a later milestone deletes the raw files after parsing, so `pg_dump` of the database is the whole backup. After losing the volume only `pending` demos end `failed` (`parse_error`) when the worker reaches them; `ready` rows stay `ready` and point at a missing file, which is harmless today because nothing reads files of `ready` demos. The user re-uploads.
- **Limits.** The three limits form a chain, each slightly above the previous one, so the innermost layer answers for ordinary oversized files:

  | Layer | Setting | Bytes |
  |-------|---------|-------|
  | PHP | `upload_max_filesize = 305M`, `post_max_size = 310M` (`docker/php/duellab.ini`) | 325,058,560 (post) |
  | nginx | `client_max_body_size 320m` | 335,544,320 |
  | Caddy | `request_body { max_size 330MiB }` (`docker/caddy/Caddyfile`) | 346,030,080 |

  Units: PHP's `M` and nginx's `m` are binary (1024 x 1024). Caddy's `MB` is decimal (10^6), so `330MB` would be only 330,000,000 bytes, below nginx's limit; `MiB` is binary and keeps the order. So the 413 page rendered by the app still wins for ordinary oversized files, and Caddy only guards against absurd bodies. `read_body 15m` and `write 15m` (global `servers { timeouts }`) allow a 300 MB upload on a slow link: 15 minutes is about 2.7 Mbit/s of upstream. Caddy's `write` timeout counts from reading the request headers to the end of the response, so it covers the whole upload, and 15m is the right value. Caddy's default for both is no timeout; setting them bounds how long a stalled client holds a connection.

  PHP's timers (`max_input_time`, `max_execution_time`, the `fastcgi` timeouts) do not cut a slow upload: nginx buffers the whole body first and hands it to PHP-FPM over the local network in about a second, so PHP never sees the slow link. Only Caddy and nginx's `client_body_timeout` (60 s, the gap between two reads, not the whole upload) see it, and that timeout needs no change.
- **RAM.** A full parse of the biggest accepted demo (297 MiB) needs between 384 and 512 MiB and takes about 21 s on one CPU, so the worker has `mem_limit: 1g` and `memswap_limit: 1g`; if it ever exceeds that, Docker kills the worker alone instead of the OOM killer picking Postgres, and the demo stays `processing` (see below). Plan about 1 GiB per worker next to Postgres and PHP. `stop_grace_period: 60s` lets the worker finish the demo it holds on `docker compose stop` (default is 10 s). Numbers: `architecture.md` → Worker.
- **Disk.** Each demo is up to 300 MB. During an upload the peak is about three times the demo size for a moment: nginx's `client_body_temp`, then PHP's `/tmp` in the `php` container, then copy and unlink into the volume. Check `df -h /var/lib/docker` and `docker system df`; 20 GB of free space is about 60 demos stored. There is no per-user quota yet.
- **A stuck demo.** A worker killed mid-demo (OOM, host reboot) leaves its demo `processing`. Until the requeue job exists, reset it by hand:
  `UPDATE demos SET status = 'pending', progress = 0 WHERE id = <id> AND status = 'processing';`
- **Logs and scaling.** `docker compose -f compose.production.yaml logs -f worker` prints `demo N: claimed / map ... / ready` or `failed (code)`. More workers: `up -d --scale worker=2`; the queue uses `FOR UPDATE SKIP LOCKED`, so two workers never take the same demo. Keep it at one or two workers: each needs up to 1 GiB while it parses.
- **Real client IP (later).** Behind Caddy and nginx, PHP's `REMOTE_ADDR` is the Caddy container's address, not the visitor's (nginx passes its own `$remote_addr`, which is Caddy). Anything that needs the visitor (rate limiting, audit log) must read `X-Forwarded-For` set by Caddy, and nginx must pass it on only from the Caddy network (`set_real_ip_from` + `real_ip_header X-Forwarded-For`). Nothing uses the IP today, so this is only a note.

## 5b. Second deploy: update with uploads and the worker

The procedure is section 5, plus:

1. `git pull --ff-only` and `up -d --build` build the `worker` image and the new `php` image; `php` applies the migrations (`demos` and its follow-ups) on start, on the database that already holds the accounts from the first deploy.
2. `docker compose -f compose.production.yaml ps`: five services up (`caddy`, `server`, `php`, `worker`, `db`), `db` healthy.
3. `docker compose -f compose.production.yaml logs php | grep Applied` and `logs worker` ("connected to the database").
4. Smoke test: log in at `https://DOMAIN/login`, upload a `.dem` on `/demos`; the row appears as pending/processing and turns `ready` with the map name without reloading the page. Then `docker stats --no-stream` for memory and `docker compose -f compose.production.yaml exec -T db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT id, status, error_code FROM demos"'` if something looks wrong.
5. Test a large upload (about 300 MB) from another network, for example a phone hotspot.
6. Hand-testing with curl (from your computer, `-k` only for a local run): `GET /login` with `-c jar` and read `_csrf` from the HTML; `POST /login` with `-b jar -c jar` and that `_csrf`; `GET /demos` with the same jar and read the new `_csrf` (the session rotates the token after login); `POST /demos` with the new token. A POST without the earlier GET returns 403 from the CSRF check.

On your laptop only, never on the server: a local dry run before the first deploy. Put `DOMAIN=localhost` in a copy of `.env.example` outside the repository, run `docker compose -f compose.production.yaml --env-file <copy> up -d --build`, test with `curl -k https://localhost/...` using the sequence from step 6, and clean up afterwards with `docker compose -f compose.production.yaml --env-file <copy> down -v`. That deletes the local `duellab` volumes (project `duellab` only); the same command on the server would delete the production database and uploads.

## 6. Restore

Restoring replaces the data, so do it deliberately.

```bash
cd ~/duellab
docker compose -f compose.production.yaml stop php server
docker compose -f compose.production.yaml exec -T db sh -c \
  'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "DROP SCHEMA public CASCADE; CREATE SCHEMA public;"'
docker compose -f compose.production.yaml exec -T db sh -c \
  'psql -v ON_ERROR_STOP=1 --single-transaction -U "$POSTGRES_USER" -d "$POSTGRES_DB"' < ~/backups/<file>.sql
docker compose -f compose.production.yaml start php server
```

`ON_ERROR_STOP` and `--single-transaction` make a broken dump change nothing instead of leaving a half-loaded database. The dump contains `schema_migrations`, so the runner knows which migrations are already in it.

## 7. Reaching the database

The `db` service publishes 5432 only on the server's loopback (`127.0.0.1:5432`), so it is not reachable from the internet. Open an SSH tunnel from your computer:

```bash
ssh -L 5433:localhost:5432 deploy@SERVER_IP
```

Then connect a client (psql, pgAdmin on your own machine) to `localhost:5433` with the credentials from the server's `.env`. For a quick look, `docker compose -f compose.production.yaml exec db psql ...` on the server is simpler.

## Troubleshooting

- Caddy cannot get a certificate: the `A` record does not point at the server yet, or ports 80/443 are blocked (`sudo ufw status`, the hosting provider's firewall). `docker compose -f compose.production.yaml logs caddy`.
- `php` restarts in a loop: read its log; usually a migration error or a wrong `POSTGRES_*` value.
- Let's Encrypt rate limits apply to repeated failed attempts; test with `DOMAIN=localhost` locally first (Caddy then uses its own local CA, and `curl -k` is needed).
