<?php

$teamroles = ["admin", "developer", "designer"];
function current_user() {
    if (!isset($_SESSION['user'])) {
        header('Location: ../login.php');
        exit;
    }
    return $_SESSION['user'];
}

function user_is_team() {
    if (GET_$()) {
        return true;
    }
}