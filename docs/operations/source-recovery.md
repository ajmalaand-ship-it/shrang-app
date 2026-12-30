# Recovering a Shrang checkout

Start from the verified main commit in a private directory. Check the SHA-256 manifests in the owner backup before restoring files. Use the saved Git bundle and the source snapshot with its status list only for pre-consolidation recovery. The snapshot records intentional deletions by absence. Extract into an empty directory. The evidence register has separate local changes.

## Application

Use PHP 8.3 with the extensions required by composer.lock, Composer 2, Node 22 and npm. Install the locked dependencies without running setup or migrations. The private dependency archive includes the working vendor and node_modules trees and Playwright with Chromium. Verify the Composer platform requirements. Use the saved public/build directory for the deployed CSS and fonts. Rebuilding with the package scripts requires checking both asset manifests. Keep the tracked public assets, reel fonts, effects and service definitions.

Provide Python 3, NumPy, Pillow, the media dependencies used by the reel scripts, FFmpeg, ffprobe, ImageMagick, fontconfig, Perl, lsof and fuser. Restore the private MMS runtime including its actual virtual environment, relative venv link, model cache and uroman at the configured runtime location. Rebuild virtual environments if the host paths or ABI change.

## Restricted state

The protected runtime and media archives use paths relative to the account home. The dependency archive uses paths relative to the filesystem root. Always inspect and extract into a separate private staging area. Never expose the archives through the web server.

Keep library audio and indexes, cover examples, media, overlay and preview files, sample reels and the link for public storage with their original access controls. Restore the database from the matching protected SQL snapshot using a separate disaster recovery procedure. It contains settings, pronunciation records, versions, entitlements and media references. File and database snapshots were taken online at different times. Reconcile late writes before any cutover.

Obtain the original application encryption key and service configuration through the existing secret custody process. Never generate a replacement key for existing encrypted state. Recreate writable storage and bootstrap cache directories, the public storage link, host services, scheduler and queue configuration. Keep workers, outbound mail, payments and generation disconnected during recovery verification. Do not copy production caches or session files into tests.

## Verification

Use the isolated SQLite in-memory procedure in AGENTS.md with throwaway settings. Run the full suite, protected prompt checks and core smoke in the private checkout. Run cleanup safety tests only with synthetic temporary files. Inspect deployed pages through the read-only live checks. A successful checkout alone does not certify restored production data or singing quality.
