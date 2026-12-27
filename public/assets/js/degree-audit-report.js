/* Readable degree audit rendered from the server-derived report; it never recalculates placements. */
(() => {
    'use strict';
    let cachedLabels = null;
    const labels = () => {
        if (cachedLabels) return cachedLabels;
        const source = document.getElementById('degree-audit-report-labels');
        cachedLabels = source ? JSON.parse(source.textContent) : {};
        return cachedLabels;
    };
    const fill = (template, values) => String(template ?? '').replace(/\{(\w+)\}/g, (match, key) =>
        Object.hasOwn(values, key) ? String(values[key]) : match);
    const credits = (milli) => {
        if (milli == null) return null;
        return String(Math.round(milli / 10) / 100);
    };
    const ICONS = {
        completed: 'bi-check-circle-fill',
        in_progress: 'bi-circle-half',
        not_started: 'bi-circle',
        review: 'bi-exclamation-triangle-fill',
    };
    const DONE_ROWS = new Set(['completed', 'eligible', 'applied_elsewhere', 'waived', 'not_needed', 'not_applied']);
    const NEUTRAL_ROWS = new Set(['not_needed', 'not_applied']);
    let sequence = 0;

    function el(tag, attributes = {}, ...children) {
        const node = document.createElement(tag);
        for (const [key, value] of Object.entries(attributes)) {
            if (value === null || value === undefined || value === false) continue;
            if (key === 'class') node.className = value;
            else if (key === 'text') node.textContent = value;
            else node.setAttribute(key, value === true ? '' : String(value));
        }
        for (const child of children.flat()) {
            if (child === null || child === undefined || child === false) continue;
            node.append(child instanceof Node ? child : document.createTextNode(String(child)));
        }
        return node;
    }
    const heading = (level, attributes, ...children) => el(`h${Math.min(6, Math.max(1, level))}`, attributes, ...children);
    const icon = (status) => el('i', { class: `bi ${ICONS[status] || 'bi-dash-circle'} degree-audit-icon`, 'aria-hidden': 'true' });

    function statusBadge(status) {
        const t = labels();
        return el('span', { class: `degree-audit-badge degree-audit-badge--${status}` },
            icon(status), el('span', {}, t.statuses?.[status] ?? status));
    }

    function rowStatus(row) {
        const t = labels(), statuses = t.row_statuses || {};
        let text;
        if (row.status === 'completed') {
            text = row.credits_milli == null ? statuses.completed_plain
                : fill(statuses.completed, { credits: credits(row.credits_milli) });
        } else if (row.status === 'applied_elsewhere') {
            text = fill(statuses.applied_elsewhere, { group: row.applied_to || '' });
        } else {
            text = statuses[row.status] ?? statuses.not_counted;
        }
        if (row.fulfills) text += ` · ${fill(t.fulfills, { course: row.fulfills })}`;
        return text;
    }

    /** One plain sentence saying why a course counts or does not, from the report's explanation code. */
    function explanationText(explanation) {
        if (!explanation || typeof explanation !== 'object') return '';
        const t = labels(), texts = t.explanations || {}, details = t.explanation_details || {};
        const code = String(explanation.code || '');
        let text;
        if (code === 'applied') {
            text = explanation.credits_milli == null ? texts.applied_plain
                : fill(texts.applied, { credits: credits(explanation.credits_milli) });
        } else if (code === 'grade_below_minimum' || code === 'not_passing') {
            const complete = explanation.grade != null && (code === 'not_passing'
                || (explanation.earned_points_milli != null && explanation.required_points_milli != null));
            text = complete ? fill(texts[code], { grade: explanation.grade,
                earned: credits(explanation.earned_points_milli), required: credits(explanation.required_points_milli) })
                : texts[`${code}_plain`];
        } else {
            text = (explanation.detail && details[explanation.detail]) || fill(texts[code] ?? texts.needs_review ?? '', {
                group: explanation.group ?? '', course: explanation.course ?? '' });
        }
        return text ?? '';
    }

    /** An explanation outside its own group (the "not applied anywhere" list) names the group it refers to. */
    function unusedExplanationText(explanation) {
        const t = labels(), text = explanationText(explanation);
        return explanation?.group && explanation.code !== 'used_elsewhere'
            ? fill(t.explanations?.in_group ?? '{group}: {text}', { group: explanation.group, text }) : text;
    }

    function rowIconStatus(row) {
        if (NEUTRAL_ROWS.has(row.status)) return 'neutral';
        if (DONE_ROWS.has(row.status)) return 'completed';
        if (row.status === 'in_progress') return 'in_progress';
        if (row.status === 'not_counted') return 'review';
        return 'not_started';
    }

    function courseTable(rows, caption, completedState = null, explain = explanationText) {
        const t = labels(), columns = t.columns || {};
        const keys = ['course', 'title', 'term', 'grade', 'credits', 'status'];
        const body = el('tbody');
        for (const row of rows) {
            const state = completedState ?? (DONE_ROWS.has(row.status) ? 'done' : 'open');
            const grade = (row.grade ?? t.not_recorded) + (row.transfer ? ` ${t.transfer_marker}` : '');
            const values = [
                row.course_code,
                row.course_title,
                row.term_code ?? t.not_recorded,
                grade,
                credits(row.credits_milli) ?? t.not_recorded,
            ];
            const tr = el('tr', { 'data-degree-audit-state': state, 'data-degree-audit-row': row.status });
            values.forEach((value, index) => {
                const attributes = { 'data-label': columns[keys[index]] };
                if (index === 3 && row.transfer) attributes.title = t.transfer;
                tr.append(index === 0 ? el('th', { scope: 'row', ...attributes }, value) : el('td', attributes, value));
            });
            // "Applied to X" already names the group; its "Counts toward X instead" sentence would repeat it.
            const repeated = row.status === 'applied_elsewhere' && row.explanation?.code === 'used_elsewhere'
                && row.explanation.group === row.applied_to;
            const why = repeated ? null : explain(row.explanation);
            tr.append(el('td', { 'data-label': columns.status, class: 'degree-audit-row-status' },
                icon(rowIconStatus(row)), el('span', { class: 'degree-audit-row-label' }, rowStatus(row)),
                why ? el('span', { class: 'degree-audit-explanation', 'data-degree-audit-explanation': row.explanation.code }, why)
                    : null));
            body.append(tr);
        }
        // Focusable labelled region so a horizontally scrolled table stays reachable by keyboard (WCAG 2.1.1).
        return el('div', { class: 'degree-audit-table-wrap', tabindex: '0', role: 'group', 'aria-label': caption },
            el('table', { class: 'degree-audit-table degree-audit-courses' },
                el('caption', { class: 'visually-hidden' }, caption),
                el('thead', {}, el('tr', {}, ...keys.map(key => el('th', { scope: 'col' }, columns[key])))),
                body));
    }

    function meter(id, label, value, percent, extra = null) {
        return el('div', { class: 'degree-audit-meter' },
            el('div', { class: 'degree-audit-meter-label' },
                el('span', { id, class: 'fw-semibold' }, label), el('span', {}, value)),
            percent == null ? null : el('progress', { max: '100', value: String(percent), 'aria-labelledby': id,
                'aria-valuetext': value }),
            extra ? el('p', { class: 'degree-audit-meter-extra' }, extra) : null);
    }

    function stillNeededText(item) {
        const t = labels(), minimum = (key) => t.minimums?.[key] ?? key;
        if (item.kind === 'minimum') {
            return fill(t.still_needed_minimum, { label: minimum(item.key),
                actual: credits(item.actual_milli) ?? t.not_recorded,
                required: credits(item.required_milli) });
        }
        if (item.kind === 'minimum_review') return fill(t.still_needed_minimum_review, { label: minimum(item.key) });
        if (item.kind === 'placement_review') return t.still_needed_placement_review;
        if (item.status === 'review') return fill(t.still_needed_group_review, { group: item.group });
        if (item.competing) return fill(t.still_needed_group_competing, { group: item.group });
        if (item.credit_shortfall_milli > 0)
            return fill(t.still_needed_group_credits, { group: item.group, credits: credits(item.credit_shortfall_milli) });
        if (item.course_shortfall > 0)
            return fill(t.still_needed_group_courses, { group: item.group, courses: item.course_shortfall });
        return fill(t.still_needed_group_open, { group: item.group });
    }

    /** The group's own "what's still needed" sentence; a shortfall is named only when the engine proved it. */
    function groupStillNeededText(item) {
        const t = labels(), texts = t.group_still_needed || {};
        if (item.status === 'review') return texts.review;
        if (item.competing) return texts.competing;
        if (item.credit_shortfall_milli > 0) return fill(texts.credits, { credits: credits(item.credit_shortfall_milli) });
        if (item.course_shortfall > 0) return fill(texts.courses, { courses: item.course_shortfall });
        return texts.open;
    }

    /* GPA keeps all three retained decimals so a value just below a minimum never displays as meeting it. */
    const gpa = (milli) => milli == null ? null : (milli / 1000).toFixed(3);
    function averageFact(average, t) {
        if (!average || average.status === 'not_required') return null;
        const values = { required: gpa(average.required_milli), gpa: gpa(average.gpa_milli),
            best: gpa(average.best_possible_milli) };
        if (average.status === 'satisfied') return fill(t.group_average_met, values);
        if (average.status === 'below_minimum') return fill(t.group_average_below, values);
        if (average.status === 'unknown') return fill(t.group_average_review, values);
        return fill(t.group_average_pending, values);
    }

    function groupFacts(group) {
        const t = labels(), facts = [];
        if (group.requirement_type === 'courses') {
            facts.push(group.applied_courses == null
                ? fill(t.group_required_courses, { required: group.required_courses })
                : fill(t.group_requirement_courses, { applied: group.applied_courses, required: group.required_courses }));
        } else {
            facts.push(group.applied_credits_milli == null
                ? fill(t.group_required_credits, { required: credits(group.required_credits_milli) })
                : fill(t.group_requirement_credits, { applied: credits(group.applied_credits_milli),
                    required: credits(group.required_credits_milli) }));
        }
        if (group.minimum_grade_points_milli != null)
            facts.push(fill(t.group_grade_floor, { points: credits(group.minimum_grade_points_milli) }));
        if (group.minimum_average_gpa_milli != null)
            facts.push(fill(t.group_average, { gpa: credits(group.minimum_average_gpa_milli) }));
        const average = averageFact(group.average_gpa, t);
        if (average) facts.push(average);
        for (const kind of ['pass_fail', 'transfer']) {
            const limit = group.credit_limits?.[kind];
            if (!limit) continue;
            let fact = fill(t['group_limit_' + kind], { limit: credits(limit.limit_milli) });
            if (limit.placed_milli != null && limit.placed_milli > 0)
                fact += ` (${fill(t.group_limit_counted, { counted: credits(limit.counted_milli), placed: credits(limit.placed_milli) })})`;
            facts.push(fact);
        }
        for (const sequence of group.sequences || []) {
            const values = { first: sequence.first_code, then: sequence.then_code };
            facts.push(`${fill(sequence.same_term ? t.group_sequence_same_term : t.group_sequence, values)}: ${fill(t.group_sequence_status?.[sequence.status] ?? '', values)}`);
        }
        return facts;
    }

    /**
     * @param {{report: object, pdfUrl?: string|null, onDownload?: (function(): Promise<void>)|null, level?: number,
     *   saved?: {date: string}|null}} options
     *   onDownload replaces the link when the PDF needs a private POST (runtime tests). saved renders a report
     *   frozen with a saved review: its own date, no download, and a note that later changes do not affect it.
     * @returns {HTMLElement}
     */
    window.createDegreeAuditReport = function ({ report, pdfUrl = null, onDownload = null, level = 2, saved = null }) {
        if (saved) {
            // A saved review prints as it was; a download would produce today's audit instead.
            pdfUrl = null;
            onDownload = null;
        }
        const t = labels();
        const test = report.test && typeof report.test === 'object' ? report.test : null;
        const prefix = `degree-audit-${++sequence}`;
        const program = report.program || {};
        const root = el('section', { class: 'degree-audit-report', 'aria-labelledby': `${prefix}-title`,
            'data-degree-audit-report': '' });
        const printButton = el('button', { type: 'button', class: 'btn btn-outline-primary' },
            el('i', { class: 'bi bi-printer', 'aria-hidden': 'true' }), ` ${t.print}`);
        printButton.addEventListener('click', () => {
            document.documentElement.classList.add('degree-audit-printing');
            root.classList.add('is-printing');
            const done = () => {
                document.documentElement.classList.remove('degree-audit-printing');
                root.classList.remove('is-printing');
                window.removeEventListener('afterprint', done);
            };
            window.addEventListener('afterprint', done);
            window.print();
        });
        const pdfHelp = test ? t.test_download_pdf_help : t.download_pdf_help;
        const downloadStatus = el('span', { class: 'visually-hidden', role: 'status', 'aria-live': 'polite' });
        let downloadButton = null;
        if (!pdfUrl && typeof onDownload === 'function') {
            downloadButton = el('button', { type: 'button', class: 'btn btn-primary', 'aria-describedby': `${prefix}-pdf-help`,
                'data-degree-audit-pdf': '' },
            el('i', { class: 'bi bi-file-earmark-arrow-down', 'aria-hidden': 'true' }), ` ${t.download_pdf}`);
            downloadButton.addEventListener('click', async () => {
                if (downloadButton.disabled) return;
                downloadButton.disabled = true;
                downloadStatus.textContent = t.download_preparing ?? '';
                try {
                    await onDownload();
                    downloadStatus.textContent = t.download_ready ?? '';
                } catch (error) {
                    downloadStatus.textContent = error?.message || t.download_failed || '';
                } finally {
                    downloadButton.disabled = false;
                }
            });
        }
        const actions = el('div', { class: 'degree-audit-actions' }, printButton,
            pdfUrl ? el('a', { class: 'btn btn-primary', href: pdfUrl, download: 'unofficial-degree-audit.pdf',
                'aria-describedby': `${prefix}-pdf-help`, 'data-degree-audit-pdf': '' },
                el('i', { class: 'bi bi-file-earmark-arrow-down', 'aria-hidden': 'true' }), ` ${t.download_pdf}`) : downloadButton,
            pdfUrl || downloadButton ? el('span', { id: `${prefix}-pdf-help`, class: 'visually-hidden' }, pdfHelp) : null,
            downloadButton ? downloadStatus : null);
        const today = new Date();
        const asOf = saved?.date
            ?? `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;

        root.append(el('header', { class: 'degree-audit-header' },
            el('div', {},
                el('p', { class: 'degree-audit-eyebrow' }, test ? t.test_eyebrow : saved ? t.saved_eyebrow : t.eyebrow),
                heading(level, { id: `${prefix}-title`, tabindex: '-1' }, test ? t.test_title : t.title),
                el('p', { class: 'degree-audit-program' }, program.name),
                el('p', { class: 'degree-audit-meta' }, [
                    test ? fill(test.source === 'publication' ? t.test_source_publication : t.test_source_draft, {
                        year: test.academic_year_code ?? program.academic_year_code ?? '', version: test.version ?? '',
                    }) : program.academic_year_code ? fill(t.program_version, { year: program.academic_year_code,
                        version: program.version ?? '' }) : null,
                    fill(t.as_of, { date: asOf }),
                ].filter(Boolean).join(' · '))),
            actions));
        if (test) {
            root.classList.add('degree-audit-report--test');
            root.append(el('p', { class: 'degree-audit-note degree-audit-note--test', 'data-degree-audit-test': '' },
                el('i', { class: 'bi bi-exclamation-diamond', 'aria-hidden': 'true' }),
                ' ', el('strong', {}, t.test_notice), ' ', test.exceptions_applied ? t.test_exceptions : t.test_no_exceptions));
        } else {
            root.append(el('p', { class: 'degree-audit-note' }, el('i', { class: 'bi bi-info-circle', 'aria-hidden': 'true' }),
                ` ${t.unofficial}`));
        }
        if (saved) {
            root.classList.add('degree-audit-report--saved');
            root.append(el('p', { class: 'degree-audit-note', 'data-degree-audit-saved': '' },
                el('i', { class: 'bi bi-archive', 'aria-hidden': 'true' }), ` ${t.saved_notice}`));
        }
        if (report.history_gaps) root.append(el('p', { class: 'degree-audit-note' }, t.history_gaps));

        const progress = report.progress || {};
        const overview = el('div', { class: 'degree-audit-overview' });
        const progressBox = el('section', { class: 'degree-audit-panel', 'aria-labelledby': `${prefix}-progress` },
            heading(level + 1, { id: `${prefix}-progress` }, t.progress_heading),
            meter(`${prefix}-requirements`, t.requirements_progress, fill(t.requirements_progress_value, {
                met: progress.requirements_met, total: progress.requirements_total, percent: progress.requirements_percent,
            }), progress.requirements_percent),
            meter(`${prefix}-credits`, t.credits_progress, progress.credits_percent == null ? t.credits_unavailable
                : fill(t.credits_progress_value, { earned: credits(progress.credits_earned_milli),
                    required: credits(progress.credits_required_milli), percent: progress.credits_percent }),
            progress.credits_percent, progress.credits_in_progress_milli > 0
                ? fill(t.credits_in_progress, { credits: credits(progress.credits_in_progress_milli) }) : null));
        const minimums = (report.minimums || []).filter(check => check.status !== 'not_required');
        if (minimums.length) {
            progressBox.append(el('ul', { class: 'degree-audit-minimums', 'aria-label': t.minimums_heading },
                ...minimums.map(check => {
                    const status = check.status === 'satisfied' ? 'completed' : check.status === 'below_minimum'
                        ? 'not_started' : 'review';
                    return el('li', {}, icon(status), el('span', {},
                        `${t.minimums?.[check.key] ?? check.key}: ${t.minimum_statuses?.[check.status] ?? check.status}`
                        + (check.required_milli == null ? '' : ` · ${credits(check.actual_milli) ?? t.not_recorded} / ${credits(check.required_milli)}`)));
                })));
        }
        const needed = report.still_needed || [];
        const neededBox = el('section', { class: 'degree-audit-panel degree-audit-needed', 'aria-labelledby': `${prefix}-needed` },
            heading(level + 1, { id: `${prefix}-needed` }, test ? t.test_still_needed_heading : t.still_needed_heading));
        if (!needed.length) neededBox.append(el('p', { class: 'degree-audit-all-met' }, icon('completed'), ` ${t.still_needed_none}`));
        else neededBox.append(el('ul', {}, ...needed.map(item => el('li', {},
            el('span', {}, stillNeededText(item)),
            item.courses?.length ? el('span', { class: 'degree-audit-needed-courses' }, fill(t.still_needed_courses, {
                courses: item.courses.map(course => `${course.course_code} ${course.course_title}`).join('; ')
                    + (item.more_courses > 0 ? ` ${fill(t.still_needed_more_courses, { count: item.more_courses })}` : ''),
            })) : null))));
        overview.append(progressBox, neededBox);
        root.append(overview);

        const groupsSection = el('section', { class: 'degree-audit-groups', 'aria-labelledby': `${prefix}-groups` },
            heading(level + 1, { id: `${prefix}-groups` }, t.groups_heading));
        const legend = el('ul', { class: 'degree-audit-legend', 'aria-label': t.legend_heading },
            ...Object.keys(ICONS).map(status => el('li', {}, statusBadge(status))),
            el('li', {}, el('span', { class: 'degree-audit-badge' }, el('strong', {}, t.transfer_marker), ` = ${t.transfer}`)));
        const filterStatus = el('p', { class: 'visually-hidden', role: 'status', 'aria-live': 'polite' });
        const filterButtons = {};
        const filterBar = el('div', { class: 'degree-audit-filter', role: 'group', 'aria-label': t.filter_label },
            el('span', { class: 'degree-audit-filter-label', 'aria-hidden': 'true' }, t.filter_label));
        const cards = [];
        function applyFilter(name) {
            for (const [key, button] of Object.entries(filterButtons)) button.setAttribute('aria-pressed', String(key === name));
            for (const card of cards) {
                let visible = 0;
                for (const row of card.querySelectorAll('tbody tr')) {
                    const show = name === 'all' || (name === 'completed') === (row.dataset.degreeAuditState === 'done');
                    row.hidden = !show;
                    if (show) visible++;
                }
                const empty = card.querySelector('[data-degree-audit-filtered-empty]');
                if (empty) empty.hidden = visible > 0 || !card.querySelector('tbody tr');
            }
            filterStatus.textContent = fill(t.filter_status, { filter: (t.filters?.[name] ?? name).toLowerCase() });
        }
        for (const name of ['all', 'completed', 'not_completed']) {
            const button = el('button', { type: 'button', class: 'btn btn-sm btn-outline-secondary',
                'aria-pressed': String(name === 'all'), 'data-degree-audit-filter': name }, t.filters?.[name] ?? name);
            button.addEventListener('click', () => applyFilter(name));
            filterButtons[name] = button;
            filterBar.append(button);
        }
        groupsSection.append(el('div', { class: 'degree-audit-toolbar' }, legend, filterBar), filterStatus);
        (report.groups || []).forEach((group, index) => {
            const bodyId = `${prefix}-group-${index}`;
            const toggle = el('button', { type: 'button', class: 'degree-audit-group-toggle', 'aria-expanded': 'true',
                'aria-controls': bodyId, 'aria-label': fill(t.group_toggle_hide, { group: group.name }) },
                el('i', { class: 'bi bi-chevron-down degree-audit-chevron', 'aria-hidden': 'true' }),
                el('span', {}, group.name));
            const body = el('div', { id: bodyId, class: 'degree-audit-group-body' });
            toggle.addEventListener('click', () => {
                const open = toggle.getAttribute('aria-expanded') !== 'true';
                toggle.setAttribute('aria-expanded', String(open));
                toggle.setAttribute('aria-label', fill(open ? t.group_toggle_hide : t.group_toggle_show, { group: group.name }));
                body.hidden = !open;
            });
            const card = el('section', { class: `degree-audit-group degree-audit-group--${group.status}`,
                'data-degree-audit-group': group.status },
                el('div', { class: 'degree-audit-group-head' },
                    heading(level + 2, { class: 'degree-audit-group-title' }, toggle),
                    el('div', { class: 'degree-audit-group-status' }, statusBadge(group.status),
                        group.adjusted ? el('span', { class: 'degree-audit-badge degree-audit-badge--adjusted' },
                            el('i', { class: 'bi bi-arrow-left-right', 'aria-hidden': 'true' }), el('span', {}, t.group_adjusted)) : null)),
                el('p', { class: 'degree-audit-group-facts' }, groupFacts(group).join(' · ')),
                group.still_needed ? el('p', { class: 'degree-audit-group-needed', 'data-degree-audit-group-needed': '' },
                    groupStillNeededText(group.still_needed)) : null,
                body);
            if (group.in_progress_not_listed > 0) {
                body.append(el('p', { class: 'degree-audit-help', 'data-degree-audit-in-progress-not-listed': '' },
                    (group.in_progress_not_listed === 1 ? t.in_progress_not_listed_one
                        : fill(t.in_progress_not_listed, { count: group.in_progress_not_listed }))));
            }
            if (group.rows?.length) {
                body.append(courseTable(group.rows, fill(t.table_caption, { group: group.name })),
                    el('p', { class: 'degree-audit-empty', 'data-degree-audit-filtered-empty': '', hidden: true }, t.group_filtered_empty));
            } else {
                body.append(el('p', { class: 'degree-audit-empty' }, t.group_empty));
            }
            cards.push(card);
            groupsSection.append(card);
        });
        root.append(groupsSection);

        if (report.unused?.length) {
            root.append(el('section', { class: 'degree-audit-panel degree-audit-extra', 'aria-labelledby': `${prefix}-unused` },
                heading(level + 1, { id: `${prefix}-unused` }, t.unused_heading),
                el('p', { class: 'degree-audit-help' }, t.unused_help),
                courseTable(report.unused.map(row => ({ ...row, status: row.status || 'not_applied' })), t.unused_caption, 'done',
                    unusedExplanationText)));
        }
        if (report.adjustments?.length) {
            const columns = t.adjustment_columns || {};
            const rows = report.adjustments.map(item => {
                const reduction = item.kind === 'reduction';
                const count = item.key === 'min_courses';
                return el('tr', {},
                    el('td', { 'data-label': columns.group }, item.group),
                    el('td', { 'data-label': columns.kind }, t.adjustment_kinds?.[item.kind] ?? item.kind),
                    el('td', { 'data-label': columns.required }, reduction ? (t.reduction_keys?.[item.key] ?? item.key)
                        : `${item.required_course} ${item.required_title || ''}`.trim()),
                    el('td', { 'data-label': columns.used }, reduction
                        ? fill(t.reduction_detail, { published: count ? item.published_milli : credits(item.published_milli),
                            required: count ? item.required_milli : credits(item.required_milli) })
                        : item.used_course ? `${item.used_course} ${item.used_title || ''}`.trim() : t.not_recorded));
            });
            root.append(el('section', { class: 'degree-audit-panel degree-audit-extra', 'aria-labelledby': `${prefix}-adjustments` },
                heading(level + 1, { id: `${prefix}-adjustments` }, t.adjustments_heading),
                el('div', { class: 'degree-audit-table-wrap', tabindex: '0', role: 'group', 'aria-label': t.adjustments_caption },
                    el('table', { class: 'degree-audit-table' },
                    el('caption', { class: 'visually-hidden' }, t.adjustments_caption),
                    el('thead', {}, el('tr', {}, ...['group', 'kind', 'required', 'used'].map(key =>
                        el('th', { scope: 'col' }, columns[key])))),
                    el('tbody', {}, ...rows)))));
        }
        if (report.truncated) root.append(el('p', { class: 'degree-audit-note' }, t.truncated));
        return root;
    };

    /**
     * One unofficial PDF covering the degree and every selected specialization (combined progress overview).
     * @param {string} url A private same-origin GET route that answers with the PDF.
     * @returns {HTMLElement}
     */
    window.createCombinedDegreeAuditPdfLink = function (url) {
        const t = labels();
        const id = `degree-audit-${++sequence}-combined-pdf-help`;
        return el('div', { class: 'degree-audit-actions', 'data-combined-degree-audit-pdf': '' },
            el('a', { class: 'btn btn-primary', href: url, download: 'unofficial-combined-degree-audit.pdf',
                'aria-describedby': id },
            el('i', { class: 'bi bi-file-earmark-arrow-down', 'aria-hidden': 'true' }),
            ` ${t.download_combined_pdf ?? 'Download combined PDF'}`),
            el('span', { id, class: 'visually-hidden' }, t.download_combined_pdf_help
                ?? 'Saves an unofficial copy of the degree and every selected specialization as one PDF file.'));
    };

    /** Heading that separates the readable audit from the detailed calculation that follows it. */
    window.createDegreeAuditDetailsHeading = (level = 3) =>
        heading(level, { class: 'degree-audit-details-heading' }, labels().details_heading);
})();
