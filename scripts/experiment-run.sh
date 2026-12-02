#!/usr/bin/env bash
# Launch experiments with private /home scratch. Durable result folders stay put.
set -euo pipefail
umask 077
command -v rg >/dev/null || { echo 'ripgrep is required for the experiment path safety check.' >&2; exit 2; }
EXPERIMENT_BASE=/home/shrang/.tmp/experiments
export PIP_CACHE_DIR=/home/shrang/.cache/pip
mkdir -p "$EXPERIMENT_BASE" "$PIP_CACHE_DIR"
if [[ "$#" -eq 0 ]]; then
    echo 'Usage: experiment-run.sh command [arguments...]' >&2
    exit 2
fi
# Old evidence scripts can contain explicit /tmp output paths. Refuse these
# entry points instead of silently putting more large files on the shared disk.
for EXPERIMENT_ARGUMENT in "$@"; do
    case "$EXPERIMENT_ARGUMENT" in
        /tmp|/tmp/*) echo 'Use a /home path for experiment inputs and outputs.' >&2; exit 2 ;;
        *.py|*.php|*.sh|*.js|*.cjs)
            if [[ -f "$EXPERIMENT_ARGUMENT" ]] && rg -q --fixed-strings '/tmp/' "$EXPERIMENT_ARGUMENT"; then
                echo 'This experiment hardcodes /tmp; prepare a /home copy before running it.' >&2
                exit 2
            fi
            ;;
    esac
done
export TMPDIR="$(mktemp -d "$EXPERIMENT_BASE/attempt.XXXXXXXX")"
export TMP="$TMPDIR" TEMP="$TMPDIR" MAGICK_TEMPORARY_PATH="$TMPDIR"
# Keep closed scratch files safe between subprocesses. The descriptor stays
# with the foreground process; the hourly helper cleans abandoned attempts.
exec 9>"$TMPDIR/.active.lock"
flock -n 9
exec "$@"
