# Savoria restaurant reservations

A single-restaurant reservation system built with PHP 8.1+, PDO/MySQL, HTML, CSS, and vanilla JavaScript. Customers verify their email, reserve a table, and manage visits. Staff review reservations and manage tables, menu, service policies, notifications, and audit history.

## Run locally

From the project root:

```powershell
php -S 127.0.0.1:8000 -t public scripts/router.php
```

Open http://127.0.0.1:8000. The previous command, `php -S 127.0.0.1:8000 scripts/router.php`, remains supported for compatibility. Production servers should use `public/` as their document root; see [deployment](docs/deployment.md).

## Setup

1. Install PHP 8.1+ with PDO MySQL, mbstring, cURL, JSON, and sessions, plus MySQL. There is no Composer, npm, or frontend build step.
2. Fill in the existing private `.env` file, or copy `.env.example` on a fresh checkout. See [environment setup](docs/environment.md). Existing server environment values take priority over `.env`, followed by `config/database.local.php` and the database defaults. Keep real credentials out of Git.
3. For a **fresh installation only**, import `database/schema/restaurant_auth.sql`, then run `php scripts/migrate.php`. Back up an existing database before applying outstanding migrations. Reorganizing these source files does not require rebuilding, resetting, or migrating an existing up-to-date database.
4. Configure authentication emails using [the EmailJS guide](docs/emailjs/README.md). Verification and password recovery use the two supplied HTML templates. Reservation status emails retain the separate Resend delivery channel; see the reservation-email section in [environment setup](docs/environment.md).
5. Set real restaurant details and policies in the application. The Terms and Privacy pages remain the existing pending-publication notices; no legal policies are invented here.
6. Run `php scripts/maintenance.php` every minute through your scheduler. This expires holds, creates reminders, processes queued reservation emails, and purges expired records. `scripts/install-scheduler.ps1` provides the existing Windows task installer. Its command path has not changed. Scheduler installation and unattended execution must be verified on the deployment host.

To create staff access, temporarily set `ADMIN_INITIAL_PASSWORD` privately in `.env` and run `php scripts/create-admin.php username email`. Use a password of 12–72 bytes, then remove that setting. Existing accounts can be promoted with `php scripts/promote-admin.php existing_username`. Staff sign in at `admin-login.php` using either their username or account email. No default administrator password is provided.

## Directory guide

| Location | Responsibility |
| --- | --- |
| `app/Controllers/` | Request handling for public pages, account flows, customers, admin, APIs, and URL compatibility |
| `app/Models/` | Existing PDO repositories and the landing-page read model |
| `app/Services/` | Booking policies, reservation lifecycle, account security, email transports, and management operations |
| `app/Middleware/` | Existing session/role guards and CSRF functions |
| `app/Helpers/` | HTTP/escaping and booking helpers |
| `bootstrap/` | Shared initialization and project-root path helpers |
| `config/` | Private database, environment, profile, image, and icon configuration |
| `public/` | The single HTTP entry point and public static assets |
| `resources/views/` | Layouts, shared partials, auth screens, customer pages, public pages, and admin modules |
| `routes/web.php` | The explicit mapping of existing URLs to private controllers |
| `database/schema/` | Fresh-install schema |
| `database/migrations/` | Existing versioned upgrades, including the relocated first migration |
| `scripts/` | CLI administration, migrations, maintenance, and the development router |
| `tests/` | Integration, filesystem/case, and optional local HTTP regression checks |
| `docs/` | Configuration, deployment, email templates, architecture, and the move inventory |

See [the structure report](docs/architecture.md) for the original/final comparison and complete move list. No unused framework-style folders or dependency manifests were added.

## Routes and assets

Existing URLs continue to work, including `account.php`, `admin-login.php`, `admin.php?view=reservations`, `dashboard.php`, `reserve.php`, `my-reservations.php`, `profile.php`, `notifications.php`, and `controllers/api.php`. Email verification/reset links keep their existing account routes. Old redirects such as `manage.php`, `reservations.php`, and `register.php` are preserved in the route map.

