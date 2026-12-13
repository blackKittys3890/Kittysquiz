<?php
require_once '../config.php';
unset($_SESSION['user']);
header('Location: login.php');
exit;