// PlatzFrei - User Script
let selectedCar = null;
let selectedCarElement = null;
let pendingEndKm = null;
let pendingDistance = null;
let pendingStartKm = null;
let pendingActionType = null;
let pendingActionKm = null;
let selectedCarWasAuto = true; // true = last selection was automatic, false = user clicked
let pendingStartWasCorrection = false;
const statusMessageTimeouts = {};

function getStatusElement(targetId = 'status-message') {
    const target = document.getElementById(targetId);
    if (target) return target;
    return document.getElementById('status-message');
}

function focusStatusMessage(statusEl) {
    if (!statusEl) return;
    statusEl.setAttribute('tabindex', '-1');
    statusEl.focus({ preventScroll: true });
    statusEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function clearStatusMessage(targetId = 'status-message') {
    const statusEl = getStatusElement(targetId);
    if (!statusEl) return;
    const timeoutKey = statusEl.id;
    if (statusMessageTimeouts[timeoutKey]) {
        clearTimeout(statusMessageTimeouts[timeoutKey]);
        statusMessageTimeouts[timeoutKey] = null;
    }
    statusEl.className = 'status-message';
    statusEl.textContent = '';
}


// Status-Nachricht anzeigen
function showStatus(message, type, autoHideMs = 5000, targetId = 'status-message') {
    const statusEl = getStatusElement(targetId);
    if (!statusEl) return;

    const timeoutKey = statusEl.id;
    if (statusMessageTimeouts[timeoutKey]) {
        clearTimeout(statusMessageTimeouts[timeoutKey]);
        statusMessageTimeouts[timeoutKey] = null;
    }

    statusEl.innerHTML = message;
    statusEl.className = 'status-message ' + type;
    focusStatusMessage(statusEl);
    
    if (autoHideMs > 0) {
        statusMessageTimeouts[timeoutKey] = setTimeout(() => {
            clearStatusMessage(timeoutKey);
        }, autoHideMs);
    }
}

// Fokus auf KM-Eingabe beim Laden
window.addEventListener('load', () => {
    document.getElementById('km-input')?.focus();
});
