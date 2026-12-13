<?php
require_once 'config.php';
require_once 'functions.php';

header('Content-Type: application/json');

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Admin-Authentifizierung: alle Verwaltungsaktionen erfordern eine aktive Admin-Session
$adminActions = ['add_resource', 'delete_resource', 'edit_resource', 'add_user', 'delete_user', 'edit_user', 'regenerate_token', 'get_bookings_admin'];
if (in_array($action, $adminActions, true) && !checkAdmin()) {
    echo json_encode(['success' => false, 'message' => 'Nicht autorisiert']);
    exit;
}

function normalizeBookableDate(?string $rawValue) {
    if ($rawValue === null) return null;
    $value = trim($rawValue);
    if ($value === '') return null;
    $tz = new DateTimeZone(date_default_timezone_get());
    $dt = DateTime::createFromFormat('Y-m-d', $value, $tz);
    $errors = DateTime::getLastErrors();
    $hasErrors = is_array($errors) && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0);
    if (!$dt || $hasErrors || $dt->format('Y-m-d') !== $value) return false;
    return $value;
}

function resourceIsBookableOnDate(array $resource, string $dateYmd): bool {
    $from = isset($resource['bookable_from']) ? trim((string)$resource['bookable_from']) : '';
    $to   = isset($resource['bookable_to'])   ? trim((string)$resource['bookable_to'])   : '';
    if ($from !== '' && $dateYmd < $from) return false;
    if ($to !== '' && $dateYmd > $to) return false;
    return true;
}

function getEffectiveSlotOccupant($rawValue, array $resource): ?string {
    if ($rawValue === '') return null; // explizit freigegeben
    if ($rawValue === null) {
        if (isset($resource['main_user']) && $resource['main_user'] !== null && strval($resource['main_user']) !== '') {
            return strval($resource['main_user']); // implizit durch Hauptnutzer vorbelegt
        }
        return null;
    }
    return strval($rawValue);
}

// Admin-Buchungsabruf (kein Token nötig)
if ($action === 'get_bookings_admin') {
    $weekStart = isset($_POST['weekStart']) ? (int)$_POST['weekStart'] : null;
    if (!$weekStart) { echo json_encode(['success' => false, 'message' => 'Ungültiger Wochen-Parameter']); exit; }
    if ($weekStart > 200000000000) $weekStart = intval($weekStart / 1000);
    $dt = new DateTime('@' . $weekStart);
    try { $dt->setTimezone(new DateTimeZone(date_default_timezone_get())); } catch (Exception $e) {}
    $weekNum = $dt->format('W');
    $year    = $dt->format('o');
    $dir     = DATA_DIR . 'bookings/';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $file = $dir . $year . '-KW' . $weekNum . '.json';
    $resources = loadJSON(RESOURCES_FILE);
    $bookings  = [];
    foreach ($resources as $r) { $bookings[strval($r['id'])] = array_fill(0, 7, null); }
    if (file_exists($file)) {
        $stored = json_decode(file_get_contents($file), true);
        if (is_array($stored)) { foreach ($stored as $k => $v) $bookings[strval($k)] = $v; }
    }
    echo json_encode(['success' => true, 'bookings' => $bookings]);
    exit;
}



if ($action === 'add_resource') {
    $name = $_POST['name'] ?? '';
    $bookableFrom = normalizeBookableDate(isset($_POST['bookable_from']) ? (string)$_POST['bookable_from'] : null);
    $bookableTo   = normalizeBookableDate(isset($_POST['bookable_to']) ? (string)$_POST['bookable_to'] : null);

    $resources = loadJSON(RESOURCES_FILE);

    if ($bookableFrom === false || $bookableTo === false) {
        echo json_encode(['success' => false, 'message' => 'Ungültiges Datumsformat']); exit;
    }
    if ($bookableFrom !== null && $bookableTo !== null && $bookableFrom > $bookableTo) {
        echo json_encode(['success' => false, 'message' => 'Buchbar-ab darf nicht nach Buchbar-bis liegen']); exit;
    }
    
    // generate a compact base36 timestamp id (milliseconds)
    $newId = strtolower(base_convert((int)round(microtime(true) * 1000), 10, 36));
    
    $newResource = [
        'id' => $newId,
        'name' => $name,
    ];
    if (isset($_POST['main_user']) && $_POST['main_user'] !== '') {
        $newResource['main_user'] = $_POST['main_user'];
    }
    $newResource['barrier_free'] = isset($_POST['barrier_free']) && $_POST['barrier_free'] === '1' ? true : false;
    $newResource['e_charging']   = isset($_POST['e_charging'])   && $_POST['e_charging']   === '1' ? true : false;
    if ($bookableFrom !== null) $newResource['bookable_from'] = $bookableFrom;
    if ($bookableTo !== null)   $newResource['bookable_to'] = $bookableTo;

    $resources[] = $newResource;
    saveJSON(RESOURCES_FILE, $resources);

    echo json_encode([
        'success'  => true,
        'resource' => $newResource,
        'message'  => 'Ressource erfolgreich hinzugefügt!'
    ]);
    exit;
}

