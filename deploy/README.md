# Deploying Construye Academy

One Ubuntu server, one domain. Nginx serves the built SPA and passes `/api`, `/sanctum` and `/up`
to Laravel on PHP-FPM; MySQL holds the data; Supervisor keeps the queue worker running. The SPA
and the API share one origin, so there is no CORS and Sanctum's cookies are first-party.

Everything below was rehearsed end to end, with two exceptions marked **not rehearsed**. The
deploy, the secrets gate, the backup and the restore drill were run against a real MySQL 8. The
nginx vhost was served through real nginx and PHP-FPM containers. The rehearsal used a
self-signed certificate and a placeholder domain, so certbot and DNS were not part of it. The
deploy's current order (section 2: the release checked in its own copy, then the database copy,
then the switch) was rehearsed with a git remote, a real MySQL 8 dump and the build tools stubbed:
a failing gate, a failing database copy, local changes, rewritten history and a stray file each
left the running release as it was.

| File | What it is |
|---|---|
| `deploy/deploy.sh` | Ships the branch's latest commit. Builds and checks it in a copy of its own first: stops before touching the live site if anything is wrong. |
| `api/.env.production.example` | The production `.env`, with every value the deploy gate checks. |
| `deploy/nginx/construye.conf` | The vhost: TLS, SPA routing, Laravel routes, cache and security headers, including a Content-Security-Policy on HTML pages. |
| `deploy/supervisor/construye-queue.conf` | The queue worker (payment webhooks and every e-mail). |
| `deploy/supervisor/construye-financials.conf` | The financial template service (`financials/`, Node.js, 127.0.0.1:3100). |
| `deploy/supervisor/construye-scheduler.conf` | The scheduler (`schedule:work`): the offer e-mails every ten minutes, the expiry of unpaid orders and the assistant's pruning each night. A command that fails is written to the Laravel log (`Scheduled command failed: …`). |
| `deploy/php/99-construye.ini` | PHP upload limits: Ubuntu's 2 MB default refuses most receipt photos. |
| `deploy/backup.sh` | Nightly dump of the database and the private files (transfer and Bizum receipts, attachments); with `--database`, the copy each deploy takes before its migrations. |
| `deploy/restore-drill.sh` | Restores the latest backup into a scratch database and compares it with live. |

## 1. First install (once)

On Ubuntu 24.04, as a sudo user:

```bash
sudo apt install nginx mysql-server php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring \
  php8.3-xml php8.3-curl php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath \
  composer supervisor certbot python3-certbot-nginx rsync git unzip
# Node 22 for the front-end build (nodesource or nvm), then:
sudo mkdir -p /var/www/construye && sudo chown "$USER":www-data /var/www/construye
git clone https://github.com/laarrbbi/contruye.git /var/www/construye
```

PHP upload limits. Ubuntu's PHP refuses any upload over 2 MB before Laravel sees it, and buyers
send bank-transfer and Bizum receipts of up to 5 MB (a phone photo is often 3–4 MB). Without this, the
buyer gets "No se ha podido subir el archivo justificante" and cannot finish paying:

```bash
sudo cp /var/www/construye/deploy/php/99-construye.ini /etc/php/8.3/fpm/conf.d/
sudo cp /var/www/construye/deploy/php/99-construye.ini /etc/php/8.3/cli/conf.d/
sudo systemctl reload php8.3-fpm
php-fpm8.3 -i | grep -E 'upload_max_filesize|post_max_size'   # 10M, 12M
```

Database:

```sql
CREATE DATABASE construye CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'construye'@'localhost' IDENTIFIED BY '<a long random password>';
GRANT ALL PRIVILEGES ON construye.* TO 'construye'@'localhost';
```

The server's own time zone does not matter: the application speaks UTC to MySQL (`'timezone' =>
'+00:00'` in `config/database.php`), the zone it writes every instant in, so an instant means the
same on this server and in a dump restored on another. A database written before that, on a
server set to another zone, has its instants brought back by the migration
`2026_12_17_180000_keep_every_instant_when_the_connection_speaks_utc`, at the deploy that brings
it (on a server set to UTC it changes nothing).

Environment: copy the template and fill every blank. The comments in the file say what each
value is for and where to find it.

```bash
cd /var/www/construye/api
cp .env.production.example .env
php artisan key:generate
```

Permissions: PHP-FPM runs as `www-data` and writes to `storage/` and `bootstrap/cache/`.

```bash
sudo chgrp -R www-data storage bootstrap/cache && sudo chmod -R g+rwX storage bootstrap/cache
```

TLS first, then Nginx. The vhost names the certificate files, so `nginx -t` fails until they
exist. Certbot answers its challenge through the stock default site:

```bash
sudo certbot certonly --nginx -d example.es -d www.example.es
sudo cp /var/www/construye/deploy/nginx/construye.conf /etc/nginx/sites-available/construye   # replace example.es
sudo ln -s /etc/nginx/sites-available/construye /etc/nginx/sites-enabled/
sudo rm /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

