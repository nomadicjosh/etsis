'use strict';
/* Scope-bound grading approvals. Receipt checks never resubmit a review. */
window.createGradingScaleApproval = function ({ node, button, post, base, program, labels: t, active, controls }) {
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const format = (key, values) => t[key].replace(/\{(\w+)\}/g, (_, key) => String(values[key]));
    const title = receipt => format('scale_approved', { id: receipt.operation_id, version: receipt.version });
    const summary = receipt => receipt.inherits_global ? t.scale_inherited
        : format('scale_published', { count: receipt.grade_count });
    const valid = (receipt, ref) => receipt?.operation_id === ref && receipt.program_id === program
        && Number.isSafeInteger(receipt.version) && receipt.version > 0 && typeof receipt.inherits_global === 'boolean'
        && Number.isInteger(receipt.grade_count) && (receipt.inherits_global
            ? !!program && receipt.grade_count === 0 : receipt.grade_count > 0 && receipt.grade_count <= 200);
    function matches(review, revision, definition, reason) {
        if (review?.revision !== revision || review.program_id !== program || review.reason !== reason
            || !id(review.operation_id) || !Number.isSafeInteger(review.expected_version) || review.expected_version < 0
            || typeof review.review_token !== 'string' || !review.review_token) return false;
        if (definition === null) return program !== null && review.definition === null;
        const rows = review.definition?.grades;
        return Array.isArray(rows) && rows.length === definition.grades.length && rows.length > 0 && rows.length <= 200
            && definition.grades.every((grade, i) => Object.keys(grade).every(key => rows[i]?.[key] === grade[key]));
    }
    async function read(ref) {
        const receipt = await post(base + 'receipt/', { operation_id: ref });
        if (!valid(receipt, ref)) throw new Error();
        return receipt;
    }
    function lookup(root, accepted) {
        const field = node('input', { type: 'text', class: 'form-control', required: true, maxlength: '26',
            autocomplete: 'off', spellcheck: 'false', id: 'grading-approval-reference' });
        const submit = node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, t.scale_find);
        const output = node('div', { class: 'text-break my-2', tabindex: '-1', role: 'status' });
        const form = node('form', { class: 'mt-3' },
            node('label', { class: 'form-label', for: field.id }, t.scale_reference), field, submit, output);
        let turn = 0;
        function clear() {
            turn++;
            output.replaceChildren();
            field.removeAttribute('aria-invalid');
            submit.disabled = false;
        }
        function show(receipt) {
            output.setAttribute('role', 'status');
            output.replaceChildren(node('p', {}, title(receipt)), node('p', {}, summary(receipt)),
                button(t.scale_close, () => { clear(); field.value = ''; field.focus(); }));
            output.focus();
        }
        field.addEventListener('input', clear);
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (!active(root) || submit.disabled) return;
            clear();
            const ref = field.value.trim().toUpperCase();
            if (!id(ref)) {
                output.setAttribute('role', 'alert');
                output.textContent = t.scale_invalid;
                field.setAttribute('aria-invalid', 'true');
                field.focus();
                return;
            }
            const generation = turn;
            field.value = ref;
            submit.disabled = true;
            output.setAttribute('role', 'status');
            output.textContent = t.scale_loading;
            output.focus();
            try {
                const receipt = await controls(root).guard(async () => {
                    try { return await read(ref); }
                    catch (error) {
                        if (error.status === 404) throw new Error();
                        throw error;
                    }
                });
                if (active(root) && turn === generation) show(receipt);
            } catch (error) {
                if (!active(root) || !form.isConnected || turn !== generation) return;
                output.setAttribute('role', 'alert');
                output.textContent = t.scale_failed;
                output.focus();
            } finally { if (turn === generation) submit.disabled = false; }
        });
        root.append(form);
        if (accepted) show(accepted);
    }
    function confirm(root, review, revise, reload, decisions, saved) {
        const ref = review.operation_id;
        const version = review.expected_version + 1;
        const expected = { operation_id: ref, program_id: program, version,
            grade_count: review.definition?.grades.length ?? 0, inherits_global: review.definition === null };
        root.append(node('p', { class: 'text-break' }, t.scale_reference + ' · ' + ref),
            node('p', { class: 'form-text' }, t.scale_reference_help), revise, reload);
        decisions.mount(root, {
            label: t.scale_approve, revise: [revise, reload],
            commit: async () => {
                const receipt = await post(base + 'commit/', { review_token: review.review_token });
                if (receipt?.operation_id !== ref || receipt.first_version !== version || receipt.last_version !== version)
                    throw new Error();
                return expected;
            },
            checkSaved: { label: t.scale_check, failed: t.scale_failed, read: async () => {
                const receipt = await read(ref);
                if (receipt.version !== version || receipt.grade_count !== expected.grade_count
                    || receipt.inherits_global !== expected.inherits_global) throw new Error();
                return receipt;
            } },
            saved,
        });
    }
    return { lookup, confirm, matches };
};
