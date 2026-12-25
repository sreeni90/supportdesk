# SupportDesk release checks

| Check | Evidence |
| --- | --- |
| A09-T01 · customer isolation | `PortalTest` checks a known reference for another customer and portal. |
| A09-T02 · internal note and file isolation | `ConversationTest` checks portal text, the attachment endpoint, activity and mail. |
| A09-T03 · loss of access after routing | `AgentQueueTest` and `ConversationTest` check old department URLs. |
| A09-T04 · customer reply reopens a ticket | `ConversationTest` exercises resolved and closed tickets. |
| A09-T05 · forged PDF | `ConversationTest` checks MIME validation and unavailable scanners. |
| A09-T06 · mail outage | `ConversationTest` confirms persistence, de-duplication and retry. |
| S-T01 · installer gate | Exact ZIP smoke checks missing and wrong secrets, preflight and installer closure. |
| S-T02 to S-T07 · authorization and recovery | Feature tests exercise workspace isolation, revocation, allowlisted fields, retries and private downloads. |
| S-T08 · mobile navigation | Chromium smoke at 360 and 1280 px. Check keyboard focus and long labels before each release. |
| S-T09 · restore | Exact ZIP smoke restores a MariaDB dump, matching configuration and a private file. |
| S-T10 · prior release upgrade | The release check installs the published v0.2.0 ZIP, creates a ticket and private attachment, and runs the v0.3.0 migration on the restored data. |
| v0.2.0 · queue and priority | `AgentQueueTest` checks literal searches, filters and ordering under department scope, stale priority forms, and customer-visible activity. |
| v0.2.0 · manual reply email | `ConversationTest` checks manager permissions, lease protection, stale requests and changed recipients. |
| v0.3.0 · first response | `FirstResponseSlaTest` checks deadline boundaries, reporting, permission scope, routing and reopening. |

GitHub Actions runs the feature suite on PHP 8.3 and 8.4 with MySQL 8.4 and MariaDB 10.11. The release job verifies the exact ZIP and checksum from a fresh installation on an isolated Linux runner with MariaDB. Its attachment fixture uses a test scanner. Validate real ClamAV signatures and delivery to a real mailbox on the target host before enabling production uploads and email. A specific commercial hosting panel is outside the CI matrix.
