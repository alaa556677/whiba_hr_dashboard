# Whiba HR — Admin dashboard and API

The backend of the Whiba HR mobile app:

- **Admin dashboard** at `/admin`. It is built with Filament, opens in Arabic (RTL) by default, and can switch to English.
- **REST API** at `/api/v1` for the Flutter app.

Built with Laravel 13 on PHP 8.3.

## Requirements

- PHP 8.3 with the `gd`, `intl`, `zip`, `pdo_sqlite` (or `pdo_mysql`) and `mbstring` extensions
- Composer 2
- SQLite (default) or MySQL 8

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate

# SQLite (default): create the file, or set DB_* in .env for MySQL
touch database/database.sqlite

php artisan migrate --seed      # schema + roles, reference data and demo data
php artisan storage:link
php artisan filament:assets     # dashboard CSS/JS, including the Whiba theme
php artisan l5-swagger:generate # API documentation

php artisan serve
```

Open http://localhost:8000/admin.

To reset everything to the demo state, run `php artisan migrate:fresh --seed`.

## Admin login

The seeder creates one dashboard user per role. The password for all of them is `password`.

| Role        | Email               |
|-------------|---------------------|
| Super admin | admin@whiba.test    |
| HR          | hr@whiba.test       |
| Finance     | finance@whiba.test  |
| Manager     | manager@whiba.test  |

Change these passwords, or delete the users, before going to production. A super admin can edit each role's permissions under **Administration → Roles**.

## Demo employees (mobile app)

Employees log in to the app with their **username**, email or phone, plus their password. The admin sets the username and password when adding the employee (**Employees → New employee → App account** tab) and can change them later from the same tab. A new password logs the employee out of every device.

All demo employees use the password `Whiba@2026`. Two useful accounts:

- **Ahmed**: username `ahmed.mahmoud`, phone `+201000000001` (`EMP-1024`). Has attendance, payslips, an open advance, requests and documents.
- **Khaled**: username `khaled.samir` (`EMP-1001`). The direct manager of the team, linked to `manager@whiba.test`.

## Queue and scheduler

Push notifications and payslip PDFs are queued, so run a worker:

```bash
php artisan queue:work
```

The scheduler runs in Cairo time:

| Command                     | When                 | What it does                                                    |
|-----------------------------|----------------------|-----------------------------------------------------------------|
| `attendance:close-day`      | daily 00:30          | Closes yesterday: absences, missing check-outs, lateness, penalties |
| `documents:expiry-alerts`   | daily 09:00          | Alerts each document that expires within 30 days, once          |
| `holidays:upcoming-alerts`  | daily 10:00          | Announces a public holiday 3 days before it                     |
| `leaves:yearly-reset`       | 1 January 00:10      | Creates the new year's leave balances                           |

Add the standard cron entry on the server:

```
* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
```

For local development, run `php artisan schedule:work` instead.

Run any of these by hand when needed:

```bash
php artisan attendance:close-day 2026-12-01
php artisan leaves:yearly-reset 2027 --carry=5
php artisan payroll:generate 2026 11   # not scheduled; usually done from the dashboard
```

## API

- **Base URL**: `/api/v1`. Authenticate with a Sanctum bearer token from `POST /api/v1/auth/login` or the OTP endpoints.
- **Response envelope**: every response is `{ success, message, error_code, data }`.
- **Language**: `message` follows the `Accept-Language` header (`ar` or `en`).
- **Swagger UI**: http://localhost:8000/api/documentation. Run `php artisan l5-swagger:generate` after changing an endpoint.

## Attendance QR codes

Each attendance site has a secret key:

- **Rotating codes**: show the site's kiosk page on a tablet (**Attendance → Attendance sites → Open kiosk screen** or **Tablet link (no login)**).
- **Static codes**: print the PNG or PDF.

**Regenerate secret** invalidates every printed code and every kiosk link of that site. The server checks the signature, the code's age, the GPS position (mocked location, accuracy, radius) and whether the employee may use the site. The time recorded is always the server clock.

## Settings

Company details, currency, timezone, pay day, policy numbers and integration keys (SMS gateway, FCM) are under **Administration → Settings**. Defaults are in `config/hr.php`. Tax brackets have their own page.

## Tests

```bash
php artisan test --compact
```

The Pest suite covers:

- every API endpoint, including each scan rejection
- the dashboard pages and their key actions
- the scheduled commands
- the payroll, loan, leave, request, attendance and QR services

admin@whiba.test
hr@whiba.test
finance@whiba.test
manager@whiba.test

https://whibahrtest.udytech.com/api/documentation
https://whibahrtest.udytech.com/api/v1/