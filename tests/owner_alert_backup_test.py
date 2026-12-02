import importlib.util
import sys
sys.dont_write_bytecode = True
from pathlib import Path
import tempfile
import os
import time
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


class DiskSignalTests(unittest.TestCase):
    def test_home_temp_directories_remain_in_the_existing_observer(self):
        for path in ['/home/shrang/.tmp', '/home/shrang/.tmp/runtime', '/home/.agent-tmp',
                     '/home/ajmalaand/.tmp', '/home/shelf/.tmp', '/home/personal/.tmp', '/home/shrang/.cache/pip']:
            self.assertIn(path, monitor.DISKS)

    def space(self, used_percent):
        # 1000 blocks of 4096 bytes, none reserved, so df-style percent equals used blocks / 10.
        return type('Space', (), {'f_blocks': 1000, 'f_bfree': 1000 - used_percent * 10, 'f_bavail': 1000 - used_percent * 10, 'f_frsize': 4096})()

    def tree(self, folder):
        root = Path(folder)
        for name, blocks in [('small.bin', 1), ('medium.bin', 8), ('large.bin', 32), ('tiny.bin', 0), ('other.bin', 4), ('sixth.bin', 2)]:
            (root / name).write_bytes(b'x' * 4096 * blocks)
        (root / 'folder' / 'nested').mkdir(parents=True)
        (root / 'folder' / 'nested' / 'deep.bin').write_bytes(b'x' * 4096 * 64)
        (root / 'folder' / 'second.bin').write_bytes(b'x' * 4096 * 16)
        return root

    def test_below_warning_level_lists_nothing(self):
        with patch.object(monitor, 'DISKS', ('/synthetic',)), patch.object(monitor.os, 'statvfs', return_value=self.space(79)), \
             patch.object(monitor, 'largest_items') as scan:
            self.assertEqual([{'mount': '/synthetic', 'percent': 79, 'used': 790 * 4096, 'size': 1000 * 4096}], monitor.disk_states(100))
            scan.assert_not_called()

    def test_percent_rounds_up_like_df_and_excludes_reserved_blocks(self):
        space = type('Space', (), {'f_blocks': 1000, 'f_bfree': 250, 'f_bavail': 199, 'f_frsize': 4096})()
        with patch.object(monitor, 'DISKS', ('/synthetic',)), patch.object(monitor.os, 'statvfs', return_value=space), \
             patch.object(monitor, 'largest_items', return_value=([], True)):
            self.assertEqual(80, monitor.disk_states(100)[0]['percent'])

    def test_warning_level_lists_five_largest_items_with_owner_without_opening_files(self):
        with tempfile.TemporaryDirectory() as folder:
            root = self.tree(folder)
            outside = tempfile.mkdtemp(dir=Path(folder).parent)
            try:
                (Path(outside) / 'outside.bin').write_bytes(b'x' * 4096 * 512)
                os.symlink(outside, root / 'link-to-outside')
                refuse = AssertionError('file contents must never be opened')
                with patch.object(monitor, 'DISKS', (str(root),)), patch.object(monitor.os, 'statvfs', return_value=self.space(80)), \
                     patch('builtins.open', side_effect=refuse), patch('io.open', side_effect=refuse), patch.object(monitor.os, 'open', side_effect=refuse):
                    state = monitor.disk_states(100)[0]
            finally:
                (Path(outside) / 'outside.bin').unlink()
                os.rmdir(outside)
        self.assertEqual(80, state['percent'])
        self.assertTrue(state['complete'])
        self.assertEqual(100, state['scanned_at'])
        self.assertEqual(['folder', 'large.bin', 'medium.bin', 'other.bin', 'sixth.bin'], [Path(item['path']).name for item in state['items']])
        self.assertGreaterEqual(state['items'][0]['bytes'], 80 * 4096)
        self.assertLess(state['items'][0]['bytes'], 512 * 4096)
        self.assertEqual(monitor.owner(os.getuid()), state['items'][0]['owner'])
        self.assertEqual({'path', 'bytes', 'owner'}, set(state['items'][0]))

    def test_time_limit_stops_the_listing_and_marks_it_incomplete(self):
        with tempfile.TemporaryDirectory() as folder:
            root = self.tree(folder)
            items, complete = monitor.largest_items(str(root), time.monotonic() - 1)
        self.assertFalse(complete)
        self.assertLessEqual(len(items), 5)
        self.assertFalse(any(item['bytes'] >= 64 * 4096 for item in items))

    def test_recent_listing_is_reused_and_old_listing_is_replaced(self):
        earlier = [{'mount': '/synthetic', 'percent': 85, 'items': [{'path': '/synthetic/kept', 'bytes': 9, 'owner': 'root'}], 'complete': True, 'scanned_at': 1000}]
        with patch.object(monitor, 'DISKS', ('/synthetic',)), patch.object(monitor.os, 'statvfs', return_value=self.space(91)), \
             patch.object(monitor, 'largest_items', return_value=([], True)) as scan:
            state = monitor.disk_states(1000 + 3599, earlier)[0]
            scan.assert_not_called()
            self.assertEqual(91, state['percent'])
            self.assertEqual('/synthetic/kept', state['items'][0]['path'])
            self.assertEqual(1000, state['scanned_at'])
            self.assertEqual([], monitor.disk_states(1000 + 3600, earlier)[0]['items'])
            scan.assert_called_once()

    def test_names_are_cleaned_before_they_are_reported(self):
        self.assertEqual('report [redacted] copy', monitor.clean('report private.user@example.test copy'))
        self.assertEqual('[redacted]', monitor.clean('report-private.user@example.test.txt'))
        self.assertEqual('line?break?tab', monitor.clean('line\nbreak\ttab'))
        self.assertEqual('key.[redacted]', monitor.clean('key.' + 'A1b2' * 10))
        self.assertEqual('systemd-private-[redacted]-mariadb.service', monitor.clean('systemd-private-' + '0a1b' * 8 + '-mariadb.service'))
        self.assertEqual('commandlinetools-linux-11076708_latest.zip', monitor.clean('commandlinetools-linux-11076708_latest.zip'))
        self.assertEqual('bad?byte', monitor.clean(os.fsdecode(b'bad\xffbyte')))
        self.assertEqual(monitor.NAME_LIMIT, len(monitor.clean('long name ' * 40)))
        with tempfile.TemporaryDirectory() as folder:
            (Path(folder) / 'someone@example.test').write_bytes(b'x')
            items, _ = monitor.largest_items(folder, time.monotonic() + 30)
        self.assertEqual([str(Path(folder) / '[redacted]')], [item['path'] for item in items])

    def test_unreadable_disk_is_left_to_the_application_check(self):
        with patch.object(monitor, 'DISKS', ('/synthetic',)), patch.object(monitor.os, 'statvfs', side_effect=OSError()):
            self.assertEqual([], monitor.disk_states(100))


