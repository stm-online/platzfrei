<?php
// PlatzFrei – Gemeinsame Hilfsfunktionen

// Hinweis: Alle trip-/fahrtenbuchbezogenen Funktionen wurden entfernt,
// da das Fahrtenbuch-Feature nicht mehr aktiv ist.

// Bestimmte Projekteinstellungen
if (!defined('DATA_DIR')) {
	define('DATA_DIR', __DIR__ . '/data/');
}

// Zeitzone explizit setzen: JS-Timestamps (lokale Mitternacht CET) müssen
// serverseitig korrekt interpretiert werden. Ohne diese Einstellung fällt
// PHP auf UTC zurück, was zu Off-by-one-Fehlern bei der Datumsberechnung führt.
date_default_timezone_set('Europe/Berlin');

// JSON Hilfsfunktionen
function loadJSON($file) {
	if (!file_exists($file)) {
		file_put_contents($file, json_encode([]));
		return [];
	}
	$content = file_get_contents($file);
	return json_decode($content, true) ?: [];
}

function saveJSON($file, $data) {
	return file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

// Konfigurations-spezifische Hilfsfunktionen
function getConfigPath(): string {
	$path = rtrim(DATA_DIR, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'config.json';
	if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0777, true);
	if (!file_exists($path)) {
		// create an empty object to be filled/merged later
		file_put_contents($path, json_encode(new stdClass()));
	}
	return $path;
}

function loadConfig(): array {
	$path = getConfigPath();
	$content = file_get_contents($path);
	$arr = json_decode($content, true);
	return is_array($arr) ? $arr : [];
}

function saveConfig(array $data): bool {
	$path = getConfigPath();
	return file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) !== false;
}

// Hier können zukünftige projektweite Hilfsfunktionen ergänzt werden.

// Liefert den konfigurierten Betrag pro Buchung als float (Euro).
function getKostenProBuchung(): float {
	$cfg = loadConfig();
	$val = $cfg['kosten_pro_buchung'] ?? 0;
	if (is_string($val)) {
		$val = str_replace(',', '.', $val);
	}
	if ($val === '' || $val === null) return 0.0;
	return floatval($val);
}

// ──────────────────────────────────────────────────────────────
// Buchungs-Datei-Hilfsfunktionen
// ──────────────────────────────────────────────────────────────

/**
 * Ermittelt den Pfad zur Buchungsdatei für die gegebene Woche (Unix-Timestamp in Sekunden).
 * Legt das bookings/-Verzeichnis an falls es fehlt.
 */
function getBookingFilePath(int $weekStart): string {
	$dt = new DateTime('@' . $weekStart);
	try { $dt->setTimezone(new DateTimeZone(date_default_timezone_get())); } catch (Exception $e) {}
	$dir = DATA_DIR . 'bookings/';
	if (!is_dir($dir)) @mkdir($dir, 0755, true);
	return $dir . $dt->format('o') . '-KW' . $dt->format('W') . '.json';
}

/**
 * Öffnet die Buchungsdatei exklusiv (LOCK_EX) und gibt Handle + Daten zurück.
 * Legt die Datei an falls sie fehlt. Stellt sicher dass alle Ressourcen-Slots vorhanden sind.
 * Gibt null zurück wenn die Datei nicht geöffnet oder gesperrt werden konnte.
 *
 * @param  string $file      Pfad aus getBookingFilePath()
 * @param  array  $resources Geladene Ressourcen-Liste
 * @return array{fp: resource, data: array}|null
 */
function openBookingFileExclusive(string $file, array $resources): ?array {
	if (!file_exists($file)) file_put_contents($file, json_encode([]));
	$fp = fopen($file, 'c+');
	if (!$fp) return null;
	if (!flock($fp, LOCK_EX)) { fclose($fp); return null; }
	rewind($fp);
	$data = json_decode(stream_get_contents($fp), true) ?: [];
	foreach ($resources as $r) {
		$k = strval($r['id']);
		if (!isset($data[$k]) || !is_array($data[$k])) $data[$k] = array_fill(0, 7, null);
	}
	return ['fp' => $fp, 'data' => $data];
}

