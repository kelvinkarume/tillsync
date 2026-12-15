# TillSync

TillSync is a multi-tenant financial reconciliation platform for Kenyan businesses. It brings M-Pesa, bank, and cash payments together with recorded sales so teams can see what has matched and what needs attention.

## Stack

- Laravel 12 / PHP 8.2+
- Laravel Sanctum for authenticated APIs
- Vue 3 with Pinia and Vue Router
- Tailwind CSS 4 and Vite
- MySQL (KES and Africa/Nairobi defaults)

## Getting started

1. Install PHP/Composer and Node.js dependencies: `composer install` and `npm install`.
2. Copy `.env.example` to `.env`, configure MySQL, then run `php artisan key:generate`.
3. Run `php artisan migrate` and `npm run dev` in separate terminals; serve Laravel with `php artisan serve`.

The first screen is a responsive dashboard. Create an account at `/register` to create a business workspace and owner membership, then sign in at `/login`. The overview reads its activity from the authenticated business dashboard endpoint.

## Initial domain foundation

The initial schema defines businesses, user memberships and roles, payment channels, sales, and financial transactions. Business registration creates the account, business, and owner membership in a single database transaction. Authenticated dashboard requests verify that the active business belongs to the signed-in user. Transaction rows include business ownership, source identifiers for callback idempotency, and a status for reconciliation. Financial transaction amounts are stored as integer KES units to avoid floating-point rounding. Daraja credentials belong in server-side environment configuration and will never be sent to the Vue client.

Feature coverage for registration, validation, and tenant context is in `tests/Feature/BusinessRegistrationTest.php`.

## Financial API

The authenticated API currently supports:

- `GET /api/businesses` to list the signed-in user's workspaces.
- `POST /business/active` to switch the web session to a business the signed-in user belongs to.
- `GET /api/businesses/{business}/dashboard?period=today|week|month` for tenant-scoped dashboard totals and activity.
- `GET|POST /api/businesses/{business}/payment-channels` to list and add Till, Paybill, bank, and cash channels.
- `PATCH /api/businesses/{business}/payment-channels/{channel}` to rename, enable, or disable a channel.
- `GET /api/businesses/{business}/payment-channels/{channel}/daraja-callback-urls` to retrieve channel-bound C2B callback URLs.
- `GET|POST /api/businesses/{business}/sales` for tenant-scoped sales.
- `GET|POST /api/businesses/{business}/transactions` for tenant-scoped payment records.
- `GET /api/businesses/{business}/reconciliation` for unmatched payments and suggested sale matches.
- `POST /api/businesses/{business}/reconciliation/run` to retry unmatched payments.
- `POST /api/businesses/{business}/transactions/{transaction}/match` to manually match an exact-amount sale with a required reason.
- `GET|POST /api/businesses/{business}/expenses` to list and record tenant-scoped business expenses.
- `GET|POST /api/businesses/{business}/daily-closing?date=YYYY-MM-DD` to preview and save a unique immutable daily snapshot.
- `GET /api/businesses/{business}/reports?period=daily|weekly|monthly&date=YYYY-MM-DD` for tenant-scoped financial summaries and trends.
- `GET|POST /api/businesses/{business}/team-members` and `PATCH|DELETE /api/businesses/{business}/team-members/{user}` for role-based staff management.
- `GET|POST /api/businesses/{business}/team-invitations` and `DELETE /api/businesses/{business}/team-invitations/{invitation}` for expiring email invitations; invitees accept at `/invitations/{token}`.
- `GET /api/businesses/{business}/activity-log` for a tenant-scoped, filterable audit history.
- `GET /api/businesses/{business}/subscription` for the owner-only subscription and trial status.
- `POST /api/businesses/{business}/sales/{sale}/void`, `/transactions/{transaction}/void`, and `/expenses/{expense}/void` to append a reasoned, auditable void correction without changing the original record.
- `GET /api/businesses/{business}/notifications`, `POST /notifications/{notification}/read`, and `POST /notifications/read-all` for tenant-scoped in-app reconciliation alerts.

Requests use Sanctum authentication. Business membership is checked for every business-scoped route. New sales and payment records trigger matching when there is one exact-amount sale within 24 hours of the payment; multiple possible sales go to `review`. Send an `Idempotency-Key` header when retrying payment creation. Reuse of a key with changed request data returns `409 Conflict`. Automated API and matching coverage is in `tests/Feature/FinancialApiTest.php`.

## Security and deployment

Laravel query builder bindings are used for request values; raw SQL expressions in reports and dashboards are fixed allow-listed expressions selected by database driver. Keep user data out of SQL fragments and use validated allow-lists for any future dynamic sort or filter expressions. Business-scoped queries must continue to be rooted in the authorized business relation.

