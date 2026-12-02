# Plan: Claude runs the Aqarat website from the laptop (local folder + live server over FTP)

No GitHub. Everything happens on the laptop. **Claude Code** works in the website folder, tests on XAMPP, and uses a small FTP tool to read, edit and update the **live server** directly.

Open Claude Code **in the website folder** on the laptop and say:

> Read `deploy/LAPTOP-DEPLOY-PLAN.md` and build it, step by step, with tests.

---

## 0. What is already on the laptop

| Installed | Used for |
|---|---|
| **XAMPP** (Apache + PHP) | Running the site locally at `http://localhost/aqarat` and checking PHP syntax (`php -l`) |
| **Python 3** | The FTP tool `tools/deploy/deploy.py`, standard library only |
| **Node.js** | Optional: a small MCP server so Claude gets FTP as built-in tools (step 6), and the existing Playwright/axe checks |
| **Claude Code** | Works in the website folder and runs everything |

The website folder is `C:\xampp\htdocs\aqarat` (or wherever XAMPP's `htdocs` is). Its local `data/` holds a **local** test database and is separate from the live one. Find PHP at `C:\xampp\php\php.exe` if `php` is not on the PATH.

## 1. Getting the code into the folder (one time)

Pick one:

- **a) From the live server:** build the tool first (section 3), then run `deploy.py pull`. It downloads the site's code (not `data/`, not `uploads/`) into the folder. Some images were never uploaded (`assets/img/hero-wash.webp`, `hero-wash-dark.webp`, several `assets/img/splash/*.png`). Get them from the last copy you have, or ask Claude to regenerate them: `php bin/paint-hero.php` makes the hero paintings and `php bin/make-icons.php` the icons and splash screens.
- **b) From the last GitHub download** (a ZIP of the `aqarat` repository), unzipped into the folder. This copy is complete.

Then run `git init` and make a first commit in the folder. Git here is **only local history** (undo any change, see what changed), with no remote and no GitHub. The tool uses it to show what changed since the last deploy.

## 2. Facts about the live server (no secrets in this file)

| | |
|---|---|
| FTP host | `ftpupload.net`, port `21` (try explicit TLS first, fall back to plain FTP if refused) |
| FTP user | `if0_42415778` |
| Site folder on the server | `/htdocs/aqarat` → https://ramyar-salah.freedev.app/aqarat/ |
| **Never write to or delete** | `data/` (live SQLite database, `config.local.php`, VAPID keys, backups) and `uploads/` (listing photos and logos). **Read-only download is fine** (backups). Never overwrite the live `.sqlite` over FTP: the site writes to it while running and a copy would corrupt it or lose data. |
| Don't upload | `.git/`, `.github/`, `tests/`, `tools/`, `*.md`, `.gitignore`, `data/`, `uploads/` |
| Host quirk | `553 Can't open that file: Permission denied` on some files, seen right after a file was **deleted and re-created**. Write over files in place (no DELETE before upload), one connection, retry with pauses. |
| Anti-bot wall | The host blocks non-browser HTTP requests. Check the live site **in a browser**, not with curl or scripts. |
| After an upload | Nothing to run: the database updates itself (migrations) on the first page visit. |

**The password is not in this file and must never be in any file in the folder.** Change it in the hosting panel first, because it was shown in a chat. Store the new one with `deploy.py login` (section 4).

## 3. The FTP tool: `tools/deploy/deploy.py`

Python 3, standard library only (`ftplib`, `hashlib`, `json`, `getpass`, `argparse`, `subprocess`). `keyring` (`pip install keyring`) is optional, for the Windows password store. It works the same on Windows, macOS and Linux.

### Commands: the whole server, under control

**Look (read only, always safe)**

| Command | What it does |
|---|---|
| `deploy.py login` | Asks for the password (hidden) and saves it in Windows Credential Manager (through `keyring`). Tests the login and lists `/htdocs/aqarat`. |
| `deploy.py ls [PATH] [-r]` | Lists a server folder, recursively with `-r`, with sizes and dates. |
| `deploy.py cat PATH` | Prints a server text file (`.php`, `.css`, `.js`, `.htaccess`, logs). |
| `deploy.py get PATH [LOCAL]` | Downloads one server file. |
| `deploy.py diff [PATH]` | Shows the differences between local files and server files, as a unified diff for text and size or hash for binaries. With no PATH, lists every file that differs. |
| `deploy.py status` | **Dry run of a deploy:** files that would be uploaded, and server files that no longer exist locally (only listed). |
| `deploy.py verify` | Compares the size of every deployable file on the server with the local one. |
| `deploy.py backup-db` | Downloads `data/*.sqlite`, `data/config.local.php` and `data/vapid-*.json` into `~/.aqarat-deploy/db-backups/<time>/`. |
| `deploy.py pull [PATH]` | Downloads server code into the local folder (skips `data/` and `uploads/`). Asks first if it would overwrite local changes. |

