# Plan: a deploy tool on the laptop (FTP, no GitHub needed)

Open a Claude Code session **on your laptop** inside this repository and say:

> Read `deploy/LAPTOP-DEPLOY-PLAN.md` and build it, step by step, with tests.

Everything the laptop session needs is in this file.

---

## 1. Why the laptop

These were tried in the cloud session and are hard limits:

| Route | Result |
|---|---|
| FTP from a Claude **cloud** session | Impossible. Cloud sessions can only make HTTPS connections. |
| HTTPS from the cloud to the website | Blocked. The free host closes connections that don't come from a real visitor's browser (anti-bot wall). |
| GitHub Actions to FTP | Works (`.github/workflows/deploy.yml`), but needs GitHub and a merge. |
| **Your laptop to FTP** | **Works.** A normal home internet connection is allowed to use FTP. |

So the laptop is the bridge. A small script there talks FTP to the host. Claude, on the laptop or a cloud session connected to it through Remote Control, runs that script.

## 2. Facts about the server (no secrets here)

| | |
|---|---|
| FTP host | `ftpupload.net`, port `21` (plain FTP; try explicit TLS first, fall back if refused) |
| FTP user | `if0_42415778` |
| Site folder on the server | `/htdocs/aqarat` → https://ramyar-salah.freedev.app/aqarat/ |
| **Never upload, change or delete** | `data/` (database, `config.local.php`, VAPID keys, backups) and `uploads/` (listing photos and logos) |
| Don't upload | `.git/`, `.github/`, `tests/`, `*.md`, `.gitignore` |
| Known host quirk | `553 Can't open that file: Permission denied` on some files, seen right after the file was **deleted and re-created**. Write over files in place (no DELETE first), one connection, retry with pauses. |
| After an upload | Nothing to run on the server: the database migrates itself on the first page visit. |

**The password is not in this file and must never be committed.** Change it in the hosting panel first, because it has been shown in a chat. Then store the new one as described in step 4.

## 3. What to build

`tools/deploy/deploy.py`: **Python 3, standard library only** (`ftplib`, `hashlib`, `json`, `getpass`, `argparse`). It runs the same on Windows, macOS and Linux. `keyring` is optional, for storing the password in the OS keychain.

### Commands

| Command | What it does |
|---|---|
| `python tools/deploy/deploy.py login` | Asks for the FTP password (hidden) and stores it: OS keychain if `keyring` is installed, otherwise not at all (asks each time). Also reads `AQARAT_FTP_PASSWORD` if set. Then tests the login and lists `/htdocs/aqarat`. |
| `… status` | **Dry run.** Lists the files that would be uploaded (new or changed) and the files on the server that no longer exist locally (only listed, never deleted). Uploads nothing. |
| `… deploy` | Checks PHP syntax (`php -l` on every `.php`, skipped if `php` isn't installed), then uploads only new or changed files, then verifies. Prints a short summary. |
| `… verify` | Compares every deployable file's size on the server with the local one (`SIZE`, or `MLSD` if `SIZE` isn't allowed). Lists anything missing or different. |
| `… rollback [STAMP]` | Puts back the copies saved before the last (or a chosen) deploy. |
| `… backup-db` | **Read only:** downloads `data/*.sqlite` and `data/config.local.php` into `~/.aqarat-deploy/db-backups/<timestamp>/`. Never uploads to `data/`. |
| `… ls [PATH]` / `… get PATH` | Look at or download one server file (read only), for debugging. |

Options: `--dir` (default `/htdocs/aqarat`), `--host`, `--user`, `--yes` (no confirmation prompt), `--force` (deploy even if git has uncommitted changes).

### How `deploy` works

1. **Safety checks.**
   - Refuse to deploy if `git status --porcelain` shows uncommitted changes, unless `--force`.
   - Print the branch and commit being deployed.
   - Ask "Deploy N files to /htdocs/aqarat? [y/N]" unless `--yes`.
2. **Which files.** `git ls-files`, minus the excludes in section 2. Hard-code `data/` and `uploads/` as forbidden in the upload function as well: even a bug elsewhere must not be able to write there. Add a unit test for it.
3. **Only what changed.**
   - Keep a local manifest `~/.aqarat-deploy/<host>-<dir-hash>.json` mapping each path to its sha256 and size as last uploaded.
   - A file is uploaded if its hash differs from the manifest or the server's size differs.
   - First run: the manifest is empty, so everything is uploaded once.
