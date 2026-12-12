<?php

$teamroles = ["Admin", "Developer", "Designer", ""]
function current_user() {
    if (!isset($_SESSION['user'])) {
        header('Location: ../login.php');
        exit;
    }
    return $_SESSION['user'];
}

function user_is_team() {
    if (auth_is_admin()) {
        return true;
    }
}