// ──────────────────────────────────────────────────────────────
// Konfigurations-Editor-Hilfsfunktionen
// (werden von includes/config_editor.php und admin.php gemeinsam genutzt)
// ──────────────────────────────────────────────────────────────

/**
 * Merged $_POST-Werte rekursiv in die bestehende Konfiguration.
 * Typerhaltung: int bleibt int, bool bleibt bool, float bleibt float.
 */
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
				elseif (in_array(strtolower($vl), ['true', 'false'], true)) $current[$k] = strtolower($vl) === 'true';
				else $current[$k] = $v;
			}
		}
	}
	return $current;
}

/**
 * Rendert ein Konfigurations-Formular-Feld (oder Gruppe) rekursiv.
 * Auf oberster Ebene (namePrefix === 'config') werden Scalars und Gruppen
 * visuell voneinander getrennt.
 */
function render_fields(array $arr, string $namePrefix = 'config'): void {
	if ($namePrefix === 'config') {
		$scalars = [];
		$groups  = [];
		foreach ($arr as $k => $v) {
			if (is_array($v)) $groups[$k] = $v;
			else $scalars[$k] = $v;
		}

		if (!empty($scalars)) {
			echo '<div class="admin-item"><div class="user-info"><div class="row-block">';
			foreach ($scalars as $key => $val) {
				$fieldName = $namePrefix . '[' . $key . ']';
				$label     = htmlspecialchars(str_replace('_', ' ', $key));
				$type      = 'text';
				if (stripos($key, 'password') !== false || stripos($key, 'secret') !== false) $type = 'password';
				elseif (is_bool($val)) $type = 'checkbox';

				echo '<div class="row"><div class="label">' . $label . '</div>';
				if ($type === 'checkbox') {
					$sel1 = $val ? 'selected' : '';
					$sel0 = $val ? '' : 'selected';
					echo '<div><select class="text-input" name="' . $fieldName . '">'
					   . '<option value="1" ' . $sel1 . '>Ja</option>'
					   . '<option value="0" ' . $sel0 . '>Nein</option>'
					   . '</select></div>';
				} else {
					$valueAttr = htmlspecialchars((string)$val, ENT_QUOTES);
					echo '<div><input class="text-input" type="' . $type . '" name="' . $fieldName . '" value="' . $valueAttr . '"></div>';
				}
				echo '</div>';
			}
			echo '</div></div></div>';
		}

		foreach ($groups as $key => $val) {
			$fieldName = $namePrefix . '[' . $key . ']';
			$label     = htmlspecialchars(str_replace('_', ' ', $key));
			echo '<div class="admin-item"><div class="user-info">'
			   . '<h3>' . $label . '</h3><div class="row-block">';
			render_fields($val, $fieldName);
			echo '</div></div></div>';
		}
		return;
	}

	// Nicht-Top-Level: nur Zeilen rendern
	foreach ($arr as $key => $val) {
		$fieldName = $namePrefix . '[' . $key . ']';
		$label     = htmlspecialchars(str_replace('_', ' ', $key));
		$type      = 'text';
		if (stripos($key, 'password') !== false || stripos($key, 'secret') !== false) $type = 'password';
		elseif (is_bool($val)) $type = 'checkbox';

		echo '<div class="row"><div class="label">' . $label . '</div>';
		if ($type === 'checkbox') {
			$sel1 = $val ? 'selected' : '';
			$sel0 = $val ? '' : 'selected';
			echo '<div><select class="text-input" name="' . $fieldName . '">'
			   . '<option value="1" ' . $sel1 . '>Ja</option>'
			   . '<option value="0" ' . $sel0 . '>Nein</option>'
			   . '</select></div>';
		} else {
			$valueAttr = htmlspecialchars((string)$val, ENT_QUOTES);
			echo '<div><input class="text-input" type="' . $type . '" name="' . $fieldName . '" value="' . $valueAttr . '"></div>';
		}
		echo '</div>';
	}
}
