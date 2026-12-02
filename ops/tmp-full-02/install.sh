#!/usr/bin/env bash
# Owner-run activation. This is not run by the assistant.
set -euo pipefail
umask 077
[[ "$(id -u)" -eq 0 ]] || { echo 'Run this activation as root.' >&2; exit 1; }
cd /home/shrang/laravel-app
for TMP02_REQUIRED in /usr/bin/python3.12 /usr/bin/lsof /usr/sbin/fuser /usr/local/cpanel/scripts/php_fpm_config; do
    [[ -x "$TMP02_REQUIRED" ]] || { echo 'Required server tool missing; stop.' >&2; exit 1; }
done
command -v rg >/dev/null || { echo 'ripgrep is required; stop.' >&2; exit 1; }
# Root must execute only the reviewed checkout; no provider, migration or test job.
/usr/bin/python3.12 - <<'PY'
import json,tomllib,re
from pathlib import Path
import pwd
for account in ['root','shrang','ajmalaand','shelf','personal']:
    home=Path(pwd.getpwnam(account).pw_dir)
    for name in ['.tmp','.cache','.cache/pip','.codex','.codex/config.toml','.codex/AGENTS.md','.claude','.claude/settings.json','.claude/CLAUDE.md']:
        if (home/name).is_symlink():
            raise SystemExit('Unexpected symlink in an account temp/config path; no settings changed.')
    p=home/'.codex/config.toml'
    if p.exists():
        text=p.read_text();d=tomllib.loads(text)
        if d.get('shell_environment_policy',{}).get('set') is not None:
            section=re.search(r'(?ms)^\[shell_environment_policy\]\s*\n(.*?)(?=^\[|\Z)',text)
            if not section or not re.search(r'(?m)^set\s*=\s*\{[^\n]*\}\s*$',section.group(1)):
                raise SystemExit('Unexpected Codex config layout; no settings changed. Review before continuing.')
    p=home/'.claude/settings.json'
    if p.exists():
        d=json.loads(p.read_text())
        if not isinstance(d,dict) or not isinstance(d.get('env',{}),dict):
            raise SystemExit('Unexpected Claude config layout; no settings changed.')
p=Path('/var/spool/cron/root')
if '/home/shrang/laravel-app/artisan schedule:run' not in p.read_text():
    raise SystemExit('Expected scheduler missing; no settings changed.')
PY
TMP02_BACKUP="/home/shrang/worktree-evidence/TMP-FULL-02-server-$(date -u +%Y%m%dT%H%M%SZ)"
install -d -m 0700 "$TMP02_BACKUP"
/usr/bin/python3.12 - "$TMP02_BACKUP" <<'PY'
from pathlib import Path
import shutil,sys,pwd,json
root=Path(sys.argv[1]);paths=[Path('/home/shrang/laravel-app/.env'),Path('/var/spool/cron/root'),Path('/var/cpanel/userdata/shrang/shrang.com.php-fpm.yaml'),Path('/opt/cpanel/ea-php85/root/etc/php-fpm.d/shrang.com.conf'),Path('/usr/local/sbin/shrang-owner-alerts'),Path('/etc/profile.d/shrang-temp.sh'),Path('/usr/local/libexec/shrang-temp-cleanup'),Path('/etc/systemd/system/shrang-temp-cleanup.service'),Path('/etc/systemd/system/shrang-temp-cleanup.timer'),Path('/etc/systemd/system/shrang-temp-cleanup.path')]
for unit in ['shrang-worker','shrang-cover-worker']:paths.append(Path('/etc/systemd/system/'+unit+'.service.d/temp.conf'))
for account in ['root','shrang','ajmalaand','shelf','personal']:
 home=Path(pwd.getpwnam(account).pw_dir)
 paths += [home/'.codex/config.toml',home/'.claude/settings.json',home/'.codex/AGENTS.md',home/'.claude/CLAUDE.md']
manifest={}
for p in paths:
 manifest[str(p)]={'existed':p.exists()}
 if p.exists():
  target=root/str(p).lstrip('/');target.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,target)
(root/'manifest.json').write_text(json.dumps(manifest,indent=2))
PY
/usr/bin/python3.12 ops/tmp-full-02/configure-server.py
install -m 0644 ops/tmp-full-02/account-temp.sh /etc/profile.d/shrang-temp.sh
for TMP02_UNIT in shrang-worker shrang-cover-worker; do
    install -d -m 0755 "/etc/systemd/system/$TMP02_UNIT.service.d"
    install -m 0644 ops/tmp-full-02/worker-temp.conf "/etc/systemd/system/$TMP02_UNIT.service.d/temp.conf"
done
install -d -m 0755 /usr/local/libexec
install -o root -g root -m 0750 scripts/cleanup-temp.py /usr/local/libexec/shrang-temp-cleanup
install -o root -g root -m 0750 scripts/monitor-owner-alerts.py /usr/local/sbin/shrang-owner-alerts
install -m 0644 ops/tmp-full-02/shrang-temp-cleanup.service /etc/systemd/system/shrang-temp-cleanup.service
install -m 0644 ops/tmp-full-02/shrang-temp-cleanup.timer /etc/systemd/system/shrang-temp-cleanup.timer
install -m 0644 ops/tmp-full-02/shrang-temp-cleanup.path /etc/systemd/system/shrang-temp-cleanup.path
if [[ ! -e /home/shrang/.tmp/runtime/.cleanup-request ]]; then
    /usr/sbin/runuser -u shrang -- /usr/bin/python3 -c "from pathlib import Path; Path('/home/shrang/.tmp/runtime/.cleanup-request').write_text('pending\n')"
fi
# cPanel regeneration preserves the new env/sys_temp_dir/upload_tmp_dir YAML
# settings; its documented rebuild also rebuilds/restarts Apache.
/usr/local/cpanel/scripts/php_fpm_config --rebuild --domain=shrang.com
/opt/cpanel/ea-php85/root/usr/sbin/php-fpm --test
systemctl reload ea-php85-php-fpm
/usr/sbin/runuser -u shrang -- env TMPDIR=/home/shrang/.tmp/runtime /opt/cpanel/ea-php85/root/usr/bin/php artisan config:cache
systemctl daemon-reload
systemd-analyze verify /etc/systemd/system/shrang-temp-cleanup.service /etc/systemd/system/shrang-temp-cleanup.timer /etc/systemd/system/shrang-temp-cleanup.path
systemctl enable --now shrang-temp-cleanup.timer shrang-temp-cleanup.path
# Graceful: workers finish their current jobs before Supervisor/systemd restarts
# them with the drop-ins. Never systemctl restart/kill an active generation.
/usr/sbin/runuser -u shrang -- /opt/cpanel/ea-php83/root/usr/bin/php /home/shrang/laravel-app/artisan queue:restart
/usr/bin/python3 /usr/local/libexec/shrang-temp-cleanup --system-tmp
/usr/bin/python3 /usr/local/libexec/shrang-temp-cleanup --application
systemctl list-timers --no-pager shrang-temp-cleanup.timer
echo 'Activation completed; relaunch existing Codex/Claude sessions to pick up their new environment.'
echo 'Use bash /home/shrang/laravel-app/scripts/experiment-run.sh for all future experiments.'
echo 'Review dry-run cleanup results and next hourly service log with journalctl -u shrang-temp-cleanup.service.'
