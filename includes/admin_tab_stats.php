<?php
// Tab: Statistiken
/** @var array $users */
/** @var array $resources */
/** @var array $helden */
$cfg = loadConfig();
?>
<div class="tab-content active" id="tab-stats">

    <!-- Wochen-Navigation -->
    <div class="week-block" id="stats-week-block">
        <div class="week-nav" id="stats-week-prev" title="Vorherige Woche">◀</div>
        <div class="week-title" id="stats-week-title">KW</div>
        <div class="week-nav" id="stats-week-next" title="Nächste Woche">▶</div>
    </div>

    <!-- Buchungsübersicht (read-only) -->
    <div class="booking-area">
        <table class="booking-table" id="stats-booking-table">
            <thead id="stats-booking-thead"></thead>
            <tbody id="stats-booking-tbody"></tbody>
        </table>
    </div>

    <!-- Statistik-Boxen -->
    <div id="stats-boxes"></div>

</div>

<script>
(function () {
    const parkings = <?= json_encode(array_values($resources), JSON_UNESCAPED_UNICODE) ?>;
    const users    = <?= json_encode(array_values($users),    JSON_UNESCAPED_UNICODE) ?>;
    const helden   = <?= json_encode(array_values($helden),   JSON_UNESCAPED_UNICODE) ?>;

    // ── Woche ermitteln ──────────────────────────────────────────────────────
    function getMondayStartDate(inputDate) {
        const d = new Date(inputDate.getFullYear(), inputDate.getMonth(), inputDate.getDate());
        const dow = d.getDay() || 7;
        d.setDate(d.getDate() - (dow - 1));
        d.setHours(0, 0, 0, 0);
        return d;
    }

    function addDaysLocal(baseDate, days) {
        const d = new Date(baseDate.getFullYear(), baseDate.getMonth(), baseDate.getDate());
        d.setDate(d.getDate() + days);
        d.setHours(0, 0, 0, 0);
        return d;
    }

    let weekStart = getMondayStartDate(new Date());

    function pad2(n) { return n < 10 ? '0' + n : '' + n; }
    function toDateYmdLocal(d) {
        return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate());
    }
    function isResourceBookableInMonth(resource, monthStartYmd, monthEndYmd) {
        const from = (resource && typeof resource.bookable_from === 'string') ? resource.bookable_from : '';
        const to   = (resource && typeof resource.bookable_to === 'string')   ? resource.bookable_to   : '';
        if (from && from > monthEndYmd) return false;
        if (to && to < monthStartYmd) return false;
        return true;
    }

    function getKW(d) {
        const utc = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()));
        const day = utc.getUTCDay() || 7;
        utc.setUTCDate(utc.getUTCDate() + 4 - day);
        const y0  = new Date(Date.UTC(utc.getUTCFullYear(), 0, 1));
        return Math.ceil((((utc - y0) / 86400000) + 1) / 7);
    }

    function getUserLabel(u, short) {
        if (!u) return '?';
        if (short) {
            if (u.kuerzel) return u.kuerzel;
            const parts = String(u.name || '').trim().split(/\s+/);
            return parts.map(p => p[0]).join('').slice(0, 2).toUpperCase();
        }
        return u.name + (u.kuerzel ? ' (' + u.kuerzel + ')' : '');
    }

    // ── Booking-Tabelle rendern ──────────────────────────────────────────────
    async function renderStats() {
        weekStart = getMondayStartDate(weekStart);
        const days = [];
        for (let i = 0; i < 7; i++) days.push(addDaysLocal(weekStart, i));

        const months = [...new Set(days.map(d => d.toLocaleString('de-DE', { month: 'long' })))];
        const kw = getKW(weekStart);
        document.getElementById('stats-week-title').textContent =
            (months.length > 1 ? months.join('/') : months[0]) + ' — KW' + kw;

        // Buchungen holen (Admin: kein Token nötig → admin-Endpunkt)
        let bookings = {};
        try {
            const fd = new URLSearchParams({ action: 'get_bookings_admin', weekStart: weekStart.getTime() });
            const resp = await fetch('api.php', { method: 'POST', body: fd });
            const jd = await resp.json();
            if (jd.success) bookings = jd.bookings || {};
        } catch (e) { console.error(e); }

        renderBookingTable(days, bookings);
        await renderStatBoxes(days, bookings);
    }

    function renderBookingTable(days, bookings) {
        const thead = document.getElementById('stats-booking-thead');
        const tbody = document.getElementById('stats-booking-tbody');
        const weekdays = ['Mo','Di','Mi','Do','Fr','Sa','So'];

        // Auslastung berechnen: gebuchte Plätze alle 7 Tage / verfügbare Plätze Mo–Fr (×5)
        let bookedSlots = 0;
        for (const p of parkings) {
            const pid = String(p.id);
            for (let i = 0; i < 7; i++) {
                if (bookings[pid] && bookings[pid][i] !== null && bookings[pid][i] !== undefined) bookedSlots++;
            }
        }
        const totalSlots = parkings.length * 5;
        const auslastung = totalSlots > 0 ? Math.round(bookedSlots / totalSlots * 100) : 0;

        thead.innerHTML = '';
        const htr = document.createElement('tr');
        const thCorner = document.createElement('th'); thCorner.textContent = 'Parkplatz'; htr.appendChild(thCorner);
        weekdays.forEach(wd => { const th = document.createElement('th'); th.textContent = wd; htr.appendChild(th); });
        thead.appendChild(htr);

        tbody.innerHTML = '';
        // Datumszeile
        const dateTr = document.createElement('tr');
        const tdC = document.createElement('td'); tdC.innerHTML = '<strong>Auslastung: ' + auslastung + '%</strong>'; dateTr.appendChild(tdC);
        days.forEach(d => {
            const td = document.createElement('td'); td.className = 'date-cell';
            td.textContent = pad2(d.getDate()); dateTr.appendChild(td);
        });
        tbody.appendChild(dateTr);

        const sorted = [...parkings].sort((a, b) => (a.name || '').localeCompare(b.name || ''));
        sorted.forEach(p => {
            const tr = document.createElement('tr');

            const tdName = document.createElement('td');
            const mu = users.find(u => String(u.id) === String(p.main_user));
            const kuerzel = mu ? getUserLabel(mu, true) : '';
            tdName.textContent = (p.name || 'Unbenannt') + (kuerzel ? ' (' + kuerzel + ')' : '');
            if (mu) tdName.title = mu.name || '';
            tr.appendChild(tdName);

            days.forEach((d, idx) => {
                const td = document.createElement('td');
                const occ = bookings[String(p.id)] ? bookings[String(p.id)][idx] : null;
                if (occ !== null && occ !== undefined) {
                    const occUser = users.find(u => String(u.id) === String(occ));
                    td.classList.add('occupied');
                    td.textContent = getUserLabel(occUser, true);
                    if (occUser) td.title = occUser.name || '';
                }
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        });
    }

    // ── Statistik-Boxen ──────────────────────────────────────────────────────
    async function renderStatBoxes(days, bookings) {
        const container = document.getElementById('stats-boxes');
        container.innerHTML = '';

        const numParks = parkings.length;
        if (numParks === 0) return;

        // ── 1) Auslastung ────────────────────────────────────────────────────
        // Pro Tag: Gesamtbelegung, Hauptnutzer-Belegung, Nebennutzer-Belegung
        const totalBooked    = new Array(7).fill(0);
        const mainBooked     = new Array(7).fill(0);
        const subBooked      = new Array(7).fill(0);

        days.forEach((d, idx) => {
            parkings.forEach(p => {
                const occ = bookings[String(p.id)] ? bookings[String(p.id)][idx] : null;
                if (occ === null || occ === undefined) return;
                totalBooked[idx]++;
                if (p.main_user !== undefined && p.main_user !== null && String(occ) === String(p.main_user)) {
                    mainBooked[idx]++;
                } else {
                    subBooked[idx]++;
                }
            });
        });

        const box1 = makeBox('Auslastung');
        const tbl1 = document.createElement('table'); tbl1.className = 'booking-table';

        // Thead
        const thead1 = document.createElement('thead');
        const htr1 = document.createElement('tr');
        ['Nutzer','Mo','Di','Mi','Do','Fr','Sa','So'].forEach((hd, i) => {
            const th = document.createElement('th');
            th.textContent = hd;
            if (i > 0) {
                const dayDate = days[i - 1];
                th.title = pad2(dayDate.getDate()) + '.' + pad2(dayDate.getMonth() + 1) + '.';
            }
            htr1.appendChild(th);
        });
        thead1.appendChild(htr1); tbl1.appendChild(thead1);

        const tb1 = document.createElement('tbody');
        const rowDefs = [
            { label: 'Gesamt',      data: totalBooked },
            { label: 'Hauptnutzer', data: mainBooked  },
            { label: 'Nebennutzer', data: subBooked   },
        ];
        rowDefs.forEach(({ label, data }) => {
            const tr = document.createElement('tr');
            const tdL = document.createElement('td'); tdL.textContent = label; tr.appendChild(tdL);
            data.forEach(cnt => {
                const td = document.createElement('td');
                const pct = numParks > 0 ? Math.round((cnt / numParks) * 100) : 0;
                td.textContent = pct + ' %';
                tr.appendChild(td);
            });
            tb1.appendChild(tr);
        });
        tbl1.appendChild(tb1);
        box1.appendChild(tbl1);
        container.appendChild(box1);

        // ── 2) Helden des Teilens ─────────────────────────────────────────────
        // Zähle: für jeden Hauptnutzer, wie oft sein Parkplatz von einem Nebennutzer belegt wurde
        const heroMap = {}; // mainUserId -> { user, count }
        parkings.forEach(p => {
            if (p.main_user === undefined || p.main_user === null) return;
            const mainId = String(p.main_user);
            days.forEach((d, idx) => {
                const occ = bookings[String(p.id)] ? bookings[String(p.id)][idx] : null;
                if (occ === null || occ === undefined) return;
                if (String(occ) === mainId) return; // Hauptnutzer selbst
                if (!heroMap[mainId]) {
                    const mu = users.find(u => String(u.id) === mainId);
                    heroMap[mainId] = { user: mu, count: 0 };
                }
                heroMap[mainId].count++;
            });
        });

        const heroes = Object.values(heroMap).sort((a, b) => b.count - a.count);

        const box2 = makeBox('Helden der Woche');
        const tbl2 = document.createElement('table'); tbl2.className = 'booking-table';

        const thead2 = document.createElement('thead');
        const htr2 = document.createElement('tr');
        ['Nutzer', 'Buchungen'].forEach(hd => {
            const th = document.createElement('th'); th.textContent = hd; htr2.appendChild(th);
        });
        thead2.appendChild(htr2); tbl2.appendChild(thead2);

        const tb2 = document.createElement('tbody');
        if (heroes.length === 0) {
            const tr = document.createElement('tr');
            const td = document.createElement('td'); td.colSpan = 2;
            td.textContent = 'Keine Daten für diese Woche.'; tr.appendChild(td);
            tb2.appendChild(tr);
        } else {
            heroes.forEach(({ user, count }) => {
                const tr = document.createElement('tr');
                const tdU = document.createElement('td'); tdU.textContent = getUserLabel(user, false); tr.appendChild(tdU);
                const tdC = document.createElement('td'); tdC.textContent = count; tr.appendChild(tdC);
                tb2.appendChild(tr);
            });
        }
        tbl2.appendChild(tb2);
        box2.appendChild(tbl2);

        container.appendChild(box2);

        // ── 3) Helden des Monats (letzte 3 Monate) ─────────────────────────────

        // Hilfsfunktion: Buchungen für eine Woche vom Server holen
        async function fetchWeekBookings(weekStartTs) {
            try {
                const fd = new URLSearchParams({ action: 'get_bookings_admin', weekStart: weekStartTs });
                const resp = await fetch('api.php', { method: 'POST', body: fd });
                const jd = await resp.json();
                if (jd.success) return jd.bookings || {};
            } catch (e) { console.error(e); }
            return {};
        }

        const today = new Date();
        const costPerBooking = <?= json_encode((float)($cfg['kosten_pro_buchung'] ?? 0)) ?>;

        for (let m = 0; m < 3; m++) {
            const monthDate = new Date(today.getFullYear(), today.getMonth() - m, 1);
            const monthLabel = monthDate.toLocaleString('de-DE', { month: 'long', year: 'numeric' });
            const monthStart = new Date(monthDate.getFullYear(), monthDate.getMonth(), 1);
            const monthEnd = new Date(monthDate.getFullYear(), monthDate.getMonth() + 1, 0);
            const monthStartYmd = toDateYmdLocal(monthStart);
            const monthEndYmd = toDateYmdLocal(monthEnd);

            // Ermittle den Montag der Woche, die den 1. umfasst
            let firstWeek = getMondayStartDate(monthStart);

            const weekStarts = [];
            for (let ws = new Date(firstWeek); ws.getTime() <= monthEnd.getTime(); ws = addDaysLocal(ws, 7)) {
                weekStarts.push(new Date(ws));
            }

            // Lade alle Wochen parallel
            const weekPromises = weekStarts.map(w => fetchWeekBookings(w.getTime()));
            const weeksData = await Promise.all(weekPromises);

            // Zähle nur Fälle, in denen ein Hauptnutzer seinen Parkplatz an einen Nebennutzer abgetreten hat
            // counts keyed by mainUserId -> count
            const counts = {};
            for (let i = 0; i < weekStarts.length; i++) {
                const ws = weekStarts[i];
                const weekBookings = weeksData[i] || {};
                for (const pid in weekBookings) {
                    const arr = weekBookings[pid] || [];
                    // Finde Ressource, um Hauptnutzer zu ermitteln
                    const resource = parkings.find(p => String(p.id) === String(pid));
                    const mainId = resource && resource.main_user !== undefined && resource.main_user !== null ? String(resource.main_user) : null;
                    if (!mainId) continue; // nur Parkplätze mit Hauptnutzer berücksichtigen
                    for (let dayIdx = 0; dayIdx < arr.length; dayIdx++) {
                        const occ = arr[dayIdx];
                        if (occ === null || occ === undefined) continue;
                        const dayDate = addDaysLocal(ws, dayIdx);
                        if (dayDate.getTime() < monthStart.getTime() || dayDate.getTime() > monthEnd.getTime()) continue;
                        // Nur zählen, wenn die buchende Person nicht der Hauptnutzer ist
                        if (String(occ) === mainId) continue;
                        counts[mainId] = (counts[mainId] || 0) + 1;
                    }
                }
            }

            const ranked = Object.keys(counts).map(uid => ({ user: users.find(u => String(u.id) === uid), count: counts[uid] }))
                .filter(x => x.count > 0)
                .sort((a, b) => b.count - a.count);

            // Erzeuge eigene Box pro Monat mit Überschrift "Helden des Monats <Monat Jahr>"
            const boxMonth = makeBox('Helden des Monats ' + monthLabel);

            // Heldenspruch für diesen Monat (Top-Nutzer, wenn eindeutig)
            if (ranked.length > 0 && ranked[0].count > 0 && helden.length > 0) {
                const isUnique = ranked.length > 1 ? ranked[0].count > ranked[1].count : true;
                if (isUnique) {
                    const winner = ranked[0].user;
                    const name = winner ? (winner.name || getUserLabel(winner, false)) : '?';
                   
                    const monthNum = monthDate.getFullYear() * 12 + monthDate.getMonth();
                    const heldIndex = monthNum - (Math.floor(monthNum / 28) * 28);

                    const held = helden[heldIndex-1];
                    const p = document.createElement('p');
                    p.className = 'helden-spruch';
                    const strong = document.createElement('strong');
                    strong.textContent = name;
                    p.appendChild(strong);
                     //const heldIndexText = (typeof heldIndex !== 'undefined') ? (' (heldIndex ' + heldIndex + ')') : '';
                    p.appendChild(document.createTextNode(' ist diesen Monat ' + held.form + ' ' + held.titel + ' '));
                    p.appendChild(document.createElement('br'));
                    p.appendChild(document.createTextNode('(' + held.zusatz + ')'));
                    boxMonth.appendChild(p);
                }
            }

            // Erzeuge Matrix-Tabelle: Spalten = Hauptnutzer, Zeilen = alle Nutzer
            const tbl = document.createElement('table'); tbl.className = 'booking-table';

            // Sammle alle Hauptnutzer (aus Parkplätzen)
            const mainIds = [...new Set(parkings.filter(p => p.main_user !== undefined && p.main_user !== null).map(p => String(p.main_user)))];
            const mains = mainIds.map(id => ({ id, user: users.find(u => String(u.id) === id) }));

            // Mappe Parkplätze pro Hauptnutzer
            const parkNamesByMain = {};
            mainIds.forEach(id => {
                parkNamesByMain[id] = parkings
                    .filter(p => String(p.main_user) === id && isResourceBookableInMonth(p, monthStartYmd, monthEndYmd))
                    .map(p => p.name || '')
                    .join(', ');
            });

            // Initialisiere Paar-Zähler (wer schuldet wem)
            const pairCounts = {};
            users.forEach(u => { pairCounts[String(u.id)] = {}; mainIds.forEach(mid => pairCounts[String(u.id)][mid] = 0); });

            // Fülle pairCounts anhand der geladenen Wochen
            for (let i = 0; i < weekStarts.length; i++) {
                const ws = weekStarts[i];
                const weekBookings = weeksData[i] || {};
                for (const pid in weekBookings) {
                    const arr = weekBookings[pid] || [];
                    const resource = parkings.find(p => String(p.id) === String(pid));
                    const mainId = resource && resource.main_user !== undefined && resource.main_user !== null ? String(resource.main_user) : null;
                    if (!mainId) continue;
                    for (let dayIdx = 0; dayIdx < arr.length; dayIdx++) {
                        const occ = arr[dayIdx];
                        if (occ === null || occ === undefined) continue;
                        const dayDate = addDaysLocal(ws, dayIdx);
                        if (dayDate.getTime() < monthStart.getTime() || dayDate.getTime() > monthEnd.getTime()) continue;
                        if (String(occ) === mainId) continue;
                        if (!pairCounts[String(occ)]) pairCounts[String(occ)] = {};
                        if (pairCounts[String(occ)][mainId] === undefined) pairCounts[String(occ)][mainId] = 0;
                        pairCounts[String(occ)][mainId]++;
                    }
                }
            }

            // Thead: leere Ecke + Hauptnutzer-Kürzel
            const thead = document.createElement('thead');
            const htr = document.createElement('tr');
            const thCorner = document.createElement('th'); thCorner.textContent = ''; htr.appendChild(thCorner);
            mains.forEach(mn => { const th = document.createElement('th'); th.textContent = getUserLabel(mn.user, true); htr.appendChild(th); });
            thead.appendChild(htr); tbl.appendChild(thead);

            const tb = document.createElement('tbody');

            // 2. Zeile: Parkplatzname
            const trP = document.createElement('tr');
            const tdPL = document.createElement('td'); tdPL.textContent = 'Parkplatz'; trP.appendChild(tdPL);
            mains.forEach(mn => { const td = document.createElement('td'); td.textContent = parkNamesByMain[mn.id] || '-'; trP.appendChild(td); });
            tb.appendChild(trP);

            // 3. Zeile: Buchungen (Anzahl Nebennutzer-Buchungen für den Monat)
            const trB = document.createElement('tr');
            const tdBL = document.createElement('td'); tdBL.textContent = 'Buchungen'; trB.appendChild(tdBL);
            mains.forEach(mn => { const td = document.createElement('td'); td.textContent = (counts[mn.id] || 0); trB.appendChild(td); });
            tb.appendChild(trB);

            // Weitere Zeilen: jeder Nutzer, Kosten gegenüber jedem Hauptnutzer
            users.forEach(u => {
                const uid = String(u.id);
                const tr = document.createElement('tr');
                const tdName = document.createElement('td'); tdName.textContent = getUserLabel(u, false); tr.appendChild(tdName);
                mains.forEach(mn => {
                    const cnt = (pairCounts[uid] && pairCounts[uid][mn.id]) ? pairCounts[uid][mn.id] : 0;
                    const amount = cnt * costPerBooking;
                    const td = document.createElement('td');
                    td.textContent = amount > 0 ? amount.toFixed(2).replace('.', ',') + ' €' : '-';
                    tr.appendChild(td);
                });
                tb.appendChild(tr);
            });

            tbl.appendChild(tb);
            boxMonth.appendChild(tbl);
            container.appendChild(boxMonth);
        }
        
    }

    function makeBox(title) {
        const box = document.createElement('div'); box.className = 'admin-item';
        box.style.display = 'block';
        const h = document.createElement('h3'); h.textContent = title; box.appendChild(h);
        return box;
    }

    // ── Wochen-Navigation ────────────────────────────────────────────────────
    document.getElementById('stats-week-prev').addEventListener('click', () => {
        weekStart = addDaysLocal(weekStart, -7);
        renderStats();
    });
    document.getElementById('stats-week-next').addEventListener('click', () => {
        weekStart = addDaysLocal(weekStart, 7);
        renderStats();
    });

    renderStats();
})();
</script>
