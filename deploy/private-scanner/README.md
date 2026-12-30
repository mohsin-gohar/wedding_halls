# Optional private HTTPS ClamAV transport (QA candidate)

This is an **unconfigured, disabled-by-default** transport, not an antivirus service or a claim that Hostinger provides one. For a self-managed VPS with a co-located app, prefer the existing private Unix socket mode. Shared Hostinger currently has no usable ClamAV command or socket; its hosted-file malware scanner is not a synchronous upload verdict. Don't enable remote raw TCP: ClamAV explicitly documents that its TCP daemon is unauthenticated and unsafe for Internet exposure.

If the owner has an approved dedicated scanning host, this optional transport can preserve fail-closed behavior without making port 3310 public. ClamAV is open source, but the worker needs a continuously running authorized server, supported engine/signatures and sufficient RAM (official recommendation 3–4 GiB plus scan headroom). Nothing is automatically provisioned. Never use a public submission service, dev tunnel, arbitrary third-party endpoint or real customer media as a substitute.

## Worker layout

- Install a supported, maintained `clamd` and use `freshclam` for current official signatures. Configure a **local-only Unix socket**, accessible to the dedicated scanner service account, with no published daemon TCP port. Enable archive scanning and `AlertExceedsMax yes`; set `StreamMaxLength`, `MaxFileSize` and `MaxScanSize` to support the reviewed workload. Confirm compressed/complex files that exceed limits are not reported clean. Monitor version, signature freshness, health and resource limits.
- Run `worker:application` from this directory under an operator-managed **production WSGI server**, e.g. Gunicorn with a reviewed lock/version on a loopback listener. The example module itself is not a public HTTP server. Configure an HTTPS reverse proxy with a trusted certificate, POST-only `/scan`, at most 24 MiB request body, bounded request/body/worker deadlines (WSGI read timeout at most 18 seconds), rate/concurrency limits, no caching, no body/Authorization logs and no persistent upload buffering. Restrict access to the authorized Riwaj origin/network where feasible. Never expose the WSGI listener, scanner socket or port 3310 publicly. Check proxy trust and service-account permissions on the actual host.
- Supply `RIWAJ_CLAMD_SOCKET` (absolute local daemon socket path) and a cryptographically random `RIWAJ_SCANNER_TOKEN` to the worker using a protected environment/secret manager; generate 32 random bytes encoded as hex or base64url without padding. Do not put secrets in source, a command argument/history, browser code or logs. Rotate the token on both ends together.
- The worker streams authenticated raw request bytes directly to ClamAV over the Unix socket. It never writes uploaded media to disk or forwards data to other services. Ensure surrounding reverse proxy, WSGI server, logs and infrastructure also do not retain request contents or credentials. The worker returns JSON with only verdict and SHA-256 digest.
- No separate public status/health endpoint is exposed. Monitor privately, and verify that engine/worker failure denies uploads. The worker returns HTTP 503 for incomplete/unknown daemon responses, disconnects or timeouts. A matching digest binds the verdict to the scanned bytes; it is not remote attestation of the engine and does not substitute for trusting the owner-controlled endpoint.

## Application configuration (do not enable yet)

Only after the exact owner-approved worker passes the checks below, configure these server-only keys, rebuild configuration cache, then verify the application entry points. Existing local/mock scanner modes are unchanged; HTTPS always fails closed even if a fail-open value was configured.

```dotenv
CLAMAV_ENABLED=false
CLAMAV_MODE=https
CLAMAV_FAIL_CLOSED=true
CLAMAV_HTTPS_URL=https://scanner.example.test/scan
CLAMAV_HTTPS_TOKEN=
CLAMAV_MAX_FILE_SIZE=25165824
```

The URL and token above are placeholders, not usable credentials. Keep the site disabled until actual worker readiness, approval to send private uploads to that exact host and verification. The app sends only raw file bytes (no original name, account email, tenant ID, or other metadata) over TLS with certificate checks enabled, no redirects and a token. It accepts only HTTP 200, JSON and a SHA-256 matching the bytes it submitted, with an exact recognized status. Unavailable, mismatched, oversized, incomplete or rejected responses never count as a successful scan. The HTTPS mode has a conservative fixed 24 MiB ceiling. Larger uploads require a separately reviewed worker and capacity change.

## Acceptance gates

Run the synthetic tests locally or in isolated CI:
```sh
php artisan test --filter='PrivateClamAvHttps'
(cd deploy/private-scanner && PYTHONDONTWRITEBYTECODE=1 python3 -m unittest -v)
```
These tests use synthetic files, a faked HTTP endpoint and mocked Unix daemon transport: they are not a real scanner success receipt.

Before enabling production: verify the real HTTPS certificate/hostname, authorization failures, no redirects or data retention, fresh official signatures, actual harmless synthetic JPEG/voice accept, authorized EICAR test rejection (use isolated worker only), archive-limit/daemon-down rejection and cleanup with no retained permanent media or message row. Test against the worker directly as well as isolated Riwaj application entry points (EICAR is intercepted by Riwaj's local baseline rule). Confirm the actual storage/authorization policy on the private voice files. Verify timeout/resource limits and disabled fallback behavior on correct production-like runtime. Never test against real user uploads or make successful synthetic test receipts visible as real listings. If no worker is available, keep production fail-closed and only onboard text-only workflows; gallery and voice uploads stay unavailable.

Primary references: [ClamAV scanning and TCP warning](https://docs.clamav.net/manual/Usage/Scanning.html), [ClamD framing](https://docs.clamav.net/manual/Usage/ClamdProtocol.html), [ClamAV memory requirements](https://docs.clamav.net/manual/Installing/Docker.html), [Hostinger file malware scanner](https://www.hostinger.com/support/6197555-how-to-use-the-malware-scanner-at-hostinger/), [Hostinger shared-server capability limits](https://www.hostinger.com/support/which-server-capabilities-are-supported-at-hostinger/).
