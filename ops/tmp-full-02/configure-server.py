#!/usr/bin/env python3.12
"""Owner-run settings installer. Exact known paths; unrelated values preserved.

Run only through install.sh, after its private backups. Never print file values.
"""
import json
import os
from pathlib import Path
import re
import tomllib


def marked(file, title, block):
    original = file.read_text() if file.exists() else ''
    start, end = '# BEGIN '+title, '# END '+title
    original = re.sub(re.escape(start)+r'.*?'+re.escape(end)+r'\n?', '', original, flags=re.S)
    file.write_text(original.rstrip()+'\n'+start+'\n'+block.rstrip()+'\n'+end+'\n')


def configure_fpm():
    # Cpanel::PHPFPM::_process_pool_parms supports custom hash entries with
    # explicit name/value. This survives a cPanel regeneration of the pool.
    file = Path('/var/cpanel/userdata/shrang/shrang.com.php-fpm.yaml')
    if not file.is_file():
        raise RuntimeError('Expected Shrang cPanel FPM userdata missing')
    values = {'env[TMPDIR]': '/home/shrang/.tmp/runtime',
              'env[TMP]': '/home/shrang/.tmp/runtime',
              'env[TEMP]': '/home/shrang/.tmp/runtime',
              'env[MAGICK_TEMPORARY_PATH]': '/home/shrang/.tmp/runtime',
              'env[PIP_CACHE_DIR]': '/home/shrang/.cache/pip',
              'php_admin_value[sys_temp_dir]': '/home/shrang/.tmp/runtime',
              'php_admin_value[upload_tmp_dir]': '/home/shrang/.tmp/runtime'}
    block = ''
    for index, (name, value) in enumerate(values.items()):
        block += 'shrang_temp_full_02_'+str(index)+':\n  name: '+json.dumps(name)+'\n  value: '+json.dumps(value)+'\n'
    marked(file, 'TMP-FULL-02', block)


def configure_accounts():
    for account in ['root', 'shrang', 'ajmalaand', 'shelf', 'personal']:
        import pwd
        user = pwd.getpwnam(account)
        home = Path(user.pw_dir)
        temp = '/home/.agent-tmp' if account == 'root' else '/home/'+account+'/.tmp'
        if account == 'shrang':
            temp += '/runtime'
        cache = '/home/.agent-cache/root/pip' if account == 'root' else '/home/'+account+'/.cache/pip'
        claude = '/home/.agent-tmp/claude-root' if account == 'root' else '/home/'+account+'/.tmp/claude'
        values = {'TMPDIR': temp, 'TMP': temp, 'TEMP': temp, 'MAGICK_TEMPORARY_PATH': temp,
                  'PIP_CACHE_DIR': cache, 'CLAUDE_CODE_TMPDIR': claude}
        if account != 'root':
            for folder in [home/'.tmp', home/'.cache']:
                folder.mkdir(mode=0o700, exist_ok=True)
                os.chown(folder, user.pw_uid, user.pw_gid)
                os.chmod(folder, 0o700)
        for folder in [temp, cache, claude]:
            path = Path(folder)
            path.mkdir(mode=0o700, parents=True, exist_ok=True)
            # Keep the pre-existing shared root TMPDIR at 1777.
            if folder != '/home/.agent-tmp':
                os.chown(path, user.pw_uid, user.pw_gid)
                os.chmod(path, 0o700)
        codex = home/'.codex/config.toml'
        if codex.exists():
            text = codex.read_text()
            settings = tomllib.loads(text)
            policy = settings.get('shell_environment_policy', {})
            env = dict(policy.get('set', {})); env.update(values)
            assignment = 'set = { '+', '.join(json.dumps(k)+' = '+json.dumps(str(v)) for k, v in env.items())+' }'
            section = re.search(r'(?ms)^\[shell_environment_policy\]\s*\n(.*?)(?=^\[|\Z)', text)
            if section:
                body = section.group(1)
                if 'set' in policy:
                    body, count = re.subn(r'(?m)^set\s*=\s*\{[^\n]*\}\s*$', assignment, body)
                    if count != 1:
                        raise RuntimeError('Unexpected Codex environment layout; preserve config and stop')
                else:
                    body += '\n'+assignment+'\n'
                text = text[:section.start(1)]+body+text[section.end(1):]
            else:
                if 'set' in policy:
                    raise RuntimeError('Unexpected Codex set subtable; preserve config and stop')
                text += '\n[shell_environment_policy]\n'+assignment+'\n'
            tomllib.loads(text)
            codex.write_text(text)
        else:
            codex.parent.mkdir(mode=0o700, exist_ok=True)
            codex.write_text('[shell_environment_policy]\nset = { '+', '.join(json.dumps(k)+' = '+json.dumps(v) for k, v in values.items())+' }\n')
        os.chown(codex.parent, user.pw_uid, user.pw_gid)
        os.chown(codex, user.pw_uid, user.pw_gid)
        os.chmod(codex, 0o600)
        settings_file = home/'.claude/settings.json'
        settings_file.parent.mkdir(mode=0o700, exist_ok=True)
        settings = json.loads(settings_file.read_text()) if settings_file.exists() else {}
        settings.setdefault('env', {}).update(values)
        settings_file.write_text(json.dumps(settings, indent=2)+'\n')
        os.chown(settings_file.parent, user.pw_uid, user.pw_gid)
        os.chown(settings_file, user.pw_uid, user.pw_gid)
        os.chmod(settings_file, 0o600)
        instruction = ('Use the configured TMPDIR under /home for builds, rendering, models, browser profiles and experiments.\n'
                       'Never hardcode /tmp for heavy artifacts or override TMPDIR with /tmp.\n'
                       'Keep durable reports and experiment results outside scratch directories.\n')
        for file in [home/'.codex/AGENTS.md', home/'.claude/CLAUDE.md']:
            marked(file, 'TMP-FULL-02', instruction)
            os.chown(file, user.pw_uid, user.pw_gid)
            os.chmod(file, 0o600)
        if account == 'shrang':
            path = home/'.tmp/experiments'
            path.mkdir(mode=0o700, exist_ok=True)
            os.chown(path, user.pw_uid, user.pw_gid)


