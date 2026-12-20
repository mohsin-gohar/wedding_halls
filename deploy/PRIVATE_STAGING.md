# Private staging acceptance

Use an isolated staging host and dedicated database, Redis, and file storage.
Verify the HTTPS endpoint rejects anonymous requests before creating test
accounts. Use synthetic data, never a production database copy or production
mail, payment, WhatsApp or storage credentials. Do not change production DNS.

## Bootstrap an empty MySQL database

Run migrations first. The normal deployment does not seed demo accounts or
prepare the category picker. On the new database, run:

```bash
php artisan migrate --force
php artisan db:seed --class=VendorCategorySeeder --force
php artisan db:seed --class=PermissionMatrixSeeder --force
```

The permission seeder synchronizes roles to the repository's matrix. Don't run
it on a database with existing role customizations without review. If testing
commercial plans, run `php artisan db:seed --class=CommercialSubscriptionTiersSeeder
--force` on this fresh database and review the configured trial, prices and
billing flags before inviting a pilot. Never run the default `DatabaseSeeder`
on a hosted environment. Provision a named test administrator separately;
share access securely and do not use the demo credentials.

## Acceptance

1. In a fresh browser, check that both Wedding Halls & Marquees and Transport
   & Fleet are offered. Switch between them: hall-only fields and submit labels
   must follow the selected category.
2. Register a synthetic transport vendor. Check that no hall is created, the
   trial starts on registration, and KYC alone does not publish the directory
   profile. Request publication as owner, review as admin, verify signed-in
   quoting, then hide as owner and check directory, profile and sitemap again.
   Test standalone branded sites separately; they have their own controls.
3. Check a hall inquiry, vendor calendar and pending cash verification.
   Exercise queue and scheduled jobs; send SMTP to a controlled inbox and verify
   ClamAV on the actual upload path. Test WhatsApp only if in launch scope.
4. Verify an encrypted off-host backup and restore its database and private
   files to a clean isolated target. Compare counts and file checksums.
5. Save the deployed revision, evidence and remaining blockers. Do not approve
   production based on staging build success alone.
