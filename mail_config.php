<?php
/**
 * SMTP / PHPMailer configuration
 *
 * Edit only this file when setting up real email delivery.
 */

define('MAIL_ENABLED', true);                  // Set to true after filling SMTP details

define('MAIL_HOST', 'smtp.gmail.com');          // Example: smtp.gmail.com

define('MAIL_PORT', 587);                       // 587 for TLS, 465 for SSL

define('MAIL_ENCRYPTION', 'tls');               // tls or ssl

define('MAIL_USERNAME', 'masong.burloloy@gmail.com'); // SMTP username / sender email

define('MAIL_PASSWORD', 'abvr wmqa boxb siur');                    // Gmail App Password or SMTP password

define('MAIL_FROM', 'masong.burloloy@gmail.com');     // Usually same as MAIL_USERNAME

define('MAIL_FROM_NAME', 'BayanihanHub');

// Optional reply-to. Leave blank to skip.
define('MAIL_REPLY_TO', '');
define('MAIL_REPLY_TO_NAME', '');
