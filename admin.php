<?php
require_once 'config.php';
require_once 'functions.php';

// Cache-Header
header('Cache-Control: no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    if ($_POST['password'] === ADMIN_PASSWORD) {
        $_SESSION['admin'] = true;
    } else {
        $_SESSION['admin_login_error'] = 'Falsches Passwort!';
    }
    header('Location: admin.php');
    exit;
}

// Logout
if (isset($_GET['logout'])) {
    unset($_SESSION['admin']);
    header('Location: admin.php');
    exit;
}

$error = $_SESSION['admin_login_error'] ?? null;
unset($_SESSION['admin_login_error']);

// Nicht eingeloggt → Login-Formular
if (!checkAdmin()) {
    ?>
    <!DOCTYPE html>
    <html lang="de">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Admin Login</title>
        <link rel="stylesheet" href="styles.css?v=<?php echo filemtime(__DIR__ . '/styles.css'); ?>">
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

// Admin eingeloggt – Daten laden
$users = loadJSON(USERS_FILE);
if (is_array($users)) {
    usort($users, fn($a, $b) => strcasecmp($a['name'] ?? '', $b['name'] ?? ''));
}
$resources = loadJSON(RESOURCES_FILE);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PlatzFrei - Admin</title>
    <link rel="stylesheet" href="styles.css?v=<?php echo filemtime(__DIR__ . '/styles.css'); ?>">
</head>
<body>
    <div class="container">
        <div class="header">
            <img src="logo.png" alt="PlatzFrei Logo" class="header-logo">
            <a href="?logout" class="btn btn--appcontrol btn--small">Abmelden</a>
            <h1>Admin-Panel</h1>
        </div>

        <!-- Tab Navigation -->
        <div class="tabs">
            <button class="tab-button active" data-tab="resources">🅿️ Parkplätze</button>
            <button class="tab-button" data-tab="users">👥 Benutzer</button>
            <button class="tab-button" data-tab="stats">📊 Statistiken</button>
            <button class="tab-button" data-tab="config">⚙️ Config</button>
        </div>

        <!-- Ressourcen Tab -->
        <div class="tab-content active" id="tab-resources">
            <div class="add-form">
                <h3>Neue Ressource hinzufügen</h3>
                <form id="add-resource-form" enctype="multipart/form-data">
                    <div class="row-block">
                        <div class="row">
                            <div class="label">Name</div>
                            <input class="text-input-big" type="text" name="name" placeholder="Name (z.B. P1)" required>
                        </div>
                        <div class="row">
                            <div class="label">Hauptnutzer</div>
                            <select class="text-input-big" name="main_user">
                                <option value="">-</option>
                                <?php foreach ($users as $u): ?>
                                    <?php $label = (isset($u['kuerzel']) && $u['kuerzel'] !== '') ? '(' . $u['kuerzel'] . ') ' . $u['name'] : $u['name']; ?>
                                    <option value="<?= $u['id'] ?>"><?= htmlspecialchars($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row">
                            <div class="label">Barrierefrei</div>
                            <input type="checkbox" name="barrier_free" value="1">
                        </div>
                        <div class="row">
                            <div class="label">E-Ladestation</div>
                            <input type="checkbox" name="e_charging" value="1">
                        </div>
                        <div class="row">
                            <div class="label"></div>
                            <button type="submit" class="btn btn--primary btn--normal">Ressource hinzufügen</button>
                        </div>
                    </div>
                </form>
                <div class="status-message" id="add-resource-status"></div>
            </div>

            <div class="resource-list">
                <?php foreach ($resources as $resource): ?>
                    <div class="admin-item" data-resource-id="<?= $resource['id'] ?>">
                        <div class="resource-placeholder">🅿️</div>

                        <div class="resource-info" style="flex:1;">
                            <div class="controls-top">
                                <button class="btn btn--primary btn--small" data-action="edit" data-resource-id="<?= $resource['id'] ?>" onclick="startResourceEdit('<?= $resource['id'] ?>')">✏️ Bearbeiten</button>
                                <button class="btn btn--secondary btn--small hidden" data-action="cancel" data-resource-id="<?= $resource['id'] ?>" onclick="cancelResourceEdit('<?= $resource['id'] ?>')">Abbruch</button>
                                <button class="btn btn--primary btn--small hidden" data-action="save" data-resource-id="<?= $resource['id'] ?>" disabled title="Speichern" onclick="saveResourceEdit('<?= $resource['id'] ?>')">💾 speichern</button>
                                <button class="btn btn--critical btn--small" onclick="deleteResource('<?= $resource['id'] ?>')">🗑️ löschen</button>
                            </div>

                            <div class="row-block">
                                <div class="row">
                                    <div>Name</div>
                                    <input class="text-input-bold" id="resource-name-input-<?= $resource['id'] ?>" value="<?= htmlspecialchars($resource['name'], ENT_QUOTES) ?>" disabled>
                                </div>
                                <div class="row">
                                    <div>Hauptnutzer</div>
                                    <select class="text-input" id="resource-main-user-input-<?= $resource['id'] ?>" disabled>
                                        <option value="">-</option>
                                        <?php foreach ($users as $u): ?>
                                            <?php $optLabel = (isset($u['kuerzel']) && $u['kuerzel'] !== '') ? '(' . $u['kuerzel'] . ') ' . $u['name'] : $u['name']; ?>
                                            <option value="<?= $u['id'] ?>" <?= isset($resource['main_user']) && $resource['main_user'] == $u['id'] ? 'selected' : '' ?>><?= htmlspecialchars($optLabel) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="row">
                                    <div>Barrierefrei</div>
                                    <input type="checkbox" id="resource-barrier-input-<?= $resource['id'] ?>" <?= !empty($resource['barrier_free']) ? 'checked' : '' ?> disabled>
                                </div>
                                <div class="row">
                                    <div>E-Ladestation</div>
                                    <input type="checkbox" id="resource-echarge-input-<?= $resource['id'] ?>" <?= !empty($resource['e_charging']) ? 'checked' : '' ?> disabled>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="status-message" id="resource-status-<?= $resource['id'] ?>"></div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Benutzer Tab -->
        <div class="tab-content" id="tab-users">
            <div class="add-form">
                <h3>Neuen Benutzer hinzufügen</h3>
                <form id="add-user-form">
                    <div class="row-block">
                        <div class="row">
                            <div class="label">Name</div>
                            <input class="text-input-big" type="text" name="name" placeholder="Name (z.B. Papa, Mama)" required>
                        </div>
                        <div class="row">
                            <div class="label">Kürzel</div>
                            <input class="text-input-big" type="text" name="kuerzel" placeholder="Kürzel (z.B. PA)">
                        </div>
                        <div class="row">
                            <div class="label">E-Mail</div>
                            <input class="text-input-big" type="email" name="email" placeholder="E-Mail (optional)">
                        </div>
                        <div class="row">
                            <div class="label"></div>
                            <button type="submit" class="btn btn--primary btn--normal">Benutzer hinzufügen</button>
                        </div>
                    </div>
                </form>
                <div id="add-user-status" class="status-message"></div>
            </div>

            <div class="user-list">
                <?php foreach ($users as $user): ?>
                    <?php
                    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
                    $baseUrl  = $protocol . '://' . $_SERVER['HTTP_HOST']
                              . rtrim(dirname($_SERVER['PHP_SELF']), '/')
                              . '/book.php?token=' . $user['token'];
                    ?>
                    <div class="admin-item">
                        <div class="user-info">
                            <div>
                                <div class="controls-top">
                                    <button class="btn btn--primary btn--small" data-action="edit" data-user-id="<?= $user['id'] ?>" onclick="startInlineEdit('<?= $user['id'] ?>')">✏️ editieren</button>
                                    <button class="btn btn--secondary btn--small hidden" data-action="cancel" data-user-id="<?= $user['id'] ?>" onclick="cancelInlineEdit('<?= $user['id'] ?>')">✏️ Abbruch</button>
                                    <button class="btn btn--primary btn--small hidden" data-action="save" data-user-id="<?= $user['id'] ?>" disabled title="Speichern" onclick="saveInlineEdit('<?= $user['id'] ?>')">💾 speichern</button>
                                    <button class="btn btn--critical btn--small" onclick="deleteUser('<?= $user['id'] ?>')">🗑️ löschen</button>
                                </div>
                                <div class="row-block">
                                    <div class="row">
                                        <div>Name</div>
                                        <input class="text-input-bold" id="user-name-input-<?= $user['id'] ?>" value="<?= htmlspecialchars($user['name'], ENT_QUOTES) ?>" enterkeyhint="done" autocomplete="off" inputmode="text" disabled>
                                    </div>
                                    <div class="row">
                                        <div>Kürzel</div>
                                        <input class="text-input" id="user-kuerzel-input-<?= $user['id'] ?>" value="<?= htmlspecialchars($user['kuerzel'] ?? '', ENT_QUOTES) ?>" type="text" disabled>
                                    </div>
                                    <div class="row">
                                        <div>E-Mail</div>
                                        <input class="text-input" id="user-email-input-<?= $user['id'] ?>" value="<?= htmlspecialchars($user['email'] ?? '', ENT_QUOTES) ?>" type="email" disabled>
                                    </div>
                                    <div class="row">
                                        <div>Link</div>
                                        <input class="text-input disabled" id="user-link-<?= $user['id'] ?>" value="<?= htmlspecialchars($baseUrl, ENT_QUOTES) ?>" disabled>
                                        <div class="link-actions">
                                            <button class="btn btn--secondary btn--small" data-link="<?= htmlspecialchars($baseUrl, ENT_QUOTES) ?>" onclick="copyLink(this)">📋 kopieren</button>
                                            <button class="btn btn--secondary btn--small" data-link="<?= htmlspecialchars($baseUrl, ENT_QUOTES) ?>" onclick="openLink(this)">🔗 öffnen</button>
                                            <button class="btn btn--critical btn--small" onclick="regenerateToken('<?= $user['id'] ?>')">⭮ neuer Link</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Statistiken Tab -->
        <div class="tab-content" id="tab-stats">
            <div class="placeholder-box">
                <p>Kommt später.</p>
            </div>
        </div>

    
    <div class="tab-content" id="tab-config">
        <?php
        // Nutze zentrale Load/Save-Funktionen
        require_once __DIR__ . '/functions.php';

        $message = '';
        $success = false;

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['config'])) {
            $posted = $_POST['config'];

            function merge_config_recursive_local(array $current, array $posted): array {
                foreach ($posted as $k => $v) {
                    if (is_array($v)) {
                        if (!isset($current[$k]) || !is_array($current[$k])) $current[$k] = [];
                        $current[$k] = merge_config_recursive_local($current[$k], $v);
                    } else {
                        if (isset($current[$k])) {
                            $existing = $current[$k];
                            if (is_int($existing)) $current[$k] = intval($v);
                            elseif (is_float($existing)) $current[$k] = floatval($v);
                            elseif (is_bool($existing)) {
                                $vl = strtolower((string)$v);
                                $current[$k] = ($vl === '1' || $vl === 'true' || $vl === 'on');
                            } else $current[$k] = $v;
                        } else {
                            $vl = (string)$v;
                            if (ctype_digit($vl)) $current[$k] = intval($vl);
                            elseif (in_array(strtolower($vl), ['true','false'], true)) $current[$k] = strtolower($vl) === 'true';
                            else $current[$k] = $v;
                        }
                    }
                }
                return $current;
            }

            $current = loadConfig();
            $merged = merge_config_recursive_local($current, $posted);
            saveConfig($merged);
            $message = 'Konfiguration gespeichert.';
            $success = true;
        }

        $config = loadConfig();

        function render_fields_local(array $arr, string $namePrefix = 'config') {
            if ($namePrefix === 'config') {
                $scalars = [];
                $groups = [];
                foreach ($arr as $k => $v) {
                    if (is_array($v)) $groups[$k] = $v;
                    else $scalars[$k] = $v;
                }

                if (!empty($scalars)) {
                    echo "<div class=\"admin-item\">";
                    echo "<div class=\"user-info\">";
                    echo "<div class=\"row-block\">";
                    foreach ($scalars as $key => $val) {
                        $fieldName = $namePrefix . "[" . $key . "]";
                        $label = htmlspecialchars(str_replace('_', ' ', $key));
                        $type = 'text';
                        if (stripos($key, 'password') !== false || stripos($key, 'secret') !== false) $type = 'password';
                        elseif (is_bool($val)) $type = 'checkbox';

                        echo "<div class=\"row\">";
                        echo "<div class=\"label\">" . $label . "</div>";

                        if ($type === 'checkbox') {
                            $sel1 = $val ? 'selected' : '';
                            $sel0 = $val ? '' : 'selected';
                            echo "<div><select class=\"text-input\" name=\"{$fieldName}\">";
                            echo "<option value=\"1\" {$sel1}>Ja</option>";
                            echo "<option value=\"0\" {$sel0}>Nein</option>";
                            echo "</select></div>";
                        } else {
                            $valueAttr = htmlspecialchars((string)$val, ENT_QUOTES);
                            echo "<div><input class=\"text-input\" type=\"{$type}\" name=\"{$fieldName}\" value=\"{$valueAttr}\"></div>";
                        }

                        echo "</div>";
                    }
                    echo "</div>";
                    echo "</div>";
                    echo "</div>";
                }

                foreach ($groups as $key => $val) {
                    $fieldName = $namePrefix . "[" . $key . "]";
                    $label = htmlspecialchars(str_replace('_', ' ', $key));
                    echo "<div class=\"admin-item\">";
                    echo "<div class=\"user-info\">";
                    echo "<h3>" . $label . "</h3>";
                    echo "<div class=\"row-block\">";
                    render_fields_local($val, $fieldName);
                    echo "</div>";
                    echo "</div>";
                    echo "</div>";
                }

                return;
            }

            foreach ($arr as $key => $val) {
                $fieldName = $namePrefix . "[" . $key . "]";
                $label = htmlspecialchars(str_replace('_', ' ', $key));

                $type = 'text';
                if (stripos($key, 'password') !== false || stripos($key, 'secret') !== false) $type = 'password';
                elseif (is_bool($val)) $type = 'checkbox';

                echo "<div class=\"row\">";
                echo "<div class=\"label\">" . $label . "</div>";

                if ($type === 'checkbox') {
                    $sel1 = $val ? 'selected' : '';
                    $sel0 = $val ? '' : 'selected';
                    echo "<div><select class=\"text-input\" name=\"{$fieldName}\">";
                    echo "<option value=\"1\" {$sel1}>Ja</option>";
                    echo "<option value=\"0\" {$sel0}>Nein</option>";
                    echo "</select></div>";
                } else {
                    $valueAttr = htmlspecialchars((string)$val, ENT_QUOTES);
                    echo "<div><input class=\"text-input\" type=\"{$type}\" name=\"{$fieldName}\" value=\"{$valueAttr}\"></div>";
                }

                echo "</div>";
            }
        }
        ?>

        <div class="add-form">
            <h3>Neues Config Item hinzufügen</h3>
            <?php if ($message): ?>
                <div class="status-message <?php echo $success ? 'success' : 'error'; ?>"><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>

        </div>
            <form method="POST">
                <?php render_fields_local($config); ?>
                <div style="margin-top:12px;">
                    <button type="submit" class="btn btn--primary btn--normal">Speichern</button>
                </div>
            </form>


    </div>

    </div>

    <script src="admin.js"></script>
    <script src="script.js"></script>
</body>
</html>
