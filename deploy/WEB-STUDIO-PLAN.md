# Plan: **Web Studio**, your own AI IDE for web development + server file management (laptop, XAMPP, Claude Code)

**What it is:** a reusable app for **every** website you build, not just one. Each site is a **project**: a local folder plus its live server. One window gives you:

- the local files (XAMPP),
- the live server over FTP, FTPS or SFTP,
- an editor, a diff, a preview and deploy,
- backups and rollback,
- **Claude Code** working on all of it.

**Not involved:** GitHub. Aqarat is just the first project.

**How to build it:** open Claude Code in an **empty folder** for the app, e.g. `C:\web-studio`, put this file there, and say:

> Read `WEB-STUDIO-PLAN.md` and build Web Studio phase by phase. Test each phase before starting the next.

---

## 0. What is already on the laptop

| Installed | Role |
|---|---|
| **Node.js** | The whole app: a local server, a browser UI, the transfer engine and Claude's tools. |
| **XAMPP** | Local PHP sites at `http://localhost/<site>`, `php -l` syntax checks (`C:\xampp\php\php.exe`), and the Apache and PHP error logs. MySQL/MariaDB is there for projects that use it. |
| **Python** | Not needed by the app. It stays available to projects and helper scripts. |
| **Claude Code** | The AI inside the IDE (section 5). It uses your Claude login, so no extra API bill. |