`public/index.php` loads `bootstrap/app.php` and dispatches only known routes. Private controller filenames are never derived directly from untrusted input. The logical requested page is retained for navigation and safe login return targets, including mounted installations. Filesystem paths use `base_path()`, `app_path()`, `view_path()`, and `public_path()`; browser links use URLs rather than filesystem paths.

Assets live in `public/assets/` and keep the same `/assets/...` URLs. Active CSS, JavaScript, images, Font Awesome attribution, fonts, page markup, and business rules were preserved. There are no private uploads or runtime cache/log directories in this application, so empty `storage/` folders were not created.

## Security and application behavior

Passwords remain hashed with PHP password hashing. Verification/reset links remain random, hashed, single-use, and expiring. Reset revokes old password-version sessions. Remember me is disabled. Sessions retain HttpOnly/SameSite cookies, localhost-aware Secure cookies, CSRF checks, a 30-minute idle limit, an eight-hour absolute limit, and server-side role/ownership checks.

Table allocation retains database locking and conflict checks. Pending holds require staff approval. Customer booking/cancellation limits, in-app notifications, audit records, and the existing account/reservation email split are unchanged. Dashboard table counts describe active configured tables, not guaranteed live seating availability. Provider acceptance is not an email read receipt.

Keep `.env`, configuration, SQL, templates, scripts, tests, logs, and private application code outside the document root. The root `.htaccess` supplies a compatibility entry for Apache hosts unable to change their document root; it must be enforced. Do not expose the project root on a server that ignores those access rules.

## Verification

```powershell
php tests/structure.php
php tests/integration.php
php tests/integration.php --http
```

The existing `php scripts/verify.php` command remains a small compatibility wrapper and also supports `--http`.

The integration suite creates and removes a uniquely named disposable database. It never rebuilds the application database. Test setup clears all live email credentials before `.env` loads; EmailJS provider contracts use injected in-memory callbacks, and local HTTP test servers explicitly disable both live providers. `--http` starts temporary PHP servers to check both document-root modes, real routes, assets, login/logout, booking/approval/cancellation, CSRF, permissions, and private-file access. It uses the same disposable database and does not send live email.

PHP syntax: run `php -l` on the PHP files. JavaScript syntax: run `node --check` on `public/assets/js/*.js` when Node is available; Node is not needed to run the application or PHP tests.

Actual restructuring verification results and deployment limitations are recorded in [the structure report](docs/architecture.md). Live email delivery, installed scheduler behavior, and production Apache configuration require target-host verification.


## Reservation workflow (v2)

- **Confirmed by email code.** No payment is taken, so a new request is held for a few minutes (`confirm_minutes`) until the guest enters the 6-digit code emailed to them. Only then do staff see it. Unconfirmed requests expire and free their table automatically; each guest has limits on open bookings.
- **Visual seating.** Guests pick their table on a floor plan (step 2 of booking) and see "Your table" in their reservation. Staff arrange the layout by dragging tables under *Manage tables*, and see live occupancy under *Floor plan*.
- **Separate Approve / Decline.** Staff sidebar has *Pending requests*, *Approved* and *Declined* pages. Approve and Decline are different buttons; Decline needs a reason which the guest receives. Each request shows a guest evaluation (history, no-shows, verified email).
- **Emails on every notification.** Confirmation code, received, approved, declined, cancelled, released and table-change emails are sent right after the action (see `docs/emailjs/README.md`).
- **Rearranging tables.** Staff suggest a different table (and optionally time); nothing changes until the guest accepts in the app/email. Unanswered suggestions expire.
- **Check-in.** Guests check in from 20 minutes before their time (`checkin_minutes`). Tables not checked in within the grace period are released automatically (`maintenance.php`).
- **Menu.** *Menu management* supports photos, tags, chef's picks, sold-out status, category order and deletion, and the public `menu.php` page shows it with search and filters. Staff can also mark a dish sold out/available in one click from the dish list and permanently delete a dish (with its photo); archiving remains the way to hide a dish but keep it.

Run the scheduler every minute for expiry, auto-release and reminders: `php scripts/maintenance.php`.
