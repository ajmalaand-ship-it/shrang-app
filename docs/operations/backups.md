# Shrang and Hindara recovery

On 66.45.249.102, Shrang keeps its latest verified set at minute 17 every six hours. Hindara runs at minute 30 starting at 00:30 UTC every six hours. Check the last successful run before relying on either set. A rejected candidate leaves the previous backup in place.

## Drive setup and schedule

Use the owner's Google account with rclone remote gdrive and drive.file scope. Keep the rclone configuration and the restic password under /etc/server-backups with root ownership, directory mode 0700 and file mode 0600. Save the password separately in an offline vault. Losing both copies prevents recovery.

The schedule in /var/lib/server-backups/cron takes effect only when installed as /etc/cron.d/server-backups and the root-owned marker /var/lib/server-backups/enabled exists for Drive jobs. Verify Drive access, run restic init only for a new empty repository with the exports below, then run /var/lib/server-backups/job daily and /var/lib/server-backups/job monthly before creating the marker. The local backup watcher runs every 10 minutes independently. Times are America/New_York.

- At 03:10 daily, job daily takes separate consistent MariaDB dumps, both storage/app trees and both .env files. It excludes logs, caches, dependencies and temporary work. It keeps 14 daily snapshots and prunes.
- At minute 45 hourly, job freshness checks the newest tagged snapshot against 36 hours.
- At 04:40 on day 1 monthly, job monthly restores into private scratch space, compares every table count with live and checks 5 random media files per app byte for byte. Scratch databases and files are removed on normal exit and handled errors. Live differences pass only when the restored count matches both counts taken immediately before and after the dump. Investigate before retrying.

Failures use the Shrang owner alert address via local mail. Review journalctl -t server-backups. Check cron separately if no jobs run.

## Recover into an empty directory

As root on a trusted recovery host, install restic and rclone and recover the two private files from secure storage or reauthorize the same Drive account. Never initialize a replacement repository during recovery.

```sh
set -eu
umask 077
export RCLONE_CONFIG=/etc/server-backups/rclone.conf
export RESTIC_PASSWORD_FILE=/etc/server-backups/password
export RESTIC_REPOSITORY='rclone:gdrive:Server backups/restic'
restic snapshots --tag both
target=$(mktemp -d /root/recovery.XXXXXXXX)
restic restore latest --tag both --verify --target "$target"
```

For an earlier recovery point, replace latest with the chosen snapshot ID. Under the target, find var/lib/server-backups/dumps/shrang.sql and hindara.sql. Import each into a separate newly created, empty MariaDB database on an isolated recovery instance with event scheduling disabled. For example, after creating recovery_shrang, run

```sh
mariadb recovery_shrang < "$target/var/lib/server-backups/dumps/shrang.sql"
```

Repeat for Hindara with recovery_hindara and hindara.sql. Compare counts, check media and inspect the restored home/{account}/laravel-app trees. Keep .env private. Restore code separately from the matching release. Before switching production, preserve the current state and obtain approval. Restore ownership and permissions, validate configuration and playback, then securely remove only the recovery scratch data.