**Change the live server (each one saves a backup first)**

| Command | What it does |
|---|---|
| `deploy.py deploy` | The normal update. PHP syntax check → upload only new or changed files → verify. |
| `deploy.py put LOCAL_PATH` | Uploads one file or folder right now (a quick live fix). The same syntax check and backup apply. |
| `deploy.py edit PATH` | **Live edit loop for Claude:** downloads the server file to `~/.aqarat-deploy/edit/PATH`, prints the local path, then waits. Claude edits that file, and `deploy.py edit PATH --upload` checks it (`php -l` for `.php`), backs up the server copy and uploads it. Copy the change back into the website folder too, so local and live stay the same, and say so in the output. |
| `deploy.py rm PATH` | Deletes a server file or empty folder. Downloads it to the backup folder first. **Refuses anything inside `data/` or `uploads/`, and the site root itself.** |
| `deploy.py mkdir PATH` / `deploy.py mv OLD NEW` | Creates a folder, or renames or moves on the server (backup first; never inside `data/` or `uploads/`). |
| `deploy.py rollback [TIME]` | Puts back every file saved before the last (or a chosen) change, and removes files that change had newly added. |

Options: `--dir` (default `/htdocs/aqarat`), `--host`, `--user`, `--yes` (no confirmation), `--force`.

### Rules built into the tool (and tested)

1. **Protected paths are enforced in one function, `assert_writable(path)`.** Every write, upload, delete or rename goes through it, and it raises for `data/…`, `uploads/…`, `..`, or anything outside `/htdocs/aqarat`. A bug elsewhere must not be able to touch the database or photos.
2. **Backup before every change.** Before overwriting, deleting or moving, the current server file is downloaded to `~/.aqarat-deploy/backups/<time>/`. Keep the last 20 changes, so `rollback` always has something to restore.
3. **Only what changed.**
   - A local manifest `~/.aqarat-deploy/manifest.json` maps each path to its sha256 and size as last uploaded.
   - Upload a file if its hash differs or the server size differs.
   - The first deploy uploads everything once.
4. **Upload safely.**
   - One connection, binary, passive mode.
   - `STOR` straight onto the final name. **Never `DELE` before uploading.**
   - Create missing folders with `MKD`, ignoring "exists".
5. **Retries.**
   - Each file gets 5 tries, waiting 2, 5, 10, 20 and 30 seconds.
   - Reconnect when the connection drops.
   - At the end, run one more pass for files still failing.
   - If any still fail, name them and exit with code 1.
6. **PHP check before upload.**
   - Run `php -l` on every `.php` being uploaded, using `php` on the PATH or `C:\xampp\php\php.exe`.
   - Any syntax error means **nothing is uploaded**. A broken PHP file on the live server takes the whole site down.
7. **Confirmation.** `deploy`, `put`, `rm`, `mv` and `rollback` show what they will do and ask `[y/N]`, unless `--yes`.
8. **Log everything** (not the password) to `~/.aqarat-deploy/logs/<time>.log`: command, files, results.
9. **The password never appears** in output, logs or error messages. A wrong password says "FTP login refused: run `deploy.py login`" and **never retries the login in a loop**, because the host may lock the account.

### TLS

- Try `ftplib.FTP_TLS` with `prot_p()`.
- If `AUTH TLS` is refused, use plain `ftplib.FTP` with a one-line warning.
- Remember the result in the manifest.

## 4. Password: Claude has control, the password stays safe

- `deploy.py login` puts it in **Windows Credential Manager** (through `keyring`). From then on Claude runs any command without ever seeing or typing the password, and it is not in any file, the chat or the logs.
- No `keyring`: use the `AQARAT_FTP_PASSWORD` environment variable, or a hidden prompt.
- When the password changes in the hosting panel, run `deploy.py login` again.

## 5. How Claude works (write this into `CLAUDE.md` in the website folder)

```
## Publishing and live changes
- Work in this folder. Test locally at http://localhost/aqarat (XAMPP) before anything goes live.
- Normal update: `python tools/deploy/deploy.py status`, then `python tools/deploy/deploy.py deploy --yes`.
- Quick live fix of one file: `python tools/deploy/deploy.py edit PATH`, edit, then
  `python tools/deploy/deploy.py edit PATH --upload` (copy the change into this folder too).
- Look at the server: `ls`, `cat`, `diff`, `verify`. Before risky changes: `backup-db`.
- Undo the last live change: `python tools/deploy/deploy.py rollback`.
- Never write to data/ or uploads/ on the server (the tool refuses anyway).
- After a change, ask the user to open https://ramyar-salah.freedev.app/aqarat/ in a browser
  (the host blocks scripts).
- Commit each change to local git so there is history.
```

