<?php
require_once '../config.php';

$state = bin2hex(random_bytes(16));
$_SESSION['oauth_state'] = $state;

$loginUrl = 'https://discord.com/oauth2/authorize?' . http_build_query([
    'client_id'     => DISCORD_CLIENT_ID,
    'redirect_uri'  => DISCORD_REDIRECT_URI_NEU,
    'response_type' => 'code',
    'scope'     => 'identify email guilds.join',
    'state'         => $state,
]);

?>

<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Anmelden</title>
</head>
<body>
    <a href="<?= htmlspecialchars($loginUrl) ?>">Discord Login</a>
</body>
</html>
