# Lib Me Alone

Lib Me Alone is a Laravel 13, Vue 3, Inertia 2, Tailwind CSS 4, and Vite application for managing a lending library. It uses the MySQL-compatible MariaDB server bundled with XAMPP.

Staff can manage titles, categories, and member access, approve or reject requests, and check in returns. Members can search the catalog, request books, cancel pending requests, and track current loans, due dates, and borrowing history. Both roles can manage their profiles and reset their passwords.

## Study bookshelf

Open the home page to browse the public shelf. **Log In** unlocks the controls for your role on the same shelf. The four-tier shelf displays up to 32 covers per page. Choose a cover or use the **Book** selector to open its inspector. The selector lists titles on the current page. Search by title, author, or ISBN, and filter by status, genre, format, or rating.

Use the quote button to set your private reading status, dates, rating, and review. Librarians can manage inventory and condition notes from the inspector. **US Letter** and **A4** open the print dialog for the selected book card.

The local seed contains [30 sample editions](database/seeders/data/study-catalog.json). To add them to an existing installation, run `php artisan migrate --seed`. The decorative artwork is original to this catalog. Sample edition covers use [Open Library](https://openlibrary.org/dev/docs/api/covers).

## Google Books eBooks

Open **eBooks** to browse the **Bestsellers** shelf, based on the December 8, 2026 [Apple Books U.S. Top Paid Books chart](https://apnews.com/article/6f76e12b94f7f398ef51488fd883ea44), or switch to **Classics**. The app checks access in the reader's browser through [Google Books Dynamic Links](https://developers.google.com/books/docs/dynamic-links). **Read on Google Books** opens an edition with full online access. The **Google Preview** button opens a limited preview. The library catalog also links to the matching ISBN when available. Digital editions open on Google Books.

For broader title and author search, enable the Books API in your Google Cloud project, create a restricted API key, and set `GOOGLE_BOOKS_API_KEY` in the app's local `.env`. If config is cached, run `php artisan config:clear`. The server uses the key with the [Google Books Volumes API](https://developers.google.com/books/docs/v1/using). Featured editions and ISBN lookup work without a key.

## Local setup on Windows

Use PHP 8.5, Composer 2, and Node.js 22.12 or newer. PHP needs PDO MySQL for the application, PDO SQLite for the PHP tests, and the extensions listed by `composer check-platform-reqs`. Enable ZIP for Composer's archive extraction or provide an available unzip tool. Start MySQL from the XAMPP Control Panel. Laravel's development server runs independently of Apache.

In phpMyAdmin's SQL tab or a MySQL shell, create the database.

```sql
CREATE DATABASE IF NOT EXISTS library_management_system
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

From the application directory in PowerShell, install dependencies and configure the application.

```powershell
$env:Path = 'C:\xampp\php;' + $env:Path
composer install
npm.cmd ci
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
```

Review the local settings in `.env`. Set the database username and password to match XAMPP. Keep the existing application key if it is already set.

```dotenv
APP_URL=http://127.0.0.1:8000
LIBRARY_TIMEZONE=America/New_York
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=library_management_system
DB_USERNAME=root
DB_PASSWORD=
```

Generate a key on first setup, create the tables, load the seed data, and make uploaded covers accessible.

```powershell
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
```

If Windows denies creation of the storage link, enable Developer Mode or rerun the command from an elevated terminal. Subsequent installs can use `php artisan migrate`. Run `php artisan db:seed --class=AdminSeeder` to seed only the administrator. Local seeding adds sample titles and categories. It preserves edited records and doesn't reset a seeded administrator's password.

### Run the application

In one PowerShell terminal, run Laravel. Add XAMPP PHP to PATH for that terminal if necessary.

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

In a second terminal, run Vite.

```powershell
npm.cmd run dev
```

Open [Lib Me Alone](http://127.0.0.1:8000/). To serve a compiled frontend, stop Vite and run `npm.cmd run build`. If serving with Apache, point its document root at the application's `public` directory and configure `APP_URL` to match that origin.

Run the Laravel scheduler in a third terminal to expire pickup holds, advance waitlists, and send due-date reminders.

```powershell
php artisan schedule:work
```

### Continue with Google

Create a Web application OAuth client in the [Google Auth Platform](https://console.cloud.google.com/auth/clients). Register `http://127.0.0.1:8000/auth/google/callback` as an authorized redirect URI for local development. Set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` in `.env`. On another origin, update the authorized redirect URI and `GOOGLE_REDIRECT_URI` to match. If Google consent is in testing mode, add the accounts that will test sign-in.

Existing members and administrators sign in with email once and use **Profile → Connect Google account**. New members can use **Continue with Google** directly.

### Default local administrator

| Field | Value |
| --- | --- |
| Email | `admin@folio.test` |
| Password | `FolioDesk!2026` |

Use these credentials on the local login page. For a shared instance, set `LIBRARY_ADMIN_EMAIL` to an address you control and `LIBRARY_ADMIN_PASSWORD` to a strong password before running `php artisan db:seed --class=AdminSeeder`.

### Password reset email

The development mailer writes reset emails to `storage/logs/laravel.log`. Request a reset on the sign-in page and open the latest link from the log in a signed-out browser. Configure real mail delivery by selecting `MAIL_MAILER=smtp` and setting your provider's host, port, credentials, and sender. Keep `APP_URL` accurate so the links point to your instance. Use HTTPS and disable debug output on a deployed instance.

## Circulation rules

A pending request does not reserve a copy. Approval or desk checkout assigns a physical copy. In a title’s **Physical copies** section, staff can search by barcode and record missing, lost, found, or retired copies. Recording a loaned copy as lost closes the loan and records overdue fines through that day.

**Settings** controls active-loan and outstanding-fine limits. **Users** → select a member to record desk payments or waive a balance. Members can open **Fines and receipts** to view their balance and print receipts.

## Test the application

```powershell
php artisan test
npm.cmd run build
```

The PHP suite uses in-memory SQLite by default and covers auth, role protection, profile changes, ISBN and upload validation, catalog and category CRUD, search, pagination, borrowing transitions, and inventory constraints.

The optional Chrome smoke test covers browser interactions, focus, and layouts at 375, 667 landscape, 768, and 1440 CSS pixels. It writes screenshots to the system temporary directory. It creates a temporary member and catalog/loan records, so use a separate database.

```sql
CREATE DATABASE IF NOT EXISTS library_management_system_browser
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Stop Vite and build the assets first. Start a second Laravel server against the browser-test database.

```powershell
$env:DB_DATABASE = 'library_management_system_browser'
$env:APP_URL = 'http://127.0.0.1:8001'
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8001
```

Run these commands in a separate PowerShell terminal with Google Chrome installed.

```powershell
$browserTools = Join-Path $env:TEMP 'folio-browser'
npm.cmd install --prefix $browserTools --no-save playwright-core
$env:NODE_PATH = Join-Path $browserTools 'node_modules'
node tests/Browser/smoke.cjs
```

Use `FOLIO_BROWSER_URL` to point the smoke test to a different test-server origin.

## Circulation rules

Approval starts a loan and assigns a specific physical copy. A ready hold reserves its copy until pickup, cancellation, or expiration. Staff can change the loan period, renewal limit, pickup window, and daily fine rate under **Settings**.

See the [file inventory](PROJECT_FILES.md) and the [Dark Academia design system](design-system/folio-library/MASTER.md). The authentication flow uses [Laravel's password broker](https://laravel.com/docs/13.x/passwords).
