# TMP-FULL-02: extend the existing account temp defaults; do not use /tmp for builds.
case "$(id -un)" in
    root)
        export TMPDIR=/home/.agent-tmp
        export PIP_CACHE_DIR=/home/.agent-cache/root/pip
        export CLAUDE_CODE_TMPDIR=/home/.agent-tmp/claude-root
        ;;
    shrang)
        export TMPDIR=/home/shrang/.tmp/runtime
        export PIP_CACHE_DIR=/home/shrang/.cache/pip
        export CLAUDE_CODE_TMPDIR=/home/shrang/.tmp/claude
        ;;
    ajmalaand|shelf|personal)
        export TMPDIR="/home/$(id -un)/.tmp"
        export PIP_CACHE_DIR="/home/$(id -un)/.cache/pip"
        export CLAUDE_CODE_TMPDIR="$TMPDIR/claude"
        ;;
esac
if [ -n "${TMPDIR:-}" ]; then
    export TMP="$TMPDIR" TEMP="$TMPDIR" MAGICK_TEMPORARY_PATH="$TMPDIR"
fi
