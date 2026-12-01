# VERIFIED PRODUCTION BLOCKERS

| # | Blocker | Evidence | Owner action |
|---|---|---|---|
| 1 | No automated backups on the real host | `deploy/backup-docker.sh` exists but needs age/rclone + host | provision + schedule |
| 2 | Restore drill never executed | `restore-drill.sh` requires staging DB + keys | run drill |
| 3 | No error monitoring | no Sentry/Bugsnag in composer | wire Sentry |
| 4 | No uptime channel | Uptime-Kuma compose profile only | expose via tunnel |
| 5 | SMTP not configured | `MAIL_MAILER=log` | real credentials |
| 6 | Redis not provisioned | database drivers used | provision |
| 7 | ClamAV absent | 0 references | daemon + hook |
| 8 | External pentest | not performed | commission |
| 9 | Load test | not performed | run |
| 10 | Full suite on MySQL 8 in CI | CI configured; local MariaDB deadlocks | run CI |
| 11 | E-signatures missing | PDF only | implement |
| 12 | Central email inbox missing | in-app chat only | implement |
| 13 | QuickBooks export missing | 0 references | implement |
| 14 | Mobile apps missing | responsive web only | decide scope |

**Release: NOT APPROVED.**