async function ladeSpieler() {
    const antwort = await fetch("api/spieler.php");
    const spieler = await antwort.json();

    const liste = document.getElementById("spielerliste");

    spieler.forEach((s) => {
        const eintrag = document.createElement("li");
        eintrag.textContent = s.name + ": " + s.punkte + " Punkte ";
        liste.appendChild(eintrag);
    });
}

ladeSpieler();