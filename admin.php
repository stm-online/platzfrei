<?php
ini_set('display_errors', '1');
error_reporting(E_ALL);
require_once 'config.php';
require_once 'functions.php';

// Cache-Header
header('Cache-Control: no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// ── Login / Logout ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    if ($_POST['password'] === ADMIN_PASSWORD) {
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
    } else {
        $_SESSION['admin_login_error'] = 'Falsches Passwort!';
    }
    header('Location: admin.php');
    exit;
}

if (isset($_GET['logout'])) {
    unset($_SESSION['admin']);
    header('Location: admin.php');
    exit;
}

$error = $_SESSION['admin_login_error'] ?? null;
unset($_SESSION['admin_login_error']);

// ── Login-Formular (nicht eingeloggt) ─────────────────────────────────────────
if (!checkAdmin()) {
    ?>
    <!DOCTYPE html>
    <html lang="de">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Admin Login</title>
        <link rel="stylesheet" href="styles_v001.css">
        <link rel="stylesheet" href="env_v001.css">
        <link rel="icon" type="image/png" sizes="192x192" href="android-icon.png">
        <link rel="apple-touch-icon" sizes="180x180" href="apple-touch-icon.png">
    </head>
    <body>
        <div class="container">
            <div class="header">
                <img src="logo.png" alt="PlatzFrei Logo" class="header-logo">
                <h1>Admin-Bereich</h1>
            </div>
            <div class="login-form">
                <?php if ($error): ?>
                    <div class="error"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <form method="POST">
                    <input type="password" name="password" placeholder="Admin-Passwort" required autofocus>
                    <button type="submit" name="login" class="btn btn--primary btn--normal">Anmelden</button>
                </form>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ── Tab bestimmen ─────────────────────────────────────────────────────────────
$validTabs = ['resources', 'users', 'stats', 'config'];
$activeTab = $_GET['tab'] ?? 'resources';
if (!in_array($activeTab, $validTabs, true)) $activeTab = 'resources';

// ── Config-POST: vor HTML-Ausgabe verarbeiten (PRG-Pattern) ───────────────────
if ($activeTab === 'config' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['config_save'], $_POST['config'])) {
    $posted = $_POST['config'];
    if (isset($posted['kosten_pro_buchung'])) {
        $v = trim($posted['kosten_pro_buchung']);
        $v = str_replace(',', '.', $v);
        $posted['kosten_pro_buchung'] = is_numeric($v) ? number_format((float)$v, 2, '.', '') : $v;
    }
    saveConfig(merge_config_recursive(loadConfig(), $posted));
    $_SESSION['flash_config_saved'] = true;
    header('Location: admin.php?tab=config');
    exit;
}

// ── Daten nur für den aktiven Tab laden ───────────────────────────────────────
$users     = [];
$resources = [];
$helden    = [];
$config    = [];
$configSaved = false;

if ($activeTab === 'resources') {
    $users     = loadJSON(USERS_FILE);
    usort($users, fn($a, $b) => strcasecmp($a['name'] ?? '', $b['name'] ?? ''));
    $resources = loadJSON(RESOURCES_FILE);
} elseif ($activeTab === 'users') {
    $users = loadJSON(USERS_FILE);
    usort($users, fn($a, $b) => strcasecmp($a['name'] ?? '', $b['name'] ?? ''));
} elseif ($activeTab === 'config') {
    $config      = loadConfig();
    $configSaved = !empty($_SESSION['flash_config_saved']);
    unset($_SESSION['flash_config_saved']);
} elseif ($activeTab === 'stats') {
    $users     = loadJSON(USERS_FILE);
    usort($users, fn($a, $b) => strcasecmp($a['name'] ?? '', $b['name'] ?? ''));
    $resources = loadJSON(RESOURCES_FILE);
    $helden    = loadJSON(DATA_DIR . 'helden.json');
}

$statusTimeout = (int)((!empty($config) ? $config : loadConfig())['status_message_timeout'] ?? 5);

?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PlatzFrei - Admin</title>
    <script>window.STATUS_TIMEOUT = <?= $statusTimeout ?>;</script>
    <link rel="stylesheet" href="styles_v001.css">
    <link rel="stylesheet" href="env_v001.css">
    <link rel="icon" type="image/png" sizes="192x192" href="android-icon.png">
    <link rel="apple-touch-icon" sizes="180x180" href="apple-touch-icon.png">
</head>
<body>
    <div class="container">
        <div class="header">
            <img src="logo.png" alt="PlatzFrei Logo" class="header-logo">
            <a href="?logout" class="btn btn--appcontrol btn--small">Abmelden</a>
            <h1>Admin-Panel</h1>
        </div>

        <!-- Tab Navigation: Links statt Buttons → URL-basiertes Tab-Switching -->
        <div class="tabs">
            <a href="admin.php?tab=resources" class="tab-button <?= $activeTab === 'resources' ? 'active' : '' ?>">🅿️ Parkplätze</a>
            <a href="admin.php?tab=users"     class="tab-button <?= $activeTab === 'users'     ? 'active' : '' ?>">👥 Benutzer</a>
            <a href="admin.php?tab=stats"     class="tab-button <?= $activeTab === 'stats'     ? 'active' : '' ?>">📊 Statistiken</a>
            <a href="admin.php?tab=config"    class="tab-button <?= $activeTab === 'config'    ? 'active' : '' ?>">⚙️ Config</a>
        </div>

        <div class="status-message" id="global-flash"></div>

        <!-- Nur der aktive Tab wird gerendert -->
        <?php include __DIR__ . '/includes/admin_tab_' . $activeTab . '.php'; ?>

    </div>

    <script src="admin.js"></script>
    <script src="script.js"></script>
</body>
</html>
