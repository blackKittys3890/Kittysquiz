// Version 1.0
// Zurück-nach-oben-Knopf: erscheint nach 400 px Scrollen, per Tastatur bedienbar.
(function () {
    var knopf = document.createElement('button');
    knopf.type = 'button';
    knopf.className = 'zurueck-oben';
    knopf.setAttribute('aria-label', 'Nach oben');
    knopf.textContent = '↑';
    document.body.appendChild(knopf);
    function pruefe() {
        knopf.classList.toggle('sichtbar', window.scrollY > 400);
    }
    knopf.addEventListener('click', function () {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
    window.addEventListener('scroll', pruefe, { passive: true });
    pruefe();
})();
// Version 1.0
