<?php
require __DIR__ . '/lib/db.php';
staff_signout();
header('Location: ' . BASE_URL . '/staff.php');