// Ressource löschen
if ($action === 'delete_resource') {
    $resourceId = $_POST['resource_id'] ?? null;
    $resources  = loadJSON(RESOURCES_FILE);

    $filtered = array_filter($resources, fn($r) => ($r['id'] ?? null) != $resourceId);
    saveJSON(RESOURCES_FILE, array_values($filtered));

    echo json_encode(['success' => true, 'message' => 'Ressource gelöscht!']);
    exit;
}

// Ressource bearbeiten
if ($action === 'edit_resource') {
    $resourceId  = trim((string)($_POST['resource_id'] ?? ''));
    $name        = trim((string)($_POST['name'] ?? ''));
    $rawMainUser = isset($_POST['main_user'])    ? trim((string)$_POST['main_user'])    : null;
    $rawBarrier  = isset($_POST['barrier_free']) ? trim((string)$_POST['barrier_free']) : null;
    $rawECharge  = isset($_POST['e_charging'])   ? trim((string)$_POST['e_charging'])   : null;
    $rawBookableFrom = isset($_POST['bookable_from']) ? (string)$_POST['bookable_from'] : null;
    $rawBookableTo   = isset($_POST['bookable_to'])   ? (string)$_POST['bookable_to']   : null;
    $bookableFrom = normalizeBookableDate($rawBookableFrom);
    $bookableTo   = normalizeBookableDate($rawBookableTo);

    if ($resourceId === '') { echo json_encode(['success' => false, 'message' => 'Ungültige Ressource-ID']); exit; }
    if ($name === '')       { echo json_encode(['success' => false, 'message' => 'Name darf nicht leer sein']); exit; }
    if ($bookableFrom === false || $bookableTo === false) { echo json_encode(['success' => false, 'message' => 'Ungültiges Datumsformat']); exit; }
    if ($bookableFrom !== null && $bookableTo !== null && $bookableFrom > $bookableTo) { echo json_encode(['success' => false, 'message' => 'Buchbar-ab darf nicht nach Buchbar-bis liegen']); exit; }

    $resources = loadJSON(RESOURCES_FILE);
    $found = false;
    foreach ($resources as $i => $r) {
        if (strval($r['id'] ?? '') !== $resourceId) continue;
        $resources[$i]['name'] = $name;
        if ($rawMainUser !== null) $resources[$i]['main_user']   = $rawMainUser === '' ? null : $rawMainUser;
        if ($rawBarrier  !== null) $resources[$i]['barrier_free'] = ($rawBarrier === '1' || $rawBarrier === 'true');
        if ($rawECharge  !== null) $resources[$i]['e_charging']   = ($rawECharge === '1' || $rawECharge === 'true');
        if ($rawBookableFrom !== null) {
            if ($bookableFrom === null) unset($resources[$i]['bookable_from']);
            else $resources[$i]['bookable_from'] = $bookableFrom;
        }
        if ($rawBookableTo !== null) {
            if ($bookableTo === null) unset($resources[$i]['bookable_to']);
            else $resources[$i]['bookable_to'] = $bookableTo;
        }
        $found = true;
        $updatedResource = $resources[$i];
        break;
    }
    if (!$found) { echo json_encode(['success' => false, 'message' => 'Ressource nicht gefunden']); exit; }

    saveJSON(RESOURCES_FILE, $resources);
    echo json_encode(['success' => true, 'resource' => $updatedResource, 'message' => 'Ressource aktualisiert']);
    exit;
}

// Benutzer hinzufügen
if ($action === 'add_user') {
    $name = $_POST['name'] ?? '';
    $email = isset($_POST['email']) ? trim((string)$_POST['email']) : '';
    $kuerzel = isset($_POST['kuerzel']) ? trim((string)$_POST['kuerzel']) : '';
    $users = loadJSON(USERS_FILE);

    // generate compact base36 timestamp id
    $newId = strtolower(base_convert((int)round(microtime(true) * 1000), 10, 36));

    $newUser = [
        'id' => $newId,
        'name' => $name,
        'token' => generateToken(),
        'email' => $email
    ];
    if ($kuerzel !== '') {
        $newUser['kuerzel'] = $kuerzel;
    }

    $users[] = $newUser;
    saveJSON(USERS_FILE, $users);

    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    $path = dirname($_SERVER['PHP_SELF']);
    $userLink = $protocol . '://' . $host . rtrim($path, '/') . '/book.php?token=' . $newUser['token'];

    echo json_encode([
        'success' => true,
        'user' => $newUser,
        'link' => $userLink,
        'message' => 'Benutzer erfolgreich hinzugefügt!'
    ]);
    exit;
}

