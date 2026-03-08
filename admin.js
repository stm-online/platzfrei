// PlatzFrei – Admin Script

// ─── Tab-Navigation ───────────────────────────────────────────────────────────

document.querySelectorAll('.tab-button').forEach(btn => {
    btn.addEventListener('click', function () {
        activateTab(this.dataset.tab);
    });
});

function activateTab(tabName) {
    if (!tabName) return;
    document.querySelectorAll('.tab-button').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
    document.querySelector(`.tab-button[data-tab="${tabName}"]`)?.classList.add('active');
    document.getElementById('tab-' + tabName)?.classList.add('active');
}

// ─── Hilfsfunktionen ──────────────────────────────────────────────────────────

function showStatus(elemId, msg, type = 'success') {
    const el = document.getElementById(elemId);
    if (!el) return;
    el.className = 'status-message ' + type;
    el.textContent = msg;
    try { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (_) {}
}

function clearStatus(elemId, delay = 3000) {
    setTimeout(() => {
        const el = document.getElementById(elemId);
        if (el) { el.className = 'status-message'; el.textContent = ''; }
    }, delay);
}

async function apiPost(formData) {
    const resp = await fetch('api.php', { method: 'POST', body: formData });
    return resp.json();
}

// ─── Ressource hinzufügen ─────────────────────────────────────────────────────

document.getElementById('add-resource-form')?.addEventListener('submit', async function (e) {
    e.preventDefault();
    const form = this;
    const fd = new FormData(form);
    fd.append('action', 'add_resource');
    const submitBtn = form.querySelector('button[type="submit"]');
    if (submitBtn) submitBtn.disabled = true;

    try {
        const data = await apiPost(fd);
        if (data.success) {
            showStatus('add-resource-status', data.message, 'success');
            setTimeout(() => location.reload(), 800);
        } else {
            showStatus('add-resource-status', 'Fehler: ' + data.message, 'error');
            if (submitBtn) submitBtn.disabled = false;
        }
    } catch (err) {
        showStatus('add-resource-status', 'Fehler beim Hinzufügen!', 'error');
        if (submitBtn) submitBtn.disabled = false;
        console.error(err);
    }
});

// ─── Ressource löschen ────────────────────────────────────────────────────────

async function deleteResource(resourceId) {
    if (!confirm('Ressource wirklich löschen?')) return;

    const statusId = 'resource-status-' + resourceId;
    const container = document.querySelector(`.admin-item[data-resource-id="${resourceId}"]`);
    const deleteBtn = container?.querySelector('.btn--critical');
    const nameVal = document.getElementById('resource-name-input-' + resourceId)?.value.trim() ?? '';

    if (deleteBtn) deleteBtn.disabled = true;

    const fd = new FormData();
    fd.append('action', 'delete_resource');
    fd.append('resource_id', resourceId);

    try {
        const data = await apiPost(fd);
        if (data.success) {
            showStatus(statusId, `Ressource "${nameVal || resourceId}" gelöscht`, 'success');
            setTimeout(() => location.reload(), 2000);
        } else {
            showStatus(statusId, data.message || 'Fehler beim Löschen', 'error');
            clearStatus(statusId);
            if (deleteBtn) deleteBtn.disabled = false;
        }
    } catch (err) {
        showStatus(statusId, 'Fehler beim Löschen!', 'error');
        clearStatus(statusId);
        if (deleteBtn) deleteBtn.disabled = false;
        console.error(err);
    }
}

// ─── Ressource Edit (Inline) ──────────────────────────────────────────────────

function startResourceEdit(resourceId) {
    const nameInput     = document.getElementById('resource-name-input-' + resourceId);
    const mainUserInput = document.getElementById('resource-main-user-input-' + resourceId);
    const barrierInput  = document.getElementById('resource-barrier-input-' + resourceId);
    const echargeInput  = document.getElementById('resource-echarge-input-' + resourceId);
    if (!nameInput) return;

    // Originalwerte sichern
    nameInput.dataset.original     = nameInput.value;
    if (mainUserInput) mainUserInput.dataset.original = mainUserInput.value;
    if (barrierInput)  barrierInput.dataset.original  = barrierInput.checked ? '1' : '0';
    if (echargeInput)  echargeInput.dataset.original  = echargeInput.checked ? '1' : '0';

    [nameInput, mainUserInput, barrierInput, echargeInput].forEach(el => el?.removeAttribute('disabled'));
    nameInput.focus();

    const onKey = e => {
        if (e.key === 'Enter')  { e.preventDefault(); saveResourceEdit(resourceId); }
        if (e.key === 'Escape') { e.preventDefault(); cancelResourceEdit(resourceId); }
    };
    nameInput.onkeydown = mainUserInput ? (mainUserInput.onkeydown = onKey) : onKey;

    _toggleResourceButtons(resourceId, 'edit');
}

function cancelResourceEdit(resourceId) {
    const restore = (id, isProp) => {
        const el = document.getElementById(id);
        if (!el || el.dataset.original === undefined) return;
        if (isProp) el.checked = el.dataset.original === '1';
        else        el.value   = el.dataset.original;
        el.setAttribute('disabled', 'disabled');
    };
    restore('resource-name-input-' + resourceId, false);
    restore('resource-main-user-input-' + resourceId, false);
    restore('resource-barrier-input-' + resourceId, true);
    restore('resource-echarge-input-' + resourceId, true);
    _toggleResourceButtons(resourceId, 'cancel');
}

async function saveResourceEdit(resourceId) {
    const nameInput    = document.getElementById('resource-name-input-' + resourceId);
    const mainUserEl   = document.getElementById('resource-main-user-input-' + resourceId);
    const barrierEl    = document.getElementById('resource-barrier-input-' + resourceId);
    const echargeEl    = document.getElementById('resource-echarge-input-' + resourceId);
    const statusId     = 'resource-status-' + resourceId;

    const newName = nameInput?.value.trim() ?? '';
    if (!newName) { showStatus(statusId, 'Name darf nicht leer sein.', 'validation'); return; }

    const fd = new FormData();
    fd.append('action', 'edit_resource');
    fd.append('resource_id', resourceId);
    fd.append('name', newName);
    if (mainUserEl) fd.append('main_user',    mainUserEl.value);
    if (barrierEl)  fd.append('barrier_free', barrierEl.checked  ? '1' : '0');
    if (echargeEl)  fd.append('e_charging',   echargeEl.checked  ? '1' : '0');

    try {
        const data = await apiPost(fd);
        if (data.success) {
            showStatus(statusId, `Ressource "${newName}" gespeichert`, 'success');
            clearStatus(statusId);
            // Gespeicherte Werte übernehmen
            if (nameInput)   { nameInput.value   = data.resource?.name       ?? newName;    nameInput.dataset.original = nameInput.value; }
            if (mainUserEl)  { mainUserEl.value  = data.resource?.main_user  ?? mainUserEl.value ?? ''; mainUserEl.dataset.original = mainUserEl.value; }
            if (barrierEl)   { barrierEl.checked = !!data.resource?.barrier_free;           barrierEl.dataset.original  = barrierEl.checked ? '1' : '0'; }
            if (echargeEl)   { echargeEl.checked = !!data.resource?.e_charging;             echargeEl.dataset.original  = echargeEl.checked ? '1' : '0'; }
            [nameInput, mainUserEl, barrierEl, echargeEl].forEach(el => el?.setAttribute('disabled', 'disabled'));
            _toggleResourceButtons(resourceId, 'cancel');
        } else {
            showStatus(statusId, data.message || 'Fehler beim Speichern', 'error');
        }
    } catch (err) {
        showStatus(statusId, 'Fehler beim Speichern', 'error');
        console.error(err);
    }
}

function _toggleResourceButtons(resourceId, action) {
    const editBtn   = document.querySelector(`[data-action="edit"][data-resource-id="${resourceId}"]`);
    const saveBtn   = document.querySelector(`[data-action="save"][data-resource-id="${resourceId}"]`);
    const cancelBtn = document.querySelector(`[data-action="cancel"][data-resource-id="${resourceId}"]`);
    if (action === 'edit') {
        editBtn?.classList.add('hidden');
        saveBtn?.classList.remove('hidden'); saveBtn?.classList.add('active'); saveBtn?.removeAttribute('disabled');
        cancelBtn?.classList.remove('hidden');
    } else {
        editBtn?.classList.remove('hidden');
        saveBtn?.classList.add('hidden'); saveBtn?.classList.remove('active'); saveBtn?.setAttribute('disabled', 'disabled');
        cancelBtn?.classList.add('hidden');
    }
}

// ─── Benutzer hinzufügen ──────────────────────────────────────────────────────

document.getElementById('add-user-form')?.addEventListener('submit', async function (e) {
    e.preventDefault();
    const form = this;
    const fd = new FormData(form);
    fd.append('action', 'add_user');
    const submitBtn = form.querySelector('button[type="submit"]');
    if (submitBtn) submitBtn.disabled = true;

    try {
        const data = await apiPost(fd);
        if (data.success) {
            showStatus('add-user-status', data.message || 'Benutzer hinzugefügt', 'success');
            setTimeout(() => {
                activateTab('users');
                form.reset();
                setTimeout(() => location.reload(), 800);
            }, 2000);
        } else {
            showStatus('add-user-status', 'Fehler: ' + (data.message || ''), 'error');
            if (submitBtn) submitBtn.disabled = false;
        }
    } catch (err) {
        showStatus('add-user-status', 'Fehler beim Hinzufügen!', 'error');
        if (submitBtn) submitBtn.disabled = false;
        console.error(err);
    }
});

// ─── Benutzer löschen ─────────────────────────────────────────────────────────

async function deleteUser(userId) {
    if (!confirm('Benutzer wirklich löschen?')) return;
    const fd = new FormData();
    fd.append('action', 'delete_user');
    fd.append('user_id', userId);
    try {
        const data = await apiPost(fd);
        if (data.success) location.reload();
        else alert('Fehler beim Löschen: ' + (data.message || ''));
    } catch (err) {
        alert('Fehler beim Löschen!');
        console.error(err);
    }
}

// ─── Benutzer Inline-Edit ─────────────────────────────────────────────────────

function startInlineEdit(userId) {
    const nameEl    = document.getElementById('user-name-input-' + userId);
    const emailEl   = document.getElementById('user-email-input-' + userId);
    const kuerzelEl = document.getElementById('user-kuerzel-input-' + userId);
    if (!nameEl || !emailEl) return;

    [nameEl, emailEl, kuerzelEl].forEach(el => {
        if (!el) return;
        el.dataset.original = el.value;
        el.removeAttribute('disabled');
    });
    nameEl.focus();

    const onKey = e => {
        if (e.key === 'Enter')  { e.preventDefault(); saveInlineEdit(userId); }
        if (e.key === 'Escape') { e.preventDefault(); cancelInlineEdit(userId); }
    };
    nameEl.onkeydown = emailEl.onkeydown = onKey;
    if (kuerzelEl) kuerzelEl.onkeydown = onKey;

    _toggleUserButtons(userId, 'edit');
}

function cancelInlineEdit(userId) {
    ['user-name-input-', 'user-email-input-', 'user-kuerzel-input-'].forEach(prefix => {
        const el = document.getElementById(prefix + userId);
        if (!el) return;
        if (el.dataset.original !== undefined) el.value = el.dataset.original;
        el.setAttribute('disabled', 'disabled');
    });
    _toggleUserButtons(userId, 'cancel');
}

async function saveInlineEdit(userId) {
    const nameEl    = document.getElementById('user-name-input-' + userId);
    const emailEl   = document.getElementById('user-email-input-' + userId);
    const kuerzelEl = document.getElementById('user-kuerzel-input-' + userId);
    const newName   = nameEl?.value.trim() ?? '';
    if (!newName) { alert('Name darf nicht leer sein.'); return; }

    const fd = new FormData();
    fd.append('action',  'edit_user');
    fd.append('user_id', userId);
    fd.append('name',    newName);
    if (emailEl)   fd.append('email',   emailEl.value.trim());
    if (kuerzelEl) fd.append('kuerzel', kuerzelEl.value.trim());

    try {
        const data = await apiPost(fd);
        if (data.success) {
            if (nameEl)    nameEl.value    = data.user?.name    ?? newName;
            if (emailEl)   emailEl.value   = data.user?.email   ?? emailEl.value;
            if (kuerzelEl) kuerzelEl.value = data.user?.kuerzel ?? kuerzelEl.value;
            [nameEl, emailEl, kuerzelEl].forEach(el => el?.setAttribute('disabled', 'disabled'));
            _toggleUserButtons(userId, 'cancel');
        } else {
            alert('Fehler: ' + (data.message || 'Beim Speichern'));
        }
    } catch (err) {
        alert('Fehler beim Speichern');
        console.error(err);
    }
}

function _toggleUserButtons(userId, action) {
    const editBtn   = document.querySelector(`[data-action="edit"][data-user-id="${userId}"]`);
    const saveBtn   = document.querySelector(`[data-action="save"][data-user-id="${userId}"]`);
    const cancelBtn = document.querySelector(`[data-action="cancel"][data-user-id="${userId}"]`);
    if (action === 'edit') {
        editBtn?.classList.add('hidden');
        saveBtn?.classList.remove('hidden'); saveBtn?.classList.add('active'); saveBtn?.removeAttribute('disabled');
        cancelBtn?.classList.remove('hidden');
    } else {
        editBtn?.classList.remove('hidden');
        saveBtn?.classList.add('hidden'); saveBtn?.classList.remove('active'); saveBtn?.setAttribute('disabled', 'disabled');
        cancelBtn?.classList.add('hidden');
    }
}

// ─── Token neu generieren ─────────────────────────────────────────────────────

async function regenerateToken(userId) {
    if (!confirm('Token wirklich neu generieren? Alte Links funktionieren danach nicht mehr.')) return;
    const fd = new FormData();
    fd.append('action',  'regenerate_token');
    fd.append('user_id', userId);
    try {
        const data = await apiPost(fd);
        if (data.success && data.link) {
            const linkEl = document.getElementById('user-link-' + userId);
            if (linkEl) {
                linkEl.value = data.link;
                linkEl.closest('.row')?.querySelectorAll('.link-actions .btn')
                    .forEach(b => { b.dataset.link = data.link; });
            }
        } else {
            alert('Fehler: ' + (data.message || 'Token konnte nicht generiert werden'));
        }
    } catch (err) {
        alert('Fehler beim Neugenerieren');
        console.error(err);
    }
}

// ─── Link-Aktionen ────────────────────────────────────────────────────────────

function copyLink(button) {
    const text = button?.dataset?.link?.trim() ?? '';
    if (!text) { alert('Kein Link vorhanden'); return; }
    (navigator.clipboard?.writeText(text) ?? Promise.reject())
        .catch(() => {
            const ta = Object.assign(document.createElement('textarea'), { value: text });
            document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove();
        })
        .then(() => {
            const orig = button.textContent;
            button.textContent = '✓ Kopiert!';
            setTimeout(() => { button.textContent = orig; }, 2000);
        });
}

function openLink(button) {
    const url = button?.dataset?.link?.trim() ?? '';
    if (url) window.open(url, '_blank', 'noopener');
    else alert('Kein Link vorhanden');
}
