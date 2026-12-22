<?php
require_once '../config.php';
require_once '../db.php';

$user = current_user();
user_is_team($user['id']);

function current_user() {
    if (!isset($_SESSION['user'])) {
        header('Location: login.php');
        exit;
    }
    return $_SESSION['user'];
}

function user_is_team(string $key) {
    $teamroles = ["admin", "developer", "designer", "moderator"];
    $st = db()->prepare('SELECT role FROM kr_roles WHERE user_key = ?');
    $st->execute([$key]);
    $row = $st->fetchAll();

    $role_list = array_column($row, 'role');
    $user_roles = array_intersect($role_list, $teamroles);

    if (!empty($user_roles)) {
    } else {
        header('Location: ../index.php');
        exit;
    }
}