# Plan: **Aqarat Studio**, an AI IDE for websites + FTP server management (on the laptop, with XAMPP)

One app on the laptop that puts everything for running the website in one window:

- the **local website folder** (XAMPP),
- the **live server** over FTP,
- an **editor**, a **live preview** and **deploy**,
- **Claude** working on all of it.

No GitHub.

To build it, open Claude Code **in the website folder** on the laptop and say:

> Read `deploy/LAPTOP-DEPLOY-PLAN.md` and build Aqarat Studio phase by phase. Test each phase before starting the next.

---

## 0. What is already on the laptop

| Installed | Role in Aqarat Studio |
|---|---|
| **Node.js** | The whole app: a local server plus a browser UI. One language for the app, the FTP engine and Claude's tools. |
| **XAMPP** | Runs the site locally (`http://localhost/aqarat`), provides `php -l` syntax checks (`C:\xampp\php\php.exe`), and the Apache and PHP error logs. |
| **Python** | Not needed by the app. It stays available for helper scripts. |
| **Claude Code** | The AI inside the IDE (section 4). It uses your existing Claude login, so no extra API bill. |

- Website folder: `C:\xampp\htdocs\aqarat`. Its `data/` holds a **local** test database, separate from the live one.
- App folder: `C:\aqarat-studio` (its own folder, **not** inside `htdocs`, so Apache never serves it).

## 1. The window

```
┌───────────────┬──────────────────────────────────────┬───────────────────────────┐
│ LOCAL         │  Editor (tabs)                       │  Claude                   │
│ htdocs/aqarat │  - local file  ● or  live file ☁     │  (Claude Code session     │
│  ├ app/       │  - side-by-side diff local ↔ live    │   in this website folder, │
│  ├ assets/    │                                      │   with FTP tools)         │
│  └ …          ├──────────────────────────────────────┤                           │
│ LIVE (FTP) ☁  │  Preview: http://localhost/aqarat    │                           │
│ /htdocs/aqarat│  [phone] [tablet] [desktop] [reload] │                           │
│  ├ app/       │                                      │                           │
│  ├ data/ 🔒   ├──────────────────────────────────────┤                           │
│  └ uploads/ 🔒│  Deploy · Backups · XAMPP · Logs      │                           │
└───────────────┴──────────────────────────────────────┴───────────────────────────┘
```

| Panel | What it does |
|---|---|
| **Local files** | A tree of the website folder. Open, create, rename and delete (to the Recycle Bin). It shows which files differ from the live server (●). |
| **Live files (FTP)** | A tree of `/htdocs/aqarat` on the server, with size and date. Open, download, upload, rename, delete. `data/` and `uploads/` show a lock 🔒: **view and download only**. |
| **Editor** | Monaco (the editor inside VS Code). Opening a live file loads it from FTP, and **Save** sends it back through the safe upload (section 3). Has a side-by-side **diff, local vs live**, for any file. |
| **Preview** | An iframe of `http://localhost/aqarat` with phone, tablet and desktop sizes. It reloads by itself when a local file is saved. The **live** site opens in a normal browser tab, because the host blocks non-browser requests. |
| **Deploy** | **Status:** what changed. **Deploy:** upload the changes, with a per-file progress bar and retries. **Verify:** compare the server with the local copy. |
| **Backups** | Every live change, listed by time. **Roll back** one file or a whole deploy. **Download the live database** (read only). |
| **XAMPP** | Apache running or stopped, plus start and stop buttons (`C:\xampp\apache_start.bat` / `apache_stop.bat`). Shows the PHP version, and a live tail of `C:\xampp\apache\logs\error.log` and `C:\xampp\php\logs\php_error_log`. |
| **Claude** | A terminal running Claude Code in the website folder (section 4). Claude can do everything the buttons can, through the same safe engine. |

## 2. Facts about the live server (no secrets in this file)

