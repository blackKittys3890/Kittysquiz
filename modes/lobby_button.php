<?php
// Version 1.0
// Fester „Zur Lobby“-Knopf oben rechts, in allen Spielmodi.
?>
<style>
    .lobby-zurueck { position: fixed; top: 10px; right: 10px; z-index: 1000; display: flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 10px; background: rgba(20, 10, 40, 0.95); border: 2px solid #7b2ff7; color: #fff; font-weight: bold; font-family: system-ui, sans-serif; text-decoration: none; box-shadow: 0 4px 15px rgba(0,0,0,0.5); transition: background .15s, transform .1s; }
    .lobby-zurueck:hover { background: #3b2a6b; text-decoration: none; transform: translateY(-1px); }
</style>
<a class="lobby-zurueck" href="/lobby.php">🏠 Lobby</a>
<!-- Version 1.0 -->
