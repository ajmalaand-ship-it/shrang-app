# Shrang runtime standard — Gate 1 Package B

Authoritative application: `/home/shrang/laravel-app`; actual Apache document root: `/home/shrang/public_html`. Owner current Gate-1 Package B authorization controls. No SSH/account-deletion policy change.

## Identities and ownership

- Shrang PHP-FPM pool: `shrang` UID1006, primary group `shrang` GID1007; PHP8.5.9. Apache/FPM master identities do not define application file ownership.
- Shrang queue worker: UID1006/GID1007, existing PHP8.3 executable and unit unchanged.
- Scheduler: retain the existing root-crontab mechanism and every-minute frequency, but execute Artisan through `/usr/sbin/runuser -u shrang --`. Preserve PHP8.3 and existing scheduled commands. No second scheduler crontab, forced schedule run or worker restart.
- Deployment is privileged Git/config administration; readable immutable application source may be root-owned0644/0755. Run Laravel cache-building Artisan as `shrang`, from the application directory. Runtime writes must never depend on root privileges. Do not blanket-chown the repository.
- `storage/framework` (cache/sessions/views), `storage/logs`, and `bootstrap/cache`: writable by1006:1007, directories0755, ordinary files0644 (existing group-writable0664 log files allowed). Historical executable-readable cache files need no unrelated mode cleanup.
- `storage/app/media` and `media/private`, `media/temp`: application ownership1006:1007, roots0700; private files use the configured private visibility. Temp `overlays`, `reels`, `uploads`, `diagnostics` inherit application identity when created. No recursive content change is part of this package.
- `storage/app/public`:1006:1007 root0755, files normally0644, delivered through existing authorized Laravel media routes and protected Shrang Apache rules. Do not expose private roots or replace storage mappings.
- PHP request upload files are request-scoped, created by FPM1006:1007 in the system temp facility and retired by PHP. Managed storage receives only validated media. Keep global OS temp cleanup unchanged.
- `/home/shrang/worktrees` and `/home/shrang/worktree-evidence`:1006:1007 mode0700. Durable candidate Git files may be created by the authorized deployment operator inside these private roots; retained candidates/evidence remain PROTECTED until separately verified retirement.
- Sandbox65534/nobody is an overflow view, not an ownership repair target. Validate real-host numeric identity before any future permission correction.
- Existing root-owned `storage/framework/testing/disks` descendants are historical test artifacts, not active runtime storage. Preserve them; no LIVE tests or artifact cleanup.

## Scheduler entry

Replace only the exact existing Laravel row, preserving every other root-cron entry:

```
* * * * * /usr/sbin/runuser -u shrang -- /opt/cpanel/ea-php83/root/usr/bin/php /home/shrang/laravel-app/artisan schedule:run >> /dev/null 2>&1
```

No scheduled command requires root: reservation expiry, application temp cleanup, failed-job pruning, and stale-job monitoring use application-owned storage/DB/cache. This changes execution identity only; do not manually run these stateful commands for a probe. Verify cron naturally launches the configured command and `runuser -- test -r/-w/-x` succeeds on exact runtime roots.

## Sessions and request boundary

HTTPS session contract: Secure, HttpOnly, SameSite=Lax, host-only, path/,120-minute lifetime. Production Secure default is explicit in `config/session.php`; existing configured overrides remain visible for review. Login session regeneration, logout invalidation/token rotation, CSRF, verification and Google flow are protected by existing tests.

Apache terminates TLS directly for Shrang; arbitrary forwarded headers are not a trusted proxy. Do not add wildcard TrustProxies. HTTP and www redirect to HTTPS apex. No proxy middleware change is needed.

## Upload budgets and recovery

Cover:5 MiB; supported JPEG/PNG/WebP, maximum40 million pixels checked from headers before storage. RGBA allocation at that ceiling is about153 MiB against256 MiB web memory; this is a security ceiling, not a resizing feature. Video: configured200 MiB; MP4/MOV/WebM; existing ffprobe15-second timeout and positive structural metadata. No existing video duration/dimension product cap was found, so none is invented. Audio upload stays disabled.

Apply tracked `ops/php/shrang-upload-limits.ini` only through cPanel's `LangPHP php_ini_set_user_basic_directives`, type=vhost, vhost=shrang.com.200M file/201M total POST preserves the configured limit plus multipart overhead. UI uses the same application setting as validation, preserving current translations and localized digits. Future Admin size-limit changes require corresponding per-vhost capacity verification; this package changes no Admin settings/DB rows.

Enabled uploads share10 requests/minute per authenticated user, plus a shared Redis per-user120-second processing lease. FPM pool has5 children; ffprobe is bounded15 seconds and runs only after size/type validation. The lease limits overlapping expensive requests and releases on exceptions; the database Clip row lock and atomic retirement/create transaction remain the consistency authority even if a lease expires. SQLite tests prove deterministic contention and successive replacements, not a multi-process MySQL stress benchmark.

Failed validation creates no managed file. Storage/DB exceptions attempt deletion and preserve the previous primary. A failed delete produces fixed diagnostic `upload_cleanup_failed`; the existing read-only `media:audit` detects file_without_row. Durable automatic repair, retention and cross-generation/visibility/deletion concurrency remain explicitly mapped to existing G4-01/G4-04/G4-05/G4-07. No second cleanup subsystem, new migration or automatic deletion is introduced. No Gate-4 implementation is started.

## Change and recovery procedure

Before LIVE code/config mutation, require approved backup PASS, exact predeployment main manifest, independent DB/media checksum and disposable restore PASS. Preserve exact prior crontab and scoped ini/htaccess/cache metadata privately. Validate syntax; deploy ff-only exact tested candidate; rebuild only affected configuration/routes/views as1006:1007, never config:clear as a test shortcut. Per-directory PHP ini picks up through existing FPM lifecycle; no unrelated FPM/worker/MariaDB/Redis restart. Verify actual web settings through a private request-scoped prepend probe that exits before Laravel and exposes only allowlisted values.

Rollback: restore exact prior Shrang cPanel directive values110M/120M through the same API and the single prior cron row; restore temp root0:0/0700 only if rolling back this exact authorized correction is required. Code rollback requires a bounded reviewed Git action; never reset unrelated work. Protected backup/config evidence is retained privately.
