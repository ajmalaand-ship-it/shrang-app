# Shrang Backup and Point-in-Time Recovery Runbook

## Authoritative state

- LIVE application: `/home/shrang/laravel-app`
- LIVE DATABASE: `shrang_staging`
- Do not rename or reinterpret `shrang_staging` without separate owner approval.
- Scheduled backup command: `/usr/local/sbin/shrang-backup`
- Tracked script source: `/home/shrang/laravel-app/scripts/shrang-backup`
- MariaDB PITR configuration: `/etc/my.cnf.d/shrang-binlog.cnf`
- Tracked PITR configuration source: `/home/shrang/laravel-app/ops/mariadb/shrang-binlog.cnf`
- Binary logs: `/var/lib/mysql/shrang-bin.*`
- Binary log format: `ROW`; automatic expiration: 259200 seconds (72 hours)
- Schedule: `/etc/cron.d/shrang-backup`, at minute 17 every six hours in the server timezone

Before PITR was enabled, the measured MariaDB state was: binary logging OFF, no binlog basename, `MIXED` format, zero automatic expiration, 1 GiB maximum binlog size, and `sync_binlog=0`. The exact pre-change configuration is preserved at `/home/shrang/backups/current/mariadb_config_pre_binlog.tar.gz` with its adjacent checksum.

## Fixed current backup locations

- Database: `/home/shrang/backups/current/shrang_live_latest.sql.gz`
- Database checksum: `/home/shrang/backups/current/shrang_live_latest.sha256`
- Manifest: `/home/shrang/backups/current/shrang_live_latest.json`
- Media: `/home/shrang/backups/current/shrang_media_latest.tar.gz`
- Media checksum: `/home/shrang/backups/current/shrang_media_latest.sha256`
- Log: `/home/shrang/backups/current/backup.log`

The scheduled system retains one verified current database dump and one verified current media archive. Hidden `.candidate_` files are temporary. Existing incident and historical recovery evidence outside `current/` is not part of this rotation and must not be pruned by the scheduled script.

## Replacement safety

The prior verified backup remains untouched while a candidate is dumped, checksummed, restored into a database named `shrang_backup_verify_*`, and compared with the captured source structure and counts. Media is archived and extracted into an isolated candidate directory for file-count and byte-count verification. Only a fully verified candidate is promoted. Promotion uses same-filesystem renames, records the manifest last as the commit marker, and keeps temporary hard links to the prior set for rollback during promotion.

Disposable restore-verification sessions explicitly disable their own binary logging so verification traffic cannot consume PITR retention. This does not disable logging for LIVE activity. The separately controlled PITR probe intentionally leaves logging enabled to prove the mechanism.

The backup refuses replacement when a required core table is absent, there are fewer than 20 tables, or current counts fall below the measured post-incident safety floors: users 700, clips 450, generation jobs 650, AI usage logs 225, credit reservations 60, credit transactions 20, payment orders 10, or admin settings 15. After the first verified manifest, it also refuses declines beyond explicitly documented per-table tolerances. These checks intentionally fail closed and require owner review; they do not authorize repair or deletion.

## Restore the latest verified database

1. Stop application writers only under a separately approved incident procedure. Do not run this runbook casually against LIVE.
2. Confirm the checksum from `shrang_live_latest.sha256` matches `shrang_live_latest.sql.gz`.
3. Read `shrang_live_latest.json`. Require `source_database` to be `shrang_staging` and `verification_result` to be `PASS`.
4. Restore the full dump into a newly created isolated verification database whose name begins `shrang_backup_verify_`.
5. Compare the table count, required tables, and every `important_table_counts` value with the manifest.
6. Only after verification and explicit owner approval, restore the full dump into the approved recovery target.

## Point-in-time recovery

1. The manifest records the binary-log filename and position corresponding to the consistent full dump.
2. Inventory retained MariaDB binary logs and locate the exact safe stop position immediately before the incident.
3. Replay logs beginning after the manifest coordinate into an isolated recovery database first.
4. Use `mariadb-binlog --start-position` and an exact `--stop-position` when available. A timestamp is a secondary aid, not a substitute for reviewing event boundaries.
5. Never replay the destructive event or any later event.
6. Validate required tables and important row counts in isolation before any owner-approved LIVE cutover.

## Media recovery

1. Validate `shrang_media_latest.sha256` against `shrang_media_latest.tar.gz`.
2. Extract into an isolated directory first; never extract directly over LIVE media.
3. Compare archive file count and total bytes with the media section of the manifest.
4. Review ownership, permissions, and database relationships before an owner-approved restore to:
   - `/home/shrang/laravel-app/storage/app/public`
   - `/home/shrang/laravel-app/storage/app/media/private`
5. Do not use synchronization with deletion against the only verified media archive.

## Verification and failure handling

- Any candidate failure exits non-zero, logs `HIGH PRIORITY FAIL`, emits a syslog critical event, and preserves the previous verified backup.
- Never weaken the verification database name guard.
- Never point verification at `shrang_staging`.
- Never run Laravel tests as part of backup or recovery.
- After recovery, validate homepage/login, worker/scheduler health, database structure, business counts, and binlog continuity without provider generation or payment actions.