class WrapperTests(unittest.TestCase):
    def test_wrapper_passes_sanitized_signals_to_unprivileged_monitor(self):
        with tempfile.TemporaryDirectory() as folder:
            status = Path(folder) / 'status'
            worker = MagicMock()
            worker.wait.return_value = 0
            with patch.object(monitor, 'STATUS', status), patch.object(monitor, 'backup_status', return_value='failed'), \
                 patch.object(monitor, 'succeeds', side_effect=[False, True, True]), \
                 patch.object(monitor, 'disk_states', return_value=[{'mount': '/tmp', 'percent': 22, 'used': 1, 'size': 5}]), \
                 patch('builtins.open', return_value=io.StringIO()), patch.object(monitor.fcntl, 'flock'), \
                 patch.object(monitor.os, 'chown'), patch('grp.getgrnam', return_value=type('Group', (), {'gr_gid': 123})()), \
                 patch.object(monitor.subprocess, 'Popen', return_value=worker) as process, \
                 patch.object(monitor.sys, 'argv', ['monitor', '--report-only']):
                self.assertEqual(0, monitor.main())
            state = __import__('json').loads((status / 'status.json').read_text())
            self.assertEqual({'checked_at', 'worker', 'redis', 'backup', 'site', 'disks'}, set(state))
            self.assertEqual([{'mount': '/tmp', 'percent': 22, 'used': 1, 'size': 5}], state['disks'])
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