The app lives in `C:\web-studio`, never inside `htdocs`, so Apache never serves it. Its private data (passwords, backups, logs, manifests) lives in `%USERPROFILE%\.web-studio\`.

## 1. Projects: one profile per website

Each website gets a small profile file **inside its own folder**: `.webstudio.json`. It holds no secrets, so it's safe to keep with the site.

```json
{
  "name": "Aqarat",
  "local": "C:/xampp/htdocs/aqarat",
  "preview": "http://localhost/aqarat",
  "live": {
    "url": "https://ramyar-salah.freedev.app/aqarat/",
    "protocol": "ftp",
    "host": "ftpupload.net",
    "port": 21,
    "user": "if0_42415778",
    "dir": "/htdocs/aqarat",
    "tls": "try"
  },
  "locked":  ["data/", "uploads/"],
  "exclude": [".git/", ".github/", "tests/", "node_modules/", "*.md", ".gitignore", ".webstudio.json"],
  "deployFrom": ".",
  "build": null,
  "checks": ["php-lint"],
  "hostQuirks": { "noDeleteBeforeUpload": true, "maxConnections": 1, "browserOnlyLiveSite": true }
}
```

| Field | Meaning |
|---|---|
| `protocol` | `ftp`, `ftps` or `sftp`, so it works with free hosts, cPanel hosts and VPS servers. |
| `locked` | Paths on the server the app will **never** write to or delete: databases, user uploads, `.env`, config. Download only. |
| `build` | Optional command run before deploy, e.g. `npm run build`. Then `deployFrom` is the output folder, e.g. `dist`. For PHP or plain-HTML sites, leave it `null` and deploy the folder as is. |
| `checks` | Checks that must pass before upload: `php-lint`, `json-valid`, `html-basic`, or a project command such as `npm test`. |
| `hostQuirks` | Per-host safety settings. The defaults are the safe ones that work everywhere. |

- **Adding a project:** a **New project** wizard asks for the folder, the live details and the password. It suggests `locked` paths by spotting `data/`, `uploads/`, `storage/`, `wp-content/uploads/`, `.env` and `*.sqlite`. Then it writes `.webstudio.json`.
- **Opening a project:** a list of recent projects, or open any folder that contains a `.webstudio.json`.
- **Passwords and keys:** one per project, saved **encrypted with Windows DPAPI**, so only your Windows account can decrypt them, in `%USERPROFILE%\.web-studio\secrets\`. Never in the project folder, never sent to the browser, never logged. SFTP can use an SSH key file instead.

## 2. The window

```
┌─────────────────┬──────────────────────────────────────┬──────────────────────────┐
│ Project: Aqarat ▾│  Editor (tabs)                      │  Claude                  │
│ LOCAL           │  local file ●  /  live file ☁         │  (Claude Code session    │
│  …              │  side-by-side diff: local ↔ live      │   in the project folder, │
│ LIVE ☁          ├──────────────────────────────────────┤   with live-server tools)│
│  …  data/ 🔒    │  Preview (phone / tablet / desktop)   │                          │
│                 ├──────────────────────────────────────┤                          │
│                 │  Deploy · Backups · Server · Logs     │                          │
└─────────────────┴──────────────────────────────────────┴──────────────────────────┘
```

| Panel | What it does |
|---|---|
| **Project switcher** | Change websites. Everything (trees, preview, deploy, Claude) follows the selected project. |
| **Local files** | A tree of the project folder: open, create, rename, delete (to the Recycle Bin). It marks files that differ from live (●). |
| **Live files** | A tree of the server folder. Open, download, upload, rename, delete. Locked paths show 🔒 and are view and download only. |
| **Editor** | Monaco (the editor inside VS Code). A live file opens over the connection, and Save uploads it through the safe engine. Diff local ↔ live for any file. |
| **Preview** | An iframe of the project's `preview` URL, with device sizes and auto-reload on local save. **Open live site** opens the real site in your browser, since some hosts block non-browser requests. |
| **Deploy** | Run `build` if set → run `checks` → upload the changes, with progress and retries → Verify. |
| **Backups** | Every live change, by time and by who made it (you or Claude). Roll back a file or a whole deploy. Download locked files, such as the live database, as backups. |
| **Server** | XAMPP: Apache and MySQL status, start/stop (`C:\xampp\apache_start.bat`, `apache_stop.bat`, `mysql_start.bat`, `mysql_stop.bat`), a tail of `C:\xampp\apache\logs\error.log` and `C:\xampp\php\logs\php_error_log`, and the PHP version. |
| **Claude** | A Claude Code terminal in the project folder (section 5). |

## 3. The safe engine (`core/`): every live action goes through it

The buttons, the editor and Claude's tools all call this one module, so the rules exist once:

1. **Locked paths.** `assertWritable(project, path)` guards every upload, delete, rename and mkdir. It throws for the project's `locked` paths, `..` tricks, or anything outside the project's server folder. Unit-tested.
2. **Backup first.** Before any overwrite, delete or rename, the current server copy is downloaded to `%USERPROFILE%\.web-studio\backups\<project>\<time>\…`. The last 50 changes are kept per project.
3. **Checks before upload.** The project's `checks`: `php -l` with XAMPP's PHP, JSON parse, or the project's own command. If one fails, **nothing** is uploaded and the error shows in the editor.
4. **Upload in place.**
   - FTP/FTPS uses npm `basic-ftp`; SFTP uses `ssh2-sftp-client`.
   - Upload straight onto the final name. With `noDeleteBeforeUpload`, never delete first.
   - Respect `maxConnections`. Create missing folders.
5. **Retries.**
   - Up to 5 tries per file, waiting 2, 5, 10, 20 and 30 seconds, reconnecting if needed.
   - One more pass at the end.
   - Failures are named, and everything else stays uploaded.
6. **Only what changed.** A per-project manifest (path → sha256 + size) decides what Deploy sends. Verify compares server sizes.
7. **Confirmation** in the UI for delete, rename, rollback, and deploys of more than 20 files.
8. **Activity log** per project: time, who (you or Claude), action, files, result.
9. **Login failures stop immediately.** No retry loops, because hosts lock accounts. The message says how to update the password in the project's settings.

## 4. Starting points for common hosts (the wizard offers them)

| Host type | Typical settings |
|---|---|
| Free hosting (InfinityFree-style, like Aqarat's) | FTP 21, TLS "try", `maxConnections: 1`, `noDeleteBeforeUpload: true`, `browserOnlyLiveSite: true`, server folder under `/htdocs` |
| cPanel shared hosting | FTPS 21 or SFTP 22, `maxConnections: 3`, server folder under `/public_html` |
| VPS (Linux) | SFTP 22 with an SSH key, `maxConnections: 4`, server folder e.g. `/var/www/<site>` |

## 5. Claude inside the IDE (works in any project, and in Claude Code outside the app too)

**Claude Code in the terminal panel:** `xterm.js` in the browser + `node-pty` on the server run `claude` in the **current project's folder**. It uses your Claude login and every Claude Code feature.

**Live-server tools for Claude: one MCP server for all projects.**

- `C:\web-studio\mcp\server.mjs` exposes the safe engine as tools:
  - `live_ls`, `live_read`, `live_diff`, `live_status`, `live_verify`, `live_backup`;
  - `live_write`, `live_deploy`, `live_delete`, `live_rename`, `live_rollback`;
  - `local_preview_url`, `xampp_status`, `xampp_error_log`.
- It works out **which project** from the folder Claude is running in: the nearest `.webstudio.json` going up from the current folder. In a folder without one, every tool says "No Web Studio project here. Create one in the app."
- **Register it once for every project**, at user scope:
  `claude mcp add --scope user web-studio -- node C:/web-studio/mcp/server.mjs`
  Then even a plain Claude Code session started in any project folder, outside the app, has the live tools.

**Permissions** in your user Claude Code settings (`%USERPROFILE%\.claude\settings.json`):
- **allowed without asking:** the read tools, `live_write`, `live_deploy`, `xampp_*`;
- **ask first:** `live_delete`, `live_rename`, `live_rollback`.

**How Claude should work:** the app adds a short section to each project's `CLAUDE.md` when it's created:
1. Work locally and check at the preview URL.
2. Then `live_deploy`, or `live_write` for a one-file live fix.
3. Copy live fixes back into the local folder.
4. Run `live_backup` of locked files before risky changes.
5. Ask the user to check the live site in a browser.

**Phone:** with **Remote Control** on in the Claude desktop app (Settings → Claude Code → Remote Control), a phone session can work in a project folder with the same tools while the laptop is on.

**Alternative, only if you want a built-in chat panel instead of a terminal:** the **Claude Agent SDK** (TypeScript, `@anthropic-ai/claude-agent-sdk`) runs the same agent loop inside the app, and the same MCP server plugs in. It needs an Anthropic API key, billed per use. Model: `claude-opus-5-5`. Follow code.claude.com/docs/en/agent-sdk for the exact API.

## 6. Build phases (test each before the next)

| Phase | Build | Done when |
|---|---|---|
| **1. Skeleton** | `C:\web-studio`: a Node server on **127.0.0.1 only**, a random access token in the URL, `npm start` opens the browser. | It opens locally, and other devices on the Wi-Fi can't reach it. |
| **2. Projects** | The `.webstudio.json` format + validation, the New project wizard, recent projects, DPAPI secrets. | Create two projects; secrets aren't in either folder. |
| **3. Safe engine** | `core/` (section 3) with FTP/FTPS. | **Engine tests pass** (section 7). |
| **4. Local side** | Local tree, Monaco, save, preview with auto-reload, the Server panel (XAMPP) and log tails. | Edit → the preview updates; a PHP error shows in the log panel. |
| **5. Live side** | Live tree, open and save live files, diff, locked folders. | Live save makes a backup; a delete in a locked folder is refused. |
| **6. Deploy + Backups** | Build → checks → deploy with progress → verify; Backups list, rollback, download locked files. | **Aqarat:** deploy, and Verify reports 0 differences, including `assets/img/hero-wash.webp`, `hero-wash-dark.webp` and the splash screens. |
| **7. Claude** | Terminal panel, the MCP server, `claude mcp add --scope user …`, permissions, the `CLAUDE.md` section. | In two different projects Claude makes a one-file live fix (logged as "Claude") and, after asking, rolls it back. |
| **8. SFTP** | `ssh2-sftp-client` support + SSH keys. | The engine tests also pass against a local SFTP test server. |
| **9. Polish** | Kurdish/English UI, dark mode, shortcuts (Ctrl+S save, Ctrl+Shift+D deploy), a desktop shortcut. | You use it a whole day on two sites without another FTP program. |

## 7. Engine tests (they must pass before it touches any real server)

`npm test` starts a **local FTP server** (npm `ftp-srv`, test-only) and, in phase 8, a local SFTP server. Their temp folders look like a real site: code + a locked `data/db.sqlite` + a locked `uploads/photo.webp`. Every command is logged. The tests check:

1. A first deploy uploads every deployable file byte for byte; excluded files are not sent.
2. **Locked paths stay byte-for-byte untouched** after deploy, write, delete, rename and rollback, and `assertWritable` throws for them.
3. No changes → 0 uploads; one change → exactly 1.
4. With `noDeleteBeforeUpload`, **no DELETE is sent before an upload**.
5. 25% of uploads refused at random (553): everything still arrives.
6. One file always refused: it is named, and everything else is uploaded.
7. A failing check (a PHP syntax error): nothing is uploaded, and the error is returned.
8. A live edit makes a backup, and rollback restores the exact old bytes.
9. A wrong password gives a clear error, with no retry loop and the secret nowhere in output or logs.
10. Read-only actions send no write commands.
11. Two projects never mix: a deploy in project A can't touch project B's server folder.
12. The MCP server picks the project from the working folder; outside a project it refuses; and a delete in a locked path returns an error.

## 8. First real use

- [ ] Change the Aqarat FTP password in the hosting panel (it was shown in a chat), then enter the new one in the Aqarat project's settings.
- [ ] Engine tests pass.
- [ ] Aqarat: back up the locked files (the live database) → Status → Deploy → Verify → check the live site in a browser.
- [ ] Add your next website as a second project.
