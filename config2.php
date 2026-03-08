<?php
require_once 'config.php';
require_once 'functions.php';

if (!checkAdmin()) {
    header('Location: admin.php');
    exit;
}

$user = ['name' => 'Admin'];
$currentPage = 'config2';

?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Konfiguration (Erweitert)</title>
    <link rel="stylesheet" href="styles.css?v=<?php echo filemtime(__DIR__ . '/styles.css'); ?>">
</head>
<body>
    <div class="container">
        <div class="header">
            <img src="logo.png" alt="PlatzFrei Logo" class="header-logo">
            <a href="admin.php?logout" class="btn btn--appcontrol btn--small">Abmelden</a>
            <h1>Konfiguration</h1>
        </div>

        <div class="nav-row">
            <a href="admin.php" class="btn <?php echo $currentPage === 'dashboard' ? 'btn-active' : 'btn-primary'; ?>">Admin</a>
            <a href="config2.php" class="btn btn-active">Config</a>
        </div>

        <div class="content">
            <?php include __DIR__ . '/includes/config_editor.php'; ?>
        </div>
    </div>
</body>
</html>
