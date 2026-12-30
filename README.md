# LXST.admin - Multitenant Platform

Welcome to the LXST.admin platform, a robust multitenant application built for modular deployment (CMS, CRM, and more).

## Tech Stack
- **Backend**: [Laravel](https://laravel.com/)
- **Multitenancy**: [Tenancy for Laravel v4](https://v4.tenancyforlaravel.com/)
- **Frontend**: [Vue 3](https://vuejs.org/) + [Inertia.js v3](https://inertiajs.com/) (using strictly **TypeScript**)
- **UI Library**: [Nuxt UI (Vue/Inertia adaptation)](https://ui.nuxt.com/)
- **Styling**: [Tailwind CSS v4](https://tailwindcss.com/)
- **Provider Environment**: Laravel Sail (MySQL, Redis, MinIO, Mailpit)
- **Code Quality**: Laravel Pint, Larastan, ESLint, and Prettier

## Project Structure

This application is split into two distinct contextual domains, each utilizing its own Vite config for optimized asset bundling:

### 1. Central App (`vite.central.config.ts`)
The central administrative hub run by the platform owner.
- **Purpose**: Tenant management, provisioning, platform-wide analytics, and administrative oversight.
- **Scope**: Operates on the central database connection.

### 2. Tenant App (`vite.tenant.config.ts`)
The core product experience used by individual tenants.
- **Purpose**: A modular system featuring a built-in CMS for website management, CRM capabilities, and API endpoints for connecting detached websites (which can fetch pages and submit forms).
- **Scope**: Operates on individual tenant database connections.

## Local Development

Since this project features **Laravel Sail**, you should run your backend services using Sail. The stack includes MySQL, Redis, MinIO, and Mailpit.

You also need PHP 8.4 or later, Composer and pnpm on your machine.

1. Install backend dependencies:
   ```bash
   composer install
   ```
2. Set up your `.env` file. Do this before starting Sail, which reads the database details from it:
   ```bash
   cp .env.example .env
   ```
3. In `.env`, point the app at Sail's services (the example file defaults to SQLite, and only logs mail):
   ```ini
   DB_CONNECTION=mysql
   DB_HOST=mysql
   DB_PORT=3306
   DB_DATABASE=laravel
   DB_USERNAME=sail
   DB_PASSWORD=password

   REDIS_HOST=redis

   MAIL_MAILER=smtp
   MAIL_HOST=mailpit
   MAIL_PORT=1025
   ```
4. Start the Sail environment, and generate the app key:
   ```bash
   ./vendor/bin/sail up -d
   ./vendor/bin/sail artisan key:generate
   ```
5. Install frontend dependencies:
   ```bash
   pnpm install
   ```
6. Run migrations for the central database:
   ```bash
   ./vendor/bin/sail artisan migrate
   ```
7. Create a user for the central admin:
   ```bash
   ./vendor/bin/sail artisan central:make:super-user
   ```
8. Create a tenant. It asks for a name, its modules and a domain (e.g. `demo.localhost`), and creates and migrates its database:
   ```bash
   ./vendor/bin/sail artisan central:make:tenant
   ```
9. Create a test admin user in that tenant, using the tenant ID the last command printed. Its email is printed, and its password is in `Database\Seeders\RoleUserSeeder`:
   ```bash
   ./vendor/bin/sail artisan tenants:make-super-admin {tenant}
   ```

The central app is at `APP_URL` (`http://localhost` by default), and each tenant is at its own domain.

After pulling new changes, run the tenant migrations as well as the central ones:
```bash
./vendor/bin/sail artisan tenants:migrate
```

### Running the asset dev servers

Since there are two Vite configs, you can start the development servers independently or concurrently. Run them on your machine, not inside Sail: Sail only exposes the tenant server's port (5173), not the central one (5174).

To run both concurrently:
```bash
pnpm run dev
```
**Note:** there is a [known issue](https://github.com/LiamThursfield/LXST.admin/issues/3) where the central and tenant styles conflict when both servers run at once.

To run them individually:
- **Central App**: `pnpm run dev:central`
- **Tenant App**: `pnpm run dev:tenant`

### Building for production

To build both apps:
```bash
pnpm run build
```

Or individually:
- `pnpm run build:central`
- `pnpm run build:tenant`

### Release builds

Central routes are tied to the central domain, so their URLs have that domain built in. A plain `pnpm run build` uses your local `APP_URL`, which would break the central admin in production, so production uses a release build:
```bash
pnpm run build:release
```

It takes the domain from `PRODUCTION_APP_URL` (e.g. `https://admin.example.com`), and fails if the central build doesn't link to it.

You don't need to run it yourself: GitHub does, for every push to `main` (see below). `public/build-central` and `public/build-tenant` are ignored by Git on `main`, so don't commit them.

### The `production` branch

On every push to `main`, the `production branch` GitHub workflow runs `pnpm run build:release` and publishes `main`'s code with the new build to the `production` branch. On a pull request it only runs the build. Don't commit to `production` yourself, as each run replaces its files.

It reads these Actions variables, and fails before publishing if one is missing:
- `PRODUCTION_APP_URL`: the central admin's URL
- `VITE_SENTRY_DSN`: the Sentry project that production's browser errors go to

To publish again without a new commit, run the workflow by hand:
```bash
gh workflow run production-branch.yml
```

## Deploying

Deploy the `production` branch, not `main`, which has no built assets.

### After every deploy

Run these on each environment once the new code is in place, in this order:

1. Install dependencies. The assets are already built (see [The `production` branch](#the-production-branch)), so don't build them on the server:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
2. Migrate the central database:
   ```bash
   php artisan migrate --force
   ```
3. Migrate every tenant's database. This also adds new settings, such as site settings, with their defaults:
   ```bash
   php artisan tenants:migrate
   ```
4. Give existing tenants' roles any new permissions. New tenants get these automatically, but existing ones don't:
   ```bash
   php artisan permissions:sync
   ```
5. Rebuild the caches and restart the queue workers, so they pick up the new code:
   ```bash
   php artisan optimize
   php artisan queue:restart
   ```

Steps 3 and 4 are safe to run when nothing has changed, so run them on every deploy rather than trying to remember which releases need them.

### One-off server setup

- **Scheduler**: run `php artisan schedule:run` every minute (e.g. from cron). The Tracker's occurrences, booking reminders and follow-ups, and MCP audit log pruning rely on it.
- **Queue worker**: keep `php artisan queue:work` running. CRM form submission and gift card emails, booking messages, DJ library imports and page view recording all go through the queue. Jobs are stored in the central database, even when they're dispatched for a tenant.
- **File Manager storage**: files are stored per tenant on the local disk by default. Set `FILE_MANAGER_DISK_DRIVER=s3` (with the `AWS_*` variables) to use S3 instead.
- **Upload limits**: nginx's `client_max_body_size` and PHP's `upload_max_filesize` and `post_max_size` must be at least the app's largest upload: 100 MB for DJ library imports (`DJ_IMPORTS_MAX_SIZE_KB`), and 20 MB for File Manager uploads (`FILE_MANAGER_MAX_SIZE_KB`). Otherwise uploads fail with a 413 before reaching the app.
- **Settings cache**: leave `SETTINGS_CACHE_ENABLED` off. Every tenant uses the same settings classes, so a shared cache could show one tenant's settings to another.


## Acknowledgments / Credits
This project was built with inspiration and code from several open-source repositories:

- [laravel-nuxt-ui-starter-kit (unofficial)](https://github.com/jkque/laravel-nuxt-ui-starter-kit/) - Used to help get the auth/dashboard setup
- [dashboard-vue](https://github.com/nuxt-ui-templates/dashboard-vue) - Used to help get the auth/dashboard setup

And GitHub collaborators:
- [sdsmith1981](https://github.com/sdsmith1981) - Used/adapted their testing code to get pest tests running efficiently with tenancy

## Screenshots

### Tenant

Login Page
![Tenant - Login Page](.github/assets/screenshots/tenant-auth-login-optimized.png)

Admin - Settings Page
![Tenant - Admin - Settings Page](.github/assets/screenshots/tenant-admin-settings-security-optimized.png)

## License
This project is open-sourced software licensed under the [MIT license](LICENSE).
