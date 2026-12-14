# Set up your .env file

Open `.env` in the project root, fill in your credentials, and save. No terminal exports are needed. On another computer, copy `.env.example` to `.env` first.

## Application address

Keep `APP_BASE_URL=http://127.0.0.1:8000` for the documented local server. Change the port or subdirectory to match your setup. On hosting, use your complete HTTPS website address without a trailing slash. This address is used in verification and password reset links.

## EmailJS credentials

Paste each value inside its quotation marks in `.env`:

| Setting | What to enter |
| --- | --- |
| `EMAILJS_SERVICE_ID` | Connected EmailJS email service ID |
| `EMAILJS_PUBLIC_KEY` | EmailJS account public key |
| `EMAILJS_PRIVATE_KEY` | Private key if private-key authorization is enabled |
| `EMAILJS_VERIFY_TEMPLATE_ID` | Verification email template ID |
| `EMAILJS_RESET_TEMPLATE_ID` | Shared password reset/change confirmation template ID |

Follow [the EmailJS template guide](emailjs/README.md) to configure both templates. Their HTML files are `docs/emailjs/verify-email.html` and `docs/emailjs/password-email.html`. Allow non-browser API requests in EmailJS Account Security because PHP sends the emails. PHP cURL and a trusted HTTPS certificate store are required.

## Database settings (optional)

Your existing `config/database.local.php` continues to work. To use `.env` for MySQL instead, remove the leading `#` from the five `DB_` lines and enter your actual details. Use `DB_PASS=""` only if your MySQL account really has an empty password.

Priority: existing server/terminal environment variables, then `.env`, then `config/database.local.php` and database defaults. If earlier terminal values override your changes, start PHP from a fresh terminal without those exports or remove the old host configuration.

## Run and check

Start locally with `php -S 127.0.0.1:8000 -t public scripts/router.php`. PHP automatically loads `.env` for both the website and maintenance scripts. Restart PHP after changing settings. Test verification and password reset with your own inbox after entering your credentials; observe the resend cooldown and check spam. Live delivery has not been tested yet.

`RESEND_API_KEY` and `MAIL_FROM` are optional settings for reservation status emails. Authentication uses EmailJS. Verification lasts 24 hours and reset links last 30 minutes with the supplied defaults.

## Format and privacy

Use one `NAME=value` per line. Keep each credential on one line. Quotes preserve spaces and `#` characters; use single quotes if a value contains double quotes. Values are literal: variable expansion and escape sequences are not supported. Comments go on separate lines or after a space following the value. Leave unused credentials empty.

`.env` is already ignored by Git; `.env.example` contains placeholders only. Never share or commit `.env`. Apache's `.htaccess` and the supplied development router block direct downloads. Other servers must deny dotfiles and private application directories before deployment. Private credentials must stay on the server.

## Reservation emails (Resend)

Account verification and password recovery use EmailJS. Reservation updates and reminders use the existing Resend outbox. Create an API key in [Resend API Keys](https://resend.com/api-keys), verify a domain you control in [Resend Domains](https://resend.com/domains), then set `RESEND_API_KEY` and `MAIL_FROM` in the private `.env`. `MAIL_FROM` must be a plain email address on the verified domain, such as `reservations@example.com`; this implementation validates a plain address rather than a display-name form. Restart PHP after updating settings.

Run `php scripts/maintenance.php` to process queued messages, and schedule it every minute for ongoing delivery. Use the admin Notifications view to inspect actual acceptance/failure results and retry eligible reservation emails after fixing configuration. Required settings being present changes the status to Configured; it does not prove inbox delivery.

Official setup references: [API keys](https://resend.com/docs/dashboard/api-keys/introduction) and [verified domains](https://resend.com/docs/dashboard/domains/introduction).
