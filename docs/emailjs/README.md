# Authentication email setup

Authentication email uses EmailJS REST from PHP. Reservation status mail retains the existing outbox/provider. No browser EmailJS SDK or credentials are emitted. PHP cURL with a valid CA trust store is required; TLS verification stays enabled.

## Configuration

Fill in the project-root `.env` file; PHP automatically loads it for the website and CLI scripts. Copy `.env.example` to `.env` if needed. See [the environment setup guide](../environment.md). Existing server/terminal environment variables take precedence over `.env`. Never place real credentials in the example or in browser code.

`APP_BASE_URL` must be the deployed HTTPS root, including a subdirectory if applicable. `APP_URL` remains a compatibility fallback; no action link is derived from a request Host header. HTTP is accepted only for explicitly configured localhost/127.0.0.1 development URLs.

Create/connect an EmailJS email service, then create these two templates. Set **To email** to `{{to_email}}`, **From name** to `Savoria`, and select the connected service sender. Paste each corresponding HTML file into its template editor. Disable click tracking/link rewriting for authentication links if offered by the service.

| Environment variable | Subject | HTML file |
| --- | --- | --- |
| EMAILJS_VERIFY_TEMPLATE_ID | Verify your email \| Savoria | verify-email.html |
| EMAILJS_RESET_TEMPLATE_ID | `{{email_subject}}` | password-email.html |

Set `EMAILJS_SERVICE_ID` and `EMAILJS_PUBLIC_KEY` from your dashboard. For production, enable private-key authorization in Account / Security and set `EMAILJS_PRIVATE_KEY`; PHP sends this as `accessToken`. The API supports an optional private key, so the integration also handles accounts where that option is not enabled. Ensure the EmailJS security settings permit your server-side REST requests. Never disable application CSRF or TLS to work around a provider rejection.

The password template is shared: set its **Subject** field to exactly `{{email_subject}}` and paste `password-email.html` into the HTML editor. Keep **To email** as `{{to_email}}`. Only `EMAILJS_VERIFY_TEMPLATE_ID` and `EMAILJS_RESET_TEMPLATE_ID` are required. If an older setup contains `EMAILJS_PASSWORD_CHANGED_TEMPLATE_ID`, remove that unused setting; it is no longer read. Existing reset Template IDs can be retained after replacing their HTML and subject. Do not leave the old static reset HTML in the shared template.

Template parameters:
- Verification: `customer_name`, `to_email`, `action_url`, `expiration_time`, `support_contact`.
- Shared password template: `customer_name`, `to_email`, `email_subject`, `email_heading`, `support_contact`, `show_reset`, `show_changed`.
- Reset request: `show_reset=true`, `show_changed=false`, plus `action_url` and `expiration_time`.
- Password changed: `show_reset=false`, `show_changed=true`; no action URL, expiration or credentials are transmitted.

The flags are actual JSON booleans, not strings. PHP chooses the subject, heading and flags from the trusted event type. The template conditionally renders the entire reset section (including its fallback URL and expiry) or the change confirmation. The transport rebuilds password parameters from an allowlist, so even stale reset parameters cannot leak into a change confirmation.

Use double-brace variables, which EmailJS escapes, not triple-brace HTML interpolation. `support_contact` is read from the restaurant email setting. Configure a real restaurant support email before launch. TTLs default to 24 hours for verification and 30 minutes for reset; changing the environment changes both server expiration and email copy.

## Flow and existing data

Register -> pending verification -> open link -> confirm email -> success -> sign in -> dashboard. A valid password for an unverified customer establishes only a 30-minute restricted checkpoint, with no customer identity or remember token. Verified customers sign in normally. Admin login remains unchanged.

Existing `users.email_verified_at`, `email_tokens`, `account_mail`, and remember-token/password-version fields are reused. No schema migration or destructive backfill is needed. Existing verified timestamps and passwords are preserved. Existing genuinely unverified customers must verify; we do not invent verification evidence or mass-change customer states. The removed marketing opt-in column remains for historical data, but registration ignores marketing parameters and stores false for new accounts.

Opening an emailed token validates it and exchanges it for a server-side session context via a 303 redirect to a clean URL before any HTML or third-party assets load. Confirmation/reset POSTs require CSRF and revalidate the session token. Reset is atomic, invalidates all reset links and remembered sessions, increments the password version to revoke other sessions, preserves email verification state, and never signs the customer in automatically.

Configure reverse-proxy/web-server access logs to omit or redact `token` and `selector` query parameters on account.php; incoming emailed URLs otherwise appear in default access logs. Keep PHP session storage private. Account responses use no-store, no-referrer and noindex. Do not enable request-body capture or provider payload logging. Email providers necessarily receive action links to deliver them; restrict access to their delivery history and retention.

## Delivery and abuse handling

