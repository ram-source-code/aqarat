# Plan: **Web Studio**, an AI IDE for building **and editing** websites in any folder, with optional live-server control (laptop, XAMPP, Claude Code desktop)

**What it is:** a desktop app for any website, new or existing.

- **Any folder:** you pick the website folder (anywhere on the laptop) and work on it.
- **Optional live server:** connect a live server (FTP, FTPS or SFTP) only if you want to. A folder can also stay local only.
- **Edit existing live sites:** a site that only exists on a server can be downloaded into a folder and edited.
- **Claude Code desktop:** it works in the same folder and gets live-server tools.

**Not involved:** GitHub. Aqarat is just one of the folders you'll open.

**How to build it:** make an empty folder for the app, e.g. `C:\web-studio`, put this file there, open that folder in **Claude Code (desktop app)**, and say:

> Read `WEB-STUDIO-PLAN.md` and build Web Studio phase by phase. Test each phase before starting the next.

---

## 0. What is already on the laptop

| Installed | Role |
|---|---|
| **Node.js** | Builds and runs the app (Electron), the transfer engine and Claude's tools. |
| **XAMPP** | Its PHP (`C:\xampp\php\php.exe`) runs previews of PHP sites from **any** folder (`php -S`) and checks syntax (`php -l`). Apache/MySQL serve sites under `htdocs` and any site that needs MySQL. Error logs are shown in the app. |
| **Python** | Not needed by the app. It stays available to projects. |
| **Claude Code desktop** | The AI. It works in the website folder you have open and uses the live-server tools (section 5). It uses your Claude login, so no extra API bill. |

**App type: Electron**, a real desktop window. This gives:
- a **native folder picker**;
- no local web port open to the network;
- the editor and terminal built in;
- installation as a normal Windows app with a Start-menu shortcut.

The app's private data (passwords, backups, logs, project list) lives in `%USERPROFILE%\.web-studio\`, never inside your website folders unless you choose to.

## 1. Opening any folder

**Start screen:**

| Button | What it does |
|---|---|
| **Open folder…** | The native Windows folder picker. Choose any folder: `C:\xampp\htdocs\aqarat`, `D:\clients\shop`, `Desktop\test-site`, … |
| **Recent** | Folders opened before, each with its live status (connected / local only). |
| **New site…** | Pick or create an empty folder. Optional starters: blank HTML, PHP, or none. |
| **Download a live site…** | For editing a site that only exists on a server. Enter the server details, pick an empty folder, and it downloads the site (locked paths only on request) → then it's a normal folder with a live connection. |

**What the app works out by itself when a folder opens:**

| It sees | It sets up |
|---|---|
| `*.php` files | Preview with XAMPP's PHP. If the folder is under `C:\xampp\htdocs`, use `http://localhost/<path>` (Apache). Otherwise start `php -S 127.0.0.1:<free port> -t <folder>` and preview that. |
| Only HTML/CSS/JS | A built-in static preview server on `127.0.0.1:<free port>`. |
| `package.json` with `dev` or `build` scripts | **Run dev** (`npm run dev`) preview, and a **Build** step for deploy (output folder `dist`/`build`, editable). |
| `data/`, `uploads/`, `storage/`, `wp-content/uploads/`, `.env`, `*.sqlite`, `wp-config.php` | Suggests these as **locked** paths (section 3). You confirm or edit. |

- **Project settings:** stored in `%USERPROFILE%\.web-studio\projects\<id>.json`, keyed by the folder path. **Nothing is written into your folder** unless you tick "Keep settings in the folder" (then `.webstudio.json`, which holds no secrets).

## 2. Live server: optional, per folder

Every folder starts as **Local only**. The live panels are hidden and nothing can touch any server.

