# WebyMail
A PHP Web Mail Client

> **Disclaimer:** WebyMail is provided "as is." While we strive for security, you use this software at your own risk.

---

### Features:
1. Multi-account with just one login
2. Login CAPTCHA Protection
3. Two Factor Protection
4. Reply-To option during email composing
5. HTML signature
6. A modern look
7. An updated and maintained code
8. Easy to install without use of the SSH terminal
9. Possibility to use without MySQL database. SQL Lite is used and some config are stored in PHP config file.
10. Headers check
11. Folders manager
12. Report abuse (spam / phishing) to the sender's ISP with one click

---

- You can monitor the status of this project here:
https://github.com/PeopleInside/WebyMail/releases

- For any question you can use https://github.com/PeopleInside/WebyMail/discussions

- For security policy you can read the right section: [https://github.com/PeopleInside/WebyMail/security](https://github.com/PeopleInside/WebyMail/security/policy)

## Installation
1. Upload the files to your web server.
2. Ensure the `config/` and `data/` directories are writable by the web server.
3. Visit `setup.php` in your browser to configure the application.
4. After setup, `setup.php` is automatically deleted for security.
   - To re-run setup, re-upload the `setup.php` file and visit `setup.php?force=1`.

## Update existing installation
1. **Critical:** Make a backup before updating. Ensure you have a copy of:
   - Your configuration file: `config/config.php`
   - Your database file (path defined in `config.php`)
   - Your encryption key file: `app_secret.wm` (located next to the database)
2. Replace all WebyMail files by FTP with the new release files.
3. Your data and settings are preserved as long as you keep `config/config.php` and your external data directory.

## Security
- A self-hosted proof-of-work captcha is enabled by default on login. To disable it, set `'captcha_enabled' => false` in `config/config.php`.
- Two factor can be disabled in case of login issue also on `config/config.php`
- The application uses a per-installation `app_secret` for encryption of account passwords, recovery data, and session tokens. For security, this secret is stored in an external file (`app_secret.wm`) in the same secure directory as your database.
- When upgrading, preserve your existing `config/config.php` and the directory containing your database and `app_secret.wm`.
- Existing installations will automatically migrate the `app_secret` from `config/config.php` to the new external file upon first run.

### Production Hardening Checklist
- **HTTPS & Reverse Proxy**: Serve WebyMail exclusively over HTTPS. If running behind a reverse proxy (Cloudflare, Nginx, Traefik), configure `'trusted_proxies'` in `config/config.php` so forwarded HTTPS and client IP headers are trusted only from your proxy.
- **Database Outside Webroot**: Store your SQLite database and `app_secret.wm` outside the web-accessible directory (configurable via setup or **Settings → System & Maintenance** by the primary administrator).
- **Web Server Rules**: On Apache, `.htaccess` files protect `config/`, `data/`, `src/`, and `templates/`. On Nginx or other servers, explicitly deny HTTP access to those directories and to `.db` / `.wm` / `.json` files.
- **Remove `setup.php`**: Ensure `setup.php` is removed once installation is complete.
- **Quick Fix Actions**: If the security banner alerts logged-in users to insecure file permissions or disabled login CAPTCHA, clicking **Fix Permissions** or **Enable CAPTCHA** in **Settings → System & Maintenance** safely applies the recommended hardening automatically.

## Changelog (Recent)

### 3.6.4
- **Fluid blue pre-loader, section loader & refreshed light palette.** Introduced a modern relaxing-blue visual polish and a central-dot fluid loader for initial page loads, internal link clicks, message row clicks, account switching, folder navigation, and form submissions, with smooth section transitions and automatic `pageshow` (bfcache) cleanup.
- **Move All to Trash in every non-trash folder & 60-second Undo banner.** Added a **Move all to Trash** action across all non-trash folders (including Sent, Drafts, Archive, and custom folders), backed by a floating bottom **Undo** banner active for 60 seconds. Undo support also covers bulk delete (non-trash), bulk move, unified bulk delete, and single-message delete/move actions (`action=undo_move_batch`).
- **Full Compose-parity signature editor.** Upgraded the Email Signature editor in **Settings** with undo/redo, font family and size controls, text/highlight/reset colors, lists, indentation, alignment, inline link popover, URL/file image insertion with drag-resize (2 MB limit), horizontal rule, blockquote, clear formatting, and HTML source toggle.
- **Thunderbird-style interactive recipient chips.** Updated **To**, **Cc**, **Bcc**, and **Reply-To** fields in Compose (including when editing drafts) to convert addresses into editable chips separated by space, comma, semicolon, Enter, or paste. Clicking any chip edits it inline; invalid addresses are highlighted in red and contacts picker selections stay synchronized.
- **Drafts Back/Cancel navigation fix.** Draft rows (in regular and Unified folders) now open directly in Compose (`edit_draft`) without the intermediate view redirect, and Back/Cancel preserves the originating folder, unified context, and active filter.
- **Fixed "Show images" reload reliability.** Prevented race conditions and session lock stalls when clicking **Show images** (and in the `.eml` preview modal) by releasing the PHP session lock before IMAP I/O, aborting superseded fetches, swapping in a fresh sandboxed `<iframe>`, disabling `CL_EXPUNGE` on read-only view/body disconnects, making source folder validation match canonical names case-insensitively, keeping the banner/message visible with retry controls on failure, and guarding the legacy `initImageProtection()` fallback.
- **Security hardening & PHP 8.6 compatibility.** Strengthened CSP nonce entropy (`random_bytes(16)`), replaced deprecated `X-XSS-Protection` with `0`, stripped CR/LF in redirects, routed `HTTP_REFERER` redirects through `safeRedirectBack()`, replaced deprecated `$http_response_header` usage with `http_get_last_response_headers()` (with fallback), removed deprecated `curl_close()` / `finfo_close()` calls, and updated `requirements_check.php` with `PHP_MAJOR_VERSION`/`PHP_MINOR_VERSION` and PHP 8.4–8.6 `ext-imap` (PECL) guidance.

### 3.6.3
- Added **Report** (red icon) in the message toolbar, in the `.eml` attachment preview modal and in the standalone (Full Tab) `.eml` preview. It detects the sending IP (`Received-SPF` / `Authentication-Results` first, then the `Received` chain from the oldest hop), looks up the abuse contact on RIPEstat (server side) and opens the normal compose page pre-filled with an English abuse report: recipient, subject, incident details, RIPEstat link, received chain and full headers. Report type (Generic / Spam / Phishing), the IP and the optional attachment of the original `.eml` can be chosen in the dialog; nothing is sent until you press **Send**. The *From* account is the one whose address matches the message recipient (`Delivered-To`, `X-Original-To`, `To`, `Cc`).
- The report text is placed **above** the e-mail signature in the compose page (the signature follows it). The dialog also has an optional **Elegant HTML format** check box (with **Align left** as alternative to the centered card). The template is intentionally simple so it also works well when the report is received by a ticket system: a single container with standard tags (`h2`, `p`, `b`, `pre`), "Label: value" lines instead of table layouts, no images or remote resources, and a readable `text/plain` part generated alongside the HTML. The report sets no background and no text colour (semi-transparent greys and a red accent only), so it takes the light or dark theme of the reader's client; when sending, `color-scheme` meta tags and a small fixed `<style>` block are added to the HTML head so dark-mode clients treat the message as dark-capable instead of forcing a white page.
- No change to existing features: new files are `src/AbuseReport.php`, `templates/report_abuse_modal.php`, `templates/report_abuse_compose.php`, `assets/js/report-abuse.js` and `assets/js/report-abuse-compose.js`; existing templates only gained the buttons / includes.

### 3.6.2
- `.eml` attachment previews (modal and standalone Full Tab) now block remote images by default, show the **"External images have been blocked"** banner with a **Show images** button (same behaviour as normal messages), and only load them after an explicit request. Reply / Reply All / Forward on an attached `.eml` keep remote images in the quoted body only if they were accepted.

### 3.6.1
- Added **Unread first** and **Unread only** message filtering across all regular folders and Unified multi-account folders, preserved across pagination and message view/actions.
- Added automatic live unread count synchronization across all Unified folders (`#unified-subfolders`) and per-account folders (`#unified-accounts-list`), including instant updates when reading, composing drafts, deleting, moving, or receiving new emails.

### 3.6.0
- Added raw email headers inspection (**Headers** button, modal, and copy-to-clipboard) inside both the modal and standalone (Full Tab) `.eml` attachment previews.
- Added direct download links for nested attachments inside attached `.eml` emails (`action=eml_attachment`), with improved MIME boundary/preamble parsing and nested `message/rfc822` support in `EmlParser`.
- Added `EmailAuthAnalyzer` to inspect `Authentication-Results` and `Received-SPF` headers: displays a 3-check authentication badge (**SPF**, **DKIM**, **DMARC** in green/orange/red) and an anti-spoofing warning banner when authentication fails, softfails, or sender domains do not align (both in message view and `.eml` previews).

### 3.5.9
- Added missing `debugErrorMessage()` helper in `index.php` so failed login and account validation errors safely return generic messages in production without triggering HTTP 500 errors.
- Hardened `Config::moveDatabase()` (extension checks, control-character filtering, webroot rejection) and restricted database relocation/warning dismissal to the primary administrator (`user_id === 1`), while keeping safe **Fix Permissions** and **Enable CAPTCHA** actions working for any logged-in user via the security alert banner.
- Normalized email/username casing in `Auth` rate-limiting and user lookups (`LOWER(...)`), added session-bound CSRF protection on `login2fa`, sanitized SMTP sender headers (`From:`, `Disposition-Notification-To:`) and folder management inputs, validated account email addresses, and hardened `sanitizeHtml()` against HTML comments and legacy raw-text tags.
- Updated documentation (`README.md` and `SECURITY.md`).

### 3.5.8
- Preserved left-sidebar scroll position on folder navigation and persisted expanded/collapsed unified account states across browser restarts.
- Added non-standard unified folders under Unified Accounts in the sidebar.
- Isolated HTML email and `.eml` attachment previews inside `<iframe sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer">`, hardened SSRF / private-host validation (`HostValidator`), bound existing primary accounts against arbitrary IMAP host login takeover, and hardened `Config::isRequestSecure()` and TOTP enrollment.

**Light mode** 
![Light](https://github.com/user-attachments/assets/b93bbbd8-2350-494b-8125-9b5066266d83)
<img width="1919" height="953" alt="Screenshot 2026-03-01 173625" src="https://github.com/user-attachments/assets/cfcd40ed-5c0b-489a-baea-419f32c0e623" />

**Dark mode**
![Dark](https://github.com/user-attachments/assets/2b7010aa-0f26-444d-b681-95d2a447bb88)
<img width="1919" height="952" alt="Screenshot 2026-03-01 173614" src="https://github.com/user-attachments/assets/da00ceb7-175f-4dbd-ae09-28b91d01e63a" />

---

## Disclaimer

WebyMail is free, open-source software licensed under the [GNU General Public License v3.0](LICENSE) and is provided **"AS IS"** and **"AS AVAILABLE"**, without warranty of any kind, express or implied, including but not limited to the warranties of merchantability, fitness for a particular purpose, title, and non-infringement.

In no event shall the authors, maintainers, or contributors be held liable for any direct, indirect, incidental, special, exemplary, or consequential damages (including, without limitation, loss of data, lost or undelivered emails, account compromise, service interruption, server misconfiguration, or security breaches) arising in any way out of the use of, or inability to use, this software, even if advised of the possibility of such damages.

By installing and using WebyMail, you acknowledge that you do so **at your own sole risk** and that you are solely responsible for:
- Securing and maintaining your hosting environment, PHP/web server configuration, HTTPS/TLS certificates, and firewall rules.
- Regularly backing up your database, `config/config.php`, and `app_secret.wm` encryption key.
- Verifying the suitability and security of the software for your own environment prior to production use.

