<?php
header("Content-Type: applucation/json; charset=UTF-8");

echo json_encode([
    "nachricht" => "Hallo aus PHP",
    "zeit" => date("H:i:s"),
]);