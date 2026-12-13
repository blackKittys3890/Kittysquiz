// Version 1.0
// Meldet einen Spielerfolg an den Server. Fehler werden still ignoriert.
function couchErfolg(code, wert) {
    var body = 'code=' + encodeURIComponent(code) + (wert !== undefined ? '&wert=' + encodeURIComponent(wert) : '');
    fetch('/couch/erfolg.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body,
        credentials: 'same-origin'
    }).catch(function () {});
}