The queue worker, the financial template service and the scheduler (the offer e-mails):

```bash
sudo cp /var/www/construye/deploy/supervisor/construye-queue.conf /etc/supervisor/conf.d/
sudo cp /var/www/construye/deploy/supervisor/construye-financials.conf /etc/supervisor/conf.d/
sudo cp /var/www/construye/deploy/supervisor/construye-scheduler.conf /etc/supervisor/conf.d/
sudo supervisorctl reread && sudo supervisorctl update
```

**When a background job fails.** A mail that fails (a payment confirmation, an invoice, a reset
link) is tried again after 10 s, 1 min, then every 5 min, five times in all; a Stripe payment event
keeps trying for six hours, because Stripe has already been answered and will not send it again.
Each carries that policy itself, however the worker is started. A job that still fails is logged
at `error` («A background job failed…», with its class and error), counted on the admin dashboard
(«Tareas en segundo plano fallidas») and kept in the `failed_jobs` table. Once the cause is fixed
(the database is back, the mail settings are right):

```bash
cd /var/www/construye/api
sudo -u www-data php artisan queue:failed          # what failed, when, and why
sudo -u www-data php artisan queue:retry all       # run them again (or one id at a time)
sudo -u www-data php artisan queue:forget <id>     # drop one that must not run again
```

A payment event can run again safely: it opens access, and sends its mail, only once.

Outbound connections. If the host or its firewall filters outgoing traffic, allow:

| To | Port | For | If blocked |
|---|---|---|---|
| `MAIL_HOST` | `MAIL_PORT` (587) | Every e-mail: receipts, access granted, password reset | Mail stays in the queue and fails |
| `api.stripe.com` | 443 | Card checkout (if enabled) | Buyer sees "payment unavailable" and is offered bank transfer or Bizum |
| `api.pwnedpasswords.com` | 443 | Refusing leaked passwords at sign-up and reset | Sign-up still works without the check; a silently dropped connection makes each sign-up wait 5 s (capped in `AppServiceProvider`) |
| `BACKUP_RSYNC_TARGET` | 22 | The off-server copy of the nightly backup | Backups stay on the server only |

Inbound, the payment webhooks arrive on 443 like any visitor. Lesson videos stream from Bunny
straight to the browser; the server never contacts Bunny.

Then deploy (section 2). After the first deploy has created the tables, install the content and
the admin account:

```bash
cd /var/www/construye/api && php artisan app:install
```

`app:install` seeds the 52 provinces, the instructor's curriculum and checklists, and one admin. It
asks for the owner's real e-mail and a password of 12 characters or more. **Never run
`db:seed` or `migrate --seed` here.** The default seeder creates `admin@example.es` with the
password `password`, invented students with paid orders, and coupons whose codes are public. It
now refuses to run in production, and so do the showcase and benchmark seeders.

## 2. Every deploy

```bash
cd /var/www/construye && PHP_FPM_SERVICE=php8.3-fpm deploy/deploy.sh
```

Deploy a commit whose CI is green (GitHub → Actions): the script builds and checks the release, but
it does not run the tests.

No `git pull` first: the script fetches the branch the checkout follows and moves the checkout
forward to it itself (fast-forward only), once the release has passed its checks. A pull would put
the new code live before any of them. In this order:

1. **The release is built and checked in a copy of its own** (`.release/`, a git worktree), with the
   live `api/.env`. The live site is untouched:
   - `composer install --no-dev` and the template engine's dependency;
   - **`php artisan app:check-secrets --strict`.** The deploy stops here if:
     - a secret is blank, the SMTP account and the database password included;
     - Stripe uses a test key;
     - `APP_DEBUG` is on, or cookies aren't secure;
     - a URL is not https, or is still the template's `example.es` (`SESSION_DOMAIN` too);
     - mail goes to the log, the SMTP host is blank or a local mail catcher, or the sender is the
       template's;
     - the cache keeps nothing between requests (`array`: every request limit would be off), jobs
       run inside the request (`sync`), or sessions are not in the database (the two-devices rule
       needs them);
     - no payment method is configured at all.

     It names every problem at once.
   - the course translations check;
   - the front-end build.
