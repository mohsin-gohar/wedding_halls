# ClamAV upload scanning

This is an opt-in release control. With scanning enabled, the upload handlers
for vendor applications and portfolios, hall photos and videos, and hall and
public venue voice messages validate the file before permanent storage.

## Staging configuration

- Use local Livewire temporary storage. Set LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK
  to local where the default disk is object storage; the scanner must be able
  to open the temporary upload in the PHP process.
- Set CLAMAV_ENABLED=true and CLAMAV_FAIL_CLOSED=true. Do not use mock or
  fail-open mode to claim production protection.
- Set CLAMAV_MODE=socket and CLAMAV_SOCKET to the actual absolute clamd socket
  path, with access for the PHP user. For a container or private service use
  CLAMAV_MODE=daemon with CLAMAV_HOST and CLAMAV_PORT on the private network.
  Never publish clamd's unauthenticated TCP port to the Internet.
- CLAMAV_MODE=binary uses clamdscan configured on the host.
- CLAMAV_MAX_FILE_SIZE defaults to 24 MiB. To support 50 MiB videos when
  scanning is enabled, align the application, PHP/proxy and daemon limits,
  including clamd StreamMaxLength and its other size limits.
- Keep the quarantine directory private and outside the web root.
- Do not open the upload flows on a host that cannot run or reach the
  required scanner until there is a supported scanning setup.

## Verification

Run the focused application tests:

    vendor/bin/phpunit --filter 'ClamAv|VendorRecruitmentTest'

The tests cover the application validation rule, quarantine/baseline
detection, TCP and Unix INSTREAM framing against a test responder, and
fail-closed behavior. On Linux with PHP dependencies installed and `clamd`
on PATH, also run:

    bash tests/Operations/clamav-real-smoke.sh

It starts a disposable local daemon with one test signature for a harmless
fixture, verifies a clean scan, a quarantine and rejection when the daemon
stops. This does not prove the production host can reach its daemon or that
the production signatures are up to date.

On isolated staging, verify a benign upload succeeds and that the application
rejects an upload when clamd is unreachable. Verify EICAR separately through
the real clamd service using its native client; the application's in-process
EICAR check runs before contacting clamd, so it cannot establish daemon
detection on its own. Check daemon and app logs without disclosing upload
contents or secrets. Record real-daemon, DNS/TLS, mail, and backup evidence
in the production release checklist before go-live.