// Benutzer löschen
if ($action === 'delete_user') {
    $userId = $_POST['user_id'] ?? null;
    $users = loadJSON(USERS_FILE);

    $filtered = array_filter($users, function($user) use ($userId) {
        return ($user['id'] ?? null) != $userId;
    });

    saveJSON(USERS_FILE, array_values($filtered));

        // main_user-Verweise in resources.json bereinigen
    $resources = loadJSON(RESOURCES_FILE);
    $changed = false;
    foreach ($resources as $i => $r) {
        if (isset($r['main_user']) && $r['main_user'] == $userId) {
            unset($resources[$i]['main_user']);
            $changed = true;
        }
    }
    if ($changed) saveJSON(RESOURCES_FILE, array_values($resources));

    echo json_encode([
        'success' => true,
        'message' => 'Benutzer gelöscht!'
    ]);
    exit;
}

// Benutzer bearbeiten
if ($action === 'edit_user') {
    $userId = $_POST['user_id'] ?? 0;
    $name = isset($_POST['name']) ? trim((string)$_POST['name'] ) : '';
    $email = isset($_POST['email']) ? trim((string)$_POST['email']) : null;
    $kuerzel = isset($_POST['kuerzel']) ? trim((string)$_POST['kuerzel']) : null;

    if ($userId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Ungültige Benutzer-ID']);
        exit;
    }
    if ($name === '') {
        echo json_encode(['success' => false, 'message' => 'Name darf nicht leer sein']);
        exit;
    }

    $users = loadJSON(USERS_FILE);
    $found = false;
    foreach ($users as $i => $u) {
        if (($u['id'] ?? 0) == $userId) {
            $users[$i]['name'] = $name;
            if ($email !== null) {
                $users[$i]['email'] = $email;
            }
            if ($kuerzel !== null) {
                // allow clearing kuerzel by sending an empty string
                if ($kuerzel === '') {
                    if (isset($users[$i]['kuerzel'])) unset($users[$i]['kuerzel']);
                } else {
                    $users[$i]['kuerzel'] = $kuerzel;
                }
            }
            $found = true;
            $updatedUser = $users[$i];
            break;
        }
    }

    if (!$found) {
        echo json_encode(['success' => false, 'message' => 'Benutzer nicht gefunden']);
        exit;
    }

    saveJSON(USERS_FILE, $users);

    echo json_encode(['success' => true, 'user' => $updatedUser, 'message' => 'Benutzer erfolgreich aktualisiert']);
    exit;
}

// Token neu generieren
if ($action === 'regenerate_token') {
    $userId = (int)($_POST['user_id'] ?? 0);
    if ($userId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Ungültige Benutzer-ID']);
        exit;
    }
    $users = loadJSON(USERS_FILE);
    $found = false;
    foreach ($users as $i => $u) {
        if (($u['id'] ?? 0) == $userId) {
            $users[$i]['token'] = generateToken();
            $found = true;
            $updatedUser = $users[$i];
            break;
        }
    }
    if (!$found) {
        echo json_encode(['success' => false, 'message' => 'Benutzer nicht gefunden']);
        exit;
    }
    saveJSON(USERS_FILE, $users);

    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    $path = dirname($_SERVER['PHP_SELF']);
    $userLink = $protocol . '://' . $host . rtrim($path, '/') . '/book.php?token=' . $updatedUser['token'];

    echo json_encode(['success' => true, 'user' => $updatedUser, 'link' => $userLink, 'message' => 'Token neu generiert']);
    exit;
}

// Serverseitige Auto-Suche entfernt. Falls später benötigt, kann sie
// aus der Versionshistorie wiederhergestellt werden.

