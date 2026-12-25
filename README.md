# SupportDesk

SupportDesk is a self-hosted help desk with a private customer portal, department queues, and staff-only notes. A customer can open a ticket and follow the conversation. Agents can search and prioritize the queue, and managers can review and retry pending reply email and set [first-response targets](docs/FIRST-RESPONSE.md).

Download the install ZIP and its SHA-256 checksum from [Releases](https://github.com/sreeni90/supportdesk/releases). Follow the [installation guide](docs/INSTALL.md), [upgrade and restore guide](docs/UPGRADE.md), and [release checks](docs/RELEASE-CHECKS.md).

![SupportDesk conversation with a public reply, a separate staff note, and ticket routing controls](docs/screenshots/conversation.png)

## Run from source

Use PHP 8.3 or 8.4 with Composer 2, Node.js 24 with npm, and the PDO driver for your database. CI covers MySQL 8.4 and MariaDB 10.11. The development default is SQLite.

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

1. Register and verify the workspace owner's account. Local verification mail goes to `storage/logs/laravel.log` by default.
2. Create a workspace and its first department with `php artisan supportdesk:workspace acme "Acme Support" owner@example.com`.
3. Open `/portal/acme` as a verified customer and submit a ticket to **General**. In a separate owner session, open `/w/acme/tickets`, add an internal note, send a public reply, and resolve the ticket. A customer reply will reopen it.
4. Add agents through **Settings → Manage members**. Have them accept their links with their verified addresses, then assign them under **Department agents**. With server access, `php artisan supportdesk:department acme Billing --agent=agent@example.com` provisions a verified agent directly.

## Verify

```sh
php artisan test
vendor/bin/pint --test
```

Attachments require an installed, current ClamAV scanner. Reply emails require configured mail transport and a cron job or manual delivery command for retries. See the [changelog](CHANGELOG.md) for release changes. See the [support policy](SECURITY.md) for reporting a security issue.
