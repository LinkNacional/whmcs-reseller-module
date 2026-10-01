import json
import subprocess
import tempfile
import unittest
from pathlib import Path

SCRIPT = Path(__file__).resolve().parents[1] / 'scripts' / 'install-version-json.py'


class InstallVersionTests(unittest.TestCase):
    def run_install(self, directory, version, changes):
        incoming = directory / ('incoming-' + version + '.json')
        incoming.write_text(json.dumps({'version': version, 'changes': changes}), encoding='utf-8')
        result = subprocess.run(['python3', str(SCRIPT), str(incoming), str(directory / 'whmcs-reseller-module.json')], capture_output=True, text=True)
        return result

    def test_updates_and_reads_back_target(self):
        with tempfile.TemporaryDirectory() as path:
            directory = Path(path)
            result = self.run_install(directory, '6.9', ['New change'])
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertEqual(json.loads((directory / 'whmcs-reseller-module.json').read_text()), {'version': '6.9', 'changes': ['New change']})

    def test_older_release_cannot_replace_latest(self):
        with tempfile.TemporaryDirectory() as path:
            directory = Path(path)
            self.assertEqual(self.run_install(directory, '7.0', ['Newer']).returncode, 0)
            self.assertEqual(self.run_install(directory, '6.9', ['Older']).returncode, 0)
            self.assertEqual(json.loads((directory / 'whmcs-reseller-module.json').read_text())['version'], '7.0')

    def test_equal_version_different_content_is_rejected(self):
        with tempfile.TemporaryDirectory() as path:
            directory = Path(path)
            self.assertEqual(self.run_install(directory, '6.9', ['Original']).returncode, 0)
            self.assertNotEqual(self.run_install(directory, '6.9', ['Altered']).returncode, 0)
            self.assertEqual(json.loads((directory / 'whmcs-reseller-module.json').read_text())['changes'], ['Original'])

    def test_parallel_out_of_order_installs_keep_newest(self):
        with tempfile.TemporaryDirectory() as path:
            directory = Path(path)
            candidates = []
            for version in ('6.9', '7.0'):
                incoming = directory / ('incoming-' + version + '.json')
                incoming.write_text(json.dumps({'version': version, 'changes': [version]}))
                candidates.append(subprocess.Popen(['python3', str(SCRIPT), str(incoming), str(directory / 'whmcs-reseller-module.json')], stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True))
            for process in candidates:
                _, stderr = process.communicate(timeout=10)
                self.assertEqual(process.returncode, 0, stderr)
            self.assertEqual(json.loads((directory / 'whmcs-reseller-module.json').read_text())['version'], '7.0')


if __name__ == '__main__':
    unittest.main()
