<?php
require_once __DIR__ . '/session.php';
$_SESSION = [];
session_destroy();
setcookie('crms_remember', '', time() - 3600, '/');
header('Location: login.php');
exit;
