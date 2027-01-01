/* A student's own printable enrollment verification letter for one term. Nothing is kept in this browser; the
   letter is rebuilt from the server each time and printing uses the browser's own print dialog. */
'use strict';
window.createEnrollmentVerification = function (ui) {
    const { node, request, labels: t, students } = ui;
    const clock = window.campusTime;
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const text = (value, max) => typeof value === 'string' && value.trim() !== '' && Array.from(value).length <= max;
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) && Number.isFinite(Date.parse(value));
    const fill = (template, values) => template.replace(/\{([a-z_]+)\}/g, (match, key) =>
        Object.hasOwn(values, key) ? String(values[key]) : match);
    const credits = milli => (milli / 1000).toLocaleString(undefined, { maximumFractionDigits: 3 });
    const validTerm = term => term && id(term.id) && text(term.code, 100) && date(term.starts_on) && date(term.ends_on);
    const validLetter = (letter, student, term) => letter && letter.student_id === student && letter.term?.id === term
        && validTerm(letter.term) && (letter.institution === null || text(letter.institution, 120))
        && text(letter.name, 400) && text(letter.institutional_id, 100)
        && text(letter.program?.code, 100) && text(letter.program?.title, 300)
        && ['past', 'current', 'future'].includes(letter.term_timing)
        && Number.isSafeInteger(letter.credits_milli) && letter.credits_milli >= 0
        && Number.isSafeInteger(letter.enrollment_count) && letter.enrollment_count > 0
        && (letter.classification === null || text(letter.classification?.label, 120))
        && typeof letter.checked_at === 'string' && Number.isFinite(Date.parse(letter.checked_at))
        && (letter.note === null || text(letter.note, 500));

    const status = node('p', { role: 'status', 'aria-live': 'polite', class: 'form-text' });
    const body = node('div');
    const heading = node('h2', { class: 'mb-2', id: 'enrollment-verification-heading' }, t.title);
    const section = node('section', { class: 'campus-surface', 'aria-labelledby': 'enrollment-verification-heading' },
        heading, node('p', { class: 'campus-muted' }, t.intro), status, body);
    let generation = 0;

    // A refusal the server explains (no registrations, letters turned off) is shown as written; anything else is generic.
    const errorText = failure => (failure?.status === 422 && typeof failure.fields?.[0]?.message === 'string'
        ? failure.fields[0].message : null);

    function form() {
        const studentSelect = node('select', { id: 'enrollment-verification-student', class: 'form-select', required: true },
            ...students.map(item => node('option', { value: item.id }, item.label)));
        const termSelect = node('select', { id: 'enrollment-verification-term', class: 'form-select', required: true,
            'aria-describedby': 'enrollment-verification-term-help' });
        const more = node('button', { type: 'button', class: 'btn campus-button-outline btn-sm mt-2', hidden: true }, t.older_terms);
        const submit = node('button', { type: 'submit', class: 'btn campus-button mt-3' }, t.create);
        const result = node('div', { class: 'mt-4' });
        const fields = node('fieldset', {},
            node('legend', { class: 'visually-hidden' }, t.title),
            ...(students.length > 1 ? [node('label', { class: 'form-label', for: 'enrollment-verification-student' }, t.student),
                studentSelect] : []),
            node('label', { class: 'form-label mt-2', for: 'enrollment-verification-term' }, t.term),
            termSelect,
            node('p', { id: 'enrollment-verification-term-help', class: 'form-text' }, t.term_help),
            more, node('div', {}, submit));
        const element = node('form', { novalidate: true }, fields);
        let next = null;
        const loadTerms = async (after = null) => {
            const serial = ++generation;
            fields.disabled = true;
            status.textContent = t.loading_terms;
            try {
                const page = await request(`/portal/api/students/${encodeURIComponent(studentSelect.value)}/enrollment-verification/terms/`,
                    'POST', { search: '', after });
                if (serial !== generation) return;
                if (!Array.isArray(page?.items) || !page.items.every(validTerm)
                    || !(page.next_after === null || id(page.next_after))) throw new Error(t.failed);
                if (after === null) termSelect.replaceChildren();
                for (const term of page.items) {
                    termSelect.append(node('option', { value: term.id },
                        fill(t.term_option, { code: term.code, starts: clock.day(term.starts_on), ends: clock.day(term.ends_on) })));
                }
                next = page.next_after;
                more.hidden = next === null;
                status.textContent = termSelect.options.length ? '' : t.no_terms;
            } catch (failure) {
                if (serial !== generation) return;
                status.textContent = errorText(failure) ?? t.failed;
            } finally {
                if (serial === generation) fields.disabled = false;
            }
        };
        studentSelect.addEventListener('change', () => { result.replaceChildren(); loadTerms(); });
        more.addEventListener('click', () => loadTerms(next));
        element.addEventListener('submit', async event => {
            event.preventDefault();
            const student = studentSelect.value, term = termSelect.value;
            if (!id(student) || !id(term)) { status.textContent = t.choose_term; termSelect.focus(); return; }
            const serial = ++generation;
            fields.disabled = true;
            result.replaceChildren();
            status.textContent = t.creating;
            try {
                const letter = await request(`/portal/api/students/${encodeURIComponent(student)}/enrollment-verification/`,
                    'POST', { term_id: term });
                if (serial !== generation) return;
                if (!validLetter(letter, student, term)) throw new Error(t.failed);
                const article = render(letter);
                result.replaceChildren(article);
                status.textContent = t.created;
                article.focus();
            } catch (failure) {
                if (serial !== generation) return;
                status.textContent = errorText(failure) ?? t.failed;
            } finally {
                if (serial === generation) fields.disabled = false;
            }
        });
        return { element, result, start: () => loadTerms() };
    }

    function render(letter) {
        const facts = node('dl', { class: 'record-summary record-summary-paired' });
        const rows = [
            [t.student_name, letter.name],
            [t.institutional_id, letter.institutional_id],
            [t.program, `${letter.program.code} · ${letter.program.title}`],
            [t.term_label, fill(t.term_option, { code: letter.term.code, starts: clock.day(letter.term.starts_on),
                ends: clock.day(letter.term.ends_on) })],
            [t.credits, credits(letter.credits_milli)],
            [t.status, letter.classification ? letter.classification.label : t.no_band],
        ];
        for (const [label, value] of rows) facts.append(node('div', {}, node('dt', {}, label), node('dd', { class: 'text-break' }, value)));
        const checked = clock.recordText(letter.checked_at);
        const print = node('button', { type: 'button', class: 'btn campus-button enrollment-letter-print' }, t.print);
        print.addEventListener('click', () => window.print());
        return node('article', { class: 'enrollment-letter border rounded p-4', tabindex: '-1',
            'aria-labelledby': 'enrollment-letter-title' },
        node('p', { class: 'fw-semibold mb-1' }, letter.institution ?? t.institution_unset),
        node('h3', { id: 'enrollment-letter-title', class: 'h4' }, t.letter_title),
        node('p', {}, fill(letter.term_timing === 'future' ? t.statement_future
            : letter.term_timing === 'past' ? t.statement_past : t.statement_current,
        { name: letter.name, term: letter.term.code, count: letter.enrollment_count })),
        facts,
        node('p', { class: 'form-text' }, fill(t.checked, { time: checked })),
        node('p', { class: 'form-text' }, t.basis),
        letter.note ? node('p', { class: 'enrollment-letter-note' }, letter.note) : null,
        node('div', { class: 'campus-actions mt-3' }, print));
    }

    async function start() {
        const serial = ++generation;
        status.textContent = t.loading;
        try {
            const settings = await request('/portal/api/enrollment-verification/');
            if (serial !== generation) return;
            if (typeof settings?.enabled !== 'boolean' || !(settings.note === null || text(settings.note, 500))) throw new Error(t.failed);
            if (!settings.enabled) {
                body.replaceChildren(node('p', {}, t.disabled));
                status.textContent = '';
                return;
            }
            const f = form();
            body.replaceChildren(f.element, f.result);
            status.textContent = '';
            await f.start();
        } catch (failure) {
            if (serial !== generation) return;
            status.textContent = errorText(failure) ?? t.failed;
        }
    }

    return { element: section, start };
};