// Get bookings for a given week
if ($action === 'get_bookings') {
    // weekStart und token kommen jetzt per POST; GET-Fallback für Rückwärtskompatibilität
    $weekStart = isset($_POST['weekStart']) ? (int)$_POST['weekStart']
               : (isset($_GET['weekStart']) ? (int)$_GET['weekStart'] : null);
    $token = isset($_POST['token']) ? trim($_POST['token']) : (isset($_GET['token']) ? trim($_GET['token']) : '');

    if (!$weekStart) {
        echo json_encode(['success' => false, 'message' => 'Ungültiger Wochen-Parameter']); exit;
    }

    // Token gegen users.json validieren (öffentliche Buchungsdaten nur für bekannte Nutzer)
    $users = loadJSON(USERS_FILE);
    $validToken = false;
    foreach ($users as $u) {
        if (isset($u['token']) && $token !== '' && hash_equals($u['token'], $token)) {
            $validToken = true;
            break;
        }
    }
    if (!$validToken) {
        echo json_encode(['success' => false, 'message' => 'Ungültiger Token']); exit;
    }


    // normalize to seconds
    if ($weekStart > 200000000000) $weekStart = intval($weekStart / 1000);
    $dt = new DateTime('@' . $weekStart);
    // Interpret timestamp in server/local timezone so ISO week matches local dates
    try { $dt->setTimezone(new DateTimeZone(date_default_timezone_get())); } catch (Exception $e) {}
    $weekNum = $dt->format('W');
    $year = $dt->format('o');
    $dir = DATA_DIR . 'bookings/';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $file = $dir . $year . '-KW' . $weekNum . '.json';

    $resources = loadJSON(RESOURCES_FILE);
    $bookings = [];
    foreach ($resources as $r) { $bookings[strval($r['id'])] = array_fill(0, 7, null); }

    if (file_exists($file)) {
        $stored = json_decode(file_get_contents($file), true);
        if (is_array($stored)) {
            foreach ($stored as $k => $v) $bookings[strval($k)] = $v;
        }
    }

    $resourcesById = [];
    foreach ($resources as $r) {
        $resourcesById[strval($r['id'])] = $r;
    }
    foreach ($bookings as $pid => $arr) {
        $resource = $resourcesById[strval($pid)] ?? ['id' => $pid];
        for ($i = 0; $i < 7; $i++) {
            $raw = $arr[$i] ?? null;
            $bookings[$pid][$i] = getEffectiveSlotOccupant($raw, $resource);
        }
    }

    echo json_encode(['success' => true, 'bookings' => $bookings]);
    exit;
}