**Permissions:** add `.claude/settings.json` in the folder so Claude doesn't ask every time:

```json
{
  "permissions": {
    "allow": [
      "Bash(python tools/deploy/deploy.py ls*)",
      "Bash(python tools/deploy/deploy.py cat*)",
      "Bash(python tools/deploy/deploy.py diff*)",
      "Bash(python tools/deploy/deploy.py status*)",
      "Bash(python tools/deploy/deploy.py verify*)",
      "Bash(python tools/deploy/deploy.py backup-db*)",
      "Bash(python tools/deploy/deploy.py get*)",
      "Bash(python tools/deploy/deploy.py edit*)",
      "Bash(python tools/deploy/deploy.py deploy*)",
      "Bash(python tools/deploy/deploy.py put*)"
    ]
  }
}
```

`rm`, `mv` and `rollback` are left out on purpose, so Claude asks you before deleting or undoing on the live site.

## 6. Optional: FTP as Claude's own tools (MCP, Node.js)

So Claude sees FTP as built-in tools instead of shell commands:

- Make `tools/deploy/mcp-server.mjs` with `@modelcontextprotocol/sdk`. **Each tool calls `deploy.py` underneath**, so the safety rules live in one place:
  - `ftp_ls`, `ftp_cat`, `ftp_diff`, `ftp_status`, `ftp_verify`, `ftp_deploy`, `ftp_put`, `ftp_edit_upload`, `ftp_backup_db`, `ftp_rollback`.
- Register it for this folder in `.mcp.json` (`{"mcpServers": {"aqarat-ftp": {"command": "node", "args": ["tools/deploy/mcp-server.mjs"]}}}`).
- Only do this after the CLI and its tests work.

## 7. Optional: control from the phone

Turn on **Remote Control** in the Claude desktop app on the laptop (Settings → Claude Code → Remote Control) and share the website folder. A Claude session on the phone can then work in that folder and run the same commands on the laptop. It only works while the laptop is on and online.

## 8. Tests (must pass before first real use)

`tools/deploy/test_deploy.py` (run with `python -m pytest tools/deploy` or `python tools/deploy/test_deploy.py`) starts a local FTP server with `pyftpdlib` (`pip install pyftpdlib`, test only). Its temp folder looks like the live one: old code plus `data/db.sqlite` and `uploads/photo.webp`. It checks:

1. A first `deploy` uploads every deployable file, byte for byte; `tests/`, `tools/`, `*.md` and `.git/` are not uploaded.
2. **`data/` and `uploads/` are byte-for-byte untouched** after deploy, put, rm, mv and rollback. `assert_writable('data/x')` and `assert_writable('uploads/x')` raise.
3. No changes → `deploy` uploads **0** files; one changed file → exactly **1**.
4. **No `DELE` is sent during uploads.** The test server logs commands.
5. 25% of `STOR`s refused at random (553): all files still arrive.
6. One file always refused: exit code 1, the file is named, everything else is uploaded.
7. A PHP file with a syntax error: **nothing** is uploaded and the error is shown.
8. The `edit` loop: download → change → `--upload` puts it live, keeps a backup, and `rollback` restores the old bytes.
9. `rm` keeps a backup, `rollback` brings the file back, and `rm data/…` refuses.
10. `pull` never downloads `data/` or `uploads/`.
11. A wrong password gives a clear message, with no retry loop and the password nowhere in output or logs.
12. `status`, `ls`, `cat`, `diff` and `verify` send no write commands (`STOR`, `DELE`, `RNFR`, `MKD`).

## 9. Done when

- [ ] The FTP password has been changed in the hosting panel and stored with `deploy.py login`.
- [ ] All tests in section 8 pass.
- [ ] The site runs locally on XAMPP at `http://localhost/aqarat`.
- [ ] `deploy.py backup-db` has saved a copy of the live database.
- [ ] `deploy.py status`, then `deploy.py deploy`, ran against the real server, and `verify` reports 0 differences, including the hero paintings and splash screens that were missing.
- [ ] The live site opens in a browser, and *Admin → Overview → Add example listings* works.
- [ ] `CLAUDE.md` and `.claude/settings.json` are in place, and Claude can do a live one-file edit and roll it back.
- [ ] Optional: the MCP tools (section 6) and Remote Control (section 7).
