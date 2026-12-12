<?php

header("Content-Type: application/json; charset=UTF-8");

$spieler = [
    ["name" => "Anna", "punkte" => 12],
    ["name" => "Ben", "punkte" => 7],
    ["name" => "Lena", "punkte" => 15]
];

echo json_encode($spieler);