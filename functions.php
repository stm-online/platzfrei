<?php
// PlatzFrei – Gemeinsame Hilfsfunktionen

// Hinweis: Alle trip-/fahrtenbuchbezogenen Funktionen wurden entfernt,
// da das Fahrtenbuch-Feature nicht mehr aktiv ist.

// Bestimmte Projekteinstellungen
if (!defined('DATA_DIR')) {
	define('DATA_DIR', __DIR__ . '/data/');
}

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
