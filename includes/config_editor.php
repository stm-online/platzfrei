<?php
// Include: Dynamischer Konfigurations-Editor

// Nutze zentrale Funktionen aus functions.php
require_once __DIR__ . '/../functions.php';

$configPath = getConfigPath();

$message = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted = $_POST['config'] ?? [];

    // Normalisiere kosten_pro_buchung falls vorhanden: Komma -> Punkt, 2 Dezimalstellen
    if (isset($posted['kosten_pro_buchung'])) {
        $v = trim($posted['kosten_pro_buchung']);
        $v = str_replace(',', '.', $v);
        if (is_numeric($v)) {
            $posted['kosten_pro_buchung'] = number_format((float)$v, 2, '.', '');
        } else {
            $posted['kosten_pro_buchung'] = $v;
        }
    }

    function merge_config_recursive(array $current, array $posted): array {
        foreach ($posted as $k => $v) {
            if (is_array($v)) {
                if (!isset($current[$k]) || !is_array($current[$k])) $current[$k] = [];
                $current[$k] = merge_config_recursive($current[$k], $v);
            } else {
                if (isset($current[$k])) {
                    $existing = $current[$k];
                    if (is_int($existing)) {
                        $current[$k] = intval($v);
                    } elseif (is_float($existing)) {
                        $current[$k] = floatval($v);
                    } elseif (is_bool($existing)) {
                        $vl = strtolower((string)$v);
                        $current[$k] = ($vl === '1' || $vl === 'true' || $vl === 'on');
                    } else {
                        $current[$k] = $v;
                    }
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
    $merged = merge_config_recursive($current, $posted);
    saveConfig($merged);
    $message = 'Konfiguration erfolgreich gespeichert.';
    $success = true;
}

$config = loadConfig();

function render_fields(array $arr, string $namePrefix = 'config') {
    // Wenn Top-Level aufgerufen: trenne scalars von Gruppen und zeige scalars in einer eigenen admin-item Box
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
            echo "</div>"; // row-block
            echo "</div>"; // user-info
            echo "</div>"; // admin-item
        }

        // Gruppen separat rendern
        foreach ($groups as $key => $val) {
            $fieldName = $namePrefix . "[" . $key . "]";
            $label = htmlspecialchars(str_replace('_', ' ', $key));
            echo "<div class=\"admin-item\">";
            echo "<div class=\"user-info\">";
            echo "<h3>" . $label . "</h3>";
            echo "<div class=\"row-block\">";
            render_fields($val, $fieldName);
            echo "</div>";
            echo "</div>";
            echo "</div>";
        }

        return;
    }

    // Nicht-Top-Level Verhalten: einfach Zeilen rendern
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

<div class="box">
    <?php if (!empty($message)): ?>
        <div class="<?php echo $success ? 'success' : 'error'; ?>"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <form method="POST" class="settings-form">
        <?php render_fields($config); ?>

        <div class="form-actions">
            <button type="submit" class="btn btn--primary">Speichern</button>
        </div>
    </form>
</div>