2. **Maintenance mode, then a copy of the database**: `deploy/backup.sh --database`, written to
   `BACKUP_DIR` as `predeploy-<release it replaces>-<time>.sql.gz`. Nothing is written while the
   site is down, so the copy is exactly the database the old release left. The deploy stops if the
   copy fails.
3. The checkout moves to the release, `composer install`, `migrate --force`, the legal
   parameters brought up to the package's (`LegalParametersSeeder`: the admin's values stay, a
   rate the package adds comes with its value, one it no longer has is retired), the course
   translations, Nicolás's index.
4. `artisan optimize`, the swap to the new `dist`, `queue:restart` (otherwise the workers keep
   running the old code), an FPM reload, then out of maintenance. The `.release/` copy is removed.
5. **A request to `/up`.** It answers 200 only when the database answers, the cache keeps what is
   put in it, the app can write to its directories (the receipts, the logs, the compiled views)
   and a queue worker is running (no job waiting more than ten minutes): `app/Support/Health.php`.
   Point an uptime monitor at `/up` too: it is how a stopped worker or a full disk gets noticed
   between deploys. Why it failed is in `storage/logs`, never on the page.

If step 1 fails, nothing has changed: the live site runs the previous release, its code, its
dependencies and its front end. The `.release/` copy is left for a look; the next deploy replaces
it. The script also refuses, before changing anything, a checkout with local changes, a branch
whose history was rewritten, and a file the release adds that is already on disk.

From step 2 on the site shows the maintenance page. If anything fails there, it stays down and the
script says so: fix the cause and run the deploy again.

**Going back.** The deploy names the release it replaced. To return to it right after a deploy
(the copy holds nothing newer than the deploy):

```bash
cd /var/www/construye
git reset --hard <release>                      # the branch moves on at the next deploy
gunzip -c /var/backups/construye/predeploy-<release>-<time>.sql.gz | mysql -u construye -p construye
cd api && composer install --no-dev && php artisan optimize && php artisan queue:restart && php artisan up
```

A front end built for the release replaced is in `web/dist-prev` (`mv web/dist web/dist-bad &&
mv web/dist-prev web/dist`). Later than right after the deploy, restoring the copy loses the orders
taken since: fix forward instead.

The script runs from a copy of itself, since the checkout changes under it: a change to
`deploy.sh` takes effect from the deploy after the one that brings it.

Run `php artisan app:check-secrets` without `--strict` at any time to preview the gate.

### The financial template service

Financials calculates the professional's template (`curso/2_plantilla_financiera`) with its
original formulas, in a Node.js process the API calls on `PLANTILLA_URL` (default
`http://127.0.0.1:3100`). Node is already on the server for the front-end build. `deploy.sh`
installs the engine's one dependency (HyperFormula) into the package's `motor/` folder on every
release; run it with `FINANCIALS_PROGRAM=construye-financials` to restart the service too
(it loads the template in about 3 s). It listens on 127.0.0.1 only and needs no outbound access.
If it is down, the course works and the calculator says it is unavailable; the deploy's health
check warns about it.

## 3. Payment methods: what the buyer is offered

The checkout offers only the methods that can take money (`GET /api/checkout/methods`):

| Method | Offered when |
|---|---|
| Bank card (Stripe) | `STRIPE_ENABLED=true` and both Stripe keys are set |
| Bank transfer | `PAYMENT_TRANSFER_IBAN` and `PAYMENT_TRANSFER_HOLDER` are set |
| Bizum | `PAYMENT_BIZUM_PHONE` is set |

Every price is in euros. A bank transfer or Bizum payment carries the reference
`CONSTRUYE-<order>`; the buyer uploads the receipt and an admin approves it.

**Launching before Stripe is live** (bank transfer and Bizum only): set `STRIPE_ENABLED=false`.
Blank keys with the switch left on fail the deploy on purpose, because blank is not the same as off.

Webhook URL to register with Stripe: `https://example.es/api/webhooks/stripe`, with the events
`checkout.session.completed`, `checkout.session.async_payment_succeeded`,
`checkout.session.async_payment_failed`, `checkout.session.expired`, `charge.refunded`,
`charge.dispute.created` and `charge.dispute.closed`. An order opens the course only once Stripe
says its session is paid: a card at once, a SEPA debit days later (the second event); the third
and the fourth fail the order and give its coupon use back. A full refund, or a dispute the seller
loses, refunds the order and closes the access it opened (a partial refund is recorded and closes
nothing); an open dispute shows on the admin dashboard until it is decided. A refund given by hand
(transfer, Bizum, cash) is recorded in the order: «Registrar un reembolso». An invoice already
issued for a refunded order needs a factura rectificativa, which the app does not issue.

