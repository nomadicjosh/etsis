/* Exact in-memory recovery for private working records; authoritative acceptance remains server-side. */
'use strict';
window.privateWorkflowActive = element => {
    if (!element.isConnected) return false;
    const surface = element.closest('dialog, #record-drawer, .modal');
    if (!surface) return true;
    if (surface.tagName === 'DIALOG') return surface.open;
    if (surface.id === 'record-drawer') return surface.matches('.show, .showing') && !surface.matches('.hiding');
    return surface.classList.contains('show');
};
window.advisingInstant = value => typeof value === 'string' && /^[1-9]\d{3}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/.test(value)
    && Number.isFinite(Date.parse(value)) && new Date(value).toISOString() === value.slice(0, -1) + '.000Z';
window.advisingTime = value => {
    const local = text => typeof text === 'string' && text.length === 16 && window.advisingInstant(text + ':00Z');
    return value && local(value.start) && local(value.end) && value.start < value.end
        && value.start.slice(0, 10) === value.end.slice(0, 10)
        && typeof value.timezone === 'string' && value.timezone.trim().length > 0 && value.timezone.length <= 100
        && (value.starts_at === undefined && value.ends_at === undefined
            || window.advisingInstant(value.starts_at) && window.advisingInstant(value.ends_at)
                && value.starts_at < value.ends_at);
};
window.advisingAppointmentHistory = (item, bookedTime = null, bookedAt = null) => {
    const validTime = value => window.advisingTime(value)
        && window.advisingInstant(value.starts_at) && window.advisingInstant(value.ends_at);
    const sameTime = (a, b) => validTime(a) && validTime(b)
        && ['start', 'end', 'timezone', 'starts_at', 'ends_at'].every(key => a[key] === b[key]);
    const changes = item?.changes;
    if (!Array.isArray(changes) || changes.length < 1 || changes.length > 17
        || item.version !== changes.length - 1) return false;
    const [first, ...later] = changes;
    if (first?.action !== 'schedule' || !window.advisingInstant(first.at) || !validTime(first.time)
        || (bookedTime !== null && !sameTime(first.time, bookedTime))
        || (bookedAt !== null && first.at !== bookedAt) || item.created_at !== first.at) return false;
    let status = 'scheduled', at = first.at, latestTime = first.time;
    let corrections = 0;
    for (const [index, change] of later.entries()) {
        if (!window.advisingInstant(change?.at) || change.at < at) return false;
        at = change.at;
        if (change.action === 'reschedule') {
            if (status !== 'scheduled' || index >= 10 || !validTime(change.time)) return false;
            latestTime = change.time;
            continue;
        }
        if (change.time !== null) return false;
        if (status === 'scheduled' && change.action === 'cancel') status = 'cancelled';
        else if (status === 'scheduled' && ['held', 'no_show'].includes(change.action)) status = change.action;
        else if (['held', 'no_show'].includes(status) && ['correct_held', 'correct_no_show'].includes(change.action)
            && change.action !== 'correct_' + status && corrections < 5) {
            status = change.action.slice(8);
            corrections++;
        } else return false;
        if (['held', 'no_show'].includes(status) && at < latestTime.ends_at) return false;
    }
    return item.status === status && item.updated_at === at && sameTime(item.time, latestTime);
};
window.matchesAdvisingPage = (data, target, selected, isFinished) => {
    if (data.finished !== target.finished || data.after !== target.after || data.selected_id !== selected
        || !Array.isArray(data.items) || data.items.length > 10) return false;
    if (selected !== null && (data.items.length !== 1 || data.items[0]?.id !== selected)) return false;
    let previous = target.after;
    for (const item of data.items) {
        if (typeof item?.id !== 'string' || !item.id.trim() || (previous !== null && item.id >= previous)
            || (selected === null && isFinished(item.status) !== target.finished)) return false;
        previous = item.id;
    }
    return data.next_after === null || data.items.length === 10 && data.next_after === previous;
};
window.createPrivateWorkflowAction = function ({ root }) {
    const labels = JSON.parse(document.getElementById('workflow-recovery-labels').textContent);
    const active = () => window.privateWorkflowActive(root);
    const fields = new Map();
    let original = null, busy = false, uncertain = false, retry = null, label = '';
    function sync() {
        if (!active()) return;
        if (busy || uncertain) {
            for (const field of root.querySelectorAll('input, textarea, select')) {
                if (!fields.has(field)) fields.set(field, field.disabled);
                field.disabled = true;
            }
            root.querySelectorAll('button').forEach(button => { button.disabled = true; });
            if (retry && uncertain && !busy) retry.disabled = false;
        } else {
            for (const [field, disabled] of fields) if (field.isConnected) field.disabled = disabled;
            fields.clear();
        }
    }
    function reset() {
        original = null; uncertain = false;
        if (active() && retry?.isConnected && retry.lastChild) retry.lastChild.textContent = label;
        retry = null; label = '';
    }
    async function submit(data, send, control) {
        if (!active() || busy) return null;
        if (!original) {
            original = structuredClone(data); retry = control; label = control.lastChild.textContent;
        }
        busy = true; sync();
        try {
            const result = await send(original);
            reset();
            return result;
        } catch (error) {
            if (!active()) { reset(); return null; }
            if ([400, 401, 403, 404, 409, 410, 422].includes(error.status)) { reset(); throw error; }
            uncertain = true;
            retry.lastChild.textContent = labels.retry;
            throw new Error(labels.uncertain);
        } finally { busy = false; sync(); }
    }
    return { submit, sync, reset, labels, get pending() { return busy || uncertain; } };
};
