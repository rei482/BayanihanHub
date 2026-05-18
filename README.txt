=========================================================
  BayanihanHub — Fixed & Improved (v4 + PHPMailer)
=========================================================

WHAT WAS FIXED
--------------
1. "Join Free" button in the hero section is now HIDDEN when
   the user is already logged in.

2. The entire "Ready to make a difference?" CTA section is
   now HIDDEN when the user is already logged in.

3. CSS fixes added to prevent cut-off text in:
   - User welcome boxes (.user-box, .welcome-box)
   - Message boxes (.message-box)
   - Nav role badges and user info spans
   - Dashboard welcome area

4. The shared partials/header.php already provides a
   consistent, fixed header with login/logout toggling,
   active nav highlighting, and an unread-messages badge.
   It is included on all non-index pages.

5. index.php has its own matching header (dark navy style)
   with login-state-aware nav — same UX, same logo, no shift.

HOW TO INSTALL
--------------
1. Extract this folder to:
   C:\xampp\htdocs\bayanihanhub_fixed\

2. Open XAMPP Control Panel and START:
   - Apache
   - MySQL

3. Import the database:
   a. Open http://localhost/phpmyadmin
   b. Create a database named: bayanihanhub
   c. Click "Import" and select: init_db.sql

4. (Optional) Create an admin account:
   http://localhost/bayanihanhub_fixed/setup_admin.php

5. Open the site:
   http://localhost/bayanihanhub_fixed/

FOLDER STRUCTURE
----------------
bayanihanhub_fixed/
├── admin/             Admin pages (pending, review, users)
├── partials/          Shared header.php and footer.php
├── phpmailer/         PHPMailer library
├── uploads/           User-uploaded files (docs, faces)
├── config.php         DB settings, session, helper functions
├── style.css          Global stylesheet
├── index.php          Homepage (login-aware)
├── campaigns.php      Campaign listing & detail
├── dashboard.php      User dashboard
├── login.php          Login form
├── register.php       Registration form
├── logout.php         Session logout
├── messages.php       Messaging system
├── create_campaign.php  Campaign creation
├── donate.php         Donation handling
├── init_db.sql        Database schema
└── README.txt         This file

EXPECTED BEHAVIOR AFTER LOGIN
------------------------------
✓ "Join Free" button disappears from hero section
✓ "Ready to make a difference?" section disappears
✓ Nav shows: Home | Campaigns | Dashboard | Messages | Logout
✓ No text cut off in header or dashboard welcome
✓ Logo and layout stay fixed when navigating between pages
=========================================================
