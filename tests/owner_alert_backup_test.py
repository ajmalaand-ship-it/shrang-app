import importlib.util
import sys
sys.dont_write_bytecode = True
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch, MagicMock
import io

spec = importlib.util.spec_from_file_location('monitor', Path(__file__).parents[1] / 'scripts/monitor-owner-alerts.py')
monitor = importlib.util.module_from_spec(spec)
spec.loader.exec_module(monitor)


class BackupSignalTests(unittest.TestCase):
    def check(self, content, expected, now=1789012800):
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder) / 'synthetic-backup.log'
            path.write_text(content)
            self.assertEqual(expected, monitor.backup_status(path, now))

    def test_latest_failure_overrides_previous_success(self):
        self.check('2026-09-10T01:00:00Z [PASS] synthetic\n2026-09-10T02:00:00Z [HIGH PRIORITY FAIL] SECRET\n', 'failed')

    def test_recovery_overrides_previous_failure(self):
        self.check('2026-09-10T01:00:00Z [HIGH PRIORITY FAIL] synthetic\n2026-09-10T02:00:00Z [PASS] synthetic\n', 'ok', 1789009200)

    def test_old_success_is_uncertain(self):
        self.check('2026-09-01T01:00:00Z [PASS] synthetic\n', 'unknown')

    def test_missing_or_malformed_log_is_uncertain(self):
        self.check('broken [PASS] value\n', 'unknown')
        self.assertEqual('unknown', monitor.backup_status(Path('/nonexistent/synthetic-backup.log'), 1))

    def test_bounded_tail_finds_failure(self):
        self.check('x' * 100000 + '\n2026-09-10T02:00:00Z [HIGH PRIORITY FAIL] synthetic\n', 'failed')


class WrapperTests(unittest.TestCase):
    def test_wrapper_passes_sanitized_signals_to_unprivileged_monitor(self):
        with tempfile.TemporaryDirectory() as folder:
            status = Path(folder) / 'status'
            worker = MagicMock()
            worker.wait.return_value = 0
            with patch.object(monitor, 'STATUS', status), patch.object(monitor, 'backup_status', return_value='failed'), \
                 patch.object(monitor, 'succeeds', side_effect=[False, True, True]), \
                 patch('builtins.open', return_value=io.StringIO()), patch.object(monitor.fcntl, 'flock'), \
                 patch.object(monitor.os, 'chown'), patch('grp.getgrnam', return_value=type('Group', (), {'gr_gid': 123})()), \
                 patch.object(monitor.subprocess, 'Popen', return_value=worker) as process, \
                 patch.object(monitor.sys, 'argv', ['monitor', '--report-only']):
                self.assertEqual(0, monitor.main())
            state = __import__('json').loads((status / 'status.json').read_text())
            self.assertEqual({'checked_at', 'worker', 'redis', 'backup', 'site'}, set(state))
            self.assertEqual('failed', state['backup'])
            self.assertFalse(state['worker'])
            args = process.call_args.args[0]
            self.assertEqual(['/usr/sbin/runuser', '-u', 'shrang', '--'], args[:4])
            self.assertEqual(['artisan', 'owner:monitor', '--report-only'], args[-3:])
            self.assertNotIn('shell', process.call_args.kwargs)

    def test_existing_overlap_exits_without_probing_or_dispatch(self):
        with patch('builtins.open', return_value=io.StringIO()), \
             patch.object(monitor.fcntl, 'flock', side_effect=BlockingIOError()), \
             patch.object(monitor, 'succeeds') as probe:
            self.assertEqual(0, monitor.main())
            probe.assert_not_called()


if __name__ == '__main__':
    unittest.main()
