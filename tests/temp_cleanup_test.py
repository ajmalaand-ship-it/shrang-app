import fcntl
import importlib.util
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import time
import unittest
from unittest.mock import patch

sys.dont_write_bytecode = True
spec = importlib.util.spec_from_file_location('cleanup', Path(__file__).parents[1]/'scripts/cleanup-temp.py')
cleanup = importlib.util.module_from_spec(spec)
spec.loader.exec_module(cleanup)


class CleanupSafetyTests(unittest.TestCase):
    def setUp(self):
        self.folder = tempfile.TemporaryDirectory()
        self.root = Path(self.folder.name)

    def tearDown(self):
        self.folder.cleanup()

    def old(self, name, hours=7):
        path = self.root/name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_bytes(b'synthetic')
        os.utime(path, (time.time()-hours*3600,)*2)
        return path

    def test_dry_run_then_apply_frees_only_old_files_and_logs_allocated_bytes(self):
        old = self.old('stale.bin')
        young = self.old('young.bin', 5)
        self.assertEqual(1, cleanup.cleanup(self.root, 6)['eligible'])
        self.assertTrue(old.exists())
        result = cleanup.cleanup(self.root, 6, True)
        self.assertEqual(1, result['deleted'])
        self.assertGreater(result['freed_bytes'], 0)
        self.assertFalse(old.exists())
        self.assertTrue(young.exists())

    def test_twenty_four_hour_system_policy_retains_a_seven_hour_file(self):
        young = self.old('seven-hour.bin')
        old = self.old('twenty-five-hour.bin', 25)
        self.assertEqual(1, cleanup.cleanup(self.root, 24, True)['deleted'])
        self.assertTrue(young.exists())
        self.assertFalse(old.exists())

    def test_freed_bytes_count_only_the_last_hard_link(self):
        path = self.old('one.bin')
        blocks = path.stat().st_blocks * 512
        os.link(path, self.root/'two.bin')
        result = cleanup.cleanup(self.root, 6, True)
        self.assertEqual(2, result['deleted'])
        self.assertEqual(blocks, result['freed_bytes'])

    def test_lsof_and_fuser_protect_an_actually_open_old_file(self):
        path = self.old('open.bin')
        with path.open('rb'):
            self.assertEqual(0, cleanup.cleanup(self.root, 6, True)['deleted'])
        self.assertTrue(path.exists())
        self.assertEqual(1, cleanup.cleanup(self.root, 6, True)['deleted'])

    def test_live_lease_protects_closed_files_between_subprocesses(self):
        path = self.old('attempt/stale.bin')
        with (path.parent/'.active.lock').open('w') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX)
            self.assertEqual(0, cleanup.cleanup(self.root, 6, True)['deleted'])
            self.assertTrue(path.exists())
        self.assertEqual(1, cleanup.cleanup(self.root, 6, True)['deleted'])

    def test_final_unlink_rechecks_a_lease_acquired_after_candidate_scan(self):
        path = self.old('attempt/stale.bin')
        original = path.stat()
        with (path.parent/'.active.lock').open('w') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX)
            self.assertFalse(cleanup.unlink_checked(path, self.root, original))
            self.assertTrue(path.exists())

    def test_mysql_php_sessions_git_worktrees_secrets_and_exclusions_are_kept(self):
        paths = [self.old(name) for name in ['mysql-table', '#sql-temptable', 'ibtmp1', 'table.ibd', 'table.MYD', 'aria_log.1', 'sess_123', 'php-session', '.env',
                                           'credential.txt', 'password.txt', 'access-token.txt', 'api_key.txt', 'retained/artifact.bin', 'worktree/data.bin']]
        (self.root/'worktree/.git').write_text('synthetic')
        result = cleanup.cleanup(self.root, 6, True, exclusions=[str(self.root/'retained')])
        self.assertEqual(0, result['deleted'])
        self.assertTrue(all(path.exists() for path in paths))

    def test_symlinks_do_not_remove_an_outside_file(self):
        with tempfile.TemporaryDirectory() as outside:
            file = Path(outside)/'external.bin'
            file.write_bytes(b'synthetic')
            os.symlink(outside, self.root/'external')
            os.symlink(file, self.root/'linked.bin')
            self.assertEqual(0, cleanup.cleanup(self.root, 6, True)['deleted'])
            self.assertTrue(file.exists())

    def test_incomplete_open_file_snapshot_aborts_even_on_success(self):
        path = self.old('safe.bin')
        with patch.object(cleanup.subprocess, 'run', return_value=subprocess.CompletedProcess([], 0, '', 'warning')) as run:
            with self.assertRaisesRegex(RuntimeError, 'open_file_check_unavailable'):
                cleanup.cleanup(self.root, 6, True)
            self.assertNotIn('-e', run.call_args.args[0])
        self.assertTrue(path.exists())

    def test_failed_open_file_snapshot_aborts_before_deletion(self):
        path = self.old('safe.bin')
        with patch.object(cleanup.subprocess, 'run', return_value=subprocess.CompletedProcess([], 2, '', 'unavailable')):
            with self.assertRaises(RuntimeError):
                cleanup.cleanup(self.root, 6, True)
        self.assertTrue(path.exists())

    def test_fuser_recheck_keeps_a_file_opened_after_the_lsof_snapshot(self):
        path = self.old('late-open.bin')
        with patch.object(cleanup, 'busy_paths', return_value=set()), \
                patch.object(cleanup.subprocess, 'run', return_value=subprocess.CompletedProcess([], 0, '', '')):
            self.assertEqual(0, cleanup.cleanup(self.root, 6, True)['deleted'])
        self.assertTrue(path.exists())

    def test_root_tmp_pass_precedes_laravel_so_database_outage_cannot_block_it(self):
        service = (Path(__file__).parents[1]/'ops/tmp-full-02/shrang-temp-cleanup.service').read_text()
        starts = [line for line in service.splitlines() if line.startswith('ExecStart=')]
        self.assertIn('--system-tmp --apply', starts[0])
        self.assertIn('--application --apply', starts[1])

    def test_unprivileged_deletion_fails_closed_even_when_lsof_looks_clear(self):
        path = self.old('synthetic.bin')
        with patch.object(cleanup.os, 'geteuid', return_value=1000):
            with self.assertRaises(RuntimeError):
                cleanup.cleanup(self.root, 6, True)
        self.assertTrue(path.exists())

    def test_root_orchestrator_rejects_paths_outside_exact_scratch_allowlist(self):
        plan = json.dumps({'root': '/', 'runtime_root': '/home/shrang/.tmp/runtime', 'keys': [], 'hours': 6})
        with patch.object(cleanup.subprocess, 'run', return_value=subprocess.CompletedProcess([], 0, plan, '')):
            with self.assertRaises(RuntimeError):
                cleanup.application_cleanup(True)

    def test_root_orchestrator_runs_laravel_planning_as_shrang(self):
        plan = json.dumps({'root': '/home/shrang/laravel-app/storage/app/media/temp',
                           'runtime_root': '/home/shrang/.tmp/runtime', 'keys': [], 'hours': 6})
        with patch.object(cleanup.subprocess, 'run', return_value=subprocess.CompletedProcess([], 0, plan, '')) as run, \
                patch.object(cleanup.Path, 'is_dir', return_value=False):
            result = cleanup.application_cleanup(False)
        self.assertEqual(0, result['deleted'])
        self.assertEqual(['/usr/sbin/runuser', '-u', 'shrang', '--'], run.call_args.args[0][:4])
        self.assertIn('--plan', run.call_args.args[0])

    def test_scratch_timer_limits_roots_and_ignores_uploads(self):
        media = '/home/shrang/laravel-app/storage/app/media/temp'
        runtime = '/home/shrang/laravel-app/storage/app/runtime-temp'
        plan = json.dumps({'root': media, 'runtime_root': runtime, 'hours': 1,
                           'keys': ['uploads/source', 'covers/user', 'overlays/scratch']})
        with patch.object(cleanup.subprocess, 'run', return_value=subprocess.CompletedProcess([], 0, plan, '')), \
                patch.object(cleanup.Path, 'is_dir', return_value=True), \
                patch.object(cleanup.Path, 'glob', return_value=[]), \
                patch.object(cleanup, 'cleanup', return_value=dict(eligible=0, deleted=0, freed_bytes=0, skipped=0)) as clean:
            cleanup.application_cleanup(False, scratch=True)
        self.assertEqual([(media, 6, False, ['overlays/scratch']), (runtime, 6, False, [])],
                         [call.args for call in clean.call_args_list])

    def test_replaced_file_fails_the_inode_check(self):
        path = self.old('replace.bin')
        old = path.stat()
        path.unlink()
        path.write_bytes(b'new synthetic content')
        self.assertFalse(cleanup.unlink_checked(path, self.root, old))
        self.assertTrue(path.exists())

    def test_stdin_candidates_cannot_escape_root(self):
        self.old('kept.bin')
        result = cleanup.cleanup(self.root, 6, True, ['../outside.bin', '/absolute.bin'])
        self.assertEqual(0, result['deleted'])


