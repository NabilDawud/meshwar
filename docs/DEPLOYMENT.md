# Checks and Deployment Guide

GitHub checks every change. It does not update the live site: the owner starts that by hand on the hosting platform.

---

## 1. Checks on GitHub

Every pull request to `main`, and every push to it, runs `.github/workflows/ci-cd.yml`:

1. **Code style:** `vendor/bin/pint --test`
2. **Frontend build:** `npm ci && npm run build`
3. **Tests of the phone scripts:** `npm test`
4. **PHP tests:** `php artisan test --compact`, once on SQLite and once on MySQL 8.0
5. **Production caching:** `config:cache`, `route:cache`, `view:cache`
6. **Package security:** `composer audit` and `npm audit`, as a check of their own
7. **Browser tests:** `npm run test:browser`, as a check of their own
8. **Production container:** builds the `Dockerfile`, starts it on an empty MySQL database and asks it what a phone would ask (`tests/container/answers.sh`), as a check of its own

---

## 2. Updating the Live Site

1. Merge the pull request into `main` when its checks are green.
2. If the change converts or removes saved data, make a database backup first.
3. Start a redeploy of `main` from the project on the Taqat platform.
4. Open <https://meshwar.apps.taqat.academy/api/health>. The value of `commit` is different after every redeploy. It is the platform's own number, not a commit of this repository. The new version can take a few minutes to appear.

The `Dockerfile` builds the container. When it starts, it runs the database migrations first. If one fails, the web server does not start.

`app.json` tells the platform to ask `/api/health` on the new container for about a minute before visitors reach it. If it does not answer, the version from before should stay.

---

## 3. Production Environment Variables

- `APP_KEY=<the same key for every deploy; with another one, everybody has to sign in again>`
- `APP_ENV=production`
- `APP_DEBUG=false`
- `APP_URL=https://meshwar.apps.taqat.academy`
- `DB_CONNECTION=mysql`
- `DB_HOST=<mysql-host>`
- `DB_DATABASE=meshwar`
- `DB_USERNAME=<mysql-user>`
- `DB_PASSWORD=<mysql-password>`
- `GOOGLE_CLIENT_ID=<your-google-oauth-client-id>`
- `GOOGLE_CLIENT_SECRET=<your-google-oauth-client-secret>`
- `GOOGLE_REDIRECT_URI=https://meshwar.apps.taqat.academy/auth/google/callback`
- `PORT=80`

Never set `QA_MODE` in production. It opens a sign-in without Google, which is for tests only.