**Connect live server…** (any time, from the project's settings) asks:

| Setting | Example (Aqarat) |
|---|---|
| Protocol | `FTP` / `FTPS` / `SFTP` |
| Host, port | `ftpupload.net`, `21` |
| User | `if0_42415778` |
| Password or SSH key | entered once, saved **encrypted with Windows DPAPI** (only your Windows account can decrypt it) in `%USERPROFILE%\.web-studio\secrets\`. Never in the folder, never logged. |
| Server folder | `/htdocs/aqarat`. Picked by browsing the server after login. |
| Live site URL | `https://ramyar-salah.freedev.app/aqarat/` |
| Locked paths | `data/`, `uploads/` |
| Don't upload | `.git/`, `tests/`, `node_modules/`, `*.md`, … (sensible defaults) |
| Host settings | Ready-made: **Free hosting** (1 connection, no delete before upload, TLS "try", the live site opens only in a browser) · **cPanel** (FTPS/SFTP, 3 connections) · **VPS** (SFTP + SSH key, 4 connections) |

- **Disconnect** turns the folder back to local only (the saved password is deleted).
- One folder ↔ one live server. The same server folder can't be linked to two projects by mistake: the app warns.

## 3. The window

```
┌────────────────────┬─────────────────────────────────────┬──────────────────────────┐
│ ▾ aqarat  (live ☁) │  Editor (tabs)                      │  Claude                  │
│ LOCAL              │  local file ● / live file ☁         │  (Claude Code in this    │
│  …                 │  diff: local ↔ live                  │   folder, with           │
│ LIVE ☁ (if linked) ├─────────────────────────────────────┤   live-server tools)     │
│  …  data/ 🔒       │  Preview  [phone][tablet][desktop]   │  [Open in Claude Code    │
│                    ├─────────────────────────────────────┤   desktop]               │
│                    │  Deploy · Backups · Server · Logs    │                          │
└────────────────────┴─────────────────────────────────────┴──────────────────────────┘
```

| Panel | What it does |
|---|---|
| **Folder tree (local)** | Any file: open, create, rename, delete (to the Recycle Bin). **Watches the folder**, so changes made by Claude Code desktop or another editor appear immediately. |
| **Live tree** (only when connected) | The server folder: open, download, upload, rename, delete. Locked paths show 🔒 and are view and download only. Marks files that differ from local. |
| **Editor** | Monaco (VS Code's editor). Edits local or live files. Saving a live file goes through the safe engine. Has a diff, local ↔ live, and shows unsaved and changed-on-disk states. |
| **Preview** | The detected preview (section 1) with device sizes and auto-reload on save. **Open live site** opens the real site in your browser. |
| **Deploy** (only when connected) | Optional build → checks → upload the changes (progress, retries) → verify. |
| **Backups** | Every live change by time and by who (you or Claude). Roll back a file or a whole deploy. Download locked files (a live database) as backups. |
| **Server** | XAMPP: Apache and MySQL status, start/stop (`C:\xampp\apache_start.bat`, `apache_stop.bat`, `mysql_start.bat`, `mysql_stop.bat`), the PHP version, tails of `C:\xampp\apache\logs\error.log` and `C:\xampp\php\logs\php_error_log`, plus the output of the project's dev server. |
| **Claude** | A built-in terminal running `claude` in the open folder, **and** an **Open in Claude Code desktop** button. Both use the same live tools (section 5). |

## 4. The safe engine (`core/`): every live action goes through it

The buttons, the editor and Claude's tools all call this one module:

1. **Only when connected.** Live actions on a local-only folder fail with "This folder has no live server. Connect one in its settings."
2. **Locked paths.** `assertWritable(project, path)` guards every upload, delete, rename and mkdir. It throws for locked paths, `..` tricks, or anything outside the project's server folder. Unit-tested.
3. **Backup first.** Before overwrite, delete or rename on the server, the server copy is downloaded to `%USERPROFILE%\.web-studio\backups\<project>\<time>\…`. The last 50 changes per project are kept.
4. **Checks before upload.**
   - `php -l` for `.php` (XAMPP's PHP), JSON parsing for `.json`, plus optional project commands (e.g. `npm test`).
   - If a check fails, **nothing** is uploaded.
5. **Upload in place.**
   - FTP/FTPS uses npm `basic-ftp`; SFTP uses `ssh2-sftp-client`.
   - Upload straight onto the final name. On free-hosting settings, never delete first.
   - Respect the connection limit. Create missing folders.
6. **Retries.**
   - Up to 5 per file, waiting 2, 5, 10, 20 and 30 seconds, reconnecting if needed.
   - One more pass at the end.
   - Failures are named, and everything else stays uploaded.
7. **Only what changed.** A per-project manifest (path → sha256 + size) decides what Deploy sends. Verify compares server sizes.
8. **Confirmation** for delete, rename, rollback, and deploys over 20 files (in the app). Claude asks you through its permission prompt (section 5).
9. **Activity log** per project: time, who (you or Claude), action, files, result.
10. **Login failures stop at once.** No retry loops, because hosts lock accounts.

## 5. Claude Code desktop + the live tools (works in any folder)

**One MCP server for all folders.**
- `C:\web-studio\mcp\server.mjs` exposes the safe engine as tools:
  - `project_info` (folder, preview URL, live connected or not, locked paths);
  - `live_ls`, `live_read`, `live_diff`, `live_status`, `live_verify`, `live_backup`;
  - `live_write`, `live_deploy`, `live_delete`, `live_rename`, `live_rollback`;
  - `preview_url`, `xampp_status`, `xampp_error_log`.
- **Which project:** it reads the folder Claude Code is working in and finds the project whose folder contains it, from the app's project list (or a `.webstudio.json`).
  - **No project for that folder:** `project_info` says so, and the live tools refuse.
  - **Local only:** the local tools work; the live tools explain how to connect a server.
- **Register it once for every folder**, at user scope:
  `claude mcp add --scope user web-studio -- node C:/web-studio/mcp/server.mjs`
  Then **Claude Code desktop**, the app's terminal, and any Claude Code session in any folder all have the tools.

**Permissions** in `%USERPROFILE%\.claude\settings.json`:
- **allowed without asking:** `project_info`, the read tools, `live_write`, `live_deploy`, `preview_url`, `xampp_*`;
- **ask first:** `live_delete`, `live_rename`, `live_rollback`.

**The app and Claude Code desktop work on the same folder at the same time.**
- Claude edits files → the app's tree, editor and preview update (file watcher).
- Claude changes the live server → the live tree refreshes and the activity log shows "Claude".

**CLAUDE.md hint:** for connected projects, the app offers to add a short section to the folder's `CLAUDE.md`. It is optional, since some folders aren't yours to change:
1. Work locally and check the preview.
2. Then `live_deploy`, or `live_write` for a one-file fix.
3. Copy live fixes back into the local folder.
4. Run `live_backup` before risky changes.
5. Ask the user to check the live site in a browser.

**Phone:** with **Remote Control** on in the Claude desktop app (Settings → Claude Code → Remote Control), a phone session can work in any of these folders with the same tools while the laptop is on.

**Alternative only if you ever want a built-in chat panel:** the Claude Agent SDK (TypeScript, `@anthropic-ai/claude-agent-sdk`) can run the same agent loop inside the app, with the same MCP server. It needs an Anthropic API key, billed per use. Model: `claude-opus-5-5`. Follow code.claude.com/docs/en/agent-sdk.

## 6. Build phases (test each before the next)

| Phase | Build | Done when |
|---|---|---|
| **1. Desktop shell** | An Electron app in `C:\web-studio`: start screen, **Open folder…** (native picker), Recent list, project store in `%USERPROFILE%\.web-studio\`. | Open three different folders, including one outside `htdocs`; nothing is written into them. |
| **2. Local editing** | Folder tree with a file watcher, Monaco tabs, save, Recycle Bin delete. | An edit made outside the app (e.g. by Claude Code) appears in the tree and editor at once. |
| **3. Preview** | Detection (section 1): Apache for `htdocs`, `php -S` for other PHP folders, a static server, `npm run dev`; device sizes; auto-reload. The Server panel with logs. | A PHP folder outside `htdocs` previews; a PHP error shows in the logs. |
| **4. Safe engine** | `core/` (section 4) with FTP/FTPS, DPAPI secrets, the **Connect live server** dialog with server folder browsing, host presets. | **Engine tests pass** (section 7). |
| **5. Live side** | Live tree, open and save live files, diff, locked folders, **Download a live site…**. | Live save makes a backup; a delete in a locked path is refused; a site downloads into an empty folder. |
| **6. Deploy + Backups** | Build → checks → deploy with progress → verify; Backups, rollback, locked-file download. | **Aqarat:** deploy, and Verify shows 0 differences, including `assets/img/hero-wash.webp`, `hero-wash-dark.webp` and the splash screens. |
| **7. Claude** | MCP server + `claude mcp add --scope user …`, permissions, terminal panel, **Open in Claude Code desktop**, live-log attribution. | In Claude Code desktop, in two different folders: Claude reads `project_info`, makes a one-file live fix (logged as "Claude"), and rolls it back after asking. In a local-only folder, the live tools refuse. |
| **8. SFTP** | `ssh2-sftp-client` + SSH keys. | Engine tests also pass on a local SFTP test server. |
| **9. Polish** | Kurdish/English UI, dark mode, shortcuts (Ctrl+O open folder, Ctrl+S save, Ctrl+Shift+D deploy), a Windows installer and Start-menu shortcut. | You work a whole day on two sites without another editor or FTP program. |

## 7. Engine tests (they must pass before any real server)

`npm test` starts a **local FTP server** (npm `ftp-srv`, test-only), and in phase 8 an SFTP server. Their temp folders look like a real site: code + locked `data/db.sqlite` + locked `uploads/photo.webp`. Every command is logged. The tests check:

1. A first deploy uploads every deployable file byte for byte; excluded files are not sent.
2. **Locked paths stay byte-for-byte untouched** after every kind of action, and `assertWritable` throws for them.
3. No changes → 0 uploads; one change → exactly 1.
4. With free-hosting settings, **no DELETE is sent before an upload**.
5. 25% of uploads refused at random (553): everything still arrives.
6. One file always refused: it is named, and everything else is uploaded.
7. A failing check (a PHP syntax error): nothing is uploaded, and the error is returned.
8. A live edit makes a backup, and rollback restores the exact old bytes.
9. A wrong password: a clear error, no retry loop, and the secret nowhere in output or logs.
10. Read-only actions send no write commands.
11. Two projects never mix; a local-only project can't reach any server.
12. The MCP server picks the project from the working folder, refuses in unknown folders, and refuses locked paths.
13. Opening a folder writes nothing into it unless "Keep settings in the folder" is on.

## 8. First real use

- [ ] Change the Aqarat FTP password in the hosting panel (it was shown in a chat).
- [ ] Engine tests pass.
- [ ] **Open folder…** → `C:\xampp\htdocs\aqarat` → **Connect live server** (enter the new password) → back up the locked files → Status → Deploy → Verify → open the live site in a browser.
- [ ] Open a second, local-only folder and check that no live action is possible there.