class InstallerPreservationTests(unittest.TestCase):
    def test_five_account_configs_keep_other_values_and_use_home_idempotently(self):
        import tomllib
        spec = importlib.util.spec_from_file_location('installer', Path(__file__).parents[1]/'ops/tmp-full-02/configure-server.py')
        installer = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(installer)
        homes = ['/root', '/home/shrang', '/home/ajmalaand', '/home/shelf', '/home/personal']
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            def mapped(value): return root/str(value).lstrip('/')
            for home in homes:
                file = mapped(home)/'.codex/config.toml'
                file.parent.mkdir(parents=True)
                file.write_text('model = "synthetic"\n[shell_environment_policy]\ninherit = "core"\nset = { EXISTING = "keep", TMPDIR = "/tmp" }\n')
            with patch.object(installer, 'Path', side_effect=mapped), \
                    patch.object(installer.os, 'chown'), patch.object(installer.os, 'chmod'):
                installer.configure_accounts()
                once = {file: file.read_bytes() for file in root.rglob('*') if file.is_file()}
                installer.configure_accounts()
            self.assertTrue(all(file.read_bytes() == data for file, data in once.items()))
            for home in homes:
                data = tomllib.loads((mapped(home)/'.codex/config.toml').read_text())
                self.assertEqual('synthetic', data['model'])
                values = data['shell_environment_policy']['set']
                self.assertEqual('keep', values['EXISTING'])
                self.assertTrue(all(values[key].startswith('/home/') for key in ['TMPDIR', 'MAGICK_TEMPORARY_PATH', 'PIP_CACHE_DIR', 'CLAUDE_CODE_TMPDIR']))
                self.assertIn('TMP-FULL-02', (mapped(home)/'.codex/AGENTS.md').read_text())

    def test_fpm_and_env_edits_are_idempotent_and_preserve_unrelated_settings(self):
        spec = importlib.util.spec_from_file_location('installer', Path(__file__).parents[1]/'ops/tmp-full-02/configure-server.py')
        installer = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(installer)
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            def mapped(value):
                return root/str(value).lstrip('/')
            fpm = mapped('/var/cpanel/userdata/shrang/shrang.com.php-fpm.yaml')
            env = mapped('/home/shrang/laravel-app/.env')
            for file in [fpm, env]:
                file.parent.mkdir(parents=True, exist_ok=True)
            fpm.write_text('---\npm_max_children: 30\n')
            env.write_text('UNRELATED=synthetic\nTMPDIR=/tmp\n')
            with patch.object(installer, 'Path', side_effect=mapped):
                installer.configure_fpm(); installer.configure_laravel()
                once = fpm.read_text(), env.read_text()
                installer.configure_fpm(); installer.configure_laravel()
            self.assertEqual(once, (fpm.read_text(), env.read_text()))
            self.assertIn('pm_max_children: 30', fpm.read_text())
            self.assertIn('UNRELATED=synthetic', env.read_text())
            self.assertIn('TMPDIR=/home/shrang/.tmp/runtime', env.read_text())
            self.assertIn('env[MAGICK_TEMPORARY_PATH]', fpm.read_text())


if __name__ == '__main__':
    unittest.main()
