async function ladeHallo() {
    const antwort = await fetch("api/hallo.php");
    const daten = await antwort.json();
    document.getElementById("ausgabe").textContent = daten.nachricht + " (" + daten.zeit + ")";
}

ladeHallo();