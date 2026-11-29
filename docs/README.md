# accvote — Current System Guide

`accvote` is the Aklan Catholic College voting application in this folder. It is a plain PHP 8.3 application with vanilla JavaScript and CSS, PDO data access, MariaDB/MySQL for local XAMPP development, and PostgreSQL support for production.

## Local setup

- Place the project at `C:\xampp\htdocs\voting-app3-qoder`.
- Create the local database from `database/schema.mysql.sql`.
- Open `http://localhost/voting-app3-qoder/`.
- The fresh schema includes the six faculties, twelve programs, four year levels, the current calendar school year, and one demo student.

The PostgreSQL fresh-install schema is `database/schema.sql`. Existing databases use the paired files under `database/migration_*.sql` and `database/migration_*.mysql.sql`.

## Student access

Administrators preload students individually or through the Students panel's CSV/XLSX import. Imported records are always `unregistered` with no password.

Registration is an activation flow:

1. The student enters an existing nine-digit student ID.
2. The application displays the official full name, faculty, program, school year started, and year level as read-only fields.
3. The student may correct the year level and sets a new password.
4. A year-level correction requires confirmation on the client and again on the server.
5. Activation verifies the password, marks the account active, and clears any forced password-reset flag.

Unknown, incomplete, suspended, dropped, graduated, and already-active records cannot be claimed. A confirmed correction to a `normal` account stores the `repeating` lifecycle so later logins do not overwrite the chosen level. Existing repeater lifecycle statuses are preserved.

Normal accounts recompute their year level from their starting school year during login. A normal account beyond the four-year window is graduated and suspended by the login lifecycle gate. Repeater lifecycle statuses keep their student-managed year level.

## Roster import

The admin Students panel supports `.csv` and `.xlsx` files. SheetJS parses spreadsheets in the browser; CSV parsing is quote-aware. Both paths normalize the same headers and values.

- Client limits: 5 MB and 2,000 data rows.
- Server limit: 2,000 rows, independently enforced.
- Validation covers student ID, name, faculty, program/faculty relationship, school year, lifecycle, year level, and email.
- Existing IDs and later duplicates in the same file are skipped, never overwritten.
- Valid rows are inserted in one transaction.
- The result lists each skipped spreadsheet row and the reason.

Import requires an authenticated admin, a valid CSRF token, and is rate-limited. Values are inserted with prepared statements. CSV exports and templates neutralize spreadsheet formula prefixes.

## Elections

New Election opens the shared election-day setup for SSG and every faculty DSG organization. The administrator chooses one date; the server applies the fixed 8:00 AM–5:00 PM Asia/Manila window. Starting the day requires every organization to be configured and publishes the batch atomically.

Election statuses transition on the server at request time:

- Draft
- Upcoming
- Ongoing
- Ended

A started organization cannot have another Upcoming or Ongoing election. Ballots, votes, and submitted-ballot locks remain intact when an election ends. A cutoff tie is reported as a Tie label and leaves the tied seat unfilled; there is no special re-run workflow.

## Results and reports

Public and student results use one server-side rule: only elections targeted at the current school year are shown. `always` publishes until expiry, `after` waits until the election closes, and `never` stays private; both public modes expire exactly one calendar month after `end_date`. The January rollover hides the prior school year even if its one-month window has not fully elapsed.

Results & Reports provides:

- General: every candidate with election, position, ranking, name, and vote count.
- School-wide SSG: winners only.
- Faculty DSG: winners only, grouped by faculty.

All winners are supported when a position has multiple seats. A tie at the final winning cutoff is flagged. General report sections start on separate printed pages; winners-only reports may flow continuously. The only document action is print/preview.

## Maintenance and safety

Cleanup is automatic and runs lazily on web requests at most once per Manila calendar day. It prunes drafts only for terminal elections, old login attempts, and old activity logs in one transaction. Active-election drafts are protected, and votes and ballot submissions are never removed.

The application preserves CSRF checks, rate limiting, hardened sessions, prepared statements, security headers, output escaping, ballot locks, anonymous ballot storage, and CSV-injection protection.

## Verification

Focused contracts:

```sh
C:\xampp\php\php.exe tests\student_activation_import_contract.php
C:\xampp\php\php.exe tests\student_program_contract.php
```

Full local HTTP and fixture-restoration suite:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\tests\http_smoke.ps1
```

The smoke suite snapshots and restores its fixtures. It must finish its restoration epilogue, including exact maintenance-table restoration and election-schedule verification, before a run is considered successful.