def configure_laravel():
    file = Path('/home/shrang/laravel-app/.env')
    text = file.read_text()
    values = {'SHRANG_RUNTIME_TEMP': '/home/shrang/.tmp/runtime', 'SHRANG_TEMP_MIN_FREE_BYTES': '1073741824',
              'SHRANG_TEMP_SYSTEM_TIMER': 'true', 'TMPDIR': '/home/shrang/.tmp/runtime',
              'TMP': '/home/shrang/.tmp/runtime', 'TEMP': '/home/shrang/.tmp/runtime',
              'MAGICK_TEMPORARY_PATH': '/home/shrang/.tmp/runtime', 'PIP_CACHE_DIR': '/home/shrang/.cache/pip'}
    for key, value in values.items():
        pattern = r'(?m)^'+key+r'=.*$'
        if re.search(pattern, text):
            text = re.sub(pattern, key+'='+value, text)
        else:
            text = text.rstrip()+'\n'+key+'='+value+'\n'
    file.write_text(text)


def configure_scheduler():
    # Only Shrang's existing scheduler command gets environment defaults.
    file = Path('/var/spool/cron/root')
    text = file.read_text()
    command = '/usr/sbin/runuser -u shrang -- /opt/cpanel/ea-php83/root/usr/bin/php /home/shrang/laravel-app/artisan schedule:run'
    env = 'env TMPDIR=/home/shrang/.tmp/runtime TMP=/home/shrang/.tmp/runtime TEMP=/home/shrang/.tmp/runtime MAGICK_TEMPORARY_PATH=/home/shrang/.tmp/runtime PIP_CACHE_DIR=/home/shrang/.cache/pip '
    new = '/usr/sbin/runuser -u shrang -- '+env+'/opt/cpanel/ea-php83/root/usr/bin/php /home/shrang/laravel-app/artisan schedule:run'
    if command not in text and new not in text:
        raise RuntimeError('Expected Shrang scheduler command missing; stop without guessing')
    if command in text:
        file.write_text(text.replace(command, new))


if __name__ == '__main__':
    if os.geteuid() != 0:
        raise SystemExit('Root is required; run the owner command block.')
    configure_fpm()
    configure_accounts()
    configure_laravel()
    configure_scheduler()
    print('Configured only named temp settings; unrelated values preserved.')
