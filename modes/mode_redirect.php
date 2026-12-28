<?php
// Version 1.1
// Alle Spieler im Raum folgen dem Moduswechsel des Hosts: die Seite prüft regelmäßig den Raummodus
// und leitet bei einem anderen Modus auf dessen Seite weiter.
require_once __DIR__ . '/host_settings_lib.php';

function mode_redirect_script(string $cur): string {
    $seiten = json_encode(hs_mode_urls(), JSON_UNESCAPED_SLASHES);
    $cur = json_encode($cur);
    return '<script>(function () {
    const CUR = ' . $cur . ';
    const PAGES = ' . $seiten . ';
    const code = new URLSearchParams(location.search).get("code") || "";
    const display = new URLSearchParams(location.search).get("host_display") === "1";
    const controlFrame = new URLSearchParams(location.search).get("host_control_frame") === "1";
    async function pruefe() {
        try {
            const res = await fetch("/api/room_mode.php?code=" + encodeURIComponent(code), { cache: "no-store" });
            if (res.ok) {
                const j = await res.json();
                if (j.mode && PAGES[j.mode] && PAGES[j.mode] !== location.pathname) {
                    location.href = PAGES[j.mode] + "?code=" + encodeURIComponent(code) + (display ? "&host_display=1" : "") + (controlFrame ? "&host_control_frame=1" : "");
                    return;
                }
            }
        } catch (e) {}
        setTimeout(pruefe, 2000);
    }
    setTimeout(pruefe, 2000);
})();</script>';
}
