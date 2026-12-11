# EvenzA – Event Registration & Attendance System (PHP + MySQL)

## Run it in XAMPP
1. Copy the `evenza` folder into `C:\xampp\htdocs\evenza`.
2. Start Apache and MySQL.
3. **If you already have an EvenzA database/data:** do NOT re-import `database/schema.sql`. In phpMyAdmin select the `evenza` database, open **Import**, and import `database/upgrade_existing.sql`. This safe upgrade adds only missing columns and preserves existing rows.
4. **For a brand-new demo database only:** import `database/schema.sql`. Warning: this demo setup file drops and recreates tables, so it deletes existing table data.
5. Confirm the database settings in `includes/config.php` (default XAMPP: root with an empty password).
6. Open `http://localhost/evenza/`.

### Fixing `Unknown column 'r.payment_status'`
This means the database was not upgraded to the version expected by the PHP pages. Run `database/upgrade_existing.sql` in phpMyAdmin while the `evenza` database is selected, then refresh `participant.php`. Do not add columns one by one and do not run the destructive demo schema over a database with data.

Demo accounts:
- Administrator: `admin@evenza.lk` / `Admin@12345`
- Participant: `kasun@example.lk` / `Event@12345`

Change demo passwords before using this beyond a class demonstration.

## Features
- Public event browsing with category/search filters.
- Participant registration, duplicate-registration prevention, capacity checks, ticket codes and cancellation before an event.
- Simulated payment workflow: no real card details are collected and no real money is processed. Completion confirms the registration and creates a demo reference.
- Participant profile editing with optional phone and profile image (JPG/PNG/WEBP, 2 MB max).
- Admin event CRUD, participant reports per event, concise all-event headcounts and CSV files that open in Excel.
- Attendance and printable/downloadable certificate pages for attendees after completed events.
- Email handoff attempts for registration, payment confirmation and certificate links.

## Email note
The PHP `mail()` function is used without adding a mail library. On a local XAMPP installation, mail will not arrive until a local mail transport is configured in PHP/XAMPP. The app displays a message when it cannot hand the email to the configured mail server. For a university demonstration, show the confirmation in the portal and explain this setup requirement.

## Project structure
- `dashboard.php` – admin dashboard, approvals, check-in and certificate issuance
- `admin_events.php` – create, view, edit and delete events
- `reports.php` – event-wise participant details and Excel-compatible CSV export
- `participant.php` – browse/register/cancel and view tickets/certificates
- `payment.php` – demo-only payment completion
- `profile.php` – profile details and optional picture
- `certificate.php` – printable certificate page; use the browser print dialog to save as PDF
- `database/schema.sql` – schema and demonstration data for a fresh install (destructive to existing tables)
- `database/upgrade_existing.sql` – safe, repeatable upgrade for an existing database

Bootstrap is used for layout. No real payment gateway or external email service is integrated.


## Participant pages in the full version
- `participant.php`: participant dashboard and earned-certificate count.
- `browse_events.php`: separate upcoming events page with registration.
- `my_tickets.php`: separate registrations/tickets page with payment and status.
- `certificates.php`: separate certificate library with the total earned count and view/print-to-PDF links.
- `certificate.php`: individual printable certificate; only issued certificates can be viewed.

For an existing database, back it up and import `database/upgrade_existing.sql` after selecting the `evenza` database. Do not import `schema.sql` over a database containing data because it drops/recreates tables. The demo payment is simulated only. Configure PHP mail in XAMPP for actual email delivery.


### Password reset
- The login page's **Forgot Password?** link opens `forgot_password.php`.
- Reset emails are sent with PHP `mail()`. Configure SMTP/mail in your local PHP/XAMPP setup for actual email delivery.
- The reset link expires after 30 minutes and is single-use. `reset_password.php` includes eye buttons on both password fields to toggle masked/visible text.
- Run `database/upgrade_existing.sql` on an existing database to create the `password_resets` table safely.

### Change Password
The Forgot Password page (`forgot_password.php`) contains one form for the account email, new password, and confirmation. The eye icons show or hide each password. This direct email-based reset is intended only for a university/demo project; a production system should verify ownership using a one-time email reset link before changing a password.



## Multi-seat booking + school-student free tickets
Run these in phpMyAdmin (database `evenza` selected), in this order:
1. `database/upgrade_multi_seat.sql`
2. `database/upgrade_student_letters.sql`

- One person can book up to `MAX_SEATS_PER_BOOKING` (10, in `includes/config.php`) seats per event. Each seat has its own QR; seats booked together are paid together.
- School students choose **School student - No payment** on the event page and upload a recommendation letter (PDF/JPG/PNG/WEBP, 5 MB). They get 1 seat, on their first booking of a paid event.
- Admin reviews letters in **Student letters** (`admin_waivers.php`). Approve = ticket becomes free and the QR appears. Reject = the student can still pay.
- Letters are stored in `uploads/letters/` (blocked from direct access) and opened only through `waiver_file.php` by the admin or the student who uploaded.
