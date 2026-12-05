#!/usr/bin/env bash
# One isolated product gate. Never loads production caches or connects to MySQL.
set -euo pipefail
umask 077
SMOKE_ROOT="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$SMOKE_ROOT"
if [[ -x /opt/cpanel/ea-php85/root/usr/bin/php ]]; then
    SMOKE_PHP=/opt/cpanel/ea-php85/root/usr/bin/php
else
    SMOKE_PHP="$(command -v php)"
fi
for SMOKE_COMMAND in python flock /usr/bin/ffmpeg /usr/bin/convert; do
    if ! command -v "$SMOKE_COMMAND" >/dev/null 2>&1; then
        echo "FAIL prerequisite: $SMOKE_COMMAND"
        exit 1
    fi
done
SMOKE_DIRECTORY="$SMOKE_ROOT/storage/framework/testing/smoke"
mkdir -p "$SMOKE_DIRECTORY"
# Serialize runs so cleanup cannot remove another run's scratch or evidence.
exec {SMOKE_LOCK}<"$SMOKE_DIRECTORY"
flock -x "$SMOKE_LOCK"
SMOKE_EVIDENCE="$(mktemp -d "$SMOKE_DIRECTORY/core.XXXXXX")"
for SMOKE_OLD in "$SMOKE_DIRECTORY"/core.??????; do
    [[ "$SMOKE_OLD" != "$SMOKE_EVIDENCE" && -d "$SMOKE_OLD" && ! -L "$SMOKE_OLD" ]] || continue
    if [[ -n "$(find "$SMOKE_OLD" -xdev \( -name '.env*' -o -name .claude \) -print -quit)" ]]; then
        printf 'Protected smoke evidence retained: %s\n' "$SMOKE_OLD"
        continue
    fi
    rm -rf --one-file-system -- "$SMOKE_OLD"
done
export TMPDIR="$SMOKE_EVIDENCE" TMP="$SMOKE_EVIDENCE" TEMP="$SMOKE_EVIDENCE" MAGICK_TEMPORARY_PATH="$SMOKE_EVIDENCE"
export SHRANG_RUNTIME_TEMP="$SMOKE_EVIDENCE/runtime"
export APP_ENV=testing SHRANG_TEST_ENVIRONMENT=isolated
export DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL=''
export APP_CONFIG_CACHE=/home/.agent-tmp/shrang-phpunit-config-cache-disabled.php
export APP_ROUTES_CACHE=/home/.agent-tmp/shrang-phpunit-routes-cache-disabled.php
export LOG_CHANNEL=null CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=array
export SHRANG_CORE_SMOKE_BROWSER=1 SHRANG_CORE_SMOKE_LOG="$SMOKE_EVIDENCE/browser.log"
export SHRANG_PASSWORD_REMINDER_HTML="$SMOKE_EVIDENCE/password-reminder.html"
export SHRANG_LANGUAGE_LAYOUT_HTML="$SMOKE_EVIDENCE/create-language.html"
unset SHRANG_CORE_SMOKE_FAIL_FAST SHRANG_UPDATE_MUSIC_PROMPT_BASELINE
SMOKE_EXIT=0
"$SMOKE_PHP" vendor/bin/phpunit tests/Feature/CoreSmokeTest.php tests/Feature/PricingTest.php tests/Feature/Auth/GoogleOwnerFlowTest.php tests/Feature/Auth/GooglePasswordHelpTest.php tests/Feature/WelcomeLanguagePolishTest.php tests/Feature/StableMusicPromptBaselineTest.php --log-junit "$SMOKE_EVIDENCE/php.xml" > "$SMOKE_EVIDENCE/php.log" 2>&1 || SMOKE_EXIT=$?
if [[ -f "$SMOKE_EVIDENCE/browser.log" ]]; then
    # Print only itemized results, never page bodies, URLs, secrets or exception traces.
    python - "$SMOKE_EVIDENCE/browser.log" <<'PY'
import sys
for line in open(sys.argv[1]):
    if line.startswith(('PASS ', 'FAIL ')):
        print(line.rstrip())
PY
else
    echo 'FAIL browser smoke: runner did not complete startup'
    SMOKE_EXIT=1
fi
python tests/Frontend/GooglePasswordReminder.test.py "$SHRANG_PASSWORD_REMINDER_HTML" "$SMOKE_EVIDENCE" || SMOKE_EXIT=$?
python tests/Frontend/CreateLanguageLayout.test.py "$SHRANG_LANGUAGE_LAYOUT_HTML" "$SMOKE_EVIDENCE" || SMOKE_EXIT=$?
python - "$SMOKE_EVIDENCE/php.log" "$SMOKE_EVIDENCE/php.xml" <<'PY' || SMOKE_EXIT=1
import json,sys,xml.etree.ElementTree as ET
try:
    root=ET.parse(sys.argv[2]).getroot()
    cases=list(root.iter('testcase'))
    passed=bool(cases) and not any(list(root.iter(tag)) for tag in ['failure','error','skipped'])
    assertions=sum(int(case.get('assertions','0')) for case in cases)
except Exception:
    root=None; passed=False; assertions=0
if passed:
    print('PASS PHP: login/logout; product pages; Account persistence; Admin authorization/routes')
    print('PASS PHP: normal generation/billing workers with fake AI; fake checkout only; zero paid orders/external HTTP')
    print('PASS PHP: approved action pricing; length-based regeneration; frozen reservations; deletion-safe daily reel cap; pricing audits; live package math; new signup bonus and unchanged existing balances')
    print('PASS PHP: Google verified ID token to Create with 20 credits; false/missing claim code step; existing-email code before linking; optional password setup and Forgot password')
    print('PASS PHP: Google-linked login guidance; generic normal/unknown errors; original login throttle; first-password reset; first-ready-song reminder; durable owner-only dismissal and Account reminder')
    print('PASS PHP: eligible-only welcome bonus promise/live setting; blocked inbox neutral email; shared 13 generation languages; approved blocked message; LTR language-row markup with native auto direction')
    print(f"PASS PHP assertions: {assertions}")
else:
    print('FAIL PHP smoke: assertions, test safety, schema or browser flow failed')
    if root is not None:
        for tag in ['failure','error']:
            for node in root.iter(tag):
                print('FAIL PHP diagnostic: '+(node.get('type') or tag))
    sys.exit(1)
PY
if [[ "$SMOKE_EXIT" -eq 0 ]]; then
    echo 'PASS CORE SMOKE — 390/1440; isolated SQLite :memory:; no production writes, paid AI or real payment'
else
    echo 'FAIL CORE SMOKE — do not report this change ready'
fi
printf 'Private smoke evidence: %s\n' "$SMOKE_EVIDENCE"
exit "$SMOKE_EXIT"
