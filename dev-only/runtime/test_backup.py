"""Verify rotation safety without Docker, credentials or application data."""
from subprocess import CompletedProcess
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

import local


class RestartTests(unittest.TestCase):
    def test_stopped_container_being_removed(self):
        stopped = CompletedProcess([], 0, '[{"State":{"Running":false}}]')
        removed = CompletedProcess([], 1)
        with patch.object(local.subprocess, "run", side_effect=[stopped, removed]), \
             patch.object(local.time, "sleep") as sleep:
            local.wait_for_php_removal()
            sleep.assert_called_once()

    def test_running_server_blocks_reset(self):
        active = CompletedProcess([], 0, '[{"State":{"Running":true}}]')
        with patch.object(local.subprocess, "run", return_value=active):
            with self.assertRaisesRegex(RuntimeError, "already running"):
                local.prepare()


class BackupTests(unittest.TestCase):
    def test_failed_restore_preserves_last_verified_dump(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            saved = root / 'backups' / 'synthetic.sql'
            saved.parent.mkdir()
            saved.write_text('verified')
            tables = 'Tables\n' + '\n'.join('t' + str(i) for i in range(12))
            calls = [tables] + ['table 123'] * 12 + ['', 'table 456']
            with patch.object(local, 'RUN', root), patch.object(local, 'sql', side_effect=calls), \
                 patch.object(local, 'docker'), patch.object(local, 'reset'):
                with self.assertRaisesRegex(RuntimeError, 'checksum mismatch'):
                    local.backup_check()
            self.assertEqual(saved.read_text(), 'verified')

    def test_missing_checksum_rejected_before_dump(self):
        tables = 'Tables\n' + '\n'.join('t' + str(i) for i in range(12))
        with tempfile.TemporaryDirectory() as directory, patch.object(local, 'RUN', Path(directory)), \
             patch.object(local, 'sql', side_effect=[tables] + ['table NULL'] * 12), \
             patch.object(local, 'docker') as docker:
            with self.assertRaisesRegex(RuntimeError, 'Missing source checksum'):
                local.backup_check()
            docker.assert_not_called()


if __name__ == '__main__':
    unittest.main()
