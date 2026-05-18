# BayanihanHub

BayanihanHub is a PHP-based community fundraising and support platform built for local help campaigns. It includes user registration, campaign creation, donations, messaging, admin review, and email support via PHPMailer.

## Key Features

- Login and registration with role-based access
- User dashboard and campaign management
- Campaign listing, creation, review, and donation
- Messaging system between users
- Admin pages for pending approvals, campaign review, and user management
- PHPMailer integration for email features
- Session handling with local writable session folders for Windows/XAMPP
- Auto-database migration support for older installs

## Installation

1. Copy the project folder to your local web server directory, for example:
   `C:\xampp\htdocs\BayanihanHub`

2. Start XAMPP services:
   - Apache
   - MySQL

3. Import the database schema:
   - Open `http://localhost/phpmyadmin`
   - Create a database named: `bayanihanhub`
   - Import `init_db.sql`

4. Configure the database connection if needed:
   - Open `config.php`
   - Update `$DB_HOST`, `$DB_NAME`, `$DB_USER`, and `$DB_PASS` to match your local MySQL settings

5. (Optional) Create an admin account:
   - Visit `http://localhost/BayanihanHub/setup_admin.php`

6. Open the site:
   - `http://localhost/BayanihanHub/`

## Configuration

- `config.php` contains database settings and session handling logic
- `phpmailer/` contains PHPMailer library files used by email-related pages
- `mail_config.php` is available for email configuration when SMTP is enabled
- `sessions/` stores session files if the default PHP temp folder is unavailable

## Project Structure

- `index.php` — Homepage with login-aware CTA and navigation
- `register.php` — User registration page
- `login.php` — Authentication page
- `logout.php` — Session logout handler
- `dashboard.php` — User dashboard
- `campaigns.php` — Campaign listing and details
- `create_campaign.php` — Add new campaign
- `donate.php` — Donation handling page
- `messages.php` — User messaging interface
- `notifications.php` — Notification center
- `admin/` — Admin pages (`pending.php`, `review.php`, `users.php`)
- `partials/` — Shared layout elements (`header.php`, `footer.php`)
- `uploads/` — User-uploaded files and media
- `init_db.sql` — Database schema
- `migrate_v3.sql` — Legacy migration script

## Notes

- This project is designed for XAMPP on Windows, but can be adapted to other PHP/MySQL environments.
- Make sure the `sessions/` folder is writable by PHP when using the app locally.
- If your MySQL user has a password, update `config.php` before launching the site.

## License

This repository does not include a license file. Add one if you want to specify usage terms.
