// Version 1.0
// Zeigt einen Knopf „App installieren“, wenn der Browser die Installation anbietet (Chrome, Edge auf Android und PC).
// Auf dem iPhone gibt es diesen Vorgang nicht, dort erscheint stattdessen ein kurzer Hinweis zum Teilen-Menü.
(function () {
    var knopf = document.getElementById('app-installieren');
    var hinweis = document.getElementById('app-hinweis-ios');
    if (!knopf) return;

    var schonInstalliert = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    if (schonInstalliert) return;

    var angebot = null;
    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        angebot = e;
        knopf.style.display = 'inline-block';
    });

    knopf.addEventListener('click', function () {
        if (!angebot) return;
        angebot.prompt();
        angebot.userChoice.finally(function () {
            angebot = null;
            knopf.style.display = 'none';
        });
    });

    window.addEventListener('appinstalled', function () {
        knopf.style.display = 'none';
    });

    var istIphone = /iPhone|iPad|iPod/.test(navigator.userAgent);
    if (istIphone && hinweis) hinweis.style.display = 'block';
})();
