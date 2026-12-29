# Taskora on Railway (an online demo)

One container runs everything: nginx and PHP, a queue worker, the
scheduler and live updates (Reverb), from
[`deploy/railway/Dockerfile`](../deploy/railway/Dockerfile). A MySQL
service sits next to it. It is made for showing Taskora with demo data,
not for real companies: there are no backups, and emails only go to the
log.

## Setting it up

1. New project > Database > MySQL.
2. In the same project, a new service from this GitHub repository, on the
   branch `main`.
3. Settings of that service:
    - Networking: generate a domain, port 8080.
    - Healthcheck path `/up`, timeout 600 seconds: the first start fills
      in the demo data.
    - A volume mounted at `/app/storage/app`. Uploaded files live there,
      and survive a redeploy.
4. Its variables, then deploy:

| Variable                  | Value                                         |
| ------------------------- | --------------------------------------------- |
| `RAILWAY_DOCKERFILE_PATH` | `deploy/railway/Dockerfile`                   |
| `APP_KEY`                 | what `php artisan key:generate --show` prints |
| `DB_HOST`                 | `${{MySQL.MYSQLHOST}}`                        |
| `DB_PORT`                 | `${{MySQL.MYSQLPORT}}`                        |
| `DB_DATABASE`             | `${{MySQL.MYSQLDATABASE}}`                    |
| `DB_USERNAME`             | `${{MySQL.MYSQLUSER}}`                        |
| `DB_PASSWORD`             | `${{MySQL.MYSQLPASSWORD}}`                    |
| `REVERB_APP_SECRET`       | any long random text                          |
| `SEED_PASSWORD`           | the demo accounts' password                   |

Everything else has its value in the Dockerfile. This repository is
public: keep keys and passwords in Railway's variables only.

## Signing in

`owner@`, `admin@`, `manager@`, `member@` and `guest@taskora.test`, all
with `SEED_PASSWORD`. It is read once, when the database is empty:
changing it later doesn't change their password.

## Push notifications

Set `TASKORA_PUSH=true` and `FIREBASE_CREDENTIALS_BASE64` to the Firebase
service account key file in base64 (`base64 -w0 key.json`). The container
writes it to a file only the app can read.

## Visitors' addresses

nginx gives the app Railway's `X-Real-IP` as the visitor's address
(attendance from the company's network and sign-in limits go by it).
Checked on the live site on 29 December 2026: a visitor's own address is
stored, and one made up in `X-Real-IP` or `X-Forwarded-For` is replaced
by Railway. Check again after putting Cloudflare or another proxy in
front.

## What it uses

About 0.5 GB of memory in all and 250 MB for the database. Each deploy
stops the site for a moment, because a volume belongs to one container at
a time.
