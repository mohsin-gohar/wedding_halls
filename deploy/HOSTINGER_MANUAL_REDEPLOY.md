# Riwaj Grand manual Hostinger release workflow

- Source of truth: `qa/riwaj-grand-20261222`. GitHub CI tests the exact SHA.
- After the four required CI gates pass, the package job publishes the
  tested public Vite build and a SHA-pinned CI receipt to
  `deploy/riwaj-grand-hostinger`. This branch is an **intake only**; it is
  not an application source checkout and must never be deployed to `public_html`.
- Hostinger Git is connected to that intake branch in
  `public_html/.riwaj-redeploy-inbox`. Auto-deployment must remain OFF.
  The intake denies HTTP access. Press Redeploy only when the package job
  has succeeded. Hostinger's Completed receipt proves intake publication,
  not production promotion.
- The privately installed controller is `hostinger-guarded-redeploy.sh`.
  Its check mode verifies the intake checksum, exact QA head, CI run,
  required jobs, and HTTP denial. Apply mode refuses untested or stale
  releases, prepares dependencies/build in isolation, verifies current code,
  takes a fresh encrypted database backup, snapshots changed paths and
  swaps the runtime, refreshing only compiled caches. On failure it
  restores the previous code/vendor/manifest. No live uploads or settings
  are copied or removed.
- The controller is not permitted to apply database migration changes,
  environment changes, public-upload paths, or other unsupported file
  changes. Those require a separate reviewed maintenance and rollback plan.
- Do not schedule the controller's apply mode automatically without the
  owner explicitly authorizing that persistent deployment mechanism.
  Until then, run apply manually after pressing Redeploy.
- Inspect the private controller's latest.log and live-revision receipt
  for the actual promotion result. Verify homepage, health and auth
  pages. SMTP, scanner, and off-site restore are separate release gates.
