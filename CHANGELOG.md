# Changelog

## v0.2.0

- Search the department-scoped agent queue by subject or exact reference. Filter by Assigned to me and sort by priority or oldest opened.
- Change ticket priority from the agent conversation. Priority edits are recorded internally and preserve customer-visible activity.
- Inspect and retry pending or failed reply email from workspace settings. Manual retry works without cron and uses the same delivery lease as scheduled retries.
- Update a transitive Composer dependency to address a security advisory.

This release adds no database migrations. Back up the database, application key, and private files before upgrading from v0.1.0.

## v0.1.0

Initial release with a private customer portal, department-scoped queues, staff routing, public replies, internal notes, optional scanned attachments, ticket status transitions, and retryable reply notifications. Includes workspace membership controls, canned replies, first-reply metrics, and the shared-host installer.
