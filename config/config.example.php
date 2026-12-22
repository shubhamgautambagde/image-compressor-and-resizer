<?php
/* Copy to config.php and fill in real values for production (MySQL).
   While config.php is absent the app runs in labelled SQLite DEMO mode.
   Never commit config.php — it is gitignored. */
return [
    'app_name' => 'PixelPress Images', // generic placeholder brand — rename to your own
    'driver' => 'mysql',
    'db_host' => '127.0.0.1', 'db_port' => 3306,
    'db_name' => 'your_database', 'db_user' => 'your_db_user', 'db_pass' => 'your_db_password',
    'demo_mode' => false,
    'base_url' => '',           // e.g. https://example.com (owner-supplied)
    'mail_from' => '',          // email is NOT connected in this build
    'max_upload_mb' => 10, 'guest_max_files' => 10, 'account_max_files' => 30,
    'guest_hourly_limit' => 60, 'expiry_days' => 30, 'max_dimension' => 12000, 'max_pixels' => 60000000,
    'currency' => 'INR',        // pricing shown in the app is SAMPLE only
];
