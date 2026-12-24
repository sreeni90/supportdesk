# Install SupportDesk

Use PHP 8.3 or 8.4 with cURL, DOM, Fileinfo, Mbstring, OpenSSL, PDO MySQL, Session, Tokenizer and XML. Use a dedicated MySQL 8.4 or MariaDB 10.11 database with InnoDB and utf8mb4. The install ZIP contains production dependencies and compiled assets.

1. Download the install ZIP and SHA-256 file. Check them together with `sha256sum -c supportdesk-v0.2.0-install.zip.sha256`.
2. Extract under a private directory, such as `/home/account/apps/supportdesk`. Point the HTTPS subdomain to that installation's `public/` directory. The web PHP user needs write access to the application directory during setup and to `storage/` and `bootstrap/cache/` afterward. Turn off directory listing.
3. Create an empty database and a dedicated database user in your hosting panel. Note the full names, including any account prefix.
4. Generate 32 random bytes represented as 64 lowercase hex characters. On a trusted computer, run `openssl rand -hex 32`. Save only the output to `storage/app/supportdesk-setup-secret` outside the web root. Restrict read and write access to the deployment and web PHP accounts.
5. Open `/install` through HTTPS. Enter the secret, canonical HTTPS origin, database settings, and initial owner and workspace. Select **Check setup** for a read-only connectivity and environment check. Reenter the same inputs and select **Install SupportDesk**. Keep the same setup inputs if an interrupted migration requires a retry.
6. Sign in as the owner and visit the workspace at `/portal/<slug>`. Request the email verification link and open it while signed in. Set up SMTP before enabling customer registration with `SUPPORTDESK_REGISTRATION=true` in the private `.env` file. With the development log transport, messages go to a private log. Use authenticated SMTP in production and confirm receipt in a real mailbox.
7. Verify that `/install`, `/.env`, `/composer.json`, `/storage/logs/laravel.log` and `/.git/config` return 403 or 404. Use another test account to open a new ticket, send a staff reply, and open the customer portal link from the notification.

For shared hosting, compare the CLI and web PHP versions and configure HTTPS at the web server. If HTTPS terminates upstream, configure Laravel to trust only the known proxy or have the server pass the TLS state securely. Panel-specific operation depends on the host's document-root, PHP and process restrictions.

## Attachments

Install and update ClamAV signatures on the host, then set `SUPPORTDESK_CLAMAV_BINARY` to the absolute path of its `clamscan` executable. The web PHP account must be able to run it. Use a representative file to check the host's upload limits and scanner timeout. The app accepts up to three PNG, JPEG, WebP or PDF files of 2 MB each. It rejects files if safety checks fail or cannot run. In installations without a scanner, conversations work with text.

## Email retries

The app attempts public-reply email after saving the message. For automatic retries, run `php artisan schedule:run` each minute from the application directory. Managers can open **Settings → Emails awaiting delivery or failed** and retry a delivery from the browser. Without cron, this works alongside the manual `php artisan supportdesk:deliveries` command. A mail server can accept a message before its sender sees a failure. Retried deliveries use a stable message ID, and delivery can still occur twice.

## Source installation

See the project README for dependencies, local setup, and how to create a workspace through the CLI.
