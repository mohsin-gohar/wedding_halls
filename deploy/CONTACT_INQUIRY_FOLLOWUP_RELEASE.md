# Concierge inquiry follow-up release

This release makes the no-email Super Admin inquiry inbox the durable source
of truth and links each new or recovered platform task to one inquiry UUID.
Historical/manual tasks remain unchanged and unlinked; their title is never
used to infer which inquiry they represent. The admin explicitly records
CONTACTED, RESOLVED, SPAM, or NEW (reopened). Status controls send no
message or email. Existing inquiries remain available after a task-write failure.

## Deployment gate

This is a **schema change**, not an ordinary guarded intake promotion.

- Require green exact-revision MySQL, browser, static, MariaDB recovery and
  packaging checks. Review together with the current production revision and
  migration status.
- Verify a fresh encrypted database backup, provider backup receipts, a
  disposable MariaDB restore and file rollback snapshot. Do not restore over
  production or seed demo records.
- Enter maintenance before applying the nullable, uniquely indexed
  `platform_tasks.contact_inquiry_id` foreign key. Only then deploy the matching
  app and frontend assets. Preserve existing records and environment.
- Verify schema and public smoke, then use authorized synthetic identities
  in an isolated environment for inquiry submissions and status changes.
  Do not contact real leads during QA.
- If code rollout fails after the additive migration, roll back application
  files/assets first; the old code can ignore the nullable column. Do not
  automatically drop the column or erase new history. Any schema rollback
  after new linked tasks exist must be separately reviewed.

The ordinary single-button guarded promotion intentionally holds this release
because it contains a migration.
