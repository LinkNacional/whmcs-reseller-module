# Version manifest publishing

The tag-triggered GitHub Actions runner writes a JSON manifest after creating the GitHub Release. For this module the remote destination is `/home/ubuntu/versions/whmcs-reseller-module.json` (the module name is the repository slug). The file contains `version` and `changes`, with changes extracted from the bullet list in `docs/CHANGELOG.md`. It is uploaded under a temporary name; a remote installer locks the target, refuses older versions, atomically replaces it, and reads back the exact file to verify the write. An equal version with different changes is rejected.

Configure these GitHub Actions repository variables and secret before triggering the next release:

- Variable `VERSION_SSH_HOST`: `104.194.11.28` for the current external server; SSH user is `ubuntu` on port 22.
- Secret `VERSION_SSH_KEY`: private half of a dedicated, restricted deploy key accepted by that server's `ubuntu` account. Store it only in GitHub Actions Secrets, not in the repository or chat.
- Variable `VERSION_SSH_KNOWN_HOSTS`: the server's verified SSH host-key line, including its IP address. Obtain and verify the fingerprint through a trusted channel before saving it; do not blindly trust `ssh-keyscan` output.

The `ubuntu` account must be able to create `/home/ubuntu/versions` and replace the manifest file; Python 3 must be available on that server. The SSH connection and upload originate from the GitHub Actions runner, not the WHMCS server. Do not configure this job to edit WHMCS native files. Missing secrets, an untrusted host key, upload failure, or read-back mismatch fail the workflow. The GitHub Release is created *before* this upload, so a failed upload must be repaired/re-run; it does not roll back the release.

For each new version, update `docs/CHANGELOG.md` to a single `# vX.Y` heading matching the tag and provide at least one `- ` change line. Test locally with `python3 tests/publish-version.py`, `python3 tests/install-version.py`, and `python3 scripts/build-version-json.py vX.Y docs/CHANGELOG.md`. Existing v6.9 releases are not retroactively republished by a workflow change; backfill requires a separately authorized run once the server is configured.
