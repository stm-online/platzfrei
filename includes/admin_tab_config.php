<?php
// Tab: Konfiguration
// POST-Verarbeitung erfolgt bereits in admin.php (vor HTML-Ausgabe, PRG-Pattern).
// Hier nur noch Anzeige: Formular rendern + optionale Erfolgsmeldung aus Session.
//
// Voraussetzung: $config (Array) ist im aufrufenden Scope gesetzt.
// flash_config_saved (bool) kommt aus $_SESSION und wurde von admin.php entfernt.
/** @var array  $config */
/** @var bool   $configSaved */
?>
<div class="tab-content active" id="tab-config">
    <?php if (!empty($configSaved)): ?>
        <div id="config-saved-msg" class="status-message success" style="margin-bottom:12px;">Konfiguration gespeichert.</div>
    <?php endif; ?>

    <form method="POST" action="admin.php?tab=config">
        <?php render_fields($config); ?>
        <div style="margin-top:12px;">
            <button type="submit" name="config_save" class="btn btn--primary btn--normal">Speichern</button>
        </div>
    </form>
</div>
