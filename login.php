<?php
// Version 1.0 - Login-Einstieg
// Die eigentliche Anmeldung liegt in index.php. Diese Adresse leitet dorthin weiter
// und behält dabei Parameter wie ?error= bei. Vector schickt die Adresse der aktuellen
// Seite zurück, deshalb wird bewusst auf /index.php weitergeleitet.
$ziel = '/index.php';
if (!empty($_SERVER['QUERY_STRING'])) {
    $ziel .= '?' . $_SERVER['QUERY_STRING'];
}
header('Location: ' . $ziel, true, 302);
exit;
// Version 1.0 - Login-Einstieg