EmailJS documents a limit of one request per second. Account/IP limits and a backend 60-second resend/reset cooldown prevent inbox floods; HTTP 429 and other provider failures are handled without automatic retries. For a busy restaurant, monitor aggregate provider quotas and arrange a shared delivery queue before increasing throughput. No email delivery is claimed from a browser callback.

Registration retains a created unverified account when delivery fails and uses a generic verification checkpoint with a secure retry; missing configuration is reported before registration and the customer can use the checkpoint to request a new link later. Recovery/resend use the same generic response for unknown, ineligible, cooldown and delivery-failure outcomes; they never claim that a message was sent. Missing configuration is reported identically before any email lookup. Staff can inspect `account_mail.accepted=0` and safe subject/body/timestamp results. Link-delivery failures invalidate the unsent token. Password-change notification failures are recorded without undoing a completed password change. No token-bearing messages or provider responses are stored in application logs.

The existing maintenance command purges expired token and remember records after its grace period and purges safe mail audit records using the retention policy. Keep the documented maintenance scheduler enabled.

## Testing and launch

Run `php scripts/verify.php`. The suite uses a disposable database and a fake mail transport; EmailJS request tests inject HTTP 200, 429 and failure responses without live network delivery. Complete live delivery to your own inbox after configuring both templates and keys, check spam folders, then verify, reset, and confirm the password-change notice. No live EmailJS delivery is asserted until those checks pass.

Official documentation:
- https://www.emailjs.com/docs/rest-api/send/
- https://www.emailjs.com/docs/sdk/options/
- https://www.emailjs.com/docs/user-guide/dynamic-variables-templates/

## Current implementation locations

Authentication delivery: `app/Services/EmailJsTransport.php` and `app/Services/AccountAuthService.php`. Account endpoints: `app/Controllers/Auth/AccountController.php`; pages: `app/Controllers/Auth/AccountPageController.php` and `resources/views/auth/account.php`. Shared initialization is `bootstrap/app.php`; auth layout is `resources/views/layouts/auth.php`. Browser assets are under `public/assets/`. The two email HTML templates remain here in `docs/emailjs/`.

The public `account.php` and `controllers/account.php` URLs are preserved through `routes/web.php`. Verification/reset links, template IDs, server-side credentials, expiry, and token validation are unchanged by the source reorganization.

Shared password-template validation: all 141 isolated integration checks passed, including mocked EmailJS requests from the actual reset and profile services, selection of the same Template ID, boolean section flags, distinct subjects, rejection of incomplete reset messages, exclusion of stale reset credentials from change notices, and local rendering fixtures for both HTML variants. PHP syntax checks passed. These are mocked/local checks, not a claim of live EmailJS delivery.

## Troubleshooting delivery on Windows PHP

The EmailJS transport uses Windows' native trusted certificate store when supported by cURL. Certificate and hostname verification remain enabled. This addresses Windows PHP installations with an empty `curl.cainfo` setting. On hosts without native CA support, configure PHP `curl.cainfo` with a current trusted CA bundle; never turn verification off.

EmailJS can separately reject PHP requests with HTTP 403: "API access from non-browser environments is currently disabled." Open https://dashboard.emailjs.com/admin/account/security and enable API access for non-browser applications, then save. This account setting is required because Savoria sends through its trusted PHP backend. Keep private-key authorization configured if enabled. Restart PHP after changing environment values, wait for the one-minute resend cooldown, and request a fresh link. Earlier failed-delivery tokens are intentionally invalidated.

Failed attempts now store only a safe, actionable error category in `account_mail.body` (certificate, network, account security, credentials, template, recipient, throttling, or provider availability). Raw provider bodies, keys, recipient data, and token URLs are not logged. Customer recovery responses remain generic to protect account privacy.


## Reservation email template (confirmation code, approvals, table-change requests)

Reservation mail now goes out immediately after each action (no waiting for the scheduler). It uses EmailJS when `EMAILJS_RESERVATION_TEMPLATE_ID` is set, otherwise Resend (`RESEND_API_KEY` + `MAIL_FROM`; the sender must be on a domain you verified in Resend, a gmail.com address is rejected).

1. In EmailJS create a third template. **To email** = `{{to_email}}`, **From name** = `Savoria`, **Subject** = `{{email_subject}}`.
2. Paste `reservation-email.html` into the HTML editor and save.
3. Put its ID in `.env` as `EMAILJS_RESERVATION_TEMPLATE_ID` (`EMAILJS_SERVICE_ID` and `EMAILJS_PUBLIC_KEY` are shared with the other templates).

Template parameters: `customer_name`, `to_email`, `email_subject`, `email_heading`, `email_message`, `confirm_code` and `show_code` (a real boolean, true only for the confirmation-code email), `action_url`, `action_label`, `support_contact`.

For local testing with no provider at all, set `MAIL_LOG_FILE=storage/mail.log`. Every email is appended to that file, including the six-digit confirmation code. Never set this in production.
