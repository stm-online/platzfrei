<?php
// Tab: Statistiken
/** @var array $users */
/** @var array $resources */
/** @var array $helden */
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
    const now   = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const dow   = today.getDay() || 7;
    let weekStart = new Date(today.getTime() - (dow - 1) * 86400000);
    weekStart.setHours(0, 0, 0, 0);

    function pad2(n) { return n < 10 ? '0' + n : '' + n; }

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
        const days = [];
        for (let i = 0; i < 7; i++) days.push(new Date(weekStart.getTime() + i * 86400000));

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
        renderStatBoxes(days, bookings);
    }

    function renderBookingTable(days, bookings) {
        const thead = document.getElementById('stats-booking-thead');
        const tbody = document.getElementById('stats-booking-tbody');
        const weekdays = ['Mo','Di','Mi','Do','Fr','Sa','So'];

        thead.innerHTML = '';
        const htr = document.createElement('tr');
        const thCorner = document.createElement('th'); thCorner.textContent = 'Parkplatz'; htr.appendChild(thCorner);
        weekdays.forEach(wd => { const th = document.createElement('th'); th.textContent = wd; htr.appendChild(th); });
        thead.appendChild(htr);

        tbody.innerHTML = '';
        // Datumszeile
        const dateTr = document.createElement('tr');
        const tdC = document.createElement('td'); tdC.textContent = ''; dateTr.appendChild(tdC);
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
    function renderStatBoxes(days, bookings) {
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

        const box2 = makeBox('Helden des Teilens');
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

        const isUnique = heroes.length > 1 ? heroes[0].count > heroes[1].count : true;
        if (heroes.length > 0 && heroes[0].count > 0 && isUnique && helden.length > 0) {
            const winner = heroes[0].user;
            const name = winner ? (winner.name || getUserLabel(winner, false)) : '?';
            const held = helden[Math.floor(Math.random() * helden.length)];
            const p = document.createElement('p');
            p.className = 'helden-spruch';
            const strong = document.createElement('strong');
            strong.textContent = name;
            p.appendChild(strong);
            p.appendChild(document.createTextNode(' ist diese Woche ' + held.form + ' ' + held.titel + ' (' + held.zusatz + ')'));
            box2.appendChild(p);
        }

        container.appendChild(box2);
    }

    function makeBox(title) {
        const box = document.createElement('div'); box.className = 'admin-item';
        box.style.display = 'block';
        const h = document.createElement('h3'); h.textContent = title; box.appendChild(h);
        return box;
    }

    // ── Wochen-Navigation ────────────────────────────────────────────────────
    document.getElementById('stats-week-prev').addEventListener('click', () => {
        weekStart = new Date(weekStart.getTime() - 7 * 86400000);
        renderStats();
    });
    document.getElementById('stats-week-next').addEventListener('click', () => {
        weekStart = new Date(weekStart.getTime() + 7 * 86400000);
        renderStats();
    });

    renderStats();
})();
</script>