| | |
|---|---|
| FTP host | `ftpupload.net`, port `21`. Try explicit TLS (FTPS) first and fall back to plain FTP if it's refused, remembering which worked. |
| FTP user | `if0_42415778` |
| Site folder | `/htdocs/aqarat` → https://ramyar-salah.freedev.app/aqarat/ |
| **Locked (never write or delete)** | `data/`: live SQLite database, `config.local.php`, VAPID keys, backups. `uploads/`: listing photos and logos. Download for backup only. **Never upload a `.sqlite` over the live one:** the site writes to it while running, and it would corrupt or lose data. |
| Never uploaded | `.git/`, `.github/`, `tests/`, `*.md`, `.gitignore`, `node_modules/`, `data/`, `uploads/` |
| Host quirk | `553 Can't open that file: Permission denied` on some files, seen after a file was **deleted and re-created**. Write over files in place (**no DELETE before upload**), use one connection, and retry with pauses. |
| Anti-bot wall | The host blocks non-browser HTTP requests. Check the live site in a real browser tab. |
| After a deploy | Nothing to run: the database updates itself (migrations) on the first page visit. |

## 3. The safe engine (`studio/core/`): every FTP action goes through it

The buttons, the editor and Claude's tools all call this one module. The rules live in one place:

1. **Locked paths.** One function, `assertWritable(path)`, guards every upload, delete, rename and mkdir. It throws for `data/…`, `uploads/…`, `..` tricks, or anything outside `/htdocs/aqarat`. Unit-tested.
2. **Backup first.** Before any overwrite, delete or rename on the server, the current file is downloaded to `%USERPROFILE%\.aqarat-studio\backups\<time>\…`. The last 50 changes are kept.
3. **PHP check.** Before uploading `.php`, run `php -l` with XAMPP's PHP. On a syntax error, **nothing** is uploaded and the error shows in the editor. A broken PHP file on the live server takes the site down.
4. **Upload in place.** Use npm `basic-ftp` (supports FTPS), one connection at a time, upload straight onto the final name, and never DELETE first. Create missing folders, ignoring "already exists".
5. **Retries.**
   - Each file gets up to 5 tries, waiting 2, 5, 10, 20 and 30 seconds, and reconnects if the connection dropped.
   - One more pass at the end for files still failing.
   - Failures are named clearly, and everything else stays uploaded.
6. **Only what changed.** A manifest (`.aqarat-studio\manifest.json`, path → sha256 + size) decides what Deploy sends. Verify compares server sizes.
7. **Confirm destructive actions** (delete, rename, rollback, deploy over 20 files) in the UI. Claude asks you through its own permission prompt (section 4).
8. **Activity log** of every live action (who: you or Claude; what; result) in `.aqarat-studio\logs\`, shown in the Backups panel.
9. **The FTP password:**
   - It is saved **encrypted with Windows DPAPI**, which only your Windows account can decrypt, through PowerShell `ConvertTo-SecureString` / `ConvertFrom-SecureString`. No extra package is needed.
   - It is never sent to the browser, never written in plain text, and never logged.
   - A wrong password shows "FTP login refused: update the password in Settings" and does **not** retry in a loop, because the host may lock the account.

## 4. Claude inside the IDE

**Recommended: Claude Code in the IDE's terminal panel, with FTP tools through MCP.**

- **Terminal:** the Claude panel is a real terminal (`xterm.js` in the browser + `node-pty` on the server) that runs `claude` in `C:\xampp\htdocs\aqarat`. It uses your Claude login (no API key, no extra bill) and every Claude Code feature: reading and editing the local files, running `php -l`, the tests and Playwright.
- **FTP tools:** `studio/mcp/server.mjs` is an **MCP server** that exposes the safe engine to Claude as tools:
  - `live_ls`, `live_read`, `live_diff`, `live_status`, `live_verify`;
  - `live_write` (the safe upload of one file), `live_deploy`, `live_delete`, `live_rename`, `live_rollback`;
  - `live_backup_db`, `xampp_status`, `xampp_error_log`.

  It is registered for the website folder in `.mcp.json`:
  `{"mcpServers": {"aqarat-live": {"command": "node", "args": ["C:/aqarat-studio/studio/mcp/server.mjs"]}}}`
- **Permissions** in `.claude/settings.json` in the website folder:
  - **allowed without asking:** the read-only tools (`live_ls`, `live_read`, `live_diff`, `live_status`, `live_verify`, `live_backup_db`, `xampp_*`), `live_write` and `live_deploy`;
  - **ask you first:** `live_delete`, `live_rename`, `live_rollback`.
- **One engine for buttons and AI:** the IDE window and Claude share the engine. When Claude changes a live file, the IDE refreshes that tree and logs it as "Claude".
- **`CLAUDE.md`** in the website folder tells Claude how to work:
  1. Work locally and check at `http://localhost/aqarat`.
  2. Then `live_deploy`, or `live_write` for a one-file live fix.
  3. Copy any live fix back into the local folder so the two stay the same.
  4. Run `live_backup_db` before risky changes.
  5. Ask the user to check the live site in a browser.
