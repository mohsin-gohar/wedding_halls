# VERIFIED MISSING FEATURES

| Feature | Partial exists? | Evidence | Class | Effort |
|---|---|---|---|---|
| E-signatures | No (PDF only) | no signature capture | Essential for parity | M |
| Central email inbox | No (in-app chat) | `HallChat` only | Useful | M |
| QuickBooks export | No | 0 references | Useful | S–M |
| CSV/PDF exports | **Now yes** | `ReportExportController` + 11 tests | Done | S |
| Event insurance | No | 0 references | Optional | L |
| Workflow automation | Minimal | no trigger engine | Useful | L |
| Couple wedding website | No (vendor white-label only) | no couple site | Optional | L |
| Gift registry | No | 0 references | Optional | M |
| Ticketing / check-in | Partial (RSVP) | `GuestRsvp` | Optional | M |
| Native mobile apps | No (responsive web) | no iOS/Android | Optional | XL |
| Call logging | No | 0 references | Optional | S |
| Tour scheduling | No | 0 references | Optional | M |

### Recently completed
- CSV + PDF report exports (tenant-scoped, `reports.export`, formula-injection safe) — 11/11 tests green.

### Not implemented (no evidence of partial work)
Event insurance, QuickBooks, workflow automation, couple website/registry, mobile apps, call logging, tour scheduling.