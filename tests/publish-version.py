import json
import subprocess
import tempfile
import unittest
from pathlib import Path

SCRIPT = Path(__file__).resolve().parents[1] / 'scripts' / 'build-version-json.py'


class VersionManifestTests(unittest.TestCase):
    def run_script(self, tag, content):
        with tempfile.TemporaryDirectory() as directory:
            changelog = Path(directory) / 'CHANGELOG.md'
            changelog.write_text(content, encoding='utf-8')
            return subprocess.run(
                ['python3', str(SCRIPT), tag, str(changelog)],
                capture_output=True, text=True, check=False,
            )

    def test_release_changes_are_array_from_changelog(self):
        result = self.run_script('v6.9', '# v6.9\n\nChanges since v6.8:\n\n- First improvement.\n- Second improvement.\n\nOther note.\n')
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(json.loads(result.stdout), {
            'version': '6.9',
            'changes': ['First improvement.', 'Second improvement.'],
        })

    def test_rejects_mismatched_tag(self):
        result = self.run_script('v7.0', '# v6.9\n\n- Change.\n')
        self.assertNotEqual(result.returncode, 0)

    def test_rejects_missing_change_bullets(self):
        result = self.run_script('v6.9', '# v6.9\n\nNothing listed.\n')
        self.assertNotEqual(result.returncode, 0)

    def test_rejects_multiple_release_sections(self):
        result = self.run_script('v6.9', '# v6.9\n- Current.\n# v6.8\n- Old.\n')
        self.assertNotEqual(result.returncode, 0)

    def test_v611_preserves_client_facing_changes_without_deployment_note(self):
        changelog = SCRIPT.parents[1] / 'docs' / 'CHANGELOG.md'
        result = subprocess.run(['python3', str(SCRIPT), 'v6.11', str(changelog)], capture_output=True, text=True)
        self.assertEqual(result.returncode, 0, result.stderr)
        changes = json.loads(result.stdout)['changes']
        self.assertTrue(any('Overview checklist' in change for change in changes))
        self.assertTrue(any('guided catalog setup' in change for change in changes))
        self.assertEqual(len(changes), 6)
        self.assertTrue(any('detects newer versions' in change and 'latest changelog' in change for change in changes))
        self.assertTrue(any('recurring syncs' in change and 'four consecutive' in change for change in changes))
        self.assertFalse(any('GitHub Actions' in change for change in changes))


if __name__ == '__main__':
    unittest.main()