// Set booking: assign user to a park/day within a week
if ($action === 'set_booking') {
    $weekStart = isset($_POST['weekStart']) ? (int)$_POST['weekStart'] : null;
    $parkId = isset($_POST['park_id']) ? (string)$_POST['park_id'] : null;
    $dayIdx = isset($_POST['day_idx']) ? (int)$_POST['day_idx'] : null;
    $token = isset($_POST['token']) ? trim($_POST['token']) : '';

    if (!$weekStart || $parkId === null || $dayIdx === null || $token === '') {
        echo json_encode(['success' => false, 'message' => 'Ungültige Anfrage']); exit;
    }
    if ($dayIdx < 0 || $dayIdx > 6) { echo json_encode(['success' => false, 'message' => 'Ungültiger Tag']); exit; }
    if ($weekStart > 200000000000) $weekStart = intval($weekStart / 1000);

    // find user by token
    $users = loadJSON(USERS_FILE);
    $userId = null; $userName = null;
    foreach ($users as $u) { if (isset($u['token']) && $u['token'] === $token) { $userId = $u['id']; $userName = $u['name']; break; } }
    if ($userId === null) { echo json_encode(['success' => false, 'message' => 'Ungültiger Token']); exit; }

    // Ressource validieren
    $resources = loadJSON(RESOURCES_FILE);
    $resource = null;
    foreach ($resources as $r) { if (strval($r['id']) === strval($parkId)) { $resource = $r; break; } }
    if (!$resource) { echo json_encode(['success' => false, 'message' => 'Ressource nicht gefunden']); exit; }

    // removal request? (allow removals regardless of horizon)
    $remove = isset($_POST['remove']) && ( $_POST['remove'] === '1' || strtolower($_POST['remove']) === 'true' );

    // server-side booking horizon validation: disallow creating bookings in the past
    // or beyond configured horizon. Removals are exempt.
    if (!$remove) {
        $cfg = loadConfig();
        // Zeitzonenkorrektes Datum ermitteln: weekStart kommt vom Browser als lokale
        // Mitternacht in ms → Sekunden → entspricht z.B. 23:00 UTC für CET-Zone.
        // DateTime + setTimezone stellt sicher, dass das richtige Kalenderdatum
        // (im Servertimezone-Kontext) verwendet wird – nicht das UTC-Datum.
        $tz = new DateTimeZone(date_default_timezone_get());
        $dtDay = new DateTime('@' . ($weekStart + $dayIdx * 86400));
        $dtDay->setTimezone($tz);
        $dayStart = (new DateTime($dtDay->format('Y-m-d'), $tz))->getTimestamp();
        $today    = (new DateTime('today', $tz))->getTimestamp();
        $diffDays = intval(($dayStart - $today) / 86400);
        $isMain = isset($resource['main_user']) && strval($resource['main_user']) === strval($userId);
        $maxDays = $isMain ? (int)($cfg['buchbarkeit_hauptnutzer'] ?? 0) : (int)($cfg['buchbarkeit_nebennutzer'] ?? 0);
        $bookingDateYmd = $dtDay->format('Y-m-d');
        if ($diffDays < 0) {
            $msg = 'Datum liegt in der Vergangenheit.';
            echo json_encode([
                'success' => false,
                'message' => $msg,
                'weekStart' => $weekStart,
                'dayIdx' => $dayIdx,
                'diffDays' => $diffDays
            ]);
            exit;
        }
        if ($diffDays > $maxDays) {
            echo json_encode(['success' => false, 'message' => 'Buchung liegt zu weit in der Zukunft']); exit;
        }
        if (!resourceIsBookableOnDate($resource, $bookingDateYmd)) {
            echo json_encode(['success' => false, 'message' => 'Parkplatz ist an diesem Datum nicht buchbar']); exit;
        }
    }

    // Buchungsdatei öffnen und exklusiv sperren
    $file   = getBookingFilePath($weekStart);
    $locked = openBookingFileExclusive($file, $resources);
    if (!$locked) { echo json_encode(['success' => false, 'message' => 'Zugriffsfehler']); exit; }
    $fp   = $locked['fp'];
    $data = $locked['data'];

    if ($remove) {
        $rawValue = $data[$parkId][$dayIdx] ?? null;
        $effectiveOccupant = getEffectiveSlotOccupant($rawValue, $resource);
        if (strval($effectiveOccupant ?? '') !== strval($userId)) {
            flock($fp, LOCK_UN); fclose($fp);
            echo json_encode(['success' => false, 'message' => 'Keine Reservierung zum Entfernen gefunden']); exit;
        }

        $releasedForOthers = false;
        $isOwnMainParking = isset($resource['main_user']) && strval($resource['main_user']) === strval($userId);
        $isManagedByAnyMainUser = isset($resource['main_user']) && strval($resource['main_user']) !== '';
        $isBookingByNonMainOnManagedParking = $isManagedByAnyMainUser && !$isOwnMainParking;
        if ($rawValue === null && $isOwnMainParking) {
            // implizite Stammplatz-Belegung in "freigegeben" umwandeln
            $data[$parkId][$dayIdx] = '';
            $releasedForOthers = true;
        } elseif ($isBookingByNonMainOnManagedParking) {
            // Mitnutzer gibt einen freigegebenen Stammplatz wieder frei:
            // Platz bleibt explizit freigegeben und fällt nicht auf "vom Hauptnutzer belegt" zurück.
            $data[$parkId][$dayIdx] = '';
            $releasedForOthers = true;
        } else {
            $data[$parkId][$dayIdx] = null;
        }

        ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); fflush($fp); flock($fp, LOCK_UN); fclose($fp);
        echo json_encode([
            'success' => true,
            'message' => $releasedForOthers ? 'Für andere freigegeben' : 'Reservierung entfernt',
            'released_for_others' => $releasedForOthers
        ]);
        exit;
    }

    // Check if desired slot is free (or already owned by this user)
    $targetRawValue = $data[$parkId][$dayIdx] ?? null;
    $targetEffectiveOccupant = getEffectiveSlotOccupant($targetRawValue, $resource);
    if ($targetEffectiveOccupant !== null && strval($targetEffectiveOccupant) !== strval($userId)) {
        flock($fp, LOCK_UN); fclose($fp);
        echo json_encode(['success' => false, 'message' => 'Parkplatz bereits belegt']); exit;
    }

    // Remove any previous booking by this user on the same day (inkl. implizitem Stammplatz)
    foreach ($resources as $r) {
        $pid = strval($r['id']);
        if ($pid === strval($parkId)) continue;
        $raw = $data[$pid][$dayIdx] ?? null;
        $effective = getEffectiveSlotOccupant($raw, $r);
        if (strval($effective ?? '') !== strval($userId)) continue;

        if ($raw !== null && $raw !== '' && strval($raw) === strval($userId)) {
            $data[$pid][$dayIdx] = null;
            continue;
        }
        if ($raw === null && isset($r['main_user']) && strval($r['main_user']) === strval($userId)) {
            $data[$pid][$dayIdx] = '';
        }
    }

    // Set booking
    $isOwnMainParking = isset($resource['main_user']) && strval($resource['main_user']) === strval($userId);
    // Eigener Stammplatz wird als implizite Belegung gespeichert (null),
    // nicht als expliziter User-Eintrag.
    $data[$parkId][$dayIdx] = $isOwnMainParking ? null : $userId;

    // write back
    ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); fflush($fp); flock($fp, LOCK_UN); fclose($fp);

    $msgSucc = 'Reserviert. weekStart=' . $weekStart . ', dayIdx=' . $dayIdx . ', diffDays=' . $diffDays;
    echo json_encode([
        'success' => true,
        'message' => $msgSucc,
        'park_name' => $resource['name'] ?? '',
        'weekStart' => $weekStart,
        'dayIdx' => $dayIdx,
        'diffDays' => $diffDays
    ]);
    exit;
}

