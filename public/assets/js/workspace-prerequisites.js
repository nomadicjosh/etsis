/* Course choice groups are draft setup; publication and registration retain their accepted meanings. */
window.createWorkspacePrerequisites = function (ui) {
    "use strict";
    const { node, request, task, openDrawer: drawer } = ui;
    const labels = JSON.parse(document.getElementById('prerequisite-editor-labels').textContent);
    const T = (message, values = {}) => (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
    const validId = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const integer = (value, max) => Number.isSafeInteger(value) && value >= 0 && value <= max;
    const text = value => typeof value === 'string' && value.trim() !== '' && [...value].length <= 2000;
    const active = value => value === true || value === 1 || value === '1';
    const courseLabel = row => row && validId(row.id) && text(row.code) && text(row.title)
        && [true, false, 0, 1, '0', '1'].includes(row.active);
    const date = value => value === null || typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
        && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().slice(0, 10) === value;
    function validPolicy(data, course) {
        if (!data || data.course?.id !== course || !text(data.course.code) || !text(data.course.title)
            || !/^[a-f0-9]{64}$/.test(data.revision) || !Array.isArray(data.groups) || data.groups.length > 100
            || !Array.isArray(data.minimums) || data.minimums.length !== data.groups.length
            || !Array.isArray(data.grade_points_milli) || data.grade_points_milli.length !== data.groups.length
            || !Array.isArray(data.corequisites) || data.corequisites.length > 20
            || !data.corequisites.every(id => validId(id) && id !== course) || new Set(data.corequisites).size !== data.corequisites.length
            || !data.groups.every((group, index) => Array.isArray(group) && group.length > 0 && group.length <= 100
                && group.every(id => validId(id) && id !== course) && new Set(group).size === group.length
                && integer(data.minimums[index], group.length) && data.minimums[index] > 0
                && (data.grade_points_milli[index] === null || integer(data.grade_points_milli[index], 10000)))
            || data.groups.flat().length > 500 || !(data.minimum_requirements === null
                || integer(data.minimum_requirements, data.groups.length) && data.minimum_requirements > 0)
            || ![null, 'either', 'institutional', 'transfer'].includes(data.credit_origin)
            || data.groups.length === 0 && data.credit_origin !== null
            || !(data.requirement_credit_origins === null || Array.isArray(data.requirement_credit_origins)
                && data.requirement_credit_origins.length === data.groups.length && data.requirement_credit_origins.every(value => [null, 'either', 'institutional', 'transfer'].includes(value)))
            || !(data.completion_windows === null || Array.isArray(data.completion_windows) && data.completion_windows.length === data.groups.length
                && data.completion_windows.every(value => value === null || value && !Array.isArray(value)
                    && Object.keys(value).every(key => ['from', 'through', 'max_age_months'].includes(key))
                    && date(value.from) && date(value.through) && (!value.from || !value.through || value.from <= value.through)
                    && (value.max_age_months == null || integer(value.max_age_months, 1200) && value.max_age_months > 0)))) return false;
        const named = new Set(data.groups.flat()), alternatives = data.equivalents;
        if (!(alternatives === null || alternatives && !Array.isArray(alternatives) && typeof alternatives === 'object'
            && Object.entries(alternatives).every(([required, ids]) => named.has(required) && Array.isArray(ids) && ids.length > 0 && ids.length <= 100
                && ids.every(id => validId(id) && id !== required && id !== course) && new Set(ids).size === ids.length))) return false;
        const equivalentIds = Object.values(alternatives || {}).flat();
        const refs = new Set([...named, ...data.corequisites, ...equivalentIds]);
        if (equivalentIds.length > 500 || refs.size > 100 || !Array.isArray(data.courses) || data.courses.length !== refs.size
            || !data.courses.every(row => courseLabel(row) && refs.has(row.id)) || new Set(data.courses.map(row => row.id)).size !== refs.size) return false;
        if (data.rule === null) return true;
        if (data.minimum_requirements !== null || data.groups.length === 0) return false;
        let nodes = 0; const seen = new Set();
        const branch = (rule, depth = 1) => {
            if (++nodes > 199 || depth > 5 || !rule || Array.isArray(rule) || Object.keys(rule).length !== 2
                || !Array.isArray(rule.children) || !rule.children.length || rule.children.length > 100
                || !integer(rule.minimum, rule.children.length) || rule.minimum === 0) return false;
            return rule.children.every(child => {
                if (typeof child === 'object') return branch(child, depth + 1);
                if (++nodes > 199 || !integer(child, data.groups.length - 1) || seen.has(child)) return false;
                seen.add(child); return true;
            });
        };
        return branch(data.rule) && seen.size === data.groups.length;
    }
    let session = null;
    const originDefaults = {
        equivalents_title: 'Equivalent courses', equivalents_for: 'Equivalent courses for',
        equivalents_help: 'Choose courses that may replace this named prerequisite in this course publication only. These choices are one-way and do not chain through other equivalents. The same pursuit, coursework source, grade minimum and completion dates still apply. Co-requisites, earned credit and degree requirements are unchanged.',
        equivalents_counting: 'Within one requirement, one completed course can fill only one named course slot. The same course may still satisfy separate requirements.',
        add_equivalent: 'Add equivalent course', no_equivalents: 'No equivalent courses selected.',
        remove_equivalent: 'Remove equivalent', choose_equivalent: 'Choose an equivalent course',
        completion_from: 'Completed from', completion_through: 'Completed through',
        completion_window: 'Actual completion dates',
        completion_help: 'Optional inclusive dates for this requirement. Leave dates and the age limit blank for no date restriction. Unknown completion dates cannot meet a dated requirement; term and grade-recording dates are not substitutes.',
        max_age_months: 'Maximum age before section starts (months)',
        recency_help: 'Optional whole months from 1 through 1200; 60 means five years. Completion must fall within that many calendar months ending on the published section start, inclusive. Only coursework eligible for this pursuit is considered. Earned credit and degree requirements are unchanged.',
        invalid_completion_policy: 'Check the completion dates and optional whole-month age limit.',
        invalid_completion_window: 'Check the completion dates; from must not be after through.',

        field: 'Qualifying prerequisite coursework', either: 'Institutional or transfer',
        institutional: 'Institutional work only', transfer: 'Transfer work only',
        help: 'Default for requirements without a coursework-source override. Co-requisites use their separate policy.',
        requirement_field: 'Coursework source for this requirement', inherit: 'Use course default',
        effective: 'Effective coursework source',
        requirement_help: 'Override the default for this requirement only. Each counted course must meet this source and grade minimum together.',
        scope: 'This rule does not change earned credits or decide which work counts toward a degree.',
    };
    const originText = key => ui.prerequisiteOriginLabels?.[key] || originDefaults[key];

    const button = (label, run, style = "btn-outline-primary", aria = label) => {
        const icon = label === originText('equivalents_title') ? 'arrow-left-right'
            : label === originText('add_equivalent') ? 'plus-lg'
            : label === originText('remove_equivalent') ? 'trash3' : null;
        return node("button", {
            type: "button", class: `btn ${style}${icon ? ' workspace-icon-control' : ''}`, "aria-label": aria,
            onclick: event => {
                if (event.currentTarget.isConnected && window.privateWorkflowActive(event.currentTarget)) task(run, event.currentTarget);
            },
        }, ...(icon ? [node('i', { class: `bi bi-${icon}`, 'aria-hidden': 'true' }), label] : [label]));
    };
    const pointText = value => String(value / 1000);
    function pointValue(value) {
        if (value === "") return null;
        if (!/^(?:\d+|\d*\.\d{1,3})$/.test(value)) return NaN;
        const [whole, fraction = ""] = value.split(".");
        return Number(whole || "0") * 1000 + Number(fraction.padEnd(3, "0"));
    }
    const floors = value => value.grade_points_milli || value.groups.map(() => null);
    const windows = value => (value.completion_windows || value.groups.map(() => null)).map(window => window === null
        ? null : {from: window.from, ...(window.max_age_months == null ? {} : {max_age_months: window.max_age_months}), through: window.through});
    const equivalentMap = value => Object.fromEntries(Object.entries(value.equivalents || {})
        .filter(([, ids]) => ids.length).sort(([a], [b]) => a.localeCompare(b)).map(([id, ids]) => [id, [...ids].sort()]));
    const origins = value => value.requirement_credit_origins || value.groups.map(() => null);
    const ruleSize = rule => typeof rule === "number" ? 1 :
        1 + rule.children.reduce((total, child) => total + ruleSize(child), 0);
    const branchText = rule => rule.minimum === rule.children.length ? T("Complete all") :
        rule.minimum === 1 ? T("Complete any one") : T('Complete at least {count}', { count: rule.minimum });
    function ruleView(rule, label = index => T('Requirement {number}', { number: index + 1 })) {
        return node("div", { class: "border-start ps-2 mb-2 text-break" },
            node("strong", {}, branchText(rule)), node("ul", { class: "ps-3 mb-1" },
                ...rule.children.map(child => node("li", {}, typeof child === "number"
                    ? label(child) : ruleView(child, label)))));
    }
    function arrangeRule(rule, back, describe, openDrawer, button) {
        const selected = new Set();
        let selectedParent = null;
        const modes = new WeakMap(), rawCounts = new WeakMap();
        function render(message = "") {
            const body = openDrawer(T("Arrange prerequisite rule"), T("EDIT DRAFT"));
            if (!body) return;
            const status = node("p", { role: "status", class: "form-text" }, message);
            let serial = 0;
            const normalize = (branch, previousCount) => {
                branch.minimum = branch.minimum === previousCount ? branch.children.length :
                    Math.min(branch.minimum, branch.children.length);
                rawCounts.set(branch, String(branch.minimum));
            };
            const draw = (branch, depth = 1, parent = null) => {
                const index = ++serial, id = `prerequisite-branch-${index}`;
                const mode = node("select", { id, class: "form-select" },
                    ...["all", "any", "count"].map(value => node("option", { value },
                        { all: T("Complete all"), any: T("Complete any one"), count: T("Complete a chosen number") }[value])));
                mode.value = modes.get(branch) || (branch.minimum === branch.children.length ? "all" : branch.minimum === 1 ? "any" : "count");
                const count = node("input", { id: `${id}-count`, type: "number", class: "form-control",
                    min: "1", max: String(branch.children.length), step: "1", value: rawCounts.get(branch) ?? String(branch.minimum) });
                const countField = node("div", { class: "my-2", hidden: mode.value !== "count" },
                    node("label", { for: count.id, class: "form-label" }, T("Branches needed")), count);
                mode.addEventListener("change", event => {
                    if (!body.isConnected || !event.currentTarget.isConnected || !window.privateWorkflowActive(event.currentTarget)) return;
                    modes.set(branch, mode.value);
                    branch.minimum = mode.value === "all" ? branch.children.length : 1;
                    rawCounts.set(branch, String(branch.minimum));
                    count.setCustomValidity("");
                    count.value = String(branch.minimum); countField.hidden = mode.value !== "count";
                });
                count.addEventListener("input", event => {
                    if (!body.isConnected || !event.currentTarget.isConnected || !window.privateWorkflowActive(event.currentTarget)) return;
                    rawCounts.set(branch, count.value);
                    count.setCustomValidity("");
                    if (!count.checkValidity() || count.value === "") {
                        count.setCustomValidity(T("Enter a count from one through the number of branches."));
                    } else branch.minimum = Number(count.value);
                });
                const section = node("section", { class: "rule-branch", "aria-label": T('Rule branch {number}', { number: index }) },
                    node("label", { for: id, class: "form-label fw-semibold" }, parent ? T('Branch {number}', { number: index }) : T("Overall rule")), mode, countField);
                for (const [position, child] of branch.children.entries()) {
                    const name = typeof child === "number" ? T('Requirement {number}', { number: child + 1 }) : T('Nested branch {number}.{position}', { number: index, position: position + 1 });
                    const check = node("input", { type: "checkbox", class: "form-check-input", id: `${id}-select-${position}`,
                        ...(typeof child === "number" ? { "aria-describedby": `${id}-details-${position}` } : {}),
                        checked: selectedParent === branch && selected.has(child) });
                    check.addEventListener("change", event => {
                    if (!body.isConnected || !event.currentTarget.isConnected || !window.privateWorkflowActive(event.currentTarget)) return;
                        if (check.checked && selected.size && selectedParent !== branch) {
                            check.checked = false; status.textContent = T("Select items within the same branch to group them."); return;
                        }
                        selectedParent = branch;
                        if (check.checked) selected.add(child); else selected.delete(child);
                    });
                    const move = direction => {
                        if (![...body.querySelectorAll("input[type=number]")].every(input => input.reportValidity())) return;
                        const to = position + direction;
                        if (to < 0 || to >= branch.children.length) return;
                        [branch.children[position], branch.children[to]] = [branch.children[to], branch.children[position]];
                        render(T('{name} moved.', { name }));
                    };
                    const up = button("↑", () => move(-1), "btn-outline-secondary btn-sm", T('Move {name} up', { name }));
                    const down = button("↓", () => move(1), "btn-outline-secondary btn-sm", T('Move {name} down', { name }));
                    up.replaceChildren(node("i", { class: "bi bi-arrow-up", "aria-hidden": "true" }));
                    down.replaceChildren(node("i", { class: "bi bi-arrow-down", "aria-hidden": "true" }));
                    up.disabled = position === 0; down.disabled = position === branch.children.length - 1;
                    section.append(node("div", { class: "border-top pt-2 mt-2" },
                        node("div", { class: "d-flex flex-wrap align-items-center gap-2 mb-2" }, check,
                            node("label", { for: check.id, class: "form-check-label flex-grow-1" }, name), up, down),
                        typeof child === "number" ? node("p", { id: `${id}-details-${position}`, class: "form-text text-break" },
                            describe(child)) : draw(child, depth + 1, branch)));
                }
                const group = button(T("Group selected"), () => {
                    if (![...body.querySelectorAll("input[type=number]")].every(input => input.reportValidity())) return;
                    if (selectedParent !== branch || selected.size < 2) {
                        status.textContent = T("Select at least two items within this branch."); return;
                    }
                    const children = branch.children.filter(child => selected.has(child));
                    const first = branch.children.findIndex(child => selected.has(child));
                    const previousCount = branch.children.length;
                    const proposed = { minimum: children.length, children };
                    const height = child => typeof child === "number" ? 0 : 1 + Math.max(...child.children.map(height));
                    if (depth + height(proposed) > 5 || ruleSize(rule) >= 199) {
                        status.textContent = T("Use no more than five rule levels and 199 rule items."); return;
                    }
                    branch.children = branch.children.filter(child => !selected.has(child));
                    branch.children.splice(first, 0, proposed); normalize(branch, previousCount);
                    selected.clear(); render(T("Items grouped. Choose whether all or some items are needed in the new branch."));
                });
                section.append(group);
                if (parent) section.append(button(T("Ungroup"), () => {
                    if (![...body.querySelectorAll("input[type=number]")].every(input => input.reportValidity())) return;
                    const position = parent.children.indexOf(branch), previousCount = parent.children.length;
                    parent.children.splice(position, 1, ...branch.children); normalize(parent, previousCount);
                    selected.clear(); render(T("Branch ungrouped. Review the overall rule before saving."));
                }, "btn-link", T('Ungroup branch {number}', { number: index })));
                return section;
            };
            body.append(node("p", {}, T("Select neighboring requirements and group them to build routes such as A and either B or C. Each requirement appears once. Course counts and grade minima stay in the requirement cards.")),
                draw(rule), status, button(T("Back to requirements"), () => {
                    const invalid = [...body.querySelectorAll("input[type=number]")].find(input => !input.checkValidity() || input.value === "");
                    if (invalid) { invalid.reportValidity(); return; }
                    back(T("Nested rule updated in the draft. Save before reviewing publication."));
                }, "btn-primary"));
        }
        render();
    }
    function open(course) {
        if (!validId(course) || session && !session.beforeLeave()) return;
        session?.dispose();
        let saved = null, state = null, raw = null, needsRead = true, uncertain = false, saving = false, viewTurn = 0;
        session = window.createRegistrationChangeSession({ node, request, task,
            labels: { ...JSON.parse(document.getElementById('registration-change-labels').textContent),
                pending: T('The prerequisite save is still in progress. Keep this draft open until its reply arrives.') }, open: () => drawer(T('Course prerequisites'), T('ACADEMIC CATALOG')),
            clear: () => { saved = state = raw = null; },
        }, T('Course prerequisites'));
        const s = session, path = `/sis/courses/${course}/prerequisite-groups/`;
        const openDrawer = (title, eyebrow) => {
            if (!s.live() || !s.beforeLeave()) return null;
            viewTurn = s.next(); if (viewTurn === null) return null;
            const body = node('div', { class: 'prerequisite-editor-view' });
            s.root.replaceChildren(s.status, body); s.announce('');
            const heading = s.root.closest('#record-drawer')?.querySelector('#drawer-title');
            if (heading) heading.textContent = title;
            const turn = viewTurn;
            requestAnimationFrame(() => { if (s.current(turn) && !s.root.contains(document.activeElement)) heading?.focus({ preventScroll: true }); });
            return body;
        };
        const originalButton = button;
        const localButton = (label, run, style = 'btn-outline-primary', aria = label) => originalButton(label, () => {
            if (s.live()) return run();
        }, style, aria);
        const stateOf = value => ({ equivalents: equivalentMap(value), completion_windows: windows(value),
            requirement_credit_origins: [...origins(value)], credit_origin: value.credit_origin, rule: structuredClone(value.rule),
            minimum_requirements: value.minimum_requirements, groups: value.groups.map(group => [...group]), minimums: [...value.minimums],
            grade_points_milli: [...value.grade_points_milli], corequisites: [...value.corequisites], labels: new Map(value.courses.map(row => [row.id, row])) });
        const rawOf = value => ({ minimums: value.minimums.map(String), points: value.grade_points_milli.map(value => value === null ? '' : pointText(value)),
            ages: value.completion_windows.map(value => value?.max_age_months == null ? '' : String(value.max_age_months)),
            needed: value.minimum_requirements === null ? '1' : String(value.minimum_requirements) });
        const fingerprint = value => JSON.stringify([equivalentMap(value), windows(value), origins(value), value.credit_origin ?? null,
            value.rule ?? null, value.minimum_requirements ?? null, value.groups.map(group => [...group].sort()), value.minimums, floors(value), [...(value.corequisites || [])].sort()]);
        const recoveryNotice = () => uncertain ? T('The save result is unknown. Compare current requirements before saving again.')
            : T('Compare current requirements before saving again. Your unfinished draft has been kept.');
        const command = () => ({ equivalents: Object.keys(equivalentMap(state)).length ? equivalentMap(state) : null,
            completion_windows: state.completion_windows.some(Boolean) ? structuredClone(state.completion_windows) : null,
            credit_origin: state.groups.length ? state.credit_origin : null,
            requirement_credit_origins: state.requirement_credit_origins.some(value => value !== null) ? [...state.requirement_credit_origins] : null,
            rule: structuredClone(state.rule), minimum_requirements: state.minimum_requirements, revision: saved.revision,
            groups: state.groups.map(group => [...group]), minimums: [...state.minimums], grade_points_milli: [...state.grade_points_milli], corequisites: [...state.corequisites].sort() });
        async function read(mode = 'initial') {
            const waiting = openDrawer(T('Course prerequisites'), T('ACADEMIC CATALOG')); if (!waiting) return;
            const turn = viewTurn;
            if (state) waiting.append(localButton(T('Return to prerequisite draft'), () => render()));
            s.announce(T('Loading current prerequisite requirements…'));
            try {
                const current = await request(path);
                if (!s.current(turn)) return;
                if (!validPolicy(current, course)) { s.deny(); return; }
                if (mode === 'initial') { saved = current; state = stateOf(current); raw = rawOf(state); needsRead = false; render(); }
                else compare(current);
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) { s.deny(); return; }
                waiting.append(localButton(T('Retry prerequisite read'), () => read(mode)));
                s.announce(T('Requirements could not be read. Your unfinished draft is still here.'), true);
            }
        }
        function summary(value, title, inputs = null) {
            const labels = value.labels || new Map(value.courses.map(row => [row.id, row]));
            const details = node('section', { class: 'record-section border rounded p-3 mb-3 text-break', 'aria-label': title },
                node('h3', { class: 'h5', tabindex: '-1' }, title));
            if (!value.groups.length) details.append(node('p', {}, T('No prerequisite courses are required.')));
            value.groups.forEach((group, index) => details.append(node('p', {}, T('Requirement {number}: {courses}', { number: index + 1,
                courses: group.map(id => labels.get(id)?.code || T('Course label unavailable')).join(', ') })),
                node('p', {}, T('Courses required: {count}; minimum grade points: {points}; maximum age: {age}.', {
                    count: inputs?.minimums[index] ?? value.minimums[index], points: inputs?.points[index] ?? (floors(value)[index] === null ? '' : pointText(floors(value)[index])),
                    age: inputs?.ages[index] ?? value.completion_windows?.[index]?.max_age_months ?? '' })),
                node('p', {}, `${originText('requirement_field')}: ${originText(origins(value)[index] ?? value.credit_origin ?? 'either')}`),
                node('p', {}, `${originText('completion_from')}: ${windows(value)[index]?.from || '—'}; ${originText('completion_through')}: ${windows(value)[index]?.through || '—'}`)));
            details.append(node('p', {}, T('Co-requisites: {courses}', { courses: (value.corequisites || []).map(id => labels.get(id)?.code || T('Course label unavailable')).join(', ') || T('None') })));
            if (value.rule) details.append(ruleView(value.rule));
            else if (value.minimum_requirements !== null) details.append(node('p', {}, T('Requirements needed: {count}', { count: inputs?.needed ?? value.minimum_requirements })));
            for (const [required, alternatives] of Object.entries(equivalentMap(value))) details.append(node('p', {},
                `${originText('equivalents_for')} ${labels.get(required)?.code || required}: ${alternatives.map(id => labels.get(id)?.code || T('Course label unavailable')).join(', ')}`));
            return details;
        }
        function compare(current) {
            const body = openDrawer(T('Compare prerequisite requirements'), T('EDIT DRAFT')); if (!body) return;
            needsRead ||= current.revision !== saved.revision;
            const adopt = replace => {
                if (!s.live()) return;
                saved = current;
                if (replace) { state = stateOf(current); raw = rawOf(state); }
                else for (const row of current.courses) state.labels.set(row.id, row);
                needsRead = uncertain = false;
                render(replace ? T('The unfinished prerequisite draft was replaced with current requirements.')
                    : T('Current source selected. Check your unfinished draft before saving or reviewing publication.'));
            };
            body.append(...(uncertain ? [node('p', { class: 'alert alert-info' }, T('Current requirements show what is saved now. They do not confirm whether an interrupted save was accepted.'))] : []),
                summary(current, T('Current saved requirements')), summary(state, T('Your unfinished prerequisite draft'), raw),
                node('div', { class: 'inline-actions' }, localButton(T('Use current source and keep my prerequisite draft'), () => adopt(false)),
                    localButton(T('Replace prerequisite draft with current requirements'), () => adopt(true)),
                    localButton(T('Return to prerequisite draft'), () => render())));
        }
        const describeRequirement = index => T('Requirement {number} · {count} of: ', { number: index + 1, count: state.minimums[index] }) +
            state.groups[index].map(id => state.labels.get(id)?.code || T("Course label unavailable")).join(", ");
        const effectiveOrigin = index => originText(state.requirement_credit_origins[index] ?? state.credit_origin ?? 'either');
        let dateControls = [];
        const invalidWindow = () => dateControls.some(control => control.validity?.valid === false) ||
            state.completion_windows.some(window => window?.from && window?.through && window.from > window.through);
        const incomplete = () => invalidWindow() || (state.minimum_requirements !== null &&
            (!Number.isInteger(state.minimum_requirements) || state.minimum_requirements < 1 ||
                state.minimum_requirements > state.groups.length)) || state.groups.some((group, index) => !group.length ||
            !Number.isInteger(state.minimums[index]) || state.minimums[index] < 1 || state.minimums[index] > group.length ||
            (state.grade_points_milli[index] !== null && (!Number.isInteger(state.grade_points_milli[index]) ||
                state.grade_points_milli[index] < 0 || state.grade_points_milli[index] > 10000)));
        function render(notice = "") {
            const body = openDrawer(T("Course prerequisites"), T("EDIT DRAFT → REVIEW PUBLICATION"));
            if (!body || !state) return;
            const turn = viewTurn;
            if (notice) body.append(node('p', { role: 'status', class: 'alert alert-info' }, notice));
            const corequisiteCards = node("div"), rulePreview = node("div");
            const origin = node('select', { id: 'prerequisite-credit-origin', class: 'form-select',
                'aria-describedby': 'prerequisite-credit-origin-help' },
                ...['either', 'institutional', 'transfer'].map(value => node('option', {
                    value, selected: value === (state.credit_origin || 'either'),
                }, originText(value))));
            origin.addEventListener('change', event => { if (!s.current(turn) || !event.currentTarget.isConnected) return;
                state.credit_origin = origin.value === 'either' ? null : origin.value;
                update();
            });

            const cards = node("div"), status = node("p", { role: "status", class: "form-text" });
            const sourcePreviews = [];
            const save = localButton(T('Save requirements'), async () => {
                if (incomplete() || saving || needsRead) return;
                const original = command(), submitted = fingerprint(state); saving = true; update();
                try {
                    const result = await s.work(() => request(path, 'POST', structuredClone(original)));
                    if (!s.live() || !body.isConnected) return;
                    if (!validPolicy(result, course) || fingerprint(result) !== fingerprint(original)) { s.deny(); return; }
                    const laterEdits = fingerprint(state) !== submitted;
                    saved = result;
                    if (!laterEdits) state = stateOf(result);
                    saving = false; render(laterEdits ? T('Requirements saved. Later unfinished edits have been kept.') : T('Entry requirements saved.'));
                } catch (error) {
                    if (!s.live() || !body.isConnected) return;
                    if ([401, 403, 404].includes(error.status)) { s.deny(); return; }
                    needsRead = true; uncertain = ![400, 409, 410, 422].includes(error.status); saving = false; render(); s.announce(recoveryNotice(), true);
                }
            }, 'btn-primary');
            const publish = localButton(T('Review course publication'), () => {
                if (saving || needsRead || fingerprint(state) !== fingerprint(saved) || incomplete() || !s.live()) return;
                s.dispose(); return ui.catalog().publications(course, null, [], () => open(course), undefined, T('Back to prerequisites'));
            });
            const add = localButton(T("Add requirement"), () => {
                if (state.groups.length >= 100) return;
                if (state.rule) {
                    const all = state.rule.minimum === state.rule.children.length;
                    state.rule.children.push(state.groups.length);
                    if (all) state.rule.minimum = state.rule.children.length;
                }
                state.groups.push([]); state.minimums.push(1); state.grade_points_milli.push(null);
                raw.minimums.push('1'); raw.points.push(''); raw.ages.push('');
                state.completion_windows.push(null); state.requirement_credit_origins.push(null); draw();
                cards.lastElementChild?.querySelector("h3")?.focus();
            });
            const alternative = node("input", { type: "checkbox", id: "prerequisite-alternatives", class: "form-check-input",
                checked: state.minimum_requirements !== null });
            const needed = node("input", { type: "number", id: "prerequisite-required-groups", class: "form-control",
                min: "1", step: "1", value: raw.needed,
                "aria-describedby": "prerequisite-overall-help" });
            const overallText = node("p", { id: "prerequisite-overall-help", class: "form-text", role: "status" });
            const neededField = node("div", { class: "mb-3", style: "max-width: 15rem" },
                node("label", { for: needed.id, class: "form-label" }, T("Requirements needed")), needed);
            alternative.addEventListener("change", event => { if (!s.current(turn) || !event.currentTarget.isConnected) return;
                state.minimum_requirements = alternative.checked ? 1 : null;
                raw.needed = needed.value = String(state.minimum_requirements ?? 1); update();
            });
            needed.addEventListener("input", event => { if (!s.current(turn) || !event.currentTarget.isConnected) return;
                raw.needed = needed.value; state.minimum_requirements = needed.value === "" ? NaN : Number(needed.value); update();
            });
            function update() {
                sourcePreviews.forEach(({ element, index }) => {
                    element.textContent = `${originText('effective')}: ${effectiveOrigin(index)}`;
                });
                alternative.disabled = !state.groups.length || !!state.rule;
                alternative.checked = state.minimum_requirements !== null;
                neededField.hidden = state.minimum_requirements === null;
                needed.max = String(state.groups.length);
                overallText.textContent = state.rule ? T("Follow the nested rule below. Each numbered requirement keeps its course count and grade minimum; co-requisites stay separate.") : state.minimum_requirements === null
                    ? T("Meet every prerequisite requirement below. Co-requisites are always checked separately.")
                    : T('Meet at least {count} of {total} requirements. Each requirement keeps its own course count and grade minimum. Co-requisites remain required.', { count: Number.isInteger(state.minimum_requirements) ? state.minimum_requirements : T('the chosen number'), total: state.groups.length });
                const total = state.groups.reduce((count, group) => count + group.length, 0);
                const changed = fingerprint(state) !== fingerprint(saved);
                save.disabled = saving || needsRead || !changed || incomplete();
                publish.disabled = saving || needsRead || changed || incomplete();
                add.disabled = state.groups.length >= 100 || total >= 500 || (state.rule && ruleSize(state.rule) >= 199);
                status.textContent = saving ? T('Saving prerequisite requirements…') : needsRead ? recoveryNotice() : invalidWindow() ? originText('invalid_completion_policy') : incomplete() ? T("Check the overall requirement count, each course count and optional grade-point minimum before saving.")
                    : changed ? T("Save your choices before reviewing publication.") : T("Saved choices are ready for publication review.");
            }
            function removeRequirement(index) {
                if (state.rule) throw new Error(T("Use Simple rule before removing a requirement from a nested rule."));
                state.groups.splice(index, 1); state.minimums.splice(index, 1); state.grade_points_milli.splice(index, 1);
                state.completion_windows.splice(index, 1); state.requirement_credit_origins.splice(index, 1);
                raw.minimums.splice(index, 1); raw.points.splice(index, 1); raw.ages.splice(index, 1);
                if (!state.groups.length) state.minimum_requirements = null;
                draw();
            }
            function draw() {
                dateControls = [];
                sourcePreviews.length = 0;
                origin.disabled = state.groups.length === 0;
                if (!state.groups.length) { state.credit_origin = null; origin.value = 'either'; }

                state.equivalents = Object.fromEntries(Object.entries(state.equivalents)
                    .filter(([id]) => state.groups.flat().includes(id)));
                update();
                rulePreview.replaceChildren(...(state.rule ? [ruleView(state.rule, describeRequirement)] : []));
                cards.replaceChildren(...state.groups.map((group, index) => {
                    const heading = node("h3", { class: "h5 mb-1", tabindex: "-1" }, T('Requirement {number}', { number: index + 1 }));
                    const list = node("ul", { class: "list-unstyled mb-3" }, ...group.map(id => {
                        const label = state.labels.get(id), text = label ? `${label.code} · ${label.title}` : T("Course label unavailable");
                        return node("li", { class: "d-flex flex-wrap align-items-center justify-content-between gap-2 border-bottom py-2" },
                            node("span", { class: "text-break" }, text),
                            node('div', { class: 'inline-actions' },
                            localButton(originText('equivalents_title'), () => showEquivalents(id), 'btn-outline-primary btn-sm',
                                `${originText('equivalents_for')} ${label?.code || id}`),
                            localButton(T("Remove"), () => { group.splice(group.indexOf(id), 1); draw(); }, "btn-outline-secondary btn-sm",
                                T('Remove {course} from requirement {number}', { course: label?.code || T('course'), number: index + 1 }))));
                    }));
                    const description = node("p", { class: "form-text" }, "");
                    const describe = () => { description.textContent = state.minimums[index] > 1
                        ? T('Complete at least {count} of these {total} distinct courses.', { count: state.minimums[index], total: group.length })
                        : group.length > 1 ? T("Complete any one of these courses.") : T("Complete this course."); };
                    describe();
                    const count = node("input", { type: "number", id: `prerequisite-minimum-${index}`, class: "form-control",
                        min: "1", max: String(Math.max(1, group.length)), step: "1", value: raw.minimums[index], required: true });
                    count.addEventListener("input", event => { if (!s.current(turn) || !event.currentTarget.isConnected) return;
                        raw.minimums[index] = count.value; state.minimums[index] = count.value === "" ? null : Number(count.value);
                        describe(); update();
                    });
                    const floor = node("input", { type: "number", id: `prerequisite-grade-${index}`, class: "form-control",
                        min: "0", max: "10", step: "0.001", value: raw.points[index],
                        "aria-describedby": `prerequisite-grade-help-${index}` });
                    floor.addEventListener("input", event => { if (!s.current(turn) || !event.currentTarget.isConnected) return; raw.points[index] = floor.value; state.grade_points_milli[index] = pointValue(floor.value); update(); });
                    const source = node('select', { id: `prerequisite-origin-${index}`, class: 'form-select',
                        'aria-describedby': `prerequisite-origin-effective-${index} prerequisite-origin-help-${index}` },
                        ...['', 'either', 'institutional', 'transfer'].map(value => node('option', { value,
                            selected: value === (state.requirement_credit_origins[index] ?? ''),
                        }, originText(value || 'inherit'))));
                    source.addEventListener('change', event => { if (!s.current(turn) || !event.currentTarget.isConnected) return;
                        state.requirement_credit_origins[index] = source.value || null; update();
                    });
                    const sourceStatus = node('p', { id: `prerequisite-origin-effective-${index}`,
                        class: 'form-text', role: 'status' }, `${originText('effective')}: ${effectiveOrigin(index)}`);
                    sourcePreviews.push({ element: sourceStatus, index });
                    const completionFields = node('fieldset', { class: 'record-section mb-3' },
                        node('legend', { class: 'h6' }, originText('completion_window')));
                    const completionInputs = {};
                    const age = node('input', { type: 'number', class: 'form-control', min: '1', max: '1200', step: '1',
                        id: `prerequisite-completion-${index}-age`, value: raw.ages[index],
                        'aria-describedby': `prerequisite-recency-help-${index}` });
                    dateControls.push(age);
                    const updateWindow = event => {
                        if (!s.current(turn) || !event.currentTarget.isConnected) return;
                        raw.ages[index] = age.value;
                        const from = completionInputs.from.value || null, through = completionInputs.through.value || null;
                        state.completion_windows[index] = from || through || age.value !== ''
                            ? {from, ...(age.value === '' ? {} : {max_age_months: Number(age.value)}), through} : null;
                        for (const control of Object.values(completionInputs)) control.setCustomValidity(
                            from && through && from > through ? originText('invalid_completion_window') : '');
                        update();
                    };
                    age.addEventListener('input', updateWindow);
                    for (const [key, label] of [['from', 'completion_from'], ['through', 'completion_through']]) {
                        const input = node('input', { type: 'date', class: 'form-control prerequisite-completion-date',
                            id: `prerequisite-completion-${index}-${key}`, min: '0001-01-01', max: '9999-12-31',
                            value: state.completion_windows[index]?.[key] || '',
                            'aria-describedby': `prerequisite-completion-help-${index}` });
                        completionInputs[key] = input; dateControls.push(input);
                        input.addEventListener('input', updateWindow);
                        completionFields.append(node('div', { class: 'mb-2' },
                            node('label', { for: input.id, class: 'form-label' }, originText(label)), input));
                    }
                    completionFields.append(node('p', { class: 'form-text mb-0',
                        id: `prerequisite-completion-help-${index}` }, originText('completion_help')));
                    completionFields.append(node('div', { class: 'mt-3' },
                        node('label', { for: age.id, class: 'form-label' }, originText('max_age_months')), age,
                        node('p', { class: 'form-text mb-0', id: `prerequisite-recency-help-${index}` }, originText('recency_help'))));
                    return node("section", { class: "surface border p-3 mb-3", "aria-label": T('Requirement {number}', { number: index + 1 }) }, heading,
                        description, group.length > 1 || state.minimums[index] > 1 ? node("div", { class: "mb-3", style: "max-width: 14rem" },
                            node("label", { for: count.id, class: "form-label" }, T("Courses required")), count) : null,
                        node('div', { class: 'mb-3' },
                            node('label', { for: source.id, class: 'form-label' }, originText('requirement_field')), source, sourceStatus,
                            node('p', { id: `prerequisite-origin-help-${index}`, class: 'form-text' }, originText('requirement_help'))),
                        node("div", { class: "mb-3" },
                            node("label", { for: floor.id, class: "form-label" }, T("Minimum grade points")), floor,
                            node("p", { id: `prerequisite-grade-help-${index}`, class: "form-text" },
                                T("Optional. Leave blank for any passing grade. Use grade points from the grading definitions, not a percentage or GPA total. Applies to each course counted in this requirement."))),
                        completionFields, list, node("div", { class: "inline-actions" },
                            localButton(T("Add course"), () => choose(index), "btn-outline-primary", `Add course to requirement ${index + 1}`),
                            localButton(T("Remove requirement"), () => removeRequirement(index), "btn-outline-danger btn-sm",
                                T('Remove requirement {number}', { number: index + 1 }))));
                }));
                corequisiteCards.replaceChildren(node("h3", { class: "h5" }, T("Co-requisites")),
                    node("p", { class: "form-text" }, T("Require all courses listed here. Students may register for them together in the same term. Institutional registration policy controls whether qualifying prior completion also counts. Previously completed courses are not registered or charged again.")),
                    node("ul", { class: "list-unstyled" }, ...state.corequisites.map(id => {
                        const label = state.labels.get(id);
                        return node("li", { class: "d-flex flex-wrap justify-content-between gap-2 border-bottom py-2" },
                            node("span", { class: "text-break" }, label ? `${label.code} · ${label.title}` : T("Course label unavailable")),
                            localButton(T("Remove"), () => { state.corequisites.splice(state.corequisites.indexOf(id), 1); draw(); },
                                "btn-outline-secondary btn-sm", T('Remove co-requisite {course}', { course: label?.code || T('course') })));
                    })), state.corequisites.length < 20 ? localButton(T("Add co-requisite"), () => choose(null)) : null);
                if (!state.corequisites.length) corequisiteCards.append(node("p", { class: "form-text" }, T("No co-requisites are required.")));
                if (!state.groups.length) cards.append(node("p", { class: "alert alert-info" }, T("No prerequisite courses are required.")));
            }
            body.append(node("h3", { class: "h5" }, `${saved.course.code} · ${saved.course.title}`),
                node("p", {}, T("Choose the required courses within each requirement, then decide whether all requirements or alternative routes qualify. A completed course can satisfy more than one requirement.")),
                node("p", { class: "form-text" }, T("For example: MATH.101 or MATH.110, plus ENG.101. Only verified passing coursework allowed for the student's program pursuit can satisfy these choices. ") +
                    T("Draft edits leave earlier publications and student records unchanged.")),
                node("section", { class: "surface border p-3 mb-3", "aria-label": T("Overall prerequisite rule") },
                    node("div", { class: "form-check mb-3" }, alternative,
                        node("label", { for: alternative.id, class: "form-check-label" }, T("Allow alternative requirements"))),
                    node('div', { class: 'mb-3' },
                        node('label', { for: origin.id, class: 'form-label' }, originText('field')), origin,
                        node('p', { id: 'prerequisite-credit-origin-help', class: 'form-text' }, originText('help')),
                        node('p', { class: 'form-text' }, originText('scope'))),
                    neededField, overallText, rulePreview,
                    node("div", { class: "inline-actions" },
                        localButton(T("Arrange rule"), () => {
                            if (!state.groups.length) throw new Error(T("Add a prerequisite requirement first."));
                            state.rule ||= { minimum: state.minimum_requirements ?? state.groups.length,
                                children: state.groups.map((_, index) => index) };
                            state.minimum_requirements = null;
                            arrangeRule(state.rule, render, describeRequirement, openDrawer, localButton);
                        }),
                        ...(state.rule ? [localButton(T("Simple rule"), () => {
                            state.rule = null; state.minimum_requirements = null; render(T("The draft now requires every listed requirement. Review before saving."));
                        }, "btn-outline-secondary")] : []))), cards, corequisiteCards, status,
                node("div", { class: "inline-actions" }, add, save, publish, localButton(T('Compare current requirements'), () => read('compare'), 'btn-link')));
            draw();
            function showEquivalents(required) {
                const detail = openDrawer(originText('equivalents_title'), T('EDIT DRAFT'));
                if (!detail) return;
                const label = state.labels.get(required);
                const alternatives = state.equivalents[required] || [];
                detail.append(node('h3', { class: 'h5 text-break' }, `${originText('equivalents_for')} ${label?.code || required}`),
                    node('p', { class: 'form-text' }, originText('equivalents_help')),
                    node('p', { class: 'form-text' }, originText('equivalents_counting')));
                const list = node('ul', { class: 'list-unstyled' });
                for (const id of alternatives) {
                    const item = state.labels.get(id);
                    list.append(node('li', { class: 'record-section mb-2 d-flex flex-wrap align-items-center justify-content-between gap-2' },
                        node('span', { class: 'text-break' }, item ? `${item.code} · ${item.title}` : id),
                        localButton(originText('remove_equivalent'), () => {
                            state.equivalents[required] = alternatives.filter(value => value !== id);
                            if (!state.equivalents[required].length) delete state.equivalents[required];
                            showEquivalents(required);
                        }, 'btn-outline-secondary btn-sm', `${originText('remove_equivalent')} ${item?.code || id}`)));
                }
                detail.append(alternatives.length ? list : node('p', { class: 'alert alert-info' }, originText('no_equivalents')),
                    node('div', { class: 'inline-actions' },
                        localButton(originText('add_equivalent'), () => choose(null, '', null, [], required)),
                        localButton(T('Back to prerequisites'), () => {
                            const parent = render();
                            const aria = `${originText('equivalents_for')} ${label?.code || required}`;
                            [...parent.querySelectorAll('button')].find(item => item.getAttribute('aria-label') === aria)?.focus();
                        }, 'btn-link')));
            }
            function choose(index, search = '', after = null, stack = [], equivalentFor = null) {
                const picker = openDrawer(equivalentFor ? originText('choose_equivalent') : index === null ? T('Choose a co-requisite') : T('Choose a prerequisite course'), T('COURSE CHOICES'));
                if (!picker) return;
                const turn = viewTurn;
                const input = node('input', { type: 'search', id: 'prerequisite-course-search', class: 'form-control', maxlength: '80' }); input.value = search;
                const form = node('form', { class: 'mb-3', 'aria-label': T('Search courses') }, node('label', { for: input.id, class: 'form-label' }, T('Find a course')), input,
                    node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, T('Search courses')));
                form.addEventListener('submit', event => { event.preventDefault(); if (s.current(turn) && form.reportValidity()) task(() => choose(index, input.value, null, [], equivalentFor)); });
                const list = node('div');
                const back = () => equivalentFor ? showEquivalents(equivalentFor) : render();
                picker.append(form, node('p', { class: 'form-text' }, T('Each course appears once within this requirement. Courses used by other requirements remain available. Your unsaved choices are kept while searching.')),
                    list, localButton(T('Back to prerequisites'), back, 'btn-link'));
                s.announce(T('Loading prerequisite course choices…'));
                task(async () => {
                    try {
                        const data = await request('/sis/ui/data/courses/', 'POST', { search, ...(after ? { after } : {}) });
                        if (!s.current(turn)) return;
                        if (!data || !Array.isArray(data.items) || data.items.length > 50 || !data.items.every((row, i) => courseLabel(row)
                            && (i ? row.id < data.items[i - 1].id : !after || row.id < after)) || !(data.next_after === null
                            || data.items.length === 50 && data.next_after === data.items.at(-1).id)) { s.deny(); return; }
                        const used = new Set(equivalentFor ? [equivalentFor, ...(state.equivalents[equivalentFor] || [])] : index === null ? state.corequisites : state.groups[index]);
                        const all = new Set([...state.groups.flat(), ...state.corequisites, ...Object.values(state.equivalents).flat()]);
                        const options = data.items.filter(row => row.id !== course && active(row.active) && !used.has(row.id) && (all.has(row.id) || all.size < 100));
                        if (!options.length) list.append(node('p', {}, T('No available courses on this page. Try another search or page.')));
                        for (const row of options) list.append(node('article', { class: 'surface p-3 mb-2' }, node('h3', { class: 'h6 text-break' }, `${row.code} · ${row.title}`),
                            localButton(T('Choose {code}', { code: row.code }), () => {
                                if (!s.current(turn)) return;
                                if (state.groups.flat().length >= 500 || (!all.has(row.id) && all.size >= 100)) { s.announce(T('Use up to 100 distinct courses and 500 total choices.'), true); return; }
                                state.labels.set(row.id, row);
                                if (equivalentFor) {
                                    if (Object.values(state.equivalents).flat().length >= 500) { s.announce(originText('equivalents_counting'), true); return; }
                                    (state.equivalents[equivalentFor] ||= []).push(row.id); showEquivalents(equivalentFor);
                                } else { if (index === null) { state.corequisites.push(row.id); state.corequisites.sort(); } else state.groups[index].push(row.id); render(); }
                            })));
                        list.append(node('div', { class: 'inline-actions' },
                            ...(stack.length ? [localButton(T('Previous courses'), () => choose(index, search, stack.at(-1), stack.slice(0, -1), equivalentFor))] : []),
                            ...(data.next_after && stack.length < 49 ? [localButton(T('More courses'), () => choose(index, search, data.next_after, [...stack, after], equivalentFor))] : [])));
                        s.announce(data.next_after && stack.length >= 49 ? T('Narrow the course search before continuing beyond fifty pages.') : '');
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401, 403, 404].includes(error.status)) { s.deny(); return; }
                        list.replaceChildren(localButton(T('Retry course choices'), () => choose(index, search, after, stack, equivalentFor)));
                        s.announce(T('Course choices could not be read. Your unfinished requirements have been kept.'), true);
                    }
                });
            }
            return body;
        }
        s.begin(() => read());
        return s.root;
    }
    function describe(definition) {
        const groups = definition.prerequisite_groups;
        const required = definition.prerequisite_requirement_minimum;
        const rule = definition.prerequisite_rule;
        const corequisites = definition.corequisites || [];
        if (!groups.length && !corequisites.length) return node("span", {}, T("None"));
        const minimums = definition.prerequisite_group_minimums || groups.map(() => 1);
        const view = node("details", {}, node("summary", {}, rule ? T("Nested prerequisite rule") : required != null ? T('Meet {count} of {total} prerequisite requirements', { count: required, total: groups.length }) : !groups.length ? T('{count} co-requisite courses', { count: corequisites.length }) : minimums.some(count => count > 1)
            ? T('Meet the course counts in {count} requirements', { count: groups.length }) : T('Complete one course from each of {count} requirements', { count: groups.length })));
        if (definition.prerequisite_credit_origin) view.append(
            node('p', { class: 'form-text' }, `${originText('field')}: ${originText(definition.prerequisite_credit_origin)}`));
        let loading = false, loaded = false;
        view.addEventListener("toggle", () => {
            if (!view.open || loading || loaded) return;
            loading = true;
            task(async () => {
                const data = await request("/sis/prerequisite-labels/", "POST", { ids: [...new Set([...definition.prerequisites, ...Object.values(definition.prerequisite_equivalents || {}).flat(), ...corequisites])] });
                if (!view.isConnected) return;
                const labels = new Map(data.items.map(row => [row.id, `${row.code} · ${row.title}`]));
                if (rule) view.append(ruleView(rule));
                view.append(node("p", { class: "form-text" }, T("Current catalog labels; this publication retains the course identities and choice groups.")),
                    node("ol", {}, ...groups.map((group, index) => node("li", {}, minimums[index] > 1 ? T('At least {count} of: ', { count: minimums[index] }) : "",
                        group.map(id => (labels.get(id) || T("Course label unavailable")) +
                            (definition.prerequisite_equivalents?.[id]?.length
                                ? ` (${originText('equivalents_title')}: ${definition.prerequisite_equivalents[id].map(value => labels.get(value) || value).join('; ')})` : '')).join(minimums[index] > 1 ? "; " : T(" OR ")),
                        definition.prerequisite_requirement_credit_origins
                            ? ` · ${originText('requirement_field')}: ${originText(definition.prerequisite_requirement_credit_origins[index] ?? definition.prerequisite_credit_origin ?? 'either')}` : '',
                        definition.prerequisite_completion_windows?.[index]
                            ? ` · ${originText('completion_from')}: ${definition.prerequisite_completion_windows[index].from || '—'}; ${originText('completion_through')}: ${definition.prerequisite_completion_windows[index].through || '—'}` +
                                (definition.prerequisite_completion_windows[index].max_age_months != null
                                    ? ` · ${originText('max_age_months')}: ${definition.prerequisite_completion_windows[index].max_age_months}` : '') : '',
                        definition.prerequisite_grade_points_milli?.[index] != null
                            ? T(' · Minimum {points} grade points per counted course', { points: pointText(definition.prerequisite_grade_points_milli[index]) }) : ""))));
                if (corequisites.length) view.append(node("h4", { class: "h6 mt-3" }, T("Co-requisites — all required")),
                    node("ul", {}, ...corequisites.map(id => node("li", {}, labels.get(id) || T("Course label unavailable")))));
                loaded = true;
            }).finally(() => { loading = false; });
        });
        return view;
    }
    return { open, describe, ruleView };
};
