# RIWAJ_GRAND_EXTERNAL_DEPENDENCIES

**Date:** 2026-12-10 · All items below require the owner or real infrastructure; none were verified in this environment.

| Dependency | Purpose | Required action | Verified? |
|---|---|---|---|
| Domain + DNS + TLS certificate | Public HTTPS URL | Purchase/point domain, issue certificate, set `APP_URL` | NO |
| Staging host | UAT + rollback rehearsal | Provision staging app, DB, storage, secrets | NO |
| Production host (hPanel/VPS) | Deployment | Document root `public`, PHP 8.2+, OPcache, cron, workers | NO |
| MySQL 8 production instance | Data | Create DB/user, backups, timezone `Asia/Karachi` | NO |
| Redis | Cache/queue/session/shared lock | Provision service; set drivers | NO |
| Queue workers + scheduler | Async jobs | Supervisor + `schedule:run` cron | NO |
| SMTP provider | Transactional email | Credentials; send approved test | NO |
| WhatsApp Cloud API | RSVP/automation | Meta app, `WHATSAPP_*` secrets, signed webhook | NO |
| ClamAV | Upload scanning | Daemon + integration | NO |
| Monitoring / alerting | Error + uptime | Webhook channel, `/up` and `/ready` checks | NO |
| Off-site backup storage | Data safety | Scheduled encrypted backups + restore drill | NO |
| Payment gateway | **Not required** | CASH-ONLY policy; do not add | N/A (by design) |
| External penetration test | Security assurance | Authorized engagement | NO |
| Load test / Lighthouse | Performance | Tooling + target environment | NO |
| Docker CLI | Container verification | Install to validate Dockerfile/compose | NO |
| Playwright browser engines | Cross-browser QA | Install Chromium/Firefox/WebKit where supported | PARTIAL (Chromium only earlier) |
| MCP client SDK | Real MCP connection test | Install SDK/inspector | NO |
| Legal counsel | Contracts/policies | Review all templates + tax/regulatory | NO |
| Business owner | Pricing, commission, launch mode, refunds, payout policy, scope, deploy authorization | Explicit decisions | NO |

## Notes
- Configuration files existing in the repository do **not** prove these services work.
- No secret value is stored in the repository or this report.
- CASH-ONLY is a business policy: no payment gateway is an external dependency.
