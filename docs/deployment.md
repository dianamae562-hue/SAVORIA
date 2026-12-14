# Deploying the reorganized application

## Preferred document root

Keep the complete project together and point the web server at `restaurant-main/public`. The private `.env`, `config`, `app`, `bootstrap`, `routes`, `resources`, `database`, `scripts`, `tests`, and `docs` stay one level above it.

For Apache 2.4, enable PHP and mod_rewrite, permit the supplied `.htaccess`, and configure the public directory as the virtual host DocumentRoot. A representative directory configuration is:

```apache
DocumentRoot "/path/to/restaurant-main/public"
<Directory "/path/to/restaurant-main/public">
    AllowOverride All
    Require all granted
    Options -Indexes
</Directory>
```

Use the actual installation path. `public/.htaccess` serves the allowed public asset types and routes page requests to `public/index.php`. The application does not require public PHP files named after each legacy URL.

## Hosts with a fixed document root

If the host requires serving the project root, retain the root `.htaccess`. It blocks private directories and dotfiles, forwards the original `/assets/...` URLs to public assets, and sends known page/API URLs through `public/index.php`. These internal rewrites preserve the external URL and query string; customers do not need `/public/` in their links.

This mode requires Apache 2.4 with mod_rewrite and working override/access rules. If the hosting platform cannot enforce them, deploy with a public document root or configure equivalent server-level restrictions before exposing the application. Moving files alone cannot secure a server that ignores access rules.

For another server, set its document root to `public/`, serve only the approved static assets, and route the legacy application URLs to `public/index.php`. Do not configure a general PHP handler that exposes private directories above `public/`.

## Local development

Recommended:

```powershell
php -S 127.0.0.1:8000 -t public scripts/router.php
```

The former `php -S 127.0.0.1:8000 scripts/router.php` command is still supported. The router serves only known routes and whitelisted static files, even when the project directory is used as the development document root. It is not a production web server.

## Existing installations

1. Back up the existing deployment and database.
2. Deploy the complete reorganized project and remove obsolete old web-root PHP implementations/assets so a stale file cannot bypass the new entry point. The move inventory is in `architecture.md`.
3. Preserve the private `.env` and ignored `config/database.local.php`.
4. Keep `APP_BASE_URL` equal to the externally visible HTTPS root, including the actual mount directory if applicable. Do not append the filesystem `public` directory when the server already serves it as the document root.
5. Keep scheduled commands pointing to `scripts/maintenance.php`; its location is unchanged.
6. Verify the original page/API URLs, static resources, account email links, permissions, and blocked private paths on the target server.

Source reorganization does not require resetting an existing database. A fresh installation uses `database/schema/restaurant_auth.sql` plus the existing migrations. Migration version identifiers are unchanged.

## Scope of local verification

The PHP development router can be exercised in both document-root modes by `php tests/integration.php --http`. These checks cover HTTP routes and access blocking; they do not execute Apache rewrite directives. If Apache is not installed in the test environment, its actual rewrite/AllowOverride behavior remains a deployment check rather than a claimed passing test.
