# FINAL RELEASE CHECKLIST

**Branch:** `audit/riwaj-grand-repair-20261126` · **HEAD:** `3e973d9`
**Decision:** CONDITIONALLY READY (staging) / BLOCKED (production)

---

## A. Code & quality

- [x] PHP syntax lint clean
- [x] Pint style pass
- [x] `git diff --check` clean
- [x] No secrets / `.env` committed
- [x] No accidental reversions (Phase 10/12/13 fixes verified present)
- [x] `main` untouched, no force-push

## B. Tests

- [x] Unit 21/21
- [x] Feature 685 (batched)
- [x] Security/isolation/finance 66
- [x] Browser responsive 1/1 (7 viewports × 7 routes)
- [x] Browser website 7/7
- [x] MySQL 8.4.9 migrations + 90/91 (1 transient lock, passes isolated)
- [ ] Full suite green on MySQL 8 in CI

## C. Security

- [x] RBAC 110 permissions / 21 roles
- [x] Tenant isolation regression
- [x] 2FA (enrol/verify/recover/re-enrol)
- [x] Cash-only financial writes
- [x] Upload MIME + size caps
- [x] Private proof disk
- [ ] External penetration test

## D. Infrastructure

- [x] Docker + compose (MySQL 8, Redis, healthchecks)
- [x] CI/CD workflow
- [x] Scheduler + queue worker config
- [x] Health endpoints `/up`, `/ready`
- [x] Deploy script fails on symlink error
- [ ] Backup automation
- [ ] Restore drill
- [ ] Error monitoring
- [ ] Real SMTP
- [ ] Redis
- [ ] ClamAV

## E. Deployment

- [ ] Owner approval
- [ ] DNS/TLS
- [ ] Production `.env`
- [ ] Migrate + seed (no demo data)
- [ ] Storage symlink + permissions
- [ ] Queue workers + cron
- [ ] Smoke test
- [ ] Rollback rehearsal

## F. Sign-off

| Role | Name | Date |
|---|---|---|
| Tech lead | | |
| Security | | |
| Owner | | |