## 4. Backups

```bash
# as the deploy user, in crontab -e
30 2 * * * BACKUP_RSYNC_TARGET=backup@other-host:/backups/construye /var/www/construye/deploy/backup.sh >> /var/log/construye-backup.log 2>&1
```

Each night this writes `db-<time>.sql.gz` (a consistent InnoDB snapshot taken without locking the
site) and `files-<time>.tar.gz` (`storage/app/private`: payment receipts and lesson attachments),
readable by the deploy user only. It checks that the dump finished before giving it its name (one
cut short is deleted and the run fails, so the drill never picks it), keeps 30 days (the deploys'
`predeploy-…` copies too), clears what a run killed outright left half-written, and copies
everything to `BACKUP_RSYNC_TARGET`. Set that target: a backup that lives only on the server it
backs up does not survive the failure it is for, and without it every run ends with `WARNING no
off-site copy` in the log.

**Before go-live, and after any change to the backup, prove it restores:**

```bash
MYSQL_ADMIN_USER=root MYSQL_ADMIN_PASSWORD=... deploy/restore-drill.sh
```

The drill loads the latest dump into a scratch database and compares users, orders, order lines,
enrollments, invoices and coupons with live, then drops the scratch database. A live table with
*fewer* rows than the backup fails the drill. It also fails when the files archive does not open,
holds fewer files than storage held when it was made (a file added since is the expected
difference), or gives back a file that differs from the one on disk (it reads five, byte for byte).
An untested backup is not a backup.

## 5. Search engines

The public pages (`/`, `/cursos`, `/cursos/…`, and the same under `/en`, `/fr`, `/ar`, `/ru` and `/uk`) are
rendered by Laravel with their own title, description, canonical URL, links to their other
languages, structured data (course, price, FAQ, organisation) and content, so Google, Bing and
link previews read them without running JavaScript. The vhost sends exactly those paths to
Laravel; the deploy fails its health check if the home page comes back without its canonical link.
Spanish is at the root, the other languages under their prefix. Every other path is a real 404, and
the app's own screens (login, dashboard, checkout…) tell search engines not to index them.

After the first deploy, once DNS points at the server:

1. **Google Search Console**: add a *Domain* property and verify it with the DNS TXT record it gives
   (or a *URL prefix* property with `GOOGLE_SITE_VERIFICATION` in `.env`). Submit
   `https://example.es/sitemap.xml`. Use *URL inspection* on `/` and `/en`: the rendered page
   must be in Spanish and English respectively.
2. **Bing Webmaster Tools**: import the site from Search Console (or verify with
   `BING_SITE_VERIFICATION`) and submit the same sitemap.
3. **Link previews**: paste `https://example.es/` into the Facebook Sharing Debugger and the LinkedIn
   Post Inspector once, so they cache the current card.
4. **Google Business Profile**, if the business receives people at an address: same name, address and
   phone as in *Empresa y contacto*.

## 6. Before taking money: what only the owner can do

These cannot be done from the repository. The deploy gate catches each one that is a setting.

- [ ] A server and a domain, and DNS pointing at it. (**not rehearsed**: certbot needs the real domain)
- [ ] Stripe account in **live** mode: keys plus the webhook URL. Or `STRIPE_ENABLED=false`.
- [ ] The IBAN and account holder for bank transfers, and the Bizum number, in `.env`.
- [ ] SMTP credentials, and one test message actually received. (**not rehearsed**)
- [ ] Seller identity in the admin (*Empresa y contacto*): name, NIF and address, plus the
      Registro Mercantil entry for a company. Invoicing refuses to issue until the first three
      are filled.
- [ ] The IVA rate for the online course (21 % by default), confirmed with the tax adviser, and
      whether VeriFactu invoicing software requirements apply, and from when.
- [ ] The legal drafts in `docs/legal/` (condiciones de venta, privacidad) reviewed by a lawyer and
      published, including the 14-day withdrawal right and its waiver for digital content
      (RDL 1/2007, art. 103 m): the checkout has no consent box for it yet.
- [ ] Bunny Stream library and token key, and one real lesson video playing with the watermark.
- [ ] The restore drill run once on the server.
- [ ] Branch protection on the branch that is deployed, with the `api`, `web` and `financials` CI
      checks required.
