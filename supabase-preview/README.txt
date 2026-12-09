SCENIUM SUPABASE SECRETARY PREVIEW

INSTALL
1. Extract the ZIP. It contains a folder named supabase-preview.
2. Copy that folder into C:\xampp\htdocs\scenium\.
3. Confirm this file exists:
   C:\xampp\htdocs\scenium\supabase-preview\login.php
4. Keep the existing password file:
   C:\xampp\scenium-private\database-password.txt
5. Start Apache and connect to the internet.
6. Open http://localhost/scenium/supabase-preview/login.php
7. Sign in using an existing Active Corporate Secretary account from the imported snapshot.

Do not overwrite the original scenium/config.php or scenium/login.php.
The config.php INSIDE supabase-preview belongs only to this preview.
The preview reuses /scenium/style.css and adds its own scoped preview.css.

WHAT IS CONVERTED
- Email/password login, preserving imported password hashes.
- Separate PHP session, independent of original MySQL login and earlier login test.
- Fresh account-status and role check against Supabase on each request.
- Secretary dashboard layout and seven existing cards.
- Read-only PostgreSQL calendar and selected-date booking details.
- Month navigation, Today, View More popup, date selection, Close/Esc.
- POST/CSRF-protected logout, affecting only the preview session.

NOT YET CONVERTED
The seven management cards open an explicit awaiting-conversion page.
They do not lead to MySQL pages. Staff/customer management, bookings,
assignments, attendance, payments, and notifications need their own migration.
Google/Facebook auth, registration, password reset, and other role dashboards
are not included. No Supabase Auth accounts are created by this PHP login.
Existing fixed 2026 holiday entries are preserved; not an automatic holiday feed.

TEST
1. Active Secretary login opens the preview dashboard.
2. Wrong password is rejected.
3. A valid Owner account is not allowed into this Secretary preview.
4. Compare December 2026 against the imported booking snapshot.
5. Use previous/next month and Today.
6. Click a date, check its details, close with Close or Esc.
7. View More opens the currently selected date's details.
8. Click a management card: awaiting-conversion message, then Back.
9. Log out. Opening the dashboard URL again should return to login.
10. The original MySQL website and its session should be unchanged.

DATA NOTES
The Supabase records are an exported snapshot, not a live sync with MySQL.
Bookings added/changed in MySQL after the export will not appear here.
Gray dates follow the 7-day rule, including dates with existing bookings.
The preview connection is session-level read-only. No records are changed.
The setup uses the existing postgres connection only for local migration tests;
before production, provision a restricted application DB role, verify TLS
certificates, and complete application-level authorization throughout all modules.

VALIDATION LIMITS
The package was checked for converted queries, file references, and JavaScript
syntax. It was not run against your Supabase database or in your XAMPP PHP runtime.
