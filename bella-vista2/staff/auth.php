<?php
require __DIR__ . '/../config.php';
session_name('bv_staff');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict']);
session_start();
header('Cache-Control: no-store');
