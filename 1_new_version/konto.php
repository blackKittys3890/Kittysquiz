<?php
require_once '../db.php';

function canonical_key(string $key) {
    $st = db()->prepare('SELECT profile_key FROM kr_links WHERE login_key = ?');
    $st->execute([$key]);
    $profil = $st->fetchColumn();  
    return $profil ?: $key;
}