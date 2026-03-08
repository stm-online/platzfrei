<?php
// PlatzFrei - Konfiguration
session_start();

// Lade gemeinsame Hilfsfunktionen (stellt u.a. loadJSON bereit)
require_once __DIR__ . '/functions.php';

// Pfade
// `DATA_DIR` wird in `functions.php` gesetzt; hier nur Upload-Pfad definieren.
define('UPLOAD_DIR', __DIR__ . '/uploads/');

// JSON-Dateien
define('USERS_FILE', DATA_DIR . 'users.json');
define('RESOURCES_FILE', DATA_DIR . 'resources.json');

// Initialisierung der Datenverzeichnisse
if (!file_exists(DATA_DIR)) {
    mkdir(DATA_DIR, 0777, true);
}

if (!file_exists(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0777, true);
}

// Hilfsfunktionen
function generateToken($length = 8) {
    return bin2hex(random_bytes($length));
}

// Admin-Passwort (ändern Sie dies!)
define('ADMIN_PASSWORD', 'admin123');

function checkAdmin() {
    return isset($_SESSION['admin']) && $_SESSION['admin'] === true;
}
?>
