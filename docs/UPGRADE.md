# Upgrade and restore

SupportDesk v0.3.0 supports upgrading from v0.2.0. The migration adds optional department targets and deadline fields. Existing tickets retain their data and stay outside SLA reports. Continue to step 4 to apply the migration before serving v0.3.0 traffic.

1. Put the live instance in maintenance and pause scheduled retries. Record the current release, PHP and database versions.
2. Back up the database, private `.env` including the existing application key, `storage/app/private/`, installed marker, and current application version. Preserve these together and protect the backups from public download.
3. Verify the new archive checksum. Extract it alongside the old release, copy the private configuration and storage, and verify that the web user owns the writable paths.
4. Run `php artisan migrate --force` once in the new release. Clear stale caches with `php artisan optimize:clear`. Switch the web root to the new release's `public/` directory.
5. Verify owner sign-in, a ticket in each role, private file access, and email. Resume writes and scheduled retries.

If an upgrade fails, keep writes paused. Restore the database backup, original application key and private files to the same point in time and switch back to the previous release. On MySQL and MariaDB, DDL can commit independently. Restore from the verified backup if migration recovery is uncertain.

To practice a restore, load a backup into a separate database, copy the matching key and attachments, and test sign-in, an existing conversation and an authorized private-file download. Point the restored copy away from production SMTP until the drill ends. Record recovery duration and backup age.