The app adds browser security headers and a production Content Security Policy. Login, registration, business writes, and authenticated API traffic use named rate limits backed by Laravel's cache. In production, configure a shared Redis or database cache across application instances, serve the app only over HTTPS, set `APP_ENV=production`, keep `APP_DEBUG=false`, generate a unique `APP_KEY`, and use secure session cookies. Never commit `.env` or Daraja credentials. A CDN or WAF is still needed to absorb distributed denial-of-service and rotating-proxy bot traffic; application rate limits cannot guarantee protection against those attacks.

Set `APP_URL` to the public HTTPS domain before deployment. Set `SANCTUM_STATEFUL_DOMAINS` to the deployed host names (host and optional port, without a scheme) so the same-origin Vue dashboard can authenticate its API requests with the web session. If TLS terminates at a reverse proxy, set `TRUSTED_PROXIES` to the exact proxy IP addresses or CIDRs; leave it empty for direct connections and do not trust arbitrary forwarded headers. This ensures secure-scheme detection and per-client rate limiting work correctly. The landing page canonical URL and sitemap use `APP_URL`, so arbitrary request host headers cannot change the indexed domain.

Client email verification is not required to use an approved business workspace; pending businesses remain blocked by the admin approval workflow. Platform-admin pages still require a verified email. Configure a real production mail transport and sender address for password resets, team invitations, and platform-admin email verification; the example environment uses Laravel's log mailer for local development. Business display currency is locked after financial records or an M-Pesa channel exist to prevent mixed-currency totals; M-Pesa channels require KES.

New business registrations are created with `approval_status=pending` and are held at the account review page until a platform administrator approves them. `TILLSYNC_ADMIN_EMAILS` is only the bootstrap allowlist: users are granted the `is_platform_admin` database role when they register with one of those addresses, and existing accounts can be promoted with `php artisan db:seed --class=PlatformAdminSeeder --force`. To create the initial verified platform admin, set `TILLSYNC_BOOTSTRAP_ADMIN_EMAIL` and `TILLSYNC_BOOTSTRAP_ADMIN_PASSWORD` in the server environment for a one-time run of that seeder, then remove the password from the environment. Do not commit bootstrap credentials. Admin pages require both the database role and a verified email address. Existing businesses remain approved during migration. Approval decisions and reviewer notes are recorded in the immutable audit log.

Currency choices, expense category labels, and subscription plan settings are stored in database reference tables and initialized by migrations. Business timezone is stored on each business and drives date entry and display across the dashboard. The database seeder no longer creates a sample login account.

Configure the shared Daraja app on the server with `DARAJA_CONSUMER_KEY`, `DARAJA_CONSUMER_SECRET`, and `DARAJA_ENVIRONMENT` (`sandbox` or `production`). When an approved owner adds an M-Pesa Till or Paybill, TillSync attempts to register its signed C2B callback URLs with Safaricom and records the result on the channel. A public HTTPS `APP_URL`, Daraja app permission, and shortcode access are required; failed registrations can be retried from Payment Channels. Incoming callbacks are idempotently recorded and the overview refreshes every 30 seconds. The current integration receives C2B payments; it does not initiate STK Push payments.

Subscription billing is currently trial-status tracking only. Paid plan prices, payment collection, renewals, and cancellation are not implemented; do not start charging or promise paid renewals until those flows are completed with the chosen Daraja payment workflow. The current C2B receiver alone does not collect subscription payments.

For a release, install PHP dependencies without dev packages, run `npm ci` and `npm run build`, apply migrations with `php artisan migrate --force`, run `php artisan db:seed --force` to apply configured platform administrator grants, then run `php artisan optimize`. Keep the application health endpoint monitored, configure automated encrypted database backups and a tested restore procedure, and collect logs/alerts in an external monitoring service. Run the test suite and a security review against the production-like environment before accepting live financial traffic.

Payment channels are deactivated rather than deleted so transaction history remains available. A channel's type cannot change after it has recorded transactions. Daraja credentials are not stored in payment channel records.

Automatic and manual reconciliation decisions are written to immutable audit logs. Manual matching is limited to sales in the same business with the same amount; the actor and reason are recorded.

The public `POST /api/daraja/c2b/{channel}/{signature}/{kind}` endpoint accepts signed `validation` and `confirmation` callbacks. Confirmation receipts are saved once by Daraja transaction ID and then sent through reconciliation. The signature is derived from `APP_KEY`; rotating the application key means the callback URLs must be registered again. Callback URLs are returned only to owners and managers. Live Daraja onboarding, shortcode permission, credentials, and provider-specific sandbox/production checks remain go-live requirements.

Safaricom's [Daraja developer portal](https://developer.safaricom.co.ke/apis) currently describes Daraja 3.0, while detailed app documentation is available after portal sign-in. The callback receiver is intentionally isolated so the field mapping can be adjusted to the enrolled app's published schema.
