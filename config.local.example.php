<?php
// Copy this file to `config.local.php` on your production host and fill in the
// real values from cPanel → MySQL Databases. `config.local.php` is loaded
// automatically by config.php if it exists, and any constants defined here
// override the defaults. Do NOT commit config.local.php to git.

define('DB_HOST', 'localhost');
define('DB_NAME', 'cpaneluser_aiu_health');
define('DB_USER', 'cpaneluser_aiuuser');
define('DB_PASS', 'put-real-password-here');