// Hauptnutzer fordert eigenen Platz zurück; Nebennutzer wird auf freien Platz umgebucht
if ($action === 'reclaim_booking') {
    $weekStart = isset($_POST['weekStart']) ? (int)$_POST['weekStart'] : null;
    $parkId    = isset($_POST['park_id'])   ? (string)$_POST['park_id'] : null;
    $dayIdx    = isset($_POST['day_idx'])   ? (int)$_POST['day_idx']   : null;
    $token     = isset($_POST['token'])     ? trim($_POST['token'])     : '';

    if (!$weekStart || $parkId === null || $dayIdx === null || $token === '') {
        echo json_encode(['success' => false, 'message' => 'Ungültige Anfrage']); exit;
    }
    if ($dayIdx < 0 || $dayIdx > 6) { echo json_encode(['success' => false, 'message' => 'Ungültiger Tag']); exit; }
    if ($weekStart > 200000000000) $weekStart = intval($weekStart / 1000);

    $users  = loadJSON(USERS_FILE);
    $userId = null;
    foreach ($users as $u) {
        if (isset($u['token']) && $u['token'] === $token) { $userId = $u['id']; break; }
    }
    if ($userId === null) { echo json_encode(['success' => false, 'message' => 'Ungültiger Token']); exit; }

    $resources = loadJSON(RESOURCES_FILE);
    $resource  = null;
    foreach ($resources as $r) {
        if (strval($r['id']) === strval($parkId)) { $resource = $r; break; }
    }
    if (!$resource) { echo json_encode(['success' => false, 'message' => 'Parkplatz nicht gefunden']); exit; }
    if (!isset($resource['main_user']) || strval($resource['main_user']) !== strval($userId)) {
        echo json_encode(['success' => false, 'message' => 'Kein Hauptnutzer dieses Parkplatzes']); exit;
    }

    // Buchungsdatei öffnen und exklusiv sperren
    $file   = getBookingFilePath($weekStart);
    $locked = openBookingFileExclusive($file, $resources);
    if (!$locked) { echo json_encode(['success' => false, 'message' => 'Zugriffsfehler']); exit; }
    $fp   = $locked['fp'];
    $data = $locked['data'];

    $squatter = getEffectiveSlotOccupant($data[$parkId][$dayIdx] ?? null, $resource);
    if ($squatter === null) {
        flock($fp, LOCK_UN); fclose($fp);
        echo json_encode(['success' => false, 'message' => 'Parkplatz ist bereits frei']); exit;
    }
    if (strval($squatter) === strval($userId)) {
        flock($fp, LOCK_UN); fclose($fp);
        echo json_encode(['success' => false, 'message' => 'Du hast diesen Platz selbst gebucht']); exit;
    }

    // Prüfen ob der Hauptnutzer für diesen Tag selbst einen anderen Platz gebucht hat –
    // dieser Platz wird beim Zurückfordern frei und kann dem Nebennutzer angeboten werden.
    $mainPrevParkId = null;
    foreach ($data as $pid => $arr) {
        if ($pid === strval($parkId)) continue;
        if (isset($arr[$dayIdx]) && strval($arr[$dayIdx] ?? '') === strval($userId)) {
            $mainPrevParkId = $pid;
            break;
        }
    }

    // Freien Alternativplatz für Nebennutzer finden.
    // Ein Platz gilt als frei wenn er leer ist ODER vom Hauptnutzer belegt wird
    // (der ihn gleich aufgibt).
    $freePark = null;
    foreach ($resources as $r) {
        if (strval($r['id']) === strval($parkId)) continue;
        $k = strval($r['id']);
        $slotOccupant = getEffectiveSlotOccupant($data[$k][$dayIdx] ?? null, $r);
        if ($slotOccupant === null || strval($slotOccupant) === strval($userId)) {
            $freePark = $r;
            break;
        }
    }

    // Bisherige Buchung des Hauptnutzers freigeben (falls vorhanden)
    if ($mainPrevParkId !== null) {
        $data[$mainPrevParkId][$dayIdx] = null;
    }

    // Hauptnutzer bekommt seinen Stammplatz zurück
    $data[$parkId][$dayIdx] = $userId;

    $bookingCancelled = false;
    if ($freePark) {
        // Nebennutzer auf freien Alternativplatz umbuchen
        $data[strval($freePark['id'])][$dayIdx] = $squatter;
    } else {
        // Kein freier Platz vorhanden – Nebennutzer-Buchung wird storniert
        $bookingCancelled = true;
    }

    ftruncate($fp, 0); rewind($fp);
    fwrite($fp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    fflush($fp); flock($fp, LOCK_UN); fclose($fp);

    // E-Mail an den betroffenen Nebennutzer senden (falls E-Mail hinterlegt)
    $squatterUser = null;
    foreach ($users as $u) { if (strval($u['id']) === strval($squatter)) { $squatterUser = $u; break; } }
    $mainUser = null;
    foreach ($users as $u) { if (strval($u['id']) === strval($userId)) { $mainUser = $u; break; } }

    $cfg        = loadConfig();
    $mailStatus = null; // null = nicht versucht, true = gesendet, string = Fehlertext

    // email_versand kann boolean true oder string "1"/"true" sein
    $emailEnabled = isset($cfg['email_versand']) && ($cfg['email_versand'] === true || $cfg['email_versand'] === 1 || $cfg['email_versand'] === '1' || strtolower((string)$cfg['email_versand']) === 'true');

    if (!$emailEnabled) {
        $mailStatus = 'email_versand deaktiviert';
    } elseif (!$squatterUser) {
        $mailStatus = 'Nebennutzer nicht gefunden';
    } elseif (empty($squatterUser['email'])) {
        $mailStatus = 'Keine E-Mail-Adresse beim Nebennutzer hinterlegt';
    } else {
        $emailCfg = $cfg['email_config'] ?? [];

        $weekdays    = ['Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag','Sonntag'];
        $wdLabel     = $weekdays[$dayIdx] ?? '';
        $dayTs       = $weekStart + $dayIdx * 86400;
        $datumStr    = date('d.m.Y', $dayTs);
        $oldParkName = $resource['name'] ?? '–';
        $mainName    = $mainUser ? ($mainUser['name'] ?? '') : '';

        if ($bookingCancelled) {
            // ── Stornierungsmail ────────────────────────────────────────────────
            $subject = 'PlatzFrei: ' . htmlspecialchars($oldParkName) . ' am ' . htmlspecialchars($wdLabel) . ', ' . htmlspecialchars($datumStr) . ' - Buchung storniert!';

            $bodyHtml = '<!DOCTYPE html><html lang="de"><body style="font-family:Arial,sans-serif;font-size:14px;color:#222;max-width:480px">'
                . '<p>Hallo <strong>' . htmlspecialchars($squatterUser['name']) . '</strong>,</p>'
                . '<p><strong>' . htmlspecialchars($mainName) . '</strong> hat seinen Stammplatz <strong>' . htmlspecialchars($oldParkName) . '</strong> für diesen Tag zurückgefordert.</p>'
                . '<p style="color:#c0392b;font-weight:bold">Es war leider kein alternativer Parkplatz mehr verfügbar. Deine Buchung wurde daher storniert.</p>'
                . '<table style="border-collapse:collapse; font-family:Arial,sans-serif; font-size:14px;>'
                . '<tr><td style="text-align: right; padding-right: 12px;">Datum</td><td><strong>' . htmlspecialchars($wdLabel . ', ' . $datumStr) . '</strong></td></tr>'
                . '<tr><td style="text-align: right; padding-right: 12px;">Stornierter Parkplatz</td><td><strong>' . htmlspecialchars($oldParkName) . '</strong></td></tr>'
                . '</table>'
                . '<p>Viele Grüße<br>PlatzFrei</p>'
                . '</body></html>';

            $bodyText = 'Hallo ' . htmlspecialchars($squatterUser['name']) . PHP_EOL . PHP_EOL
                . htmlspecialchars($mainName) . ' hat seinen Stammplatz ' . htmlspecialchars($oldParkName) . ' für diesen Tag zurückgefordert.' . PHP_EOL
                . 'Es war leider kein alternativer Parkplatz mehr verfügbar. Deine Buchung wurde daher storniert.' .PHP_EOL . PHP_EOL
                . 'Wochentag: ' . htmlspecialchars($wdLabel . ', ' . $datumStr) . PHP_EOL
                . 'Stornierter Parkplatz: ' . htmlspecialchars($oldParkName) . PHP_EOL . PHP_EOL
                . 'Viele Grüße' . PHP_EOL . 'PlatzFrei';
        

        } else {
            // ── Umbuchungsmail ──────────────────────────────────────────────────
            $newParkName = $freePark['name'] ?? '–';
            $subject = 'PlatzFrei: Parkplatz am ' . htmlspecialchars($wdLabel) . ', ' . htmlspecialchars($datumStr) . ' auf ' . htmlspecialchars($newParkName) . ' umgebucht!';

            $bodyHtml = '<!DOCTYPE html><html lang="de"><body style="font-family:Arial,sans-serif;font-size:14px;color:#222;max-width:480px">'
                . '<p>Hallo <strong>' . htmlspecialchars($squatterUser['name']) . '</strong>,</p>'
                . '<p><strong>' . htmlspecialchars($mainName) . '</strong> hat seinen Stammplatz ' . htmlspecialchars($oldParkName) . ' für diesen Tag zurückgefordert. '
                . 'Deine Buchung wurde automatisch auf <strong>' . htmlspecialchars($newParkName) . '</strong> umgebucht.</p>'
                . '<table style="border-collapse:collapse; font-family:Arial,sans-serif; font-size:14px;">'
                . '<tr><td style="text-align: right; padding-right: 12px;">Datum</td><td><strong>' . htmlspecialchars($wdLabel . ', ' . $datumStr) . '</strong></td></tr>'
                . '<tr><td style="text-align: right; padding-right: 12px;">Alter Parkplatz</td><td>' . htmlspecialchars($oldParkName) . '</td></tr>'
                . '<tr><td style="text-align: right; padding-right: 12px;">Neuer Parkplatz</td><td><strong>' . htmlspecialchars($newParkName) . '</strong></td></tr>'
                . '</table>'
                . '<p>Viele Grüße<br>PlatzFrei</p>'
                . '</body></html>';

            $bodyText = 'Hallo ' . htmlspecialchars($squatterUser['name']) . ',' . PHP_EOL . PHP_EOL
                . htmlspecialchars($mainName) . ' hat seinen Stammplatz ' . htmlspecialchars($oldParkName) . ' für diesen Tag zurückgefordert.' . PHP_EOL
                . 'Deine Buchung wurde automatisch auf ' . htmlspecialchars($newParkName) . ' umgebucht.' . PHP_EOL . PHP_EOL
                . 'Wochentag: ' . htmlspecialchars($wdLabel . ', ' . $datumStr) . PHP_EOL
                . 'Alter Parkplatz: ' . htmlspecialchars($oldParkName) . PHP_EOL
                . 'Neuer Parkplatz: ' . htmlspecialchars($newParkName) . PHP_EOL . PHP_EOL
                . 'Viele Grüße' . PHP_EOL . 'PlatzFrei';
        }

        try {
            require_once __DIR__ . '/lib/phpmailer/Exception.php';
            require_once __DIR__ . '/lib/phpmailer/PHPMailer.php';
            require_once __DIR__ . '/lib/phpmailer/SMTP.php';

            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            if (!empty($emailCfg['smtp_host'])) {
                $mail->isSMTP();
                $mail->Host    = $emailCfg['smtp_host'];
                $mail->Port    = (int)($emailCfg['smtp_port'] ?? 25);
                $secure        = $emailCfg['smtp_secure'] ?? '';
                if ($secure === 'ssl' || $secure === 'smtps')
                    $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
                elseif ($secure === 'tls' || $secure === 'starttls')
                    $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->SMTPAuth = !empty($emailCfg['smtp_user']);
                if ($mail->SMTPAuth) {
                    $mail->Username = $emailCfg['smtp_user'];
                    $mail->Password = $emailCfg['smtp_password'] ?? '';
                }
            }
            $fromEmail = $emailCfg['from_email'] ?? ('noreply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
            $fromName  = $emailCfg['from_name']  ?? 'PlatzFrei';
            $mail->setFrom($fromEmail, $fromName);
            $mail->CharSet = 'UTF-8';
            $mail->addAddress($squatterUser['email'], $squatterUser['name'] ?? '');
            if (!empty($emailCfg['bcc_mail'])) $mail->addBCC($emailCfg['bcc_mail']);
            $mail->Subject = $subject;

            $mail->isHTML(true);
            $mail->Body    = $bodyHtml;
            $mail->AltBody = $bodyText;
            // $mail->isHTML(false);
            // $mail->Body    = $bodyText;

            $mail->send();
            $mailStatus = true;
        } catch (\Exception $e) {
            $mailStatus = $e->getMessage();
        }
    }

    echo json_encode([
        'success'           => true,
        'message'           => $bookingCancelled ? 'Storniert' : 'Umgebucht',
        'booking_cancelled' => $bookingCancelled,
        'new_park_name'     => $bookingCancelled ? null : ($freePark['name'] ?? ''),
        'mail_status'       => $mailStatus,
    ]);
    exit;
}

echo json_encode([
    'success' => false,
    'message' => 'Unbekannte Aktion'
]);
?>
