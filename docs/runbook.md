# LiveEmeraldCoast in production: the runbook

For the owner. Every step here is run by you, on your own machine or the server. An agent never deploys, never runs the deploy workflow and never handles the server's secrets.

The production stack is `compose.prod.yml`:

- `caddy` answers on ports 80 and 443 and gets the TLS certificates.
- `webserver` (nginx) and `app` (PHP) serve the site.
- `worker` sends the mail and runs the imports.
- `scheduler` starts the hourly and daily jobs.
- `mysql` holds the database. It publishes no port: it is reachable only inside the stack.

The code, the PHP packages and the built CSS/JS are baked into the images when they are built on the server. Nothing of the checkout is mounted except the Caddyfile.

## 1. The server (VPS)

1. Create a VPS with Ubuntu LTS (24.04 or newer), at least 2 CPUs, 4 GB of memory and 40 GB of disk. It can be the same VPS as another project if ports 80 and 443 are free there.
2. Install Docker Engine and the Compose plugin from Docker's own apt repository (docs.docker.com → Install Docker Engine on Ubuntu). Check: `docker compose version` shows 2.24 or newer, and `docker version --format '{{.Server.Version}}'` shows 27 or newer.

   The stack's network has an IPv6 side, so IPv6 visitors reach the site with their own address. Docker 27 and newer manage the IPv6 firewall rules (`ip6tables`) by default. If `/etc/docker/daemon.json` exists, make sure it does not set `"ip6tables": false`. Without these rules every IPv6 visitor would look like one address to the site, and they would share one sign-up limit.
3. Create the `deploy` user and let it run Docker:

   ```bash
   sudo adduser --disabled-password --gecos "" deploy
   sudo usermod -aG docker deploy
   ```

4. Open only SSH, HTTP and HTTPS in the firewall:

   ```bash
   sudo ufw allow 22/tcp
   sudo ufw allow 80/tcp
   sudo ufw allow 443/tcp
   sudo ufw allow 443/udp
   sudo ufw enable
   ```

## 2. DNS

At your domain registrar, point the domain at the server:

| Type | Name | Value |
|---|---|---|
| A | `@` (liveemeraldcoast.com) | the server's IPv4 address |
| A | `www` | the server's IPv4 address |
| AAAA | `@` | the server's IPv6 address (if it has one) |
| AAAA | `www` | the server's IPv6 address (if it has one) |

Wait until `dig +short liveemeraldcoast.com` and `dig +short www.liveemeraldcoast.com` show the server's address before the first deploy: Caddy asks Let's Encrypt for the certificates as soon as it starts.

After the first deploy, check that the site sees each visitor's real address (step 3 has the deploy):

1. From your own computer, open the site once over IPv4 and once over IPv6 (skip the second if the server or your connection has no IPv6):

   ```bash
   curl -4 -sI https://liveemeraldcoast.com/ >/dev/null; curl -4 -s https://ifconfig.co
   curl -6 -sI https://liveemeraldcoast.com/ >/dev/null; curl -6 -s https://ifconfig.co
   ```

   Each `ifconfig.co` line is your own public address.
2. On the server, in `/srv/liveemeraldcoast`, run `docker compose logs --tail=5 webserver`. The last field of each line is the visitor's address as Caddy passed it on.
   ✅ The two addresses from step 1 appear there. If you see `172.…` or `fd4c:…` instead, Docker is hiding the visitors: check the Docker version and the `ip6tables` setting from section 1, then `docker compose down && docker compose up -d`.

## 3. The first deploy (by hand)

As the `deploy` user on the server:

1. Get the code:

   ```bash
   sudo mkdir -p /srv/liveemeraldcoast && sudo chown deploy:deploy /srv/liveemeraldcoast
   git clone git@github.com:dtkern/LiveEmeraldCoast.git /srv/liveemeraldcoast
   cd /srv/liveemeraldcoast
   ```

   The server needs read access to the repository: add a read-only deploy key under GitHub → the repository → Settings → Deploy keys.

