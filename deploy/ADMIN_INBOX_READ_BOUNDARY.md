# Super Admin task recovery boundary

The normal login redirect and both dashboard GET routes previously performed
platform-wide reconciliation on mount. Opening the page could create tasks
against real pending venues and unlinked NEW inquiries, even for a test
operator. This release removes those business writes from dashboard views.

The explicit **Recover pending tasks** button in the Platform Tasks tab
reconciles up to 50 previously missing KYC tasks and up to 50 NEW unlinked
inquiry tasks per action, with role checks, a lock against overlapping
recovery, and an audit summary. The inquiry inbox is still paginated and
visible independently of recovery; public form submission and explicit
inquiry reopening still create the corresponding task immediately. Legacy
KYC title matching is retained; the release does not infer tenant IDs for
existing tasks or change the verification/approval workflow.

Do not press recovery or mutate roles, real tenant records or real inquiries
during production read-only QA. Use isolated data for all add/update/delete
and recovery exercises. The authentication flow can still write ordinary
session/last-login and access telemetry; do not claim that sign-in itself
performs no database writes.

No schema migrations, new scheduler or environment changes are needed.