- **Phone:** with **Remote Control** on in the Claude desktop app (Settings → Claude Code → Remote Control), a Claude session on the phone can work in the same folder with the same tools while the laptop is on.

**Alternative, only if you want a built-in chat panel instead of a terminal:** the **Claude Agent SDK** (TypeScript, `@anthropic-ai/claude-agent-sdk`) gives Claude Code's agent loop as a library. The same FTP tools plug in as an MCP server, and its permission hooks map to the rules above.
- It needs an **Anthropic API key** (console.anthropic.com), billed per use.
- Model: `claude-opus-5-5`.
- Follow the official docs (code.claude.com/docs/en/agent-sdk) for the exact API; don't guess it.

## 5. Build phases (test each before the next)

| Phase | Build | Done when |
|---|---|---|
| **1. Skeleton** | `C:\aqarat-studio`, a Node server (Fastify or Express) on **127.0.0.1 only**, a random access token in the URL, `npm start` opens the browser. | It opens at `http://127.0.0.1:4545/?t=…`, and another device on the Wi-Fi can't reach it. |
| **2. Safe engine** | `studio/core` (section 3) + DPAPI password storage + a Settings page. | **Engine tests pass** (section 6). |
| **3. Local side** | Local tree, Monaco editor, save, preview iframe with auto-reload, XAMPP panel and log tail. | Edit a local file → the preview updates. A PHP error shows in the log panel. |
| **4. Live side** | Live tree, open/save a live file, diff local ↔ live, locked folders. | Open and save a live file with a backup made. Delete inside `uploads/` is refused. |
| **5. Deploy + Backups** | Status, Deploy with progress and retries, Verify, Backups list, Rollback, download the live DB. | Deploy the real site, and Verify reports 0 differences, including `assets/img/hero-wash.webp`, `hero-wash-dark.webp` and the splash screens. |
| **6. Claude** | Terminal panel running `claude`, the MCP server, `.mcp.json`, `.claude/settings.json`, `CLAUDE.md`. | Claude lists the live folder, makes a one-file live fix, it shows in the activity log as "Claude", and rolls it back after asking you. |
| **7. Polish** | Kurdish/English UI labels, dark mode, keyboard shortcuts (Ctrl+S save, Ctrl+Shift+D deploy), a desktop shortcut to start it. | You use it for a day without opening any other FTP program. |

## 6. Tests (the engine must pass before it ever touches the real server)

`npm test` starts a **local FTP server** in a temp folder (e.g. npm `ftp-srv`, test-only) that looks like the live one: old code + `data/db.sqlite` + `uploads/photo.webp`. It logs every FTP command. The tests check:

1. A first deploy uploads every deployable file byte for byte. `tests/`, `*.md`, `.git/` and `node_modules/` are not sent.
2. **`data/` and `uploads/` are byte-for-byte untouched** after deploy, write, delete, rename and rollback, and `assertWritable('data/x')` and `assertWritable('uploads/x')` throw.
3. No changes → 0 uploads. One changed file → exactly 1.
4. **No DELETE is sent before an upload.**
5. 25% of uploads refused at random (553): every file still arrives.
6. One file always refused: it is named in the result, and everything else is uploaded.
7. A PHP syntax error: nothing is uploaded, and the error is returned.
8. Live edit → save keeps a backup, and rollback restores the exact old bytes.
9. A wrong password gives a clear error, with no retry loop and the password nowhere in output or logs.
10. Read-only actions (`ls`, `read`, `diff`, `status`, `verify`) send no write commands.
11. The MCP server lists its tools, and a `live_delete` on `uploads/…` returns an error, not a deletion.

## 7. Before first real use

- [ ] Change the FTP password in the hosting panel (it was shown in a chat), then enter the new one in Studio's Settings.
- [ ] All tests pass.
- [ ] **Download a copy of the live database** (Backups → Download live database).
- [ ] Status → Deploy → Verify against the real server.
- [ ] Open the live site in a browser, then *Admin → Overview → Add example listings*.
