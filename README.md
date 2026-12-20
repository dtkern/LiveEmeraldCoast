# LiveEmeraldCoast

A regional guide to Florida's Emerald Coast, from Panama City to Pensacola: towns, beaches, events and local news, with an owner dashboard for building pages and blog posts.

Built with Laravel 13, Filament 5, PHP 8.4, MySQL 8.4, Tailwind 4 and Vite, all running in Docker.

## First run

You need Docker Desktop. Run every command from the project folder.

1. Start the stack:
   ```
   cp .env.example .env
   docker compose up -d --build
   docker compose exec app composer install
   docker compose exec app php artisan key:generate
   ```
2. Build the database and fill it with the areas, towns and starter home page:
   ```
   docker compose exec app php artisan migrate --seed
   ```
3. Build the site's CSS and JavaScript:
   ```
   docker compose --profile e2e run --rm playwright npm run build
   ```
4. Create your owner login. You'll be asked for a password of at least 12 characters, and it stays hidden as you type:
   ```
   docker compose exec app php artisan lec:owner you@example.com --name="Your Name"
   ```
5. Open the site:
   - Website: http://localhost:8110
   - Owner dashboard: http://localhost:8110/admin

For a guided first walk-through (building a "Navarre Beach" page, checking its share preview, publishing it and viewing it on a phone), see [docs/manual-testing/2026-12-phase1a.md](docs/manual-testing/2026-12-phase1a.md).

## Day to day

- Start the stack: `docker compose up -d`
- Stop it: `docker compose down`
- After changing CSS, JavaScript or views, rebuild the assets:
  ```
  docker compose --profile e2e run --rm playwright npm run build
  ```

## Starting over with a clean database

This command **deletes everything** in your local database, then reloads the areas, towns and starter home page:

```
docker compose exec app php artisan migrate:fresh --seed
```

Afterwards, create your owner login again (step 4 above).

## Tests

- PHP tests: `docker compose exec app php artisan test --compact`
- Static analysis: `docker compose exec app vendor/bin/phpstan analyse`
- Code style: `docker compose exec app vendor/bin/pint --test`
- Browser tests:
  ```
  docker compose exec app php artisan lec:browser:seed
  docker compose --profile e2e run --rm playwright npx playwright test
  ```

The browser tests fill your local database with test content ("E2E home" pages and a test owner). Run the clean-database command above when you want your own content back.

## Local ports

| Service | Address |
|---|---|
| Website and dashboard | http://localhost:8110 |
| MySQL | 127.0.0.1:3320 |

## More documentation

- Design: [docs/superpowers/specs/2026-12-18-liveemeraldcoast-design.md](docs/superpowers/specs/2026-12-18-liveemeraldcoast-design.md)
- Conventions for contributors: [AGENTS.md](AGENTS.md)