2. Create the `.env` from the template and fill in the empty values (database passwords from `openssl rand -base64 32`, the mail service's SMTP details):

   ```bash
   cp .env.production.example .env
   chmod 600 .env
   nano .env
   ```

   `COMPOSE_FILE=compose.prod.yml` in it makes every plain `docker compose …` below use the production stack.

3. Build the images and generate the app key. Paste the printed key into `APP_KEY=` in `.env`:

   ```bash
   docker compose build
   docker compose run --rm --no-deps app php artisan key:generate --show
   ```

4. Start the stack, then create the tables and the reference data (areas, towns, beaches, the home page and the legal pages):

   ```bash
   docker compose up -d
   docker compose exec app php artisan migrate --force
   docker compose exec app php artisan db:seed --force
   ```

5. Create your owner account for the dashboard. It asks for a password:

   ```bash
   docker compose exec app php artisan lec:owner you@example.com --name="Your Name"
   ```

6. Cache the configuration (each deploy does it again):

   ```bash
   for s in app worker scheduler; do docker compose exec $s php artisan config:cache; done
   docker compose restart worker scheduler
   ```

7. Check: `https://liveemeraldcoast.com` shows the site with a padlock, `https://www.liveemeraldcoast.com` goes to it, and `https://liveemeraldcoast.com/admin` lets you sign in.

8. Run `docker compose exec app php artisan lec:launch:check`. It lists what still blocks the launch (❌) and what is worth a look (⚠️). `docs/launch-checklist.md` says how to clear each one.

## 4. The deploy button: GitHub secrets and the locked key

The button connects to the server as `deploy` with a key that can do one thing only: run `docker/deploy/entry.sh deploy`.

1. On your own machine, create a key pair just for this (no passphrase):

   ```bash
   ssh-keygen -t ed25519 -N "" -C "github-deploy" -f lec-deploy-key
   ```

2. On the server, add the public key to `/home/deploy/.ssh/authorized_keys` on one line, locked to the deploy script:

   ```text
   restrict,command="/srv/liveemeraldcoast/docker/deploy/entry.sh" ssh-ed25519 AAAA…the rest of lec-deploy-key.pub… github-deploy
   ```

3. Get the server's host key line, so GitHub never trusts a stranger: `ssh-keyscan -t ed25519 <server address>`.
4. In GitHub → the repository → Settings → Secrets and variables → Actions, add:
   - `DEPLOY_HOST`: the server's address;
   - `DEPLOY_SSH_KEY`: the whole content of the private key file `lec-deploy-key`;
   - `DEPLOY_KNOWN_HOSTS`: the `ssh-keyscan` line.
5. Delete `lec-deploy-key` from your machine once the secret is saved.

## 5. Deploy now

GitHub → Actions → Deploy → Run workflow (branch `main`).

What it does on the server (`docker/deploy/deploy.sh`), step by step:

1. Takes the deploy lock, checks the checkout is on `main` with no local changes, and backs up the database to `backups/`.
2. Fast-forwards to `origin/main`.
3. Checks that only Caddy publishes ports.
4. Builds the images, then runs the migrations with the new image while the old containers still serve the site. If a migration fails, the deploy stops there and the old code keeps running.
5. Starts the new containers, recreates Caddy if its Caddyfile changed, and caches the configuration, routes and views.
6. Restarts the worker and the scheduler, and waits for `/up` to answer.

The run's summary says which commits went out. A failed run says the step it stopped at. The full log is in `storage/logs/deploys/` on the server. Pressing the button again redoes every step. Merging to `main` never deploys by itself.

## 6. Backups and the restore check

A daily timer dumps the database and archives the media library into `/srv/liveemeraldcoast/backups/`, keeping the newest 14 of each.

Install it once, as root:

```bash
sudo install -d -m 700 /etc/liveemeraldcoast
sudo install -m 600 /srv/liveemeraldcoast/docker/deploy/backup.env.example /etc/liveemeraldcoast/backup.env
sudo install -m 755 /srv/liveemeraldcoast/docker/deploy/backup.sh /usr/local/sbin/lec-backup
sudo install -m 755 /srv/liveemeraldcoast/docker/deploy/restore-check.sh /usr/local/sbin/lec-restore-check
sudo install -m 644 /srv/liveemeraldcoast/docker/deploy/lec-backup.service /srv/liveemeraldcoast/docker/deploy/lec-backup.timer /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now lec-backup.timer
```

Root runs its own copies in `/usr/local/sbin`: after a deploy that changes `docker/deploy/backup.sh` or `restore-check.sh`, run the two `install -m 755` lines again.

- **Run a backup now:** `sudo systemctl start lec-backup.service`, then `journalctl -u lec-backup.service`.
- **Off-site copy (recommended):** create a bucket at an S3-compatible storage service, install `restic` (`sudo apt install restic`), fill in `RESTIC_REPOSITORY` and the bucket key in `/etc/liveemeraldcoast/backup.env`, create the password file with `openssl rand -base64 32 | sudo tee /etc/liveemeraldcoast/restic-password` (keep a copy in your password manager), and run `sudo restic init` once with those settings.
- **Prove a backup restores,** once a month:

  ```bash
  sudo bash -c 'set -a; . /etc/liveemeraldcoast/backup.env; set +a; lec-restore-check'
  ```

  It loads the newest dump into a scratch database, prints the row counts next to production's and drops it again.

## 7. Mail: SPF, DKIM and DMARC

Members' sign-up mail and the newsletter confirmation go out through the mail service (for example Resend) over SMTP. Without these DNS records, they land in spam:

1. Add the domain `liveemeraldcoast.com` in the mail service and copy the records it shows into your DNS:
   - **SPF:** a TXT record allowing the service to send for the domain (merge it into an existing `v=spf1` record; a domain has only one).
   - **DKIM:** the TXT (or CNAME) records with the service's signing key.
   - **DMARC:** a TXT record on `_dmarc`, to start with `v=DMARC1; p=none; rua=mailto:you@example.com`. Once reports show only good mail, move to `p=quarantine`.
2. Wait until the service shows the domain as verified.
3. In the server's `.env`, set `MAIL_HOST`, `MAIL_USERNAME` and `MAIL_PASSWORD` from the service, then press Deploy (it re-caches the configuration).
4. Test: sign up for the newsletter on the site with your own address; the confirmation arrives within a minute.

## 8. Turning on each provider key

The site works without them; each one turns on more data. After changing `.env`, press Deploy so the configuration is cached again.

| Key in `.env` | What it turns on | Where to get it |
|---|---|---|
| `LEC_SOURCES_CONTACT` | Your contact address in the requests to public data sources (the weather service asks for one) | Your own email address |
| `LEC_TICKETMASTER_KEY` | Events imported from Ticketmaster | developer.ticketmaster.com, a free "Consumer Key" |
| `LEC_MAP_TILE_URL` | The map tiles (Stadia Maps by default; empty draws maps without tiles) | stadiamaps.com: add the domain to your free account |

Check each source in the dashboard under Settings → Data feeds after the next hourly import.

## 9. Newsletter through Amazon SES

The weekly newsletter goes out through Amazon SES. Sign-up mail stays on the mail service of section 7. Until these steps are done, issues are written to the log only, and `lec:launch:check` shows "Newsletter is off" or names what is missing.

1. **Create the AWS account.** In the console, switch the region to **US East (N. Virginia), us-east-1**. Do every step below in that region.
2. **Verify the sending domain.** In SES → Identities, create a domain identity for `news.liveemeraldcoast.com` and add these records to your DNS:
   - **Easy DKIM:** the three CNAME records SES shows.
   - **Custom MAIL FROM:** set it to `bounce.news.liveemeraldcoast.com`, then add the MX record and the SPF TXT record SES shows for it.
   - **DMARC:** a TXT record on `_dmarc.news.liveemeraldcoast.com` with `v=DMARC1; p=none; rua=mailto:you@example.com` (your own address).

   Wait until SES shows the identity as verified.
3. **Create the SMTP credentials.** In SES → SMTP settings, create SMTP credentials and copy the user name and password (the password is shown once). In the server's `.env` set:

   ```dotenv
   LEC_NEWSLETTER_MAILER=ses_smtp
   LEC_NEWSLETTER_FROM=news@news.liveemeraldcoast.com
   LEC_NEWSLETTER_SMTP_USERNAME=…
   LEC_NEWSLETTER_SMTP_PASSWORD=…
   LEC_NEWSLETTER_SES_CONFIGURATION_SET=lec-newsletter
   LEC_NEWSLETTER_SNS_TOPIC_ARN=…   # from step 4
   ```

   The host defaults to `email-smtp.us-east-1.amazonaws.com`, port 587.
4. **Report bounces and complaints back to the site.**
   - In SNS → Topics, create a standard topic, for example `lec-newsletter`. Copy its ARN into `LEC_NEWSLETTER_SNS_TOPIC_ARN` and press Deploy.
   - Create a subscription on the topic: protocol **HTTPS**, endpoint `https://liveemeraldcoast.com/newsletter/ses`. The site confirms the subscription itself; after a minute it shows "Confirmed".
   - In SES → Configuration sets, create `lec-newsletter`. Add an event destination of type **Amazon SNS**, for the events **Delivery, Bounce and Complaint**, pointing to the topic.
5. **Request production access.** A new SES account can only send to verified addresses. In SES → Account dashboard, request production access: mail type **Marketing**, website `https://liveemeraldcoast.com`, and paste this as the use case:

   > LiveEmeraldCoast.com sends one weekly local-events newsletter to people who signed up on our website and confirmed their address by email (double opt-in). Every issue has a one-click unsubscribe link and header. Bounces and complaints are processed automatically through SNS and those addresses are never mailed again.

   The answer usually comes within a day.
6. **Switch it on.** In the dashboard, set the postal address in **Settings → Newsletter** (the law asks for one in every issue), then switch on "Send the weekly newsletter". Run `lec:launch:check`: the Newsletter line should be ✅.

**If a send stops.** When the mail server refuses the issue after three tries, or no copy goes out for 30 minutes, the issue pauses and you get an email saying how many readers got it. Fix what it names (usually the SMTP credentials or the SES quota), then press **Resume** on the issue before Thursday noon. It goes on with the readers who haven't had it, and nobody gets it twice.

After the first issue goes out, check its numbers on the issue's page in Newsletter → Issues. If `lec:launch:check` shows "No SES reports yet" an hour after a send, the SNS subscription of step 4 isn't delivering: check that it shows "Confirmed" and that the configuration set's destination lists Delivery, Bounce and Complaint.