4. **Save the old version first (for rollback).** Before overwriting a file that exists on the server, download it to `~/.aqarat-deploy/backups/<timestamp>/<path>`. Keep the last 5 deploys.
5. **Upload.**
   - One connection, binary mode, passive mode.
   - `STOR` straight onto the final name. **Never `DELE` first.**
   - Create missing folders with `MKD`, ignoring "already exists".
6. **Retries.**
   - Each file is tried up to 5 times, waiting 2, 5, 10, 20 and 30 seconds.
   - Reconnect if the connection dropped (`EOFError`, `ftplib.error_temp`, `OSError`).
   - After all files, run one more pass for the ones still failing.
   - If any still fail, say which ones and exit with code 1. Everything else stays uploaded.
7. **Verify.** Run `verify` automatically after the upload. Update the manifest only for files whose server size matches.
8. **Log.** Write a line per file plus the summary to `~/.aqarat-deploy/logs/<timestamp>.log`. **Never print or log the password.**

### TLS

- Try `ftplib.FTP_TLS` with `prot_p()` first.
- If the server refuses `AUTH TLS`, fall back to plain `ftplib.FTP` and print a one-line warning.
- Remember which worked in the manifest file.

## 4. Password handling ("Claude has control, but the password stays safe")

- `login` stores it in the **OS keychain** through `keyring` (Windows Credential Manager or macOS Keychain). Claude can then deploy any time without ever seeing it, and it never sits in a file or in the chat.
- No keychain: read `AQARAT_FTP_PASSWORD` from the environment, or prompt with `getpass`.
- `.gitignore`: add `tools/deploy/*.local.*` and `.aqarat-deploy/` in case anything is ever created inside the repo.
- If the password changes, run `login` again. If it's wrong, the script says "FTP login refused: run `deploy.py login`". It never retries the login in a loop, because hosts lock accounts that do.

## 5. Let Claude use it (the "control" part)

1. **Claude Code on the laptop:**
   - Add a short section to the repo's `CLAUDE.md`: "To publish the site: `python tools/deploy/deploy.py status`, then `… deploy --yes`. Never upload `data/` or `uploads/`. Use `backup-db` before risky changes."
   - Allow the commands without a prompt, in `.claude/settings.json`: `"allow": ["Bash(python tools/deploy/deploy.py status*)", "Bash(python tools/deploy/deploy.py verify*)", "Bash(python tools/deploy/deploy.py deploy*)", "Bash(python tools/deploy/deploy.py backup-db*)"]`.
2. **Cloud sessions (phone):** turn on **Remote Control** in the Claude desktop app on the laptop (Settings → Claude Code → Remote Control) and share the repository folder. A cloud session can then attach to that folder and run the same commands on the laptop. It only works while the laptop is on and online.
3. **GitHub stays as a backup:** the GitHub Actions upload keeps working. Use whichever is available.

## 6. Tests (must pass before first real use)

`tools/deploy/test_deploy.py` starts a local FTP server with `pyftpdlib` (`pip install pyftpdlib`, test-only) in a temp folder that looks like the live one: old code plus `data/db.sqlite` and `uploads/photo.webp`. It must check:

1. A first deploy uploads every deployable file, and the bytes match locally.
2. **`data/` and `uploads/` are byte-for-byte untouched**, and calling the upload function with a `data/…` path raises an error.
3. A second deploy with no changes uploads **0** files; changing one file uploads exactly **1**.
4. **No `DELE` command is ever sent.** Log commands in the test server.
5. A server that refuses 25% of `STOR`s at random (553): every file still arrives after retries.
6. A server that always refuses one file: the deploy exits 1, names that file, and everything else is uploaded.
7. `rollback` restores the previous bytes of changed files.
8. A wrong password gives a clear message, with no retry loop and no password in the output.
9. `status` uploads nothing.

## 7. Done when

- [ ] The password has been changed in the hosting panel, stored with `deploy.py login`, and updated in the GitHub `FTP_PASSWORD` secret.
- [ ] All tests in section 6 pass.
- [ ] `deploy.py status` against the real server lists what it would upload.
- [ ] `deploy.py deploy` runs once against the real server, and `verify` reports 0 differences, including `assets/img/hero-wash.webp`, `hero-wash-dark.webp` and the splash screens the GitHub upload couldn't send.
- [ ] The site opens in a browser, and *Admin → Overview → Add example listings* works.
- [ ] `CLAUDE.md` explains the commands, and the permission allowlist is in place.
- [ ] Optional: Remote Control is on, so cloud sessions can deploy through the laptop.
