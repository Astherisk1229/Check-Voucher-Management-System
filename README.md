# DK Trading — Check Voucher Management System

A single-user check voucher system for DK Trading, Isulan, South Cotabato.
Download the installer, run it, and the voucher form opens. Nothing else to
install — no XAMPP, no database server, no configuration.

---

## For the office: installing

1. Open the [Releases page](../../releases) and download
   `DKTradingCheckVoucher-Setup-x.y.z.exe`.
2. Run it. **Windows will warn that the publisher is unknown** — click
   **More info**, then **Run anyway**. This is expected: the installer is not
   code-signed, which is a paid yearly certificate we have not bought.
3. Open **DK Trading Check Voucher** from the desktop.

Your vouchers are stored in your own user folder, not in the program folder,
so updating or uninstalling the program never deletes them.

To update later, download the newer installer and run it over the top.

---

## For developers

### Running it

You need PHP 8.1 or newer with `pdo_sqlite` (enabled by default in most builds).

```bash
php bin/startup.php                     # creates the database on first run
php -S 127.0.0.1:8750 -t public router.php
```

Then open <http://127.0.0.1:8750/>.

By default the database is written to `./data/`. To put it elsewhere, set
`CVMS_DATA_DIR`. Set `CVMS_DEBUG=1` to show errors on screen.

### Cutting a release

```bash
git tag v1.0.0
git push origin v1.0.0
```

GitHub Actions builds the installer on a Windows runner — it downloads the
portable PHP runtime, verifies `pdo_sqlite` loads, lints every PHP file,
smoke-tests a clean first launch, compiles the Inno Setup script, and
publishes the `.exe` to Releases. No one on the team needs Windows to do this.

### Layout

```
dk-cvms/
├── bin/startup.php        Runs before the server: install + backup
├── config/config.php      Letterhead, colours, app settings
├── database/              schema.sql + seed_accounts.sql (applied automatically)
├── installer/setup.iss    Inno Setup script
├── launcher/
│   ├── start.vbs          Hides the console window
│   └── start.cmd          Free port, start PHP, wait, open app window
├── router.php             Router for PHP's built-in server
├── src/
│   ├── Paths.php          Where writable data lives
│   ├── Database.php       SQLite connection and pragmas
│   ├── Installer.php      First-run install, launch-time backup
│   ├── VoucherRepository.php
│   ├── bootstrap.php      Autoloader and helpers
│   └── layout.php
└── public/                Document root
    ├── index.php          Dashboard
    ├── voucher_new.php    Entry form
    ├── voucher_list.php   Search and reprint
    ├── voucher_print.php  A4 two-copy print view
    ├── accounts.php       Chart of accounts
    ├── health.php         Readiness probe for the launcher
    └── assets/
```

---

## Three things to understand before changing anything

### 1. Voucher numbers come from `voucher_sequence`, not `AUTOINCREMENT`

`VoucherRepository::save()` opens a `BEGIN IMMEDIATE` transaction, reads the
sequence row, writes the voucher and its lines and checks, and only then
increments the counter. If anything fails, the whole transaction rolls back
and the number is **not** consumed.

SQLite has no row locks, so there is no `SELECT ... FOR UPDATE`.
`BEGIN IMMEDIATE` takes a write lock at transaction start, which blocks a
second writer until the first finishes; `PRAGMA busy_timeout` makes that
second writer wait rather than fail.

`AUTOINCREMENT` would advance on failed inserts, leaving gaps in the printed
series — and a missing voucher number reads to an auditor as a destroyed
document. The `vouchers.id` column *does* have gaps. That is fine and
expected. The printed `voucher_no` does not.

**Do not** replace this with `SELECT MAX(voucher_no) + 1`. Read-then-write is
not atomic, and a double-clicked Save button is enough to issue one number
twice.

Verified: 14 concurrent saves produced 14 distinct contiguous numbers with no
duplicates, and a deliberately failed write left the counter untouched.

### 2. `PRAGMA foreign_keys = ON` is load-bearing

SQLite disables foreign keys by default, unlike MySQL. Without that pragma a
voucher line referencing a non-existent account inserts happily and silently
corrupts the voucher. It is set in `Database::connection()` and must stay on
every connection.

### 3. Account titles are snapshotted onto each line

`voucher_lines` stores both `account_id` and `account_title_snapshot`. The
snapshot is what prints. Rename an account in 2029 and a reprint of a 2026
voucher still shows the 2026 title, still matching the signed copy in the
filing cabinet. Accounts are **retired** (`is_active = 0`), never deleted.

---

## Printing

Plain HTML with `@page { size: A4 }` and millimetre dimensions — no PDF
library — so the layout can be adjusted against the paper form in seconds.

**Print settings**, set once on the office PC:

- Paper: **A4**
- Scale: **100%**, not "Fit to page"
- Margins: **Default** (the stylesheet sets them)
- Headers and footers: **OFF**, or the URL prints across the form

**Layout budget:** each copy is 137mm, plus a 6mm cut band = 280mm, inside
A4's 283mm printable height. Content measures about 133mm against a 137mm
box. A voucher with more than 7 payment lines or 5 checks will not fit — those
need a continuation sheet. Re-check this budget if you change any dimension in
`print.css`, or the second copy spills onto page 2.

Open `/voucher_print.php?demo=1` to see the layout with sample data.

---

## Still to do before going live

- Replace `database/seed_accounts.sql` with DK Trading's real chart of
  accounts. The 20 entries there are placeholders.
- Drop the company logo in as `public/assets/img/logo.png`. The letterhead
  already has the slot and prints a dashed placeholder until you do.
- Replace `public/assets/img/app.ico` with the company icon.
- Print `?demo=1` against the real paper form and adjust the values marked
  `ADJUST` in `print.css` until they match.
- Add the login screen. The `users` table and a default `admin` / `changeme`
  account already exist; nothing enforces them yet.
