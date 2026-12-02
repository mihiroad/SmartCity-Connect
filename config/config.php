
<?php
// Database Connection
require_once __DIR__ . '/database.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define("SITE_NAME", "SmartCity Connect");
define("BASE_URL", "/city_problem/");

define("UPLOAD_PATH", __DIR__ . "/../uploads/");

?>
