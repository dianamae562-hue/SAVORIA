# Project structure reorganization

## Outcome

The project now has a public document root, an explicit route map, grouped private PHP code, and one view tree. Existing public page/API URLs, authentication, EmailJS account email, Resend reservation email, business rules, and existing database records are preserved. Reorganizing source files does not require running database migrations.

## Before and after

| Before | Final location / organization |
| --- | --- |
| Many page implementations in the project root | Request preparation in `app/Controllers/`; presentation in `resources/views/`; dispatch through `public/index.php` |
| Flat `app/` classes and a mixed bootstrap | `app/Models/`, `app/Services/`, unchanged guard/helper functions in `app/Middleware/` and `app/Helpers/`; initialization in `bootstrap/` |
| Root `controllers/` endpoints | `app/Controllers/` with original endpoint URLs mapped in `routes/web.php` |
| Root `views/` | `resources/views/` grouped into layouts, components, partials, public, auth, customer, admin, and shared pages |
| Root `assets/` | `public/assets/`, keeping original `/assets/...` browser URLs |
| `database/restaurant_auth.sql` | `database/schema/restaurant_auth.sql`, with identical contents |
| `scripts/migrate-base.php` implementation | `database/migrations/001_guest.php`; old CLI command retained as a minimal wrapper |
| `scripts/verify.php` integration implementation | `tests/integration.php`; old verification command retained as a minimal wrapper |
| Root Apache rules exposing individual entry files | Preferred `public/.htaccess` plus a root compatibility rewrite/access policy |

The root contains configuration/documentation and meaningful directories rather than page implementations. No Composer manifest, ORM, routing framework, dependency container, empty storage hierarchy, or frontend build system was added. Existing multi-class repository/service files remain grouped to avoid unrelated business-code rewrites.

## Paths and initialization

`bootstrap/paths.php` derives the trusted project root from its own location. `base_path()`, `app_path()`, `view_path()`, and `public_path()` resolve filesystem references. `bootstrap/app.php` explicitly loads the existing classes and security helpers and starts web sessions with the existing policy. Credentials remain in the root-private `.env` and ignored `config/database.local.php`. Environment variable names were not changed.

Page controllers prepare the existing data and load templates. Account action/API controllers retain their original authorization, CSRF, validation, token, and transaction behavior. Escaping and booking helpers were extracted without changing their implementation. The auth guard uses the front controller's logical request path for safe return targets when a site is mounted below a URL prefix.

## URL compatibility

`routes/web.php` maps the previous `.php` URLs to private controllers. The original names remain valid even though those files are no longer physical files in the web root. Login, logout, booking forms, AJAX endpoints, query strings, reset/verification links, and legacy redirects keep their public contracts. The front controller preserves logical page identity so active navigation remains correct. Unknown routes return a generic 404.

Private application paths are outside `public/`; the development router also blocks them in legacy project-root mode. Apache has a static-asset extension allowlist and explicit private-directory/dotfile protection. See [deployment instructions](deployment.md) before changing hosting layout.

## Safe cleanup

- The duplicate `manage.php` / `reservations.php` implementations now share one account-redirect controller; both URLs remain mapped.
- Terms and Privacy use one policy controller/template with the original route-specific title and unchanged policy notice.
- The unreferenced `controllers/_lib.php` bootstrap-only file was removed. It was not an application endpoint.
- Comment-only `login.js` and `register.js`, plus the unreferenced legacy `reserve.js`, were removed after checking static/dynamic script references. The current flows use `auth.js`, `account.js`, `guest.js`, and `public.js`.
- Empty old `views/` and `controllers/` directories were removed. The temporary bootstrap bridge was removed once all internal callers were migrated.
- CLI compatibility wrappers contain no duplicate application/test/migration implementation.

## Actual verification

| Check | Result |
| --- | --- |
| Baseline integration suite before reorganization | 171 passed |
| Integration suite after grouped backend/template moves | 171 passed |
| Final integration suite, including mounted-path checks | 173 passed |
| Filesystem references, exact filename casing, route targets, public separation, and referenced assets | 142 passed |
| Real HTTP tests with public and legacy-root development servers | 188 passed |
| PHP syntax | 101 files passed |
| JavaScript syntax | 11 retained scripts passed |
| Rendered output comparison | 15 of 15 public/auth/admin pages byte-for-byte identical |
| Retained static asset comparison | 22 files have unchanged SHA-256 hashes |
| Fresh-install schema comparison | Unchanged SHA-256 hash |

