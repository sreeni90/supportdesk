# SupportDesk

A self-hosted help desk with a private customer portal. Customers can open a request, get a reference, and see their own requests and public conversation history.

## Run locally

Use PHP 8.3 or 8.4 with Composer 2, Node.js 24 with npm, and the PDO driver for your database. The default local database is SQLite. MySQL 8.4 and MariaDB 10.11 are the CI targets.

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm ci
npm run build
php artisan serve
```

1. Register the workspace owner's account. The default local mail transport writes the verification email to `storage/logs/laravel.log`. Open the verification link while signed in. Use SMTP for a real installation.
2. Create a workspace with its first department.

   ```sh
   php artisan supportdesk:workspace acme "Acme Support" owner@example.com
   ```

3. Visit `/portal/acme`. Sign in with a verified customer account and open a request under **General**.

Set `SUPPORTDESK_REGISTRATION=false` to disable customer self-registration. If deploying from source, serve only `public/`, set `APP_DEBUG=false`, and set the canonical HTTPS `APP_URL` and `SESSION_SECURE_COOKIE=true` before sending verification mail.

## Agent queue and routing

The workspace owner can open the queue from the home page or visit `/w/acme/tickets`. To add an agent, have them register and verify their email, then grant access to a department from the server.

```sh
php artisan supportdesk:department acme Billing
php artisan supportdesk:department acme Billing --agent=agent@example.com
```

Agents see tickets and counts for their assigned departments. Owners and managers can move tickets and select an active agent from the destination department. If the previous assignee is eligible in the new department, they stay assigned. Otherwise the ticket returns to the unassigned queue.

## Verify

```sh
php artisan test
vendor/bin/pint --test
```

The portal tests cover registration and verification, cross-customer and cross-workspace isolation, internal message exclusion, valid departments, and duplicate form submissions. The local test suite uses an in-memory SQLite database unless overridden.

Public replies and private notes, attachments, ticket transitions, notification retries, canned replies, and response metrics are upcoming milestones. The browser installer and shared-host release archive are also pending.
