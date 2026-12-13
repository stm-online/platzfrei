<?php
require_once 'config.php';

// Cache-Header
header('Cache-Control: no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Logout: Session beenden und zurück zur Login/Index-Seite
if (isset($_GET['logout'])) {
    unset($_SESSION['user_id']);
    header('Location: index.html');
    exit;
}

// Auth: Token-Exchange → Session-Cookie
// Erster Aufruf mit ?token= aus der E-Mail: Token validieren, Session anlegen, Redirect (Token
// verschwindet dabei aus der URL und taucht nicht mehr in Logs/History auf).
// Folgeaufrufe: Session prüfen – kein Token in der URL nötig.
$users = loadJSON(USERS_FILE);
$currentUser = null;
$urlToken = isset($_GET['token']) ? trim($_GET['token']) : '';

if ($urlToken !== '') {
    // Token aus URL validieren (timing-safe)
    foreach ($users as $user) {
        if (isset($user['token']) && hash_equals($user['token'], $urlToken)) {
            $currentUser = $user;
            break;
        }
    }
    if ($currentUser) {
        // Session anlegen, Session-ID erneuern (verhindert Session-Fixation)
        session_regenerate_id(true);
        $_SESSION['user_id'] = $currentUser['id'];
        // Redirect ohne Token in der URL
        header('Location: book.php');
        exit;
    }
    // Ungültiger Token
    header('Location: index.html');
    exit;
}

// Kein Token in URL → bestehende Session prüfen
$sessionUserId = $_SESSION['user_id'] ?? null;
if ($sessionUserId !== null) {
    foreach ($users as $user) {
        if (isset($user['id']) && $user['id'] === $sessionUserId) {
            $currentUser = $user;
            break;
        }
    }
}
if (!$currentUser) {
    header('Location: index.html');
    exit;
}

// Token für API-Calls aus dem Nutzerdatensatz lesen (nicht aus der URL)
$token = $currentUser['token'];

$resources = loadJSON(RESOURCES_FILE);
// Ressourcen (Parkplätze) nach Name sortieren
usort($resources, fn($a, $b) => strcasecmp($a['name'] ?? '', $b['name'] ?? ''));

$config = loadConfig();
$costPerBooking = $config['kosten_pro_buchung'] ?? '0';
// Status-Timeout (Sekunden) — konfigurierbar über data/config.json as `status_message_timeout`
$statusTimeout = isset($config['status_message_timeout']) ? (int)$config['status_message_timeout'] : 5;

// Compute this week's Monday timestamp (server-side) as initial state
$now = time();
$weekStart = strtotime('-' . (date('N', $now) - 1) . ' days', strtotime('today'));

?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>PlatzFrei - <?= htmlspecialchars($currentUser['name']) ?></title>
    <link rel="stylesheet" href="styles_v001.css">
    <link rel="icon" type="image/png" sizes="192x192" href="android-icon.png">
    <link rel="apple-touch-icon" sizes="180x180" href="apple-touch-icon.png">
</head>
<body>
    <div class="container">
        <div class="header">
            <img src="logo.png" alt="PlatzFrei Logo" class="header-logo">
            <a href="?logout" class="btn btn--appcontrol btn--small">Abmelden</a>
            <h1>Hallo <?= htmlspecialchars($currentUser['name']) ?>!</h1>
        </div>

        <div id="book-status" class="status-message" role="status" aria-live="polite"></div>

        <div class="admin-item">
            <div class="car-info">
                <h2>Buche deinen Parkplatz</h2>
                <div class="quick-book-actions">
                    <button id="btn-quick-today" class="btn btn--primary btn--normal">heute</button>
                    <button id="btn-quick-tomorrow" class="btn btn--secondary btn--normal">morgen</button>
                </div>
                <div id="quick-book-status" class="status-message"></div>
            </div>
        </div>

        <!-- Wochen-Block -->
        <div class="week-block" id="week-block">
            <div class="week-nav" id="week-prev" title="Vorherige Woche">◀</div>
            <div class="week-title" id="week-title">KW</div>
            <div class="week-nav" id="week-next" title="Nächste Woche">▶</div>
        </div>

        <!-- Booking table -->
        <div class="booking-area">
            <table class="booking-table" id="booking-table">
                <thead id="booking-thead"></thead>
                <tbody id="booking-tbody"></tbody>
            </table>
        </div>
        <div id="week-costs"></div>

    </div>

    <script>
        // Initial data from server (fallback) — compute weekStart in browser local timezone
        function getMondayStartMs(inputDate) {
            const date = new Date(inputDate.getFullYear(), inputDate.getMonth(), inputDate.getDate());
            const day = date.getDay() || 7; // Sunday -> 7
            date.setDate(date.getDate() - (day - 1));
            date.setHours(0,0,0,0);
            return date.getTime();
        }

        function shiftWeekStart(baseWeekStartMs, weekDelta) {
            const date = new Date(baseWeekStartMs);
            const shifted = new Date(date.getFullYear(), date.getMonth(), date.getDate());
            shifted.setDate(shifted.getDate() + weekDelta * 7);
            return getMondayStartMs(shifted);
        }

        const initialWeekStart = getMondayStartMs(new Date()); // ms
        const parkings = <?= json_encode($resources, JSON_UNESCAPED_UNICODE) ?>;
        const users = <?= json_encode($users, JSON_UNESCAPED_UNICODE) ?>;
        const costPerBooking = <?= json_encode($costPerBooking) ?>;
        const token = <?= json_encode($token) ?>;
        const currentUserId = <?= json_encode($currentUser['id']) ?>;
        // booking horizon limits (days into the future)
        const buchbarkeitNebennutzer = <?= json_encode((int)($config['buchbarkeit_nebennutzer'] ?? 0)) ?>;
        const buchbarkeitHauptnutzer = <?= json_encode((int)($config['buchbarkeit_hauptnutzer'] ?? 0)) ?>;
        // status message timeout in milliseconds (value taken from config: seconds)
        const statusMessageTimeoutMs = (parseInt(<?= json_encode((int)$statusTimeout) ?>, 10) || 5) * 1000;

        // Helpers
        function pad2(n){ return (n<10? '0'+n : ''+n); }
        function toDateYmdLocal(d) {
            return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate());
        }
        function isResourceBookableOnDate(resource, dateObj) {
            const dateYmd = toDateYmdLocal(dateObj);
            const from = (resource && typeof resource.bookable_from === 'string') ? resource.bookable_from : '';
            const to = (resource && typeof resource.bookable_to === 'string') ? resource.bookable_to : '';
            if (from && dateYmd < from) return false;
            if (to && dateYmd > to) return false;
            return true;
        }

        // Flash-Mechanismus: Nachricht in sessionStorage ablegen, dann sofort weiterleiten.
        // Nach dem Laden wird die Nachricht ausgelesen und im #book-status angezeigt.
        function bookFlashAndRedirect(msg, type, wsMs) {
            sessionStorage.setItem('book_flash', JSON.stringify({ msg, type }));
            location.href = 'book.php?ws=' + Math.floor(wsMs / 1000);
        }

        document.addEventListener('DOMContentLoaded', () => {
            const raw = sessionStorage.getItem('book_flash');
            if (raw) {
                sessionStorage.removeItem('book_flash');
                try {
                    const { msg, type } = JSON.parse(raw);
                    showBookStatus(msg, type);
                } catch (_) {}
            }
        });

        // Week state: monday timestamp in ms
        // Wenn ?ws= in der URL gesetzt, diese KW laden; sonst aktuelle Woche
        const _wsParam = new URLSearchParams(window.location.search).get('ws');
        const _weekBaseDate = (_wsParam && /^\d+$/.test(_wsParam))
            ? new Date(parseInt(_wsParam, 10) * 1000)
            : new Date();
        let weekStart = getMondayStartMs(_weekBaseDate);
        // Timers for status messages (separate so quick/status don't interfere)
        let statusTimer = null;
        let quickStatusTimer = null;

        const weekTitleElem = document.getElementById('week-title');
        const thead = document.getElementById('booking-thead');
        const tbody = document.getElementById('booking-tbody');

        function getWeekNumber(d) {
            const date = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()));
            const dayNum = date.getUTCDay() || 7;
            date.setUTCDate(date.getUTCDate() + 4 - dayNum);
            const yearStart = new Date(Date.UTC(date.getUTCFullYear(),0,1));
            return Math.ceil((((date - yearStart) / 86400000) + 1)/7);
        }

        async function renderWeek() {
            // Normalize to local Monday midnight to avoid DST-based week jumps
            weekStart = getMondayStartMs(new Date(weekStart));

            // compute 7 days using calendar dates (DST-safe)
            const weekStartDate = new Date(weekStart);
            const days = [];
            for (let i=0;i<7;i++){
                const d = new Date(weekStartDate.getFullYear(), weekStartDate.getMonth(), weekStartDate.getDate());
                d.setDate(d.getDate() + i);
                days.push(d);
            }
            const visibleParkings = parkings.filter(p => days.some(d => isResourceBookableOnDate(p, d)));

            // compute display month(s)
            const months = [...new Set(days.map(d => d.toLocaleString('de-DE',{month:'long'})))];
            const kw = getWeekNumber(new Date(weekStart));
            weekTitleElem.textContent = (months.length>1? months.join('/') : months[0]) + ' — KW' + kw;

            // fetch bookings for this week from server
            let bookings = {};
            try {
                const resp = await fetch('api.php', { method: 'POST', body: new URLSearchParams({ action: 'get_bookings', weekStart: Math.floor(weekStart), token: token }) });
                const jd = await resp.json();
                if (jd.success) bookings = jd.bookings || {};
            } catch (e) { console.error('booking fetch', e); }

            // Auslastung berechnen: gebuchte Plätze alle 7 Tage / verfügbare Plätze Mo–Fr (×5)
            let bookedSlots = 0;
            for (const p of visibleParkings) {
                const pid = String(p.id);
                for (let i = 0; i < 7; i++) {
                    if (bookings[pid] && bookings[pid][i] !== null && bookings[pid][i] !== undefined) bookedSlots++;
                }
            }
            const totalSlots = visibleParkings.length * 5;
            const auslastung = totalSlots > 0 ? Math.round(bookedSlots / totalSlots * 100) : 0;

            // build thead
            thead.innerHTML = '';
            const trHead = document.createElement('tr');
            const thCorner = document.createElement('th'); thCorner.textContent = 'Parkplatz'; trHead.appendChild(thCorner);
            const weekdayNames = ['Mo','Di','Mi','Do','Fr','Sa','So'];
            for (let i=0;i<7;i++){ const th = document.createElement('th'); th.textContent = weekdayNames[i]; trHead.appendChild(th); }
            thead.appendChild(trHead);



            // (no master checkbox row) — only weekday names and dates are shown

            // body: date row, then main parking (if current user is main_user) first, then other parkings sorted
            tbody.innerHTML = '';
            // Date row: show day-of-month as two-digit values under weekday names
            const dateTr = document.createElement('tr');
            const tdCorner = document.createElement('td'); tdCorner.innerHTML = '<strong>Auslastung: ' + auslastung + '%</strong>'; dateTr.appendChild(tdCorner);
            for (let i=0;i<7;i++){
                const td = document.createElement('td');
                td.classList.add('date-cell');
                td.textContent = pad2(days[i].getDate());
                dateTr.appendChild(td);
            }
            tbody.appendChild(dateTr);
            // parkings in Anzeige strikt alphabetisch
            const sortedParkings = visibleParkings
                .slice()
                .sort((a,b) => (''+(a.name||'')).localeCompare((''+(b.name||''))));

            // Kürzel des aktuellen Nutzers für eigene Buchungen
            const myUser = users.find(u => String(u.id) === String(currentUserId));
            let myKuerzel = '';
            if (myUser) {
                if (myUser.kuerzel) myKuerzel = myUser.kuerzel;
                else if (myUser.name) {
                    const parts = String(myUser.name).trim().split(/\s+/);
                    myKuerzel = parts.map(pn => pn[0]).join('').slice(0,2).toUpperCase();
                }
            }

            const renderParkingRow = (p, isMain=false) => {
                const tr = document.createElement('tr');
                if (isMain) tr.classList.add('main-row');
                const tdName = document.createElement('td');
                let mainKuerzel = '';
                let mainFullName = '';
                if (p.main_user !== undefined && p.main_user !== null) {
                    const mu = users.find(u => String(u.id) === String(p.main_user));
                    if (mu) {
                        mainFullName = mu.name || '';
                        if (mu.kuerzel) mainKuerzel = mu.kuerzel;
                        else if (mu.name) {
                            const parts = String(mu.name).trim().split(/\s+/);
                            mainKuerzel = parts.map(pn => pn[0]).join('').slice(0,2).toUpperCase();
                        }
                    }
                }
                tdName.textContent = (p.name || 'Unbenannt') + (mainKuerzel ? ' (' + mainKuerzel + ')' : '');
                if (mainFullName) tdName.title = mainFullName;
                if (isMain) tdName.style.fontWeight = '700';
                tr.appendChild(tdName);
                days.forEach((d, idx) => {
                    const td = document.createElement('td');
                    const slotOccupied = bookings[String(p.id)] && (bookings[String(p.id)][idx] !== null);
                    const occupier = bookings[String(p.id)] ? bookings[String(p.id)][idx] : null;
                    // compute whether this date is bookable for the current user
                    const today = new Date(); today.setHours(0,0,0,0);
                    const diffDays = Math.floor((d.getTime() - today.getTime()) / (24*3600*1000));
                    const allowedDays = isMain ? Number(buchbarkeitHauptnutzer) : Number(buchbarkeitNebennutzer);
                    const blockedByHorizon = (diffDays < 0) || (diffDays > allowedDays);
                    const blockedByResourceRange = !isResourceBookableOnDate(p, d);
                    const blocked = blockedByHorizon || blockedByResourceRange;

                    if (slotOccupied) {
                        if (String(occupier) === String(currentUserId)) {
                            td.textContent = myKuerzel;
                            td.classList.add('mine');
                            td.style.cursor = 'pointer';
                            td.addEventListener('click', () => onSlotClick(p.id, idx, true));
                        } else {
                            td.classList.add('occupied');
                            // Zeige Kürzel des Nutzers, der den Platz belegt
                            const occUser = users.find(u => String(u.id) === String(occupier));
                            let label = '';
                            if (occUser) {
                                if (occUser.kuerzel) label = occUser.kuerzel;
                                else if (occUser.name) {
                                    const parts = String(occUser.name).trim().split(/\s+/);
                                    label = parts.map(pn => pn[0]).join('').slice(0,2).toUpperCase();
                                }
                            } else {
                                label = '?';
                            }
                            td.textContent = label;
                            if (occUser && occUser.name) td.title = occUser.name;
                            // Hauptnutzer kann eigenen belegten Platz per Klick zurückfordern
                            if (isMain) {
                                td.style.cursor = 'pointer';
                                td.title = (occUser && occUser.name ? occUser.name : 'Unbekannter Nutzer') + ' – Klick zum Zurückfordern';
                                td.addEventListener('click', () => reclaimSlot(p.id, idx));
                            }
                        }
                    } else {
                        if (blocked) {
                            td.classList.add('blocked');
                            td.style.cursor = 'default';
                        } else {
                            td.classList.add('free');
                            td.style.cursor = 'pointer';
                            td.addEventListener('click', () => onSlotClick(p.id, idx, false));
                        }
                    }
                    tr.appendChild(td);
                });
                tbody.appendChild(tr);
            };

            sortedParkings.forEach(p => {
                const isMain = p.main_user !== undefined && p.main_user !== null && String(p.main_user) === String(currentUserId);
                renderParkingRow(p, isMain);
            });

            // Aktualisiere Kosten-Übersicht für die Woche
            updateCosts(bookings, days);
        }

        function formatMoney(v) {
            return (Number(v).toFixed(2).replace('.', ',')) + ' €';
        }

        function updateCosts(bookings, days) {
            const container = document.getElementById('week-costs');
            if (!container) return;
            container.innerHTML = '';
            const costVal = parseFloat(String(costPerBooking).replace(',', '.')) || 0;

            // 1) Was der aktuelle Nutzer anderen schuldet (debitor view)
            const owed = {}; // mainUserId -> { name, kuerzel, rows: {pid:{parkingName, days, amt}}, total }

            // 2) Was andere dem aktuellen Nutzer schulden (creditor view) — nur für Parkplätze, deren main_user === currentUserId
            const incoming = {}; // debtorId -> { name, kuerzel, rows: {pid:{parkingName, days, amt}}, total }

            for (const p of parkings) {
                const pid = String(p.id);
                const main = (p.main_user === undefined || p.main_user === null) ? null : String(p.main_user);
                for (let idx = 0; idx < 7; idx++) {
                    const occ = bookings[pid] && bookings[pid][idx] !== null ? String(bookings[pid][idx]) : null;

                    // If current user BOOKED someone else's main parking -> they owe that main
                    if (occ && String(occ) === String(currentUserId)) {
                        if (main && main !== String(currentUserId)) {
                            if (!owed[main]) {
                                const mu = users.find(u => String(u.id) === main);
                                owed[main] = { name: mu ? mu.name : ('User ' + main), kuerzel: mu && mu.kuerzel ? mu.kuerzel : '', rows: {}, total: 0 };
                            }
                            if (!owed[main].rows[pid]) owed[main].rows[pid] = { parkingName: p.name || 'Unbenannt', days: 0, amt: 0 };
                            owed[main].rows[pid].days++;
                            owed[main].rows[pid].amt += costVal;
                            owed[main].total += costVal;
                        }
                    }

                    // If current user IS main and someone else booked -> incoming
                    if (main && String(main) === String(currentUserId) && occ && String(occ) !== String(currentUserId)) {
                        const debtor = String(occ);
                        if (!incoming[debtor]) {
                            const du = users.find(u => String(u.id) === debtor);
                            incoming[debtor] = { name: du ? du.name : ('User ' + debtor), kuerzel: du && du.kuerzel ? du.kuerzel : '', rows: {}, total: 0 };
                        }
                        if (!incoming[debtor].rows[pid]) incoming[debtor].rows[pid] = { parkingName: p.name || 'Unbenannt', days: 0, amt: 0 };
                        incoming[debtor].rows[pid].days++;
                        incoming[debtor].rows[pid].amt += costVal;
                        incoming[debtor].total += costVal;
                    }
                }
            }

            // Render sections: first debts (was current user owes), then incomes (who owes current user)
            if (Object.keys(owed).length === 0 && Object.keys(incoming).length === 0) {
                container.innerHTML = '<div class="note">Für diese Woche sind keine Zahlungen fällig bzw. keine Einnahmen vorhanden.</div>';
                return;
            }

            // Render Fällige Zahlungen box (was du schuldest)
            if (Object.keys(owed).length > 0) {
                let grand = 0;
                for (const mid of Object.keys(owed)) {
                    const entry = owed[mid];
                    for (const pid of Object.keys(entry.rows)) {
                        grand += entry.rows[pid].amt;
                    }
                }
                const box = document.createElement('div'); box.className = 'admin-item';
                const h = document.createElement('h3'); h.textContent = 'Fällige Zahlungen'; box.appendChild(h);

                const tbl = document.createElement('table'); tbl.className = 'cost-table';
                const thead = document.createElement('thead');
                const htr = document.createElement('tr'); ['Nutzer','Parkplatz','Buchungen','Kosten'].forEach(hd => { const th = document.createElement('th'); th.textContent = hd; htr.appendChild(th); });
                thead.appendChild(htr); tbl.appendChild(thead);
                const tb = document.createElement('tbody');

                for (const mid of Object.keys(owed)) {
                    const entry = owed[mid];
                    for (const pid of Object.keys(entry.rows)) {
                        const r = entry.rows[pid];
                        const tr = document.createElement('tr');
                        const tdUser = document.createElement('td'); tdUser.textContent = entry.name + (entry.kuerzel ? ' ('+entry.kuerzel+')' : ''); tr.appendChild(tdUser);
                        const tdPark = document.createElement('td'); tdPark.textContent = r.parkingName; tr.appendChild(tdPark);
                        const tdCount = document.createElement('td'); tdCount.textContent = String(r.days); tr.appendChild(tdCount);
                        const tdAmt = document.createElement('td'); tdAmt.textContent = formatMoney(r.amt); tr.appendChild(tdAmt);
                        tb.appendChild(tr);
                    }
                }
                const ftr = document.createElement('tr'); ftr.className = 'costs-total-row';
                const tdEmpty = document.createElement('td'); tdEmpty.colSpan = 3; tdEmpty.textContent = 'Gesamt'; tdEmpty.style.textAlign = 'right'; ftr.appendChild(tdEmpty);
                const tdGrand = document.createElement('td'); tdGrand.textContent = formatMoney(grand); ftr.appendChild(tdGrand);
                tb.appendChild(ftr);
                tbl.appendChild(tb);
                box.appendChild(tbl);
                container.appendChild(box);
            }

            // Render Einnahmen box (wer zahlt dir)
            if (Object.keys(incoming).length > 0) {
                let grand2 = 0;
                for (const did of Object.keys(incoming)) {
                    const entry = incoming[did];
                    for (const pid of Object.keys(entry.rows)) {
                        grand2 += entry.rows[pid].amt;
                    }
                }
                const box2 = document.createElement('div'); box2.className = 'admin-item';
                const h2 = document.createElement('h3'); h2.textContent = 'Einnahmen'; box2.appendChild(h2);

                const tbl2 = document.createElement('table'); tbl2.className = 'cost-table';
                const thead2 = document.createElement('thead');
                const htr2 = document.createElement('tr'); ['Nutzer','Parkplatz','Buchungen','Betrag'].forEach(hd => { const th = document.createElement('th'); th.textContent = hd; htr2.appendChild(th); });
                thead2.appendChild(htr2); tbl2.appendChild(thead2);
                const tb2 = document.createElement('tbody');

                for (const did of Object.keys(incoming)) {
                    const entry = incoming[did];
                    for (const pid of Object.keys(entry.rows)) {
                        const r = entry.rows[pid];
                        const tr = document.createElement('tr');
                        const tdDeb = document.createElement('td'); tdDeb.textContent = entry.name + (entry.kuerzel ? ' ('+entry.kuerzel+')' : ''); tr.appendChild(tdDeb);
                        const tdPark = document.createElement('td'); tdPark.textContent = r.parkingName; tr.appendChild(tdPark);
                        const tdCount = document.createElement('td'); tdCount.textContent = String(r.days); tr.appendChild(tdCount);
                        const tdAmt = document.createElement('td'); tdAmt.textContent = formatMoney(r.amt); tr.appendChild(tdAmt);
                        tb2.appendChild(tr);
                    }
                }
                const ftr2 = document.createElement('tr'); ftr2.className = 'costs-total-row';
                const tdEmptyA = document.createElement('td'); tdEmptyA.colSpan = 3; tdEmptyA.textContent = 'Gesamt'; tdEmptyA.style.textAlign = 'right'; ftr2.appendChild(tdEmptyA);
                const tdGrand2 = document.createElement('td'); tdGrand2.textContent = formatMoney(grand2); ftr2.appendChild(tdGrand2);
                tb2.appendChild(ftr2);
                tbl2.appendChild(tb2);
                box2.appendChild(tbl2);
                container.appendChild(box2);
            }
        }

        function showBookStatus(msg, type) {
            const el = document.getElementById('book-status');
            if (!el) return;
            el.className = 'status-message ' + (type === 'success' ? 'success' : 'error');
            // allow HTML markup (e.g. <b>) for richer messages
            el.innerHTML = msg;
            try { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {}
            if (statusTimer) { clearTimeout(statusTimer); statusTimer = null; }
            statusTimer = setTimeout(() => { el.className = 'status-message'; el.innerHTML = ''; statusTimer = null; }, statusMessageTimeoutMs);
        }

        // Quick booking status under admin-item
        function showQuickStatus(msg, type) {
            const el = document.getElementById('quick-book-status');
            if (!el) return;
            el.className = 'status-message ' + (type === 'success' ? 'success' : 'error');
            el.innerHTML = msg;
            try { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {}
            if (quickStatusTimer) { clearTimeout(quickStatusTimer); quickStatusTimer = null; }
            quickStatusTimer = setTimeout(() => { el.className = 'status-message'; el.innerHTML = ''; quickStatusTimer = null; }, statusMessageTimeoutMs);
        }

        function getWeekStartMsForDate(d) {
            return getMondayStartMs(d);
        }

        async function fetchBookingsForWeek(weekStartMs) {
            try {
                const resp = await fetch('api.php', { method: 'POST', body: new URLSearchParams({ action: 'get_bookings', weekStart: Math.floor(weekStartMs), token: token }) });
                const jd = await resp.json();
                if (jd && jd.success) return jd.bookings || {};
            } catch (e) { console.error('fetchBookingsForWeek', e); }
            return {};
        }

        // Determine if currentUser already has booking on given date
        async function userHasBookingOn(date) {
            const ws = getWeekStartMsForDate(date);
            const bookings = await fetchBookingsForWeek(ws);
            const dayIdx = Math.floor((date.getTime() - ws) / (24*3600*1000));
            for (const pid in bookings) {
                if (bookings[pid] && bookings[pid][dayIdx] !== null && String(bookings[pid][dayIdx]) === String(currentUserId)) return true;
            }
            return false;
        }

        // Try to pick a parking for given date: main if free, else random free, else null
        async function pickParkingForDate(date) {
            const ws = getWeekStartMsForDate(date);
            const bookings = await fetchBookingsForWeek(ws);
            const dayIdx = Math.floor((date.getTime() - ws) / (24*3600*1000));

            // find main parking
            let main = null;
            for (const p of parkings) { if (p.main_user !== undefined && p.main_user !== null && String(p.main_user) === String(currentUserId)) { main = p; break; } }
            if (main) {
                const occ = bookings[String(main.id)] && (bookings[String(main.id)][dayIdx] !== null);
                if (!occ && isResourceBookableOnDate(main, date)) return main;
            }

            // collect free parkings
            const free = [];
            for (const p of parkings) {
                const occ = bookings[String(p.id)] && (bookings[String(p.id)][dayIdx] !== null);
                if (!occ && isResourceBookableOnDate(p, date)) free.push(p);
            }
            if (free.length === 0) return null;
            // pick random
            return free[Math.floor(Math.random() * free.length)];
        }

        // Quick book handler: dayOffset 0 = today, 1 = tomorrow
        async function quickBook(dayOffset) {
            const now = new Date();
            const target = new Date(now.getFullYear(), now.getMonth(), now.getDate() + dayOffset);
            // check existing booking
            const has = await userHasBookingOn(target);
            if (has) {
                showQuickStatus('Du hast bereits eine Reservierung für diesen Tag.', 'validation');
                return;
            }

            const chosen = await pickParkingForDate(target);
            if (!chosen) {
                showQuickStatus('Kein freier Parkplatz verfügbar.', 'error');
                return;
            }

            // compute weekStart and dayIdx for chosen date
            const ws = getWeekStartMsForDate(target);
            const dayIdx = Math.floor((target.getTime() - ws) / (24*3600*1000));

            // call set_booking
            try {
                const resp = await fetch('api.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({ action: 'set_booking', weekStart: Math.floor(ws), park_id: chosen.id, day_idx: dayIdx, token: token })
                });
                const jd = await resp.json();
                if (jd && jd.success) {
                    bookFlashAndRedirect('Parkplatz <b>' + (chosen.name || '') + '</b> reserviert.', 'success', ws);
                } else {
                    bookFlashAndRedirect(jd && jd.message ? jd.message : 'Fehler beim Reservieren', 'error', ws);
                }
            } catch (e) {
                console.error('quickBook error', e);
                bookFlashAndRedirect('Fehler beim Reservieren', 'error', ws);
            }
        }

        // Initialize quick-book buttons: set disabled if already booked today/tomorrow
        async function getUserBookingForDate(date) {
            const ws = getWeekStartMsForDate(date);
            const bookings = await fetchBookingsForWeek(ws);
            const dayIdx = Math.floor((date.getTime() - ws) / (24*3600*1000));
            for (const pid in bookings) {
                if (bookings[pid] && bookings[pid][dayIdx] !== null && String(bookings[pid][dayIdx]) === String(currentUserId)) {
                    const p = parkings.find(x => String(x.id) === String(pid));
                    return { id: pid, name: p ? p.name : pid };
                }
            }
            return null;
        }

        function escapeHtml(s) {
            return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
        }

        (async function initQuickBookButtons(){
            const btnToday = document.getElementById('btn-quick-today');
            const btnTomorrow = document.getElementById('btn-quick-tomorrow');
            if (!btnToday || !btnTomorrow) return;
            const origToday = btnToday.textContent.trim();
            const origTomorrow = btnTomorrow.textContent.trim();
            const today = new Date();
            const tomorrow = new Date(today.getFullYear(), today.getMonth(), today.getDate() + 1);
            try {
                const hasToday = await userHasBookingOn(today);
                const hasTomorrow = await userHasBookingOn(tomorrow);
                if (hasToday) {
                    const bk = await getUserBookingForDate(today);
                    const name = bk && bk.name ? escapeHtml(bk.name) : 'bereits gebucht';
                    btnToday.innerHTML = origToday + '<br><span class="btn-note">' + name + ' bereits gebucht</span>';
                    btnToday.disabled = true; btnToday.classList.add('btn--disabled');
                }
                if (hasTomorrow) {
                    const bk = await getUserBookingForDate(tomorrow);
                    const name = bk && bk.name ? escapeHtml(bk.name) : 'bereits gebucht';
                    btnTomorrow.innerHTML = origTomorrow + '<br><span class="btn-note">' + name + ' bereits gebucht</span>';
                    btnTomorrow.disabled = true; btnTomorrow.classList.add('btn--disabled');
                }
            } catch (e) { console.error('initQuickBookButtons', e); }

            btnToday.addEventListener('click', () => { btnToday.disabled = true; quickBook(0); });
            btnTomorrow.addEventListener('click', () => { btnTomorrow.disabled = true; quickBook(1); });
        })();

        async function onSlotClick(parkId, dayIdx, removing) {
            try {
                const params = { action: 'set_booking', weekStart: Math.floor(weekStart), park_id: parkId, day_idx: dayIdx, token: token };
                if (removing) params.remove = '1';
                const resp = await fetch('api.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams(params)
                });
                const jd = await resp.json();
                if (jd && jd.success) {
                    if (removing) {
                        if (jd.released_for_others) {
                            bookFlashAndRedirect('Parkplatz für andere Nutzer freigegeben', 'success', weekStart);
                        } else {
                            bookFlashAndRedirect('Reservierung entfernt', 'success', weekStart);
                        }
                    } else {
                        bookFlashAndRedirect('Parkplatz ' + (jd.park_name || '') + ' reserviert', 'success', weekStart);
                    }
                } else {
                    bookFlashAndRedirect(jd && jd.message ? jd.message : 'Fehler beim Ändern', 'error', weekStart);
                }
            } catch (err) {
                console.error(err);
                bookFlashAndRedirect('Fehler beim Ändern', 'error', weekStart);
            }
        }

        async function reclaimSlot(parkId, dayIdx) {
            if (!confirm('Deinen Parkplatz zurückfordern?\nDer aktuelle Nutzer wird umgebucht – ist kein freier Platz verfügbar, wird seine Buchung storniert.')) return;
            try {
                const resp = await fetch('api.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({ action: 'reclaim_booking', weekStart: Math.floor(weekStart), park_id: parkId, day_idx: dayIdx, token: token })
                });
                const jd = await resp.json();
                if (jd && jd.success) {
                    let msg;
                    if (jd.booking_cancelled) {
                        msg = 'Parkplatz zurückgefordert – Buchung des Nebennutzers wurde <b>storniert</b> (kein freier Alternativplatz vorhanden).';
                    } else {
                        msg = 'Parkplatz zurückgefordert – Nebennutzer umgebucht auf: <b>' + escapeHtml(jd.new_park_name || '') + '</b>';
                    }
                    if (jd.mail_status === true) msg += '<br><small>✓ Benachrichtigung gesendet</small>';
                    else if (jd.mail_status && jd.mail_status !== true) msg += '<br><small>Mail: ' + escapeHtml(String(jd.mail_status)) + '</small>';
                    bookFlashAndRedirect(msg, 'success', weekStart);
                } else {
                    bookFlashAndRedirect(jd && jd.message ? jd.message : 'Fehler beim Zurückfordern', 'error', weekStart);
                }
            } catch (e) {
                console.error('reclaimSlot error', e);
                bookFlashAndRedirect('Fehler beim Zurückfordern', 'error', weekStart);
            }
        }

        document.getElementById('week-prev').addEventListener('click', function(){ weekStart = shiftWeekStart(weekStart, -1); renderWeek(); });
        document.getElementById('week-next').addEventListener('click', function(){ weekStart = shiftWeekStart(weekStart, 1); renderWeek(); });

        // initial render
        renderWeek();
    </script>
</body>
</html>