HTTP tests exercised public/legacy redirects, account/staff sign-in, customer/admin pages, availability, real booking/approval/cancellation, reservation ownership, logout, CSRF, role checks, static resource delivery/HEAD requests, and private/unknown URL rejection. Tests used a disposable database that was removed after completion.

An automatic approval review initially blocked expanded testing because inherited EmailJS configuration could permit live delivery. Test setup was then hardened to clear all live email settings before dotenv loads, and local test servers explicitly disable both live providers. The final verification passed with this safer isolation. EmailJS payload/status contracts use injected in-memory callbacks; no live inbox delivery is claimed.

## Remaining deployment checks

Apache is not installed in the local test environment. Its two `.htaccess` configurations are supplied, but actual mod_rewrite/AllowOverride/PHP behavior must be verified on the hosting server. Local HTTP tests exercised the PHP development router in both document-root modes, not Apache itself. Live EmailJS/Resend delivery, production HTTPS configuration, and unattended scheduler execution remain target-environment checks. No claim of formal accessibility certification is made.

## Complete move and split inventory

A “markup” entry denotes the presentation half of a former mixed page. “Shared” entries denote preserved URLs that now use one implementation.

| Original location | Final location / action |
| --- | --- |
| `app/AccountRepository.php` | `app/Models/AccountRepository.php` |
| `app/AdminRepository.php` | `app/Models/AdminRepository.php` |
| `app/DeliveryRepositories.php` | `app/Models/DeliveryRepositories.php` |
| `app/GuestRepository.php` | `app/Models/GuestRepository.php` |
| `app/ManagementRepository.php` | `app/Models/ManagementRepository.php` |
| `app/ReservationRepository.php` | `app/Models/ReservationRepository.php` |
| `app/SecurityRepositories.php` | `app/Models/SecurityRepositories.php` |
| `app/SettingsRepository.php` | `app/Models/SettingsRepository.php` |
| `app/LandingData.php` | `app/Models/LandingData.php` |
| `app/AccountAuthService.php` | `app/Services/AccountAuthService.php` |
| `app/BookingPolicy.php` | `app/Services/BookingPolicy.php` |
| `app/BookingSubmissionService.php` | `app/Services/BookingSubmissionService.php` |
| `app/CustomerReservationsService.php` | `app/Services/CustomerReservationsService.php` |
| `app/EmailJsTransport.php` | `app/Services/EmailJsTransport.php` |
| `app/GuestBookingService.php` | `app/Services/GuestBookingService.php` |
| `app/MaintenanceService.php` | `app/Services/MaintenanceService.php` |
| `app/NotificationService.php` | `app/Services/NotificationService.php` |
| `app/RestaurantManagementService.php` | `app/Services/RestaurantManagementService.php` |
| `app/VerificationService.php` | `app/Services/VerificationService.php` |
| `views/account-controls.php` | `resources/views/partials/account-controls.php` |
| `views/admin/availability.php` | `resources/views/admin/availability.php` |
| `views/admin/components.php` | `resources/views/admin/components.php` |
| `views/admin/forms.php` | `resources/views/admin/forms.php` |
| `views/admin/history.php` | `resources/views/admin/history.php` |
| `views/admin/layout.php` | `resources/views/layouts/admin.php` |
| `views/admin/menu.php` | `resources/views/admin/menu.php` |
| `views/admin/notifications.php` | `resources/views/admin/notifications.php` |
| `views/admin/overview.php` | `resources/views/admin/overview.php` |
| `views/admin/records.php` | `resources/views/admin/records.php` |
| `views/admin/reservations.php` | `resources/views/admin/reservations.php` |
| `views/admin/settings.php` | `resources/views/admin/settings.php` |
| `views/auth-layout.php` | `resources/views/layouts/auth.php` |
| `views/components.php` | `resources/views/components/shared.php` |
| `views/customer/reservation-details.php` | `resources/views/customer/reservation-details.php` |
| `views/customer-layout.php` | `resources/views/layouts/customer.php` |
| `views/layout.php` | `resources/views/layouts/site.php` |
| `views/marketing-footer.php` | `resources/views/partials/marketing-footer.php` |
| `views/public/menu.php` | `resources/views/public/partials/menu.php` |
| `views/public/reserve.php` | `resources/views/customer/partials/booking-form.php` |
| `index.php` | `app/Controllers/PublicSite/HomeController.php` |
| `index.php (markup)` | `resources/views/public/home.php` |
| `account.php` | `app/Controllers/Auth/AccountPageController.php` |
| `account.php (markup)` | `resources/views/auth/account.php` |
| `admin-login.php` | `app/Controllers/Auth/AdminLoginPageController.php` |
| `admin-login.php (markup)` | `resources/views/auth/admin-login.php` |
| `admin.php` | `app/Controllers/Admin/WorkspaceController.php` |
| `admin.php (markup)` | `resources/views/admin/workspace.php` |
| `dashboard.php` | `app/Controllers/Customer/DashboardController.php` |
| `dashboard.php (markup)` | `resources/views/customer/dashboard.php` |
| `my-reservations.php` | `app/Controllers/Customer/ReservationsController.php` |
| `my-reservations.php (markup)` | `resources/views/customer/reservations.php` |
| `reserve.php` | `app/Controllers/Customer/ReserveController.php` |
| `reserve.php (markup)` | `resources/views/customer/reserve.php` |
| `profile.php` | `app/Controllers/Customer/ProfileController.php` |
| `profile.php (markup)` | `resources/views/customer/profile.php` |
| `notifications.php` | `app/Controllers/NotificationsController.php` |
| `notifications.php (markup)` | `resources/views/shared/notifications.php` |
| `terms.php` | `app/Controllers/PublicSite/PolicyController.php` |
| `privacy.php` | `app/Controllers/PublicSite/PolicyController.php (shared)` |
| `logout.php` | `app/Controllers/Auth/LogoutController.php` |
| `admin-operations.php` | `app/Controllers/Compatibility/AdminOperationsController.php` |
| `manage.php` | `app/Controllers/Compatibility/AccountRedirectController.php` |
| `register.php` | `app/Controllers/Compatibility/RegisterRedirectController.php` |
| `auth-view.php` | `app/Controllers/Compatibility/AdminLoginRedirectController.php` |
| `menu.php` | `app/Controllers/Compatibility/MenuRedirectController.php` |
| `reservations.php` | `app/Controllers/Compatibility/AccountRedirectController.php (shared)` |
| `controllers/account.php` | `app/Controllers/Auth/AccountController.php` |
| `controllers/api.php` | `app/Controllers/ApiController.php` |
| `controllers/login.php` | `app/Controllers/Auth/AdminLoginController.php` |
| `controllers/availability.php` | `app/Controllers/Compatibility/AvailabilityController.php` |
| `controllers/cancel.php` | `app/Controllers/Compatibility/CancelController.php` |
| `controllers/reserve.php` | `app/Controllers/Compatibility/ReserveController.php` |
| `controllers/register.php` | `app/Controllers/Compatibility/RegisterController.php` |
| `controllers/admin-maintenance.php` | `app/Controllers/Compatibility/AdminMaintenanceController.php` |
| `controllers/_lib.php` | `removed: unreferenced bootstrap-only helper` |
| `assets` | `public/assets` |
| `database/restaurant_auth.sql` | `database/schema/restaurant_auth.sql` |
| `scripts/migrate-base.php` | `database/migrations/001_guest.php` |
| `scripts/verify.php` | `tests/integration.php` |
| `app/bootstrap.php` | `bootstrap/app.php + app/Helpers + app/Middleware` |
| `public/assets/js/login.js` | `removed: unreferenced legacy script (no active page references)` |
| `public/assets/js/register.js` | `removed: unreferenced legacy script (no active page references)` |
| `public/assets/js/reserve.js` | `removed: unreferenced legacy script (no active page references)` |
