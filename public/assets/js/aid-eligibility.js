window.createAidEligibility = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui;
    const base = `${ui.staff ? '/sis' : '/portal/api'}/aid-eligibility/`;
    const codes = Object.keys(L.checks);
    const text = value => node('p', { class: 'mb-2 text-break' }, String(value));
    const card = (title, ...content) => node('section', { class: 'card bg-white border mb-3' },
        node('div', { class: 'card-body text-break' }, node('h3', { class: 'h6' }, title), ...content));
    const button = (label, action, icon = 'arrow-right') => node('button', {
        type: 'button', class: 'btn btn-outline-primary me-2 mb-2',
        onclick: e => task(action, e.currentTarget)
    }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
    const alert = (message, tone = 'info') => node('p', { class: `alert alert-${tone}`, role: 'status' }, message);
    const canDecide = () => ui.staff && ui.can('sis:aid:eligibility:decide');
    let sequence = 0;
    async function call(body, path = '', method = 'GET', data, root = base) {
        try { return await request(root + path, method, data); }
        catch (error) {
            if ([401, 403].includes(error.status) && body.isConnected) {
                const back = body.firstElementChild;
                body.replaceChildren(back, alert(L.denied, 'warning'));
            }
            throw error;
        }
    }
    function open(back, label = L.back_list) {
        const body = ui.open(L.title);
        body.append(button(label, back, 'arrow-left'), text(ui.staff ? L.help : L.owner_help), alert(L.boundary));
        return body;
    }
    function summary(d) {
        const pell = d.pell_outcome ?? d.pell_review?.outcome;
        const annual = d.pell_calculation_outcome ?? d.pell_review?.recalculation?.annual_outcome?.result?.status;
        return card(d.voided ? L.voided : annual === 'no_award' ? L.pell_no_award : L[d.outcome],
            ...(annual === 'no_award' ? [alert(L.pell_no_award_help, 'warning')] : []), text(`${d.program.code} · ${d.program.title}`),
            text(`${L.year}: ${d.year}–${String(d.year + 1).slice(-2)}`),
            text(`${L.term}: ${d.period.code} · ${d.period.starts_on} – ${d.period.ends_on}`),
            text(`${L.reviewed_on}: ${d.reviewed_on}`),
            ...((d.pell_recalculated_on || d.pell_review?.recalculation) ? [text(`${L.pell_recalculated_on}: ${d.pell_recalculated_on || d.pell_review.recalculation.reviewed_on}`)] : []), ...(d.voided ? [text(`${L.action_on}: ${d.action_on}`)] : []),
            ...((d.pell_payment_status || d.pell_review?.payment_reconciliation) ? [text(L[`rec_${d.pell_payment_status || d.pell_review.payment_reconciliation.result.status}`]), text(`${L.rec_reviewed_on}: ${d.pell_payment_reviewed_on || d.pell_review.payment_reconciliation.reviewed_on}`), text(L.rec_dated), text(L.rec_boundary)] : []),
            ...((d.pell_school_status || d.pell_review?.institutional_correction) ? [text(L[`school_${d.pell_school_status || d.pell_review.institutional_correction.result.status}`]), text(`${L.school_reviewed_on}: ${d.pell_school_reviewed_on || d.pell_review.institutional_correction.reviewed_on}`), text(L.rec_dated), text(L.school_boundary)] : []),
            text(d.owner_message), text(pell ? L[d.voided ? 'pell_voided' : `pell_${pell}`] : L.pell_absent));
    }
    function evidence(d) {
        const s = d.sources, sap = s.sap;
        return card(L.evidence, text(`${L.pursuit}: ${d.program.code} · ${L[s.pursuit.status]}`),
            text(`${L.year}: ${d.rules.year}–${String(d.rules.year + 1).slice(-2)}`),
            text(`${L.term}: ${d.period.code} · ${d.period.starts_on} – ${d.period.ends_on}`),
            text(`${L.source_isir}: ${s.isir.number} · ${L.version} ${s.isir.version} · ${L[s.isir.disposition]}`),
            text(s.isir.intake_ready ? L.ready : L.not_ready),
            ...(sap ? [text(`${L.source_sap}: ${L[sap.outcome]} · ${L.version} ${sap.version}`),
                text(`${sap.period.starts_on} – ${sap.period.ends_on}`),
                text(sap.notice_pending ? L.notice_pending : L.notice_done),
                text(sap.current === false ? L.sap_changed : L.sap_current),
                ...(sap.plan_required ? [text(sap.plan_active ? L.plan_active : L.plan_inactive)]
                    : sap.outcome === 'probation' ? [text(L.one_period)] : [])] : [text(L.missing_sap)]),
            text(`${L.rule_edition}: ${d.rules.edition}`));
    }
    function recalculationDetails(c) {
        if (!c) return node('div');
        return card(L.recalculate_pell, text(L.recalculation_saved),
            ...(c.annual_outcome ? [text(L[c.annual_outcome.result.status === 'no_award' ? 'pell_no_award' : 'pell_award_supported']),
                ...(c.annual_outcome.result.reason ? [text(L[`annual_${c.annual_outcome.result.reason}`])] : []),
                text(`${L.rule_edition}: ${c.annual_outcome.rules.edition}`)] : []), text(`${L.pell_recalculated_on}: ${c.reviewed_on}`),
            text(`${L.recalculation_basis}: ${c.basis.version}`),
            ...(c.year_review ? [text(`${L.year_period_count}: ${c.year_review.case_ids.length}`), text(`${L.year_reference}: ${c.year_review.reference}`)] : []),
            text(`${L.recalculation_isir}: ${c.isir.number} · ${L.version} ${c.isir.version}`));
    }
    function findings(d) {
        const blocks = [d, ...(d.pell_review ? [d.pell_review] : [])];
        return node('div', {}, ...blocks.flatMap(block => Object.keys(block.rules.requirements).map(code => {
            const f = block.findings[code];
            return card(block.rules.requirements[code], text(L[f.status]),
                ...(f.status === 'unknown' ? [] : [text(`${L.date}: ${f.reviewed_on}`), text(`${L.reference}: ${f.reference}`)]));
        })), ...(d.pell_review ? [card(L.pell, text(`${L.rule_edition}: ${d.pell_review.rules.edition}`),
            text(`${L.pell_leu}: ${percentage(d.pell_review.leu_milli)}`))] : []));
    }
    const canCosts = () => ui.staff && ['sis:aid:costs:read', 'sis:finance:read', 'sis:aid:costs:assign'].every(p => ui.can(p));
    const canSchool = () => canDecide() && canCosts() && ui.can('sis:finance:post');
    const usd = minor => new Intl.NumberFormat(undefined, { style: 'currency', currency: 'USD' }).format(minor / 100);
    function minor(value) {
        if (!/^(0|[1-9][0-9]{0,5})(?:\.[0-9]{1,2})?$/.test(value)) throw new Error(L.pell_cost_amount_error);
        const [whole, cents = ''] = value.split('.');
        return Number(whole) * 100 + Number(cents.padEnd(2, '0'));
    }
    function costDetails(c) {
        if (!c) return node('div');
        const result = c.result || c;
        return card(L.pell_cost_title, text(usd(result.annual_display_minor)), text(L.pell_cost_display),
            ...(c.result ? [text(`${L.pell_cost_calendar}: ${L[c.calendar]}`),
                text(`${L.pell_cost_year_hours}: ${c.year_hours_milli / 1000}`),
                text(`${L.pell_cost_period_hours}: ${c.period_hours_milli / 1000}`),
                text(`${L.pell_cost_year_weeks}: ${c.year_weeks}`), text(`${L.pell_cost_period_weeks}: ${c.period_weeks}`),
                ...Object.entries(c.costs).map(([key, minor]) => text(`${L.cost_components[key]}: ${usd(minor)}`)),
                text(`${L.pell_cost_source}: ${usd(result.source_total_minor)}`),
                text(`${L.pell_cost_method}: ${L[c.method]}`),
                ...(result.groups ? Object.entries(result.groups).map(([basis, group]) =>
                    card(L[`pell_separate_${basis}`], text(group.components.map(key => L.cost_components[key]).join(', ')),
                        text(`${L.pell_cost_source}: ${usd(group.source_total_minor)}`),
                        text(`${L.pell_cost_multiplier}: ${group.multiplier_numerator}/${group.multiplier_denominator}`),
                        text(`${L.pell_cost_exact}: ${group.annual_numerator}/${group.annual_denominator}`)))
                    : [text(`${L.pell_cost_multiplier}: ${result.multiplier_numerator}/${result.multiplier_denominator}`)]),
                text(`${L.pell_cost_exact}: ${result.annual_numerator}/${result.annual_denominator}`),
                ...(c.less_half ? [lessHalfDetails(c)] : []),
                text(`${L.rule_edition}: ${c.edition}`), text(`${L.pell_cost_rules_on}: ${c.rules_reviewed_on}`),
                node('details', { class: 'mb-3' }, node('summary', {}, L.pell_cost_rules_sources),
                    ...(c.references || []).map(url => node('p', { class: 'text-break' }, node('a', { href: url, target: '_blank', rel: 'noopener noreferrer' }, url)))),
                text(`${L.pell_cost_reference}: ${c.reference}`)] : []));
    }
    function separateCostEditor(parent, saved, values, rules) {
        if (!rules.methods.includes('separate_hours_weeks')) return () => {};
        const panel = node('fieldset', { class: 'border rounded p-3 mb-3', style: 'min-width: 0' });
        panel.append(node('legend', { class: 'float-none w-auto h6 px-1 text-break' }, L.separate_hours_weeks),
            text(L.pell_separate_help), text(L.pell_separate_components));
        parent.append(panel);
        values.pell_separate_licensing = select(panel, L.pell_separate_licensing,
            ['hours', 'weeks'].map(value => ({ value, label: L[`pell_separate_${value}`] })), saved?.licensing_basis || '');
        values.pell_separate_qualified = checkbox(panel, L.pell_separate_qualified);
        values.pell_separate_qualified.required = true;
        const refresh = () => {
            panel.hidden = !values.include_pell.checked || !values.include_pell_costs.checked ||
                values.pell_cost_method.value !== 'separate_hours_weeks';
            values.pell_separate_qualified.disabled = panel.hidden;
            values.pell_separate_licensing.disabled = panel.hidden || !Number(values.pell_cost_licensing.value);
            values.pell_separate_licensing.required = !values.pell_separate_licensing.disabled;
        };
        for (const control of [values.pell_cost_method, values.pell_cost_scope, values.pell_cost_calendar, values.pell_cost_reference,
            values.pell_separate_licensing, ...Object.keys(L.cost_components).map(key => values[`pell_cost_${key}`]),
            ...['year_hours', 'period_hours', 'year_weeks', 'period_weeks'].map(key => values[`pell_cost_${key}`])]) {
            const changed = () => { values.pell_separate_qualified.checked = false; refresh(); };
            control.addEventListener('input', changed); control.addEventListener('change', changed);
        }
        refresh();
        return refresh;
    }
    function semesterPeriods(thirds) {
        const whole = Math.floor(thirds / 3), fraction = ['', '⅓', '⅔'][thirds % 3];
        return `${whole || !fraction ? whole : ''}${whole && fraction ? ' ' : ''}${fraction}`;
    }
    function lessHalfDetails(cost) {
        const history = cost.less_half.history, result = cost.result.housing_food;
        if (!history) return card(L.pell_lth_title, text(L.pell_lth_excluded));
        return card(L.pell_lth_title,
            text(`${L.pell_lth_observed_on}: ${history.observed_on}`),
            text(`${L.pell_lth_total_equivalent}: ${semesterPeriods(result.total_after_thirds)} / 3`),
            text(`${L.pell_lth_consecutive_equivalent}: ${semesterPeriods(result.consecutive_after_thirds)} / 2`),
            text(`${L.pell_lth_known_prior}: ${semesterPeriods(result.known_prior_thirds)}`),
            text(`${L.pell_lth_future}: ${semesterPeriods(result.future_reserved_thirds)}`),
            text(`${L.pell_lth_reference}: ${history.reference}`),
            node('details', {}, node('summary', {}, L.pell_lth_sources),
                ...history.institution.map(source => text(`${source.starts_on} – ${source.ends_on} · ${L.version} ${source.version} · ${semesterPeriods(source.claimed_thirds)}`))));
    }
    function lessHalfEditor(section, saved, values, rules) {
        if (!rules.scopes.includes('ordinary_less_than_half_time')) return () => {};
        const panel = node('fieldset', { class: 'border rounded p-3 mb-3', style: 'min-width: 0' }), historyBox = node('div');
        section.append(panel);
        panel.append(node('legend', { class: 'float-none w-auto h6 text-break' }, L.pell_lth_title), text(L.pell_lth_help));
        values.pell_lth_include_living = checkbox(panel, L.pell_lth_include_living, Boolean(saved?.include_living));
        panel.append(historyBox);
        const history = saved?.history;
        const counts = thirds => {
            if (thirds == null) return ['', ''];
            for (let semesters = Math.floor(thirds / 3); semesters >= 0; --semesters) {
                if ((thirds - semesters * 3) % 2 === 0) return [String(semesters), String((thirds - semesters * 3) / 2)];
            }
            return ['', ''];
        };
        for (const kind of ['total', 'consecutive']) {
            const [semesters, quarters] = counts(history?.[`prior_${kind}_thirds`]);
            for (const [calendar, initial] of [['semesters', semesters], ['quarters', quarters]]) {
                const control = field(historyBox, L[`pell_lth_${kind}_${calendar}`], initial, 'text', 1);
                control.inputMode = 'numeric';
                control.pattern = calendar === 'semesters' ? (kind === 'total' ? '[0-3]' : '[0-2]')
                    : (kind === 'total' ? '[0-4]' : '[0-3]');
                values[`pell_lth_${kind}_${calendar}`] = control;
            }
        }
        values.pell_lth_observed_on = field(historyBox, L.pell_lth_observed_on, history?.observed_on || '', 'date');
        values.pell_lth_reference = field(historyBox, L.pell_lth_reference, history?.reference || '', 'text', 200);
        historyBox.append(text(L.pell_lth_history_help));
        values.pell_lth_qualified = checkbox(historyBox, L.pell_lth_qualified);
        values.pell_lth_qualified.required = true;
        const refresh = () => {
            panel.hidden = !values.include_pell.checked || !values.include_pell_costs.checked ||
                values.pell_cost_scope.value !== 'ordinary_less_than_half_time';
            historyBox.hidden = panel.hidden || !values.pell_lth_include_living.checked;
            for (const control of panel.querySelectorAll('input, select')) control.disabled = panel.hidden || (historyBox.contains(control) && historyBox.hidden);
        };
        for (const control of [values.pell_cost_scope, values.pell_cost_calendar, values.pell_lth_include_living,
            ...[...historyBox.querySelectorAll('input')].filter(control => control !== values.pell_lth_qualified)]) {
            const changed = () => { values.pell_lth_qualified.checked = false; refresh(); };
            control.addEventListener('input', changed); control.addEventListener('change', changed);
        }
        return refresh;
    }
    function scheduledSource(source) {
        if (!source) return alert(L.scheduled_missing, 'warning');
        return card(L.scheduled_source, text(`${L.scheduled_sai}: ${source.sai}`),
            ...Object.entries({ eligible: 'eligible', maximum: 'max_flag', minimum: 'min_flag', iasg: 'iasg', cfh: 'cfh', version: 'version' })
                .map(([key, label]) => text(`${L[`scheduled_${label}`]}: ${source.pell[key] || L.scheduled_blank}`)));
    }
    function scheduledDetails(c) {
        if (!c) return node('div');
        const r = c.result || c;
        return card(L.scheduled_title, text(usd(r.scheduled_display_minor)), text(L.scheduled_boundary),
            ...(c.result ? [text(L[`scheduled_${r.route}`]),
                text(`${L.scheduled_year_maximum}: ${usd(c.rules.maximum_minor)}`),
                text(`${L.scheduled_year_minimum}: ${usd(c.rules.minimum_minor)}`),
                text(`${L.rule_edition}: ${c.rules.edition}`), scheduledSource(c.source),
                ...(r.coa_limited ? [text(L.scheduled_coa_limited)] : [])] : []));
    }
    function termDetails(c) {
        if (!c) return node('div');
        const r = c.result || c;
        return card(L.pell_term_title, text(`${L.pell_term_annual}: ${usd(r.annual_display_minor)}`),
            text(`${L.pell_term_amount}: ${usd(r.term_display_minor)}`), text(L.pell_term_boundary),
            ...(c.result ? [text(`${L.pell_term_role}: ${L[`pell_term_${c.term_role}`]}`),
                text(`${L.pell_term_fall_spring_weeks}: ${c.fall_spring_weeks}`),
                text(`${L.pell_term_full_time}: ${c.full_time_credits_milli / 1000}`),
                text(`${L.pell_term_enrolled}: ${c.enrolled_credits_milli / 1000}`),
                text(`${L.pell_term_evidence_on}: ${c.evidence_on}`),
                text(`${L.pell_term_intensity}: ${r.intensity_percent}%`),
                text(`${L.pell_term_divisor}: ${r.term_divisor}`),
                text(`${L.pell_term_exact}: ${r.term_numerator}/${r.term_denominator}`),
                text(`${L.rule_edition}: ${c.rules.edition}`), text(`${L.pell_term_reference}: ${c.reference}`)] : []));
    }
    function termEditor(parent, saved, values) {
        const inclusion = node('div'), section = node('fieldset', { class: 'border rounded p-3 mb-3', style: 'min-width: 0' }), removal = node('div');
        parent.append(inclusion, section, removal);
        values.include_pell_term = checkbox(inclusion, L.include_pell_term, Boolean(saved));
        section.append(node('legend', { class: 'float-none w-auto h6 px-1 text-break' }, L.pell_term_title),
            text(L.pell_term_help), text(L.pell_term_boundary));
        values.pell_term_scope = select(section, L.pell_term_scope,
            [{ value: 'traditional_formula_one', label: L.traditional_formula_one }], saved?.scope || '');
        values.pell_term_role = select(section, L.pell_term_role,
            ['fall', 'winter', 'spring'].map(value => ({ value, label: L[`pell_term_${value}`] })), saved?.term_role || '');
        values.pell_term_fall_spring_weeks = field(section, L.pell_term_fall_spring_weeks, saved ? String(saved.fall_spring_weeks) : '', 'text', 2);
        values.pell_term_fall_spring_weeks.inputMode = 'numeric';
        values.pell_term_fall_spring_weeks.pattern = '[1-9][0-9]';
        for (const [key, stored] of [['full_time', 'full_time_credits_milli'], ['enrolled', 'enrolled_credits_milli']]) {
            const c = field(section, L[`pell_term_${key}`], saved ? String(saved[stored] / 1000) : '', 'text', 7);
            c.inputMode = 'decimal'; c.pattern = '(0|[1-9][0-9]{0,2})(\\.[0-9]{1,3})?';
            values[`pell_term_${key}`] = c;
        }
        values.pell_term_evidence_on = field(section, L.pell_term_evidence_on, saved?.evidence_on || '', 'date');
        values.pell_term_reference = field(section, L.pell_term_reference, saved?.reference || '', 'text', 200);
        values.pell_term_qualified = checkbox(section, L.pell_term_qualified); values.pell_term_qualified.required = true;
        values.remove_term_calculation = checkbox(removal, L.remove_term_calculation);
        return active => {
            inclusion.hidden = !active; values.include_pell_term.disabled = !active;
            section.hidden = !active || !values.include_pell_term.checked;
            for (const control of section.querySelectorAll('input, select')) control.disabled = section.hidden;
            removal.hidden = !active || values.include_pell_term.checked || !saved;
            values.remove_term_calculation.disabled = removal.hidden;
            values.remove_term_calculation.required = !removal.hidden;
            if (active && values.include_pell_term.checked) values.remove_term_calculation.checked = false;
        };
    }
    function paymentDetails(c) {
        if (!c) return node('div');
        const r = c.result || c;
        return card(L.pell_payment_title, text(`${L.pell_payment_amount}: ${usd(r.additional_minor)}`),
            text(L.pell_payment_boundary), ...(c.result ? [
                text(`${L.pell_payment_annual_limit}: ${c.annual_limit_percent}%`),
                text(`${L.pell_payment_annual_used}: ${(c.annual_used_units / 10000000).toFixed(7)}`),
                text(`${L.pell_payment_rounding}: ${L[`pell_payment_${c.rounding}`]}`),
                text(`${L.pell_payment_previous_periods}: ${r.prior_periods ?? c.previous_periods}`),
                text(`${L.pell_payment_previous_paid}: ${usd(r.prior_observed_minor ?? c.previous_paid_minor)}`),
                text(`${L.pell_payment_current_paid}: ${usd(c.current_paid_minor)}`),
                ...['prior_target', 'cumulative_target', 'rounded_term'].map(key => text(`${L[`pell_payment_${key}`]}: ${usd(r[`${key}_minor`])}`)),
                text(`${L.pell_payment_binding}: ${r.binding.map(key => L[`pell_payment_bind_${key}`]).join(', ')}`),
                text(`${L.pell_payment_reference}: ${c.reference}`), text(`${L.pell_payment_policy_reference}: ${c.policy_reference}`),
                text(`${L.rule_edition}: ${c.rules.edition}`),
                ...(c.prior_reviews ? [text(`${L.pell_prior_chain}: ${r.rounding_chain_periods}`),
                    text(`${L.pell_prior_resets}: ${r.rounding_resets}`),
                    card(L.pell_prior_title, ...c.prior_reviews.map(source => text(`${source.period.code} · ${L.version} ${source.version} · ${usd(source.paid_minor)} · ${source.reference}`)))] : []),
                node('details', { class: 'mb-3' }, node('summary', {}, L.pell_payment_exact),
                    ...['annual', 'lifetime', 'sequence'].map(key => text(`${L[`pell_payment_exact_${key}`]}: ${r[`${key}_remaining_numerator`]}/${r[`${key}_remaining_denominator`]}`)))
            ] : []));
    }
    function priorEditor(parent, saved, options) {
        const panel = node('div'), status = node('p', { role: 'status', class: 'mb-2' }), rowsBox = node('div');
        parent.append(panel); panel.append(text(L.pell_prior_help));
        const candidates = new Map(), rows = [];
        const key = source => `${source.id}.${source.version}`;
        const describe = source => `${source.period.code} · ${source.period.starts_on} – ${source.period.ends_on} · ${L.version} ${source.version}`;
        for (const source of saved || []) candidates.set(key(source), { ...source, label: `${L.pell_prior_saved}: ${describe(source)}` });
        let active = false, after = null;
        const fillOptions = row => {
            const selected = row.selection.value;
            row.selection.replaceChildren(node('option', { value: '' }, L.choose),
                ...[...candidates.entries()].map(([value, source]) => node('option', { value, disabled: Boolean(source.noAward) }, source.label)));
            row.selection.value = selected;
        };
        const changed = () => panel.dispatchEvent(new Event('change', { bubbles: true }));
        const add = source => {
            if (rows.length >= 2) return;
            const group = node('fieldset', { class: 'border rounded p-2 mb-3', style: 'min-width: 0' });
            group.append(node('legend', { class: 'float-none w-auto h6 text-break' }, L.pell_prior_selection));
            rowsBox.append(group);
            const selection = select(group, L.pell_prior_selection, [], '');
            const paid = field(group, L.pell_prior_paid, source ? (source.paid_minor / 100).toFixed(2) : '', 'text', 9);
            paid.inputMode = 'decimal'; paid.pattern = '(0|[1-9][0-9]{0,5})(\\.[0-9]{1,2})?';
            const reference = field(group, L.pell_prior_reference, source?.reference || '', 'text', 200);
            const row = { group, selection, paid, reference }; rows.push(row); fillOptions(row);
            if (source) selection.value = key(source);
            group.append(button(L.pell_prior_remove, () => {
                const index = rows.indexOf(row); rows.splice(index, 1); group.remove(); refresh(active); changed();
                (rows[index]?.selection || rows[index - 1]?.selection || none).focus();
            }, 'trash'));
            refresh(active); return row;
        };
        const load = button(L.pell_prior_load, async () => {
            const result = await options.load(after);
            if (!panel.isConnected) return;
            let matched = 0;
            for (const item of result.items) {
                if (item.id === options.context.id || item.pursuit_id !== options.context.sources.pursuit.assignment_id ||
                    item.summary.period.ends_on >= options.context.period.starts_on) continue;
                const source = { id: item.id, version: item.version, period: item.summary.period };
                const noAward = item.summary.pell_calculation_outcome === 'no_award';
                candidates.set(key(source), { ...source, noAward, label: `${describe(source)}${noAward ? ` · ${L.pell_no_award}` : ''}` }); ++matched;
            }
            for (const row of rows) fillOptions(row);
            after = result.next_after;
            status.textContent = matched ? '' : L.pell_prior_empty;
            load.textContent = after ? L.pell_prior_more : L.pell_prior_load;
            refresh(active);
        }, 'arrow-clockwise');
        const addButton = button(L.pell_prior_add, () => { const row = add(); none.checked = false; changed(); row?.selection.focus(); }, 'plus-circle');
        panel.append(load, status, rowsBox, addButton);
        const none = checkbox(panel, L.pell_prior_none);
        const refresh = enabled => {
            active = enabled; panel.hidden = !enabled;
            for (const control of panel.querySelectorAll('input, select, button')) control.disabled = !enabled;
            addButton.disabled = !enabled || rows.length >= 2 || candidates.size === 0;
            none.disabled = !enabled || rows.length > 0; none.required = rows.length === 0;
        };
        for (const source of saved || []) add(source);
        options.read = () => rows.map(row => {
            const source = candidates.get(row.selection.value);
            return { id: source.id, version: source.version, paid_minor: minor(row.paid.value), reference: row.reference.value };
        });
        refresh(false);
        return refresh;
    }
    function paymentEditor(parent, saved, values, priorOptions) {
        const inclusion = node('div'), section = node('fieldset', { class: 'border rounded p-3 mb-3', style: 'min-width: 0' }), removal = node('div');
        parent.append(inclusion, section, removal);
        values.include_pell_payment = checkbox(inclusion, L.include_pell_payment, Boolean(saved));
        section.append(node('legend', { class: 'float-none w-auto h6 px-1 text-break' }, L.pell_payment_title),
            text(L.pell_payment_help), text(L.pell_payment_boundary));
        values.pell_payment_scope = select(section, L.pell_payment_scope,
            ['settled_constant_formula_one', 'reviewed_formula_one_terms'].map(value => ({ value, label: L[value] })), saved?.scope || '');
        values.pell_payment_annual_limit = select(section, L.pell_payment_annual_limit,
            [100, 150].map(value => ({ value: String(value), label: L[`pell_payment_limit_${value}`] })), saved ? String(saved.annual_limit_percent) : '');
        values.pell_payment_annual_used = field(section, L.pell_payment_annual_used, saved ? (saved.annual_used_units / 10000000).toFixed(7) : '', 'text', 11);
        values.pell_payment_annual_used.inputMode = 'decimal';
        values.pell_payment_annual_used.pattern = '(0|[1-9][0-9]{0,2})(\\.[0-9]{1,7})?';
        values.pell_payment_year_round_qualified = checkbox(section, L.pell_payment_year_round_qualified);
        values.pell_payment_rounding = select(section, L.pell_payment_rounding,
            ['cents', 'whole_dollars'].map(value => ({ value, label: L[`pell_payment_${value}`] })), saved?.rounding || '');
        values.pell_payment_previous_periods = field(section, L.pell_payment_previous_periods, saved?.previous_periods == null ? '' : String(saved.previous_periods), 'text', 1);
        values.pell_payment_previous_periods.inputMode = 'numeric'; values.pell_payment_previous_periods.pattern = '[0-2]';
        for (const key of ['previous_paid', 'current_paid']) {
            const control = field(section, L[`pell_payment_${key}`], saved?.[`${key}_minor`] == null ? '' : (saved[`${key}_minor`] / 100).toFixed(2), 'text', 9);
            control.inputMode = 'decimal'; control.pattern = '(0|[1-9][0-9]{0,5})(\\.[0-9]{1,2})?';
            values[`pell_payment_${key}`] = control;
        }
        for (const key of ['reference', 'policy_reference']) values[`pell_payment_${key}`] = field(section, L[`pell_payment_${key}`], saved?.[key] || '', 'text', 200);
        const restorePrior = priorEditor(section, saved?.prior_reviews, priorOptions);
        values.pell_payment_qualified = checkbox(section, L.pell_payment_qualified); values.pell_payment_qualified.required = true;
        values.remove_payment_review = checkbox(removal, L.remove_payment_review);
        return active => {
            inclusion.hidden = !active; values.include_pell_payment.disabled = !active;
            section.hidden = !active || !values.include_pell_payment.checked;
            for (const control of section.querySelectorAll('input, select')) control.disabled = section.hidden;
            const yearRound = values.pell_payment_annual_limit.value === '150';
            values.pell_payment_year_round_qualified.required = yearRound;
            values.pell_payment_year_round_qualified.disabled = section.hidden || !yearRound;
            if (!yearRound) values.pell_payment_year_round_qualified.checked = false;
            const linked = values.pell_payment_scope.value === 'reviewed_formula_one_terms';
            for (const control of [values.pell_payment_previous_periods, values.pell_payment_previous_paid]) {
                control.disabled = section.hidden || linked; control.parentElement.hidden = linked;
            }
            restorePrior(!section.hidden && linked);
            removal.hidden = !active || values.include_pell_payment.checked || !saved;
            values.remove_payment_review.disabled = removal.hidden; values.remove_payment_review.required = !removal.hidden;
            if (active && values.include_pell_payment.checked) values.remove_payment_review.checked = false;
        };
    }
    function costEditor(parent, saved, values, savedScheduled, source, savedTerm, savedPayment, priorOptions, rules, allowAwards) {
        values.include_pell_costs = checkbox(parent, L.include_pell_costs, Boolean(saved));
        const section = node('fieldset', { class: 'border rounded p-3 mb-3', style: 'min-width: 0' }), removal = node('div');
        parent.append(section, removal);
        values.remove_pell_costs = checkbox(removal, L.remove_pell_costs);
        section.append(node('legend', { class: 'float-none w-auto h6 px-1' }, L.pell_cost_title), text(L.pell_cost_help), text(L.pell_cost_limits),
            text(`${L.rule_edition}: ${rules.edition}`), text(`${L.pell_cost_rules_on}: ${rules.rules_reviewed_on}`));
        values.pell_cost_scope = select(section, L.pell_cost_scope,
            rules.scopes.map(value => ({ value, label: L[value] })), saved?.scope || '');
        values.pell_cost_method = select(section, L.pell_cost_method,
            rules.methods.map(value => ({ value, label: L[value] })), saved?.method || 'total_lesser_fraction');
        values.pell_cost_calendar = select(section, L.pell_cost_calendar,
            ['semester', 'quarter'].map(value => ({ value, label: L[value] })), saved?.calendar || '');
        for (const key of ['year_hours', 'period_hours', 'year_weeks', 'period_weeks']) {
            const original = key.endsWith('hours') ? saved?.[`${key}_milli`] / 1000 : saved?.[key];
            const control = field(section, L[`pell_cost_${key}`], Number.isFinite(original) ? String(original) : '', 'text', 7);
            control.inputMode = key.endsWith('hours') ? 'decimal' : 'numeric';
            control.pattern = key.endsWith('hours') ? '(0|[1-9][0-9]{0,2})(\\.[0-9]{1,3})?' : '[1-9][0-9]{0,2}';
            values[`pell_cost_${key}`] = control;
        }
        section.append(node('p', { class: 'fw-semibold' }, L.pell_cost_source));
        for (const key of Object.keys(L.cost_components)) {
            const c = field(section, `${L.cost_components[key]} (USD)`, saved ? (saved.costs[key] / 100).toFixed(2) : '0.00', 'text', 9);
            c.inputMode = 'decimal'; c.pattern = '(0|[1-9][0-9]{0,5})(\\.[0-9]{1,2})?';
            values[`pell_cost_${key}`] = c;
        }
        const restoreLessHalf = lessHalfEditor(section, saved?.less_half, values, rules);
        values.pell_cost_reference = field(section, L.pell_cost_reference, saved?.reference || '', 'text', 200);
        const restoreSeparate = separateCostEditor(section, saved?.separate, values, rules);
        values.pell_cost_qualified = checkbox(section, L.pell_cost_qualified); values.pell_cost_qualified.required = true;
        let restoreAwards = () => {};
        if (allowAwards) {
            section.append(text(L.scheduled_remove_costs));
            values.include_scheduled = checkbox(section, L.include_scheduled, Boolean(savedScheduled));
            const scheduled = node('fieldset', { class: 'border rounded p-3 mb-3', style: 'min-width: 0' }), scheduledRemoval = node('div');
            section.append(scheduled, scheduledRemoval);
            scheduled.append(node('legend', { class: 'float-none w-auto h6 px-1 text-break' }, L.scheduled_title),
                text(L.scheduled_boundary), scheduledSource(source));
            values.scheduled_qualified = checkbox(scheduled, L.scheduled_qualified);
            values.scheduled_qualified.required = true;
            values.remove_scheduled = checkbox(scheduledRemoval, L.remove_scheduled);
            section.append(text(L.pell_term_remove_scheduled));
            const restoreTerm = termEditor(section, savedTerm, values);
            section.append(text(L.pell_payment_remove_term));
            const restorePayment = paymentEditor(section, savedPayment, values, priorOptions);
            restoreAwards = active => {
                scheduled.hidden = !active || !values.include_scheduled.checked;
                for (const control of scheduled.querySelectorAll('input')) control.disabled = scheduled.hidden;
                scheduledRemoval.hidden = !active || values.include_scheduled.checked || !savedScheduled;
                values.remove_scheduled.required = !scheduledRemoval.hidden;
                if (active && values.include_scheduled.checked) values.remove_scheduled.checked = false;
                restoreTerm(active && values.include_scheduled.checked);
                restorePayment(active && values.include_scheduled.checked && values.include_pell_term.checked);
            };
            for (const control of [values.pell_payment_scope, values.pell_payment_annual_limit,
                values.include_pell_payment, values.include_pell_term, values.include_scheduled]) {
                control.addEventListener('change', () => refresh());
            }
        } else section.append(alert(L.calculations_pending));
        const refresh = () => {
            const active = values.include_pell.checked && values.include_pell_costs.checked;
            section.hidden = !active;
            removal.hidden = !values.include_pell.checked || active || !saved;
            values.remove_pell_costs.required = !removal.hidden;
            if (active) values.remove_pell_costs.checked = false;
            for (const control of section.querySelectorAll('input, select')) control.disabled = !active;
            restoreAwards(active);
            restoreLessHalf();
            restoreSeparate();
        };
        values.include_pell_costs.addEventListener('change', refresh); refresh();
        return refresh;
    }
    function percentage(value) { return value == null ? L.unknown : (value / 1000).toFixed(3); }
    async function list(student, back, after = null) {
        const body = open(back, ui.staff ? L.back_record : L.back_progress);
        const query = new URLSearchParams({ student_id: student });
        if (after) query.set('after', after);
        const r = await call(body, `?${query}`);
        if (!body.isConnected) return;
        const again = () => list(student, back, after);
        if (canDecide()) body.append(button(L.new, () => setup(student, again, null, r.years), 'plus-circle'));
        if (canDecide() && canCosts() && r.calculation_years.length) body.append(button(L.year_recalculation,
            () => yearSetup(student, again, r.calculation_years), 'calendar-check'));
        // Pell overpayment and award views exist only while the institution has Pell enabled.
        if (ui.pell === true && r.calculation_years.length && (!ui.staff || ['sis:aid:costs:read', 'sis:finance:read'].every(p => ui.can(p)))) body.append(button(L.ov_title,
            () => ovSetup(student, again, r.calculation_years), 'journal-text'));
        if (ui.pell === true && (!ui.staff || ['sis:aid:read', 'sis:aid:costs:read', 'sis:finance:read'].every(p => ui.can(p)))) {
            body.append(button(L.pa_title, () => awardSetup(student, again), 'wallet2'));
        }
        if (!r.items.length) body.append(text(L.empty));
        for (const item of r.items) body.append(summary(item.summary), button(L.view, () => show(item.id, student, again), 'eye'));
        if (r.next_after) body.append(button(L.next, () => list(student, back, r.next_after), 'chevron-right'));
    }
    async function show(id, student, back, version = null, before = null) {
        const body = open(back);
        const query = new URLSearchParams();
        if (version) query.set('version', version);
        if (before) query.set('before', before);
        const r = await call(body, `${encodeURIComponent(id)}/?${query}`);
        if (!body.isConnected) return;
        const again = () => show(id, student, back);
        const latest = r.version === r.selected_version;
        body.append(summary(r.summary), costDetails(r.pell_cost), scheduledDetails(r.pell_scheduled), termDetails(r.pell_term), paymentDetails(r.pell_payment));
        if (r.cost_restricted) body.append(alert(L.pell_cost_restricted));
        if (!latest) body.append(alert(L.historical), button(L.back_current, again, 'arrow-left'));
        else body.append(alert(r.summary.pell_recalculated_on ? L.recalculation_saved : r.sources_current ? L.current : L.changed, r.sources_current ? 'success' : 'warning'));
        if (ui.staff) {
            body.append(schoolDetails(r.definition.pell_review?.institutional_correction), reconciliationDetails(r.definition.pell_review?.payment_reconciliation), recalculationDetails(r.definition.pell_review?.recalculation), evidence(r.definition), findings(r.definition), costDetails(r.definition.pell_review?.cost_review), scheduledDetails(r.definition.pell_review?.scheduled_review), termDetails(r.definition.pell_review?.term_review), paymentDetails(r.definition.pell_review?.payment_review), card(L.reason, text(r.reason)));
            if (r.pell_blockers?.length) body.append(card(L.pell_follow_up, ...r.pell_blockers.map(k => text(L.pell_checks[k]))));
            if (r.blockers.length) body.append(card(L.blockers, ...r.blockers.map(k => text(L[`block_${k}`] || L.checks[k]))));
            if (latest && canDecide() && !r.cost_restricted && (!r.definition.pell_review?.institutional_correction || canSchool()) && (!r.definition.pell_review?.cost_review || canCosts())) {
                body.append(button(L.revise, () => setup(student, again, r, [r.definition.year]), 'pencil-square'));
                if (!r.summary.voided && r.summary.outcome === 'clear' && r.definition.pell_review?.outcome === 'clear' && r.definition.pell_review?.term_review && canCosts()) {
                    body.append(button(L.recalculate_pell, () => edit(student, again, r, null, false, true), 'calculator'));
                }
                if (!r.summary.voided && r.summary.pell_calculation_outcome === 'no_award' && canCosts()) body.append(button(L.rec_start, () => reconcileEditor(id, student, again), 'journal-check'));
                if (!r.summary.voided && canSchool() && r.definition.pell_review?.payment_reconciliation?.result.gross_minor > 0) body.append(button(L.school_start, () => schoolEditor(id, student, again), 'clipboard-check'));
                if (!r.summary.voided && canSchool() && r.definition.pell_review?.institutional_correction) body.append(button(L.school_withdraw, () => schoolEditor(id, student, again, r), 'x-circle'));
                if (!r.summary.voided) body.append(button(L.void, () => edit(student, again, r, null, true), 'x-circle'));
            }
        }
        const history = node('section', { class: 'card card-body bg-white border' }, node('h3', { class: 'h6' }, L.history));
        for (const h of r.history) history.append(button(`${L.history_version} ${h.version} · ${h.recorded_at}`,
            () => show(id, student, back, h.version), 'clock-history'));
        if (r.next_before) history.append(button(L.next, () => show(id, student, back, version, r.next_before), 'chevron-right'));
        body.append(history);
    }
    function field(parent, label, value = '', type = 'text', max = 1000) {
        const id = `eligibility-${++sequence}`;
        const control = node(type === 'textarea' ? 'textarea' : 'input', { id, value, required: true,
            class: 'form-control', ...(type === 'textarea' ? { rows: 3 } : { type }), maxLength: max });
        parent.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label text-break' }, label), control));
        return control;
    }
    function select(parent, label, items, value = '') {
        const id = `eligibility-${++sequence}`, control = node('select', { id, class: 'form-select', required: true });
        control.append(node('option', { value: '' }, L.choose), ...items.map(item => node('option', { value: item.value }, item.label)));
        control.value = value;
        parent.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label text-break' }, label), control));
        return control;
    }
    const awardBase = `${ui.staff ? '/sis' : '/portal/api'}/pell-awards/`;
    const awardCall = (body, path, method = 'GET', data) => call(body, path, method, data, awardBase);
    function openAward(back) {
        const body = ui.open(L.pa_title);
        body.append(button(L.back_list, back, 'arrow-left'), alert(L.pa_help));
        return body;
    }
    function awardSummary(d) {
        if (!d) return alert(L.pa_empty);
        return card(L.pa_title, text(L[`pa_${d.status}`]), text(`${L.year}: ${d.year}–${String(d.year + 1).slice(-2)}`),
            text(`${L.action_on}: ${d.action_on}`), text(`${L.pa_reserved}: ${usd(d.reserved_minor)}`),
            ...(d.paid_minor > 0 ? [text(`${L.pa_paid}: ${usd(d.paid_minor)}`)] : []),
            ...(d.revision_target_minor != null ? [text(`${L.pa_revision_target}: ${usd(d.revision_target_minor)}`),
                text(`${L.pa_revision_effective}: ${d.revision_effective_on}`)] : []),
            ...(d.allocation_approved_minor != null ? [text(`${L.pa_allocation_approved}: ${usd(d.allocation_approved_minor)}`),
                text(`${L.pa_allocation_effective}: ${d.allocation_effective_on}`),
                ...(d.allocation_periods || []).map(p => text(`${L.pa_allocation_period}: ${p.starts_on} – ${p.ends_on} · ${usd(p.approved_minor)}`))] : []),
            ...d.periods.map(p => text(`${d.revision_target_minor != null ? `${L.pa_retained_period}: ` : ''}${p.starts_on} – ${p.ends_on} · ${usd(p.authorized_minor)}`)));
    }
    async function awardSetup(student, back) {
        const body = openAward(back), form = node('form'); body.append(form);
        const year = select(form, L.year, [{ value: '2026', label: '2026–27' }], '2026');
        const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.pa_load); form.append(submit);
        form.addEventListener('submit', event => { event.preventDefault(); if (form.reportValidity()) task(() => awardView(student, Number(year.value), back), submit); });
    }
    async function awardView(student, year, back, version = null, before = null) {
        const body = openAward(back), query = new URLSearchParams({ student_id: student, year });
        if (version) query.set('version', version);
        if (before) query.set('before', before);
        const r = await awardCall(body, `?${query}`);
        if (!body.isConnected) return;
        const again = () => awardView(student, year, back), latest = r.version === r.selected_version;
        body.append(awardSummary(r.summary), alert(L.pa_help));
        if (!latest) body.append(alert(L.historical), button(L.back_current, again, 'arrow-left'));
        else if (r.summary) body.append(alert(r.sources_current ? L.pa_current : L.pa_stale, r.sources_current ? 'info' : 'warning'));
        if (ui.staff && r.definition) body.append(card(L.pa_reference, text(r.definition.reference)),
            card(L.pa_school, text(r.definition.institution.attended_routing_id), text(r.definition.institution.participation_reference)));
        if (ui.staff && latest && r.federal_blocked) body.append(alert(L.pa_federal_blocked, 'warning'));
        if (ui.staff && latest && r.financial_blocked) body.append(alert(L.pa_paid_blocked, 'warning'));
        if (ui.staff && latest && ui.federalExchanges && ui.can('sis:aid:exchange:read')) {
            body.append(button(L.pa_exchange, () => ui.federalExchanges(student, year, again), 'file-earmark-lock'));
        }
        if (ui.staff && latest && ui.pellPosting && r.sources_current && r.summary?.reserved_minor > 0 && r.version < 64 &&
            ['sis:aid:disburse', 'sis:finance:post', 'sis:finance:ledger'].every(p => ui.can(p))) {
            body.append(button(L.pa_post, () => ui.pellPosting(student, year, again), 'cash-coin'));
        }
        if (ui.staff && latest && ui.pellPaidRevision && r.summary?.paid_minor > 0 && r.version < 64 &&
            ['sis:aid:award', 'sis:finance:post'].every(p => ui.can(p))) {
            body.append(button(L.pa_paid_revision, () => ui.pellPaidRevision(student, year, again), 'journal-check'));
        }
        if (ui.staff && latest && ui.pellPaidAllocation && r.summary?.revision_target_minor != null && r.version < 64 &&
            ['sis:aid:award', 'sis:finance:post'].every(p => ui.can(p))) {
            body.append(button(L.pa_paid_allocation, () => ui.pellPaidAllocation(student, year, again), 'journal-check'));
        }
        if (ui.staff && latest && ui.pellCash && r.summary?.paid_minor > 0 &&
            ['sis:aid:disburse', 'sis:finance:post', 'sis:finance:ledger'].every(p => ui.can(p))) {
            body.append(button(L.pa_cash, () => ui.pellCash(student, year, again), 'cash-stack'));
        }
        if (!ui.staff && latest && r.summary?.paid_minor > 0) {
            const cash = await call(body, `?${new URLSearchParams({ student_id: student, year })}`, 'GET', undefined, '/portal/api/pell-cash/');
            if (!body.isConnected) return;
            if (cash.version !== r.version) {
                body.append(alert(L.pa_cash_changed, 'warning'), button(L.pa_cash_reload, again, 'arrow-clockwise')); return;
            }
            if (cash.program_reduced_minor > 0) body.append(text(`${L.pa_cash_program_reduced}: ${usd(cash.program_reduced_minor)}`),
                text(`${L.pa_cash_program_net}: ${usd(cash.net_pell_minor)}`));
            body.append(card(L.pa_cash, text(L.pa_cash_help), ...cash.items.map(p => card(L[`pa_cash_${p.status}`],
                ...(p.is_reissue ? [text(L.pa_cash_reissue_record)] : []),
                text(usd(p.amount_minor)), text(`${L.pa_cash_issued_on}: ${p.issued_on}`),
                ...(p.received_on ? [text(`${L.pa_cash_received_on}: ${p.received_on}`)] : []),
                ...(p.voided_minor > 0 ? [text(`${L.pa_cash_voided}: ${usd(p.voided_minor)}`),
                    text(`${L.pa_cash_unclaimed_on}: ${p.unclaimed_on}`), text(`${L.pa_cash_voided_on}: ${p.voided_on}`)] : []),
                ...(p.restored_minor > 0 ? [text(`${L.pa_cash_restored}: ${usd(p.restored_minor)}`)] : []),
                ...(p.reissued_minor > 0 ? [text(`${L.pa_cash_reissued_amount}: ${usd(p.reissued_minor)}`)] : []),
                ...(p.program_returns || []).flatMap(a => [text(`${L.pa_cash_program_reduced}: ${usd(a.amount_minor)}`),
                    ...(a.cod_reconciled_on ? [text(`${L.pa_cash_cod_on}: ${a.cod_reconciled_on}`)] : []),
                    text(`${L.pa_cash_program_on}: ${a.on}`),
                    text(a.settled_on ? `${L.pa_cash_program_settled_on}: ${a.settled_on}` : L.pa_cash_program_unknown),
                    ...['current_attempt_minor', 'settled_minor', 'failed_unrecovered_minor', 'held_minor']
                        .map(key => text(`${L[`pa_bank_${key}`]}: ${usd(a.bank[key])}`)),
                    text(a.cod_reconciliation_current === true ? L.pa_cash_cod_current
                        : a.cod_reconciliation_current === false ? L.pa_cash_cod_stale : L.pa_cash_program_pending)])))));
        }
        if (ui.staff && latest && !r.federal_blocked && !r.financial_blocked && ui.can('sis:aid:award') && r.version < 64) {
            body.append(button(L.pa_authorize, async () => {
                const context = await awardCall(body, `context/?${new URLSearchParams({ student_id: student, year })}`);
                if (body.isConnected) {
                    if (context.institution_ready !== true) body.append(alert(L.pa_not_configured, 'warning'));
                    else awardEditor(student, year, again, context);
                }
            }, 'clipboard-check'));
            if (r.summary?.status === 'authorized') body.append(button(L.pa_cancel, () => awardEditor(student, year, again, r, true), 'x-circle'));
        }
        for (const h of r.history) body.append(awardSummary(h.summary),
            ...(ui.staff && h.reason ? [text(h.reason)] : []),
            button(`${L.view_version} ${h.version}`, () => awardView(student, year, back, h.version), 'clock-history'));
        if (r.next_before) body.append(button(L.next, () => awardView(student, year, back, version, r.next_before), 'chevron-right'));
    }
    function awardEditor(student, year, back, context, cancelled = false) {
        const body = openAward(back), form = node('form'); body.append(alert(cancelled ? L.pa_cancel_help : L.pa_authorize_help), form);
        const rows = [], values = {}, original = context.definition?.periods || [];
        if (!cancelled) {
            for (const item of context.items) {
                const section = node('fieldset', { class: 'border rounded p-3 mb-3' });
                section.append(node('legend', { class: 'float-none w-auto px-1 fs-6 text-break' }, `${item.summary.program.code} · ${item.summary.period.code}`));
                form.append(section);
                section.append(text(`${item.summary.period.starts_on} – ${item.summary.period.ends_on}`),
                    text(`${L.pa_ceiling}: ${item.additional_minor == null ? L.unknown : usd(item.additional_minor)}`));
                if (!item.eligible) { section.append(alert(L.pa_refresh, 'warning')); continue; }
                const saved = original.find(p => p.source.id === item.id), selected = checkbox(section, L.pa_include, Boolean(saved));
                const amount = field(section, L.pa_amount, ((saved?.amount_minor ?? item.additional_minor) / 100).toFixed(2), 'text', 12);
                amount.inputMode = 'decimal'; amount.disabled = !selected.checked;
                selected.addEventListener('change', () => { amount.disabled = !selected.checked; });
                rows.push({ item, selected, amount });
            }
            values.reference = field(form, L.pa_reference, context.definition?.reference || '', 'text', 200);
        } else form.append(awardSummary(context.summary));
        const reason = field(form, L.reason, '', 'textarea');
        for (const key of cancelled ? ['qualified'] : ['scope_qualified', 'funding_qualified', 'duplicate_qualified', 'qualified']) {
            values[key] = checkbox(form, cancelled ? L.pa_cancel_qualified : L[`pa_${key}`]); values[key].required = true;
        }
        const submit = node('button', { type: 'submit', class: 'btn btn-primary mb-3' }, L.pa_review); form.append(submit);
        const review = node('div', { 'aria-live': 'polite', tabIndex: -1 }); body.append(review);
        let generation = 0;
        const invalidate = event => {
            ++generation; review.replaceChildren();
            if (!Object.values(values).filter(c => c.type === 'checkbox').includes(event?.target)) {
                Object.values(values).filter(c => c.type === 'checkbox').forEach(c => { c.checked = false; });
            }
        };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const current = ++generation, draft = { student_id: student, year, version: context.version,
                    kind: cancelled ? 'cancel' : 'authorize', reason: reason.value };
                if (!cancelled) {
                    const periods = rows.filter(row => row.selected.checked).map(row => ({ id: row.item.id,
                        version: row.item.version, amount_minor: minor(row.amount.value) }));
                    if (!periods.length || periods.length > 6) throw new Error(L.pa_select_error);
                    draft.periods = JSON.stringify(periods);
                }
                for (const [key, control] of Object.entries(values)) draft[key] = control.type === 'checkbox' ? control.checked : control.value;
                review.replaceChildren(); const result = await awardCall(body, 'review/', 'POST', draft);
                if (!body.isConnected || generation !== current) return;
                const d = result.proposal.definition, payload = { ...draft, operation_id: result.operation_id, review_token: result.review_token };
                const freeze = disabled => { for (const control of form.elements) control.disabled = disabled; };
                const confirm = async () => {
                    if (current !== generation) return;
                    freeze(true);
                    try { await awardCall(body, 'confirm/', 'POST', payload); if (body.isConnected) await awardView(student, year, back); }
                    catch (error) {
                        if (body.isConnected && generation === current && ![401, 403].includes(error.status)) {
                            if (!error.status || error.status >= 500) review.replaceChildren(alert(L.uncertain, 'warning'),
                                button(L.retry, confirm, 'arrow-clockwise'), button(L.check_saved, () => awardView(student, year, back), 'eye'));
                            else { freeze(false); rows.forEach(row => { row.amount.disabled = !row.selected.checked; }); invalidate(); }
                        }
                        throw error;
                    }
                };
                review.replaceChildren(alert(L.confirm_help), awardSummary({ year: d.year, action_on: d.action_on,
                    status: d.cancelled ? 'cancelled' : 'authorized', reserved_minor: d.cancelled ? 0 : d.total_minor,
                    periods: d.periods.map(p => ({ starts_on: p.source.starts_on, ends_on: p.source.ends_on, authorized_minor: p.amount_minor })) }),
                    card(L.reason, text(draft.reason)), button(L.pa_confirm, confirm, 'check2-circle'),
                    button(L.revise_draft, () => { invalidate(); freeze(false); rows.forEach(row => { row.amount.disabled = !row.selected.checked; }); submit.focus(); }, 'pencil'));
                review.focus();
            }, submit);
        });
    }
    const ovBase = `${ui.staff ? '/sis' : '/portal/api'}/pell-overpayments/`;
    const ovCall = (body, path = '', method = 'GET', data) => call(body, path, method, data, ovBase);
    function ovSummary(s) {
        if (!s) return alert(L.ov_empty);
        return card(L[s.withdrawn ? 'ov_withdrawn' : `ov_${s.status}`], text(`${L.year}: ${s.year}–${String(s.year + 1).slice(-2)}`),
            text(`${L.reviewed_on}: ${s.reviewed_on}`), text(`${L.action_on}: ${s.action_on}`), text(L.ov_boundary));
    }
    function ovDetails(d) {
        if (!d) return node('div');
        return card(L.ov_title, text(L.ov_threshold), ...['original', 'returned', 'remaining'].map(key => text(`${L[`ov_${key}`]}: ${usd(d.result[`${key}_minor`])}`)),
            text(`${L.ov_review_amount}: ${usd(d.result.review_minor)}`), text(`${L.ov_reference}: ${d.reference}`),
            text(`${L.rule_edition}: ${d.rules.edition}`),
            ...d.sources.members.map(m => card(`${m.program.code} · ${m.period.code}`,
                text(`${m.period.starts_on} – ${m.period.ends_on}`), text(`${L.version}: ${m.version}`),
                text(`${L.rec_gross}: ${usd(m.observations.filter(e => e.kind === 'payment').reduce((n, e) => n + e.amount_minor, 0))}`))));
    }
    async function ovSetup(student, back, years) {
        const body = open(back), form = node('form'); body.append(alert(L.ov_help), alert(L.ov_boundary), form);
        const year = select(form, L.year, years.map(y => ({ value: String(y), label: `${y}–${String(y + 1).slice(-2)}` })), String(years[0]));
        const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.ov_load); form.append(submit);
        form.addEventListener('submit', event => { event.preventDefault(); if (form.reportValidity()) task(() => ovView(student, Number(year.value), back), submit); });
    }
    async function ovView(student, year, back, version = null) {
        const body = open(back), query = new URLSearchParams({ student_id: student, year });
        if (version) query.set('version', version);
        const r = await ovCall(body, `?${query}`); if (!body.isConnected) return;
        const again = () => ovView(student, year, back), latest = r.version === r.selected_version;
        body.append(ovSummary(r.summary), alert(L.ov_boundary));
        if (!latest) body.append(alert(L.historical), button(L.back_current, again, 'arrow-left'));
        else if (r.summary) body.append(alert(r.sources_current ? L.ov_current : L.ov_stale, r.sources_current ? 'info' : 'warning'));
        if (ui.staff) {
            body.append(ovDetails(r.definition));
            if (r.reason) body.append(card(L.reason, text(r.reason)));
            if (latest && canSchool()) {
                body.append(button(L.ov_new, async () => {
                    const context = await ovCall(body, `context/?${new URLSearchParams({ student_id: student, year })}`);
                    if (body.isConnected) await ovEditor(student, year, again, context);
                }, 'clipboard-check'));
                if (r.summary && !r.summary.withdrawn) body.append(button(L.ov_withdraw, () => ovEditor(student, year, again, r, true), 'x-circle'));
            }
            if (r.definition) for (const member of r.definition.sources.members) body.append(button(`${L.year_open_case} · ${member.period.code}`,
                () => show(member.id, student, again, member.version), 'eye'));
        }
        const procedure = async (kind, notice = null, objection = null) => {
            const context = await ovCall(body, `procedures/context/?${new URLSearchParams({ student_id: student, year })}`);
            if (body.isConnected) await ovEditor(student, year, again, context, false, { kind,
                fixed: { id: context.action_id, ...(notice ? { notice_id: notice.id } : {}),
                    ...(objection ? { objection_id: objection.id } : {}) } });
        };
        if (latest && canSchool() && r.summary && !r.summary.withdrawn && r.summary.status === 'repayment_review' && r.sources_current) {
            body.append(button(L.on_notice, () => procedure('notice'), 'envelope'));
            body.append(button(L.rp_repayment_plan, () => repayment('repayment_plan'), 'calendar-check'));
        }
        async function repayment(kind, fixed = {}) {
            const context = await ovCall(body, `procedures/context/?${new URLSearchParams({ student_id: student, year })}`);
            if (body.isConnected) await ovEditor(student, year, again, context, false,
                { kind, repayment: true, fixed: { id: context.action_id, ...fixed } });
        }
        body.append(ovNotices(r, latest && canSchool() ? procedure : null));
        body.append(ovRepayments(r, latest && canSchool() ? repayment : null));
        if (r.history.length) body.append(card(L.history, ...r.history.map(h => button(`${L.history_version} ${h.version} · ${h.recorded_at}`,
            () => ovView(student, year, back, h.version), 'clock-history'))));
    }
    function ovNotices(view, procedure = null) {
        const notices = view.notices || [];
        if (!notices.length) return node('div');
        return card(L.on_title, text(L.on_boundary), ...notices.map((notice, i) => {
            const actual = view.definition?.notices?.[i];
            const block = card(`${L.on_notice_number} ${i + 1}`, text(L[notice.voided ? 'on_voided' : 'on_sent']),
                text(L[notice.assessment_current ? 'on_basis_current' : 'on_basis_review']),
                text(`${L.on_sent_on}: ${notice.sent_on}`), text(`${L.on_channel}: ${L[`on_${notice.channel}`]}`),
                ...(!notice.deliveries.length ? [text(L.on_unknown)] : []),
                ...notice.deliveries.map(d => text(`${d.on} · ${L[`on_${d.outcome}`]}`)),
                ...notice.objections.map((o, j) => card(`${L.on_objection_number} ${j + 1}`, text(`${L.on_received_on}: ${o.received_on}`),
                    text(L[`on_${o.outcome}`]), ...(o.considered_on ? [text(`${L.on_considered_on}: ${o.considered_on}`)] : []))));
            if (actual) {
                block.append(text(`${L.on_amount}: ${usd(actual.amount_minor)}`), text(`${L.on_reference}: ${actual.reference}`),
                    text(`${L.on_dispatch_reference}: ${actual.dispatch_reference}`), text(`${L.version}: ${actual.basis.version}`),
                    ...actual.actions.map(a => card(L[`on_${a.kind}`], text(`${L.on_on}: ${a.on}`), text(`${L.on_reference}: ${a.reference}`),
                        ...(a.outcome ? [text(L[`on_${a.outcome}`])] : []))));
                if (procedure) {
                    for (const kind of ['delivery', 'objection']) block.append(button(L[`on_${kind}`], () => procedure(kind, actual)));
                    for (const [j, objection] of actual.actions.filter(a => a.kind === 'objection').entries()) {
                        block.append(button(`${L.on_consider} · ${L.on_objection_number} ${j + 1}`, () => procedure('consider', actual, objection)));
                    }
                    if (!notice.voided) block.append(button(L.on_void_notice, () => procedure('void_notice', actual), 'x-circle'));
                }
            }
            return block;
        }));
    }
    function ovProcedureFields(form, kind) {
        const values = { on: field(form, L.on_on, '', 'date'), reference: field(form, L.on_reference, '', 'text', 200) };
        if (kind === 'notice') {
            values.channel = select(form, L.on_channel, ['paper', 'electronic'].map(v => ({ value: v, label: L[`on_${v}`] })), '');
            values.dispatch_reference = field(form, L.on_dispatch_reference, '', 'text', 200);
            values.content_qualified = checkbox(form, L.on_content_qualified);
        }
        if (['delivery', 'consider'].includes(kind)) {
            values.outcome = select(form, L[`on_${kind}_outcome`], (kind === 'delivery' ? ['delivered', 'failed', 'unknown'] : ['warranted', 'unwarranted'])
                .map(v => ({ value: v, label: L[`on_${v}`] })), '');
        }
        if (kind === 'consider') values.information_qualified = checkbox(form, L.on_information_qualified);
        values.qualified = checkbox(form, L.on_qualified);
        for (const control of Object.values(values)) control.required = true;
        return values;
    }
    function ovRepayments(view, action = null) {
        const summaries = view.repayments || [];
        if (!summaries.length) return node('div');
        const records = view.definition?.repayments?.filter(r => r.kind === 'repayment_plan') || [];
        return card(L.rp_title, text(L.rp_help), ...summaries.map((summary, i) => {
            const plan = records[i], state = plan ? view.repayment_state?.plans?.[plan.id] : null;
            const block = card(`${L.rp_title} · ${i + 1}`, text(L[summary.voided ? 'rp_voided' : `rp_${summary.status}`]),
                text(`${L.on_on}: ${summary.agreed_on}`), text(`${L.rp_resolve_by}: ${summary.resolve_by}`),
                ...(summary.reviewed_on ? [text(`${L.on_considered_on}: ${summary.reviewed_on}`)] : []),
                ...summary.receipts.map(receipt => text(`${receipt.on} · ${L[receipt.voided ? 'rp_voided' : 'rp_receipt']}`)));
            if (plan && state) {
                block.append(text(`${L.rp_principal_minor}: ${usd(plan.principal_minor)}`),
                    text(`${L.rp_received}: ${usd(state.received_minor)}`), text(`${L.rp_resolution_start}: ${plan.resolution_start}`),
                    text(`${L.on_reference}: ${plan.reference}`),
                    card(L.rp_schedule, ...plan.schedule.map(row => text(`${row.due_on} · ${usd(row.amount_minor)}`))),
                    ...view.definition.repayments.filter(row => row.plan_id === plan.id).map(row =>
                        card(L[`rp_${row.kind}`], text(`${L.on_on}: ${row.on}`), text(`${L.on_reference}: ${row.reference}`),
                            ...(row.source_reference ? [text(`${L.rp_source_reference}: ${row.source_reference}`), text(`${L.rp_amount_minor}: ${usd(row.amount_minor)}`)] : []),
                            ...(row.outcome ? [text(L[`rp_${row.outcome}`])] : []))));
                if (action) {
                    for (const kind of ['repayment_receipt', 'repayment_review']) block.append(button(L[`rp_${kind}`], () => action(kind, { plan_id: plan.id })));
                    if (!summary.voided) block.append(button(L.rp_void_pell_plan, () => action('void_pell_plan', { plan_id: plan.id }), 'x-circle'));
                    for (const [id, receipt] of Object.entries(view.repayment_state.receipts)) {
                        if (receipt.definition.plan_id === plan.id && !receipt.voided) block.append(button(`${L.rp_void_pell_receipt} · ${receipt.definition.on}`,
                            () => action('void_pell_receipt', { receipt_id: id }), 'x-circle'));
                    }
                }
            }
            return block;
        }));
    }
    function repaymentMinor(value) {
        if (!/^(0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/.test(value)) throw new Error(L.pell_cost_amount_error);
        const [whole, fraction = ''] = value.split('.');
        return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
    }
    function ovRepaymentFields(form, kind, context, fixed) {
        const values = { on: field(form, L.on_on, '', 'date'), reference: field(form, L.on_reference, '', 'text', 200) };
        const amount = label => { const c = field(form, label, '', 'text', 12); c.inputMode = 'decimal'; c.dataset.repaymentMinor = '1'; return c; };
        if (kind === 'repayment_plan') {
            values.principal_minor = amount(L.rp_principal_minor);
            values.resolution_start = field(form, L.rp_resolution_start, '', 'date');
            values.resolve_by = field(form, L.rp_resolve_by, '', 'date');
            const list = node('fieldset', { class: 'border rounded p-3 mb-3', style: 'min-width: 0' });
            list.append(node('legend', { class: 'float-none w-auto h6 px-1 text-break' }, L.rp_schedule)); form.append(list);
            const rows = [];
            const addRow = () => {
                if (rows.length >= 24) return;
                const row = node('div', { class: 'border-bottom mb-3' }); list.append(row);
                const date = field(row, L.rp_due_on, '', 'date'), cash = field(row, L.rp_installment_amount, '', 'text', 12);
                cash.inputMode = 'decimal'; date.required = cash.required = true;
                const item = { row, date, cash }; rows.push(item);
                row.append(button(L.rp_remove, () => {
                    if (rows.length <= 1) return;
                    rows.splice(rows.indexOf(item), 1); row.remove(); form.dispatchEvent(new Event('input', { bubbles: true }));
                }, 'dash-circle'));
                form.dispatchEvent(new Event('input', { bubbles: true }));
            };
            addRow(); form.append(button(L.rp_add, addRow, 'plus-circle'));
            values.schedule = { type: 'schedule', rows };
            for (const flag of ['scope_qualified', 'agreement_qualified', 'balance_qualified']) values[flag] = checkbox(form, L[`rp_${flag}`]);
        }
        if (kind === 'repayment_receipt') {
            values.amount_minor = amount(L.rp_amount_minor);
            values.source_reference = field(form, L.rp_source_reference, '', 'text', 200);
            values.cash_reference = field(form, L.rp_cash_reference, '', 'text', 200);
            values.settled_qualified = checkbox(form, L.rp_settled_qualified);
            const replacements = Object.entries(context.repayment_state?.receipts || {})
                .filter(([, r]) => r.voided && r.definition.plan_id === fixed.plan_id)
                .map(([id, r]) => ({ value: id, label: `${r.definition.on} · ${r.definition.source_reference}` }));
            values.replaces_id = select(form, L.rp_replaces_id, [{ value: 'new', label: L.rp_new_receipt }, ...replacements]);
        }
        if (kind === 'repayment_review') values.outcome = select(form, L.rp_outcome,
            ['performing', 'not_performing', 'ended'].map(value => ({ value, label: L[`rp_${value}`] })));
        values.qualified = checkbox(form, L.on_qualified);
        for (const control of Object.values(values)) if (control.type !== 'schedule') control.required = true;
        return values;
    }
    async function ovEditor(student, year, back, context, withdrawn = false, action = null) {
        const body = open(back), form = node('form'); body.append(alert(action ? L[`${action.repayment ? 'rp' : 'on'}_${action.kind}`] : withdrawn ? L.ov_withdraw_help : L.ov_help),
            alert(action?.repayment ? L.rp_help : action ? L.on_help : L.ov_boundary), form);
        const values = {};
        if (action) {
            form.append(ovDetails(context.definition), ovNotices(context), ovRepayments(context));
            Object.assign(values, action.repayment ? ovRepaymentFields(form, action.kind, context, action.fixed) : ovProcedureFields(form, action.kind));
        } else if (!withdrawn) {
            const preview = { sources: context.sources, result: context.result, reference: L.unknown,
                rules: context.rules };
            form.append(ovDetails(preview));
            values.reference = field(form, L.ov_reference, '', 'text', 200);
        }
        const reason = field(form, L.reason, '', 'textarea');
        for (const key of action ? [] : withdrawn ? ['qualified'] : ['complete_qualified', 'initial_qualified', 'responsibility_qualified', 'qualified']) {
            values[key] = checkbox(form, withdrawn ? L.ov_withdraw_qualified : L[`ov_${key}`]); values[key].required = true;
        }
        const submit = node('button', { type: 'submit', class: 'btn btn-primary mb-3' }, L.review); form.append(submit);
        const review = node('div', { 'aria-live': 'polite', tabIndex: -1 }); body.append(review);
        let generation = 0;
        const invalidate = event => {
            ++generation; review.replaceChildren();
            if (!Object.values(values).filter(c => c.type === 'checkbox').includes(event?.target)) {
                for (const control of Object.values(values)) if (control.type === 'checkbox') control.checked = false;
            }
        };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const current = ++generation, draft = { student_id: student, year, version: context.version,
                    kind: action?.kind || (withdrawn ? 'withdraw' : 'assess'), reason: reason.value, ...action?.fixed };
                for (const [key, control] of Object.entries(values)) draft[key] = control.type === 'schedule'
                    ? JSON.stringify(control.rows.map(row => ({ due_on: row.date.value, amount_minor: repaymentMinor(row.cash.value) })))
                    : control.type === 'checkbox' ? control.checked : control.dataset?.repaymentMinor ? repaymentMinor(control.value)
                    : key === 'replaces_id' && control.value === 'new' ? null : control.value;
                review.replaceChildren(); const r = await ovCall(body, 'review/', 'POST', draft);
                if (!body.isConnected || generation !== current) return;
                const payload = { ...draft, operation_id: r.operation_id, review_token: r.review_token };
                const freeze = disabled => { for (const control of form.elements) control.disabled = disabled; };
                const confirm = async () => {
                    if (current !== generation) return;
                    freeze(true);
                    try { await ovCall(body, 'confirm/', 'POST', payload); if (body.isConnected) await ovView(student, year, back); }
                    catch (error) {
                        if (body.isConnected && generation === current && ![401, 403].includes(error.status)) {
                            if (!error.status || error.status >= 500) review.replaceChildren(alert(L.uncertain, 'warning'), button(L.retry, confirm, 'arrow-clockwise'),
                                button(L.check_saved, () => ovView(student, year, back), 'eye'));
                            else { freeze(false); invalidate(); }
                        }
                        throw error;
                    }
                };
                review.replaceChildren(alert(withdrawn ? L.ov_withdraw_help : L.confirm_help), ovSummary({ ...r.proposal.definition,
                    status: r.proposal.definition.result.status }), ovDetails(r.proposal.definition),
                    ...(action ? [card(L[`${action.repayment ? 'rp' : 'on'}_${action.kind}`], ...Object.entries(values)
                        .filter(([, c]) => !['checkbox', 'schedule'].includes(c.type)).map(([key, c]) =>
                            text(`${L[`${action.repayment ? 'rp' : 'on'}_${key}`] || L[`on_${key}`] || L.on_on}: ${key === 'channel' || key === 'outcome' ? L[`${action.repayment ? 'rp' : 'on'}_${c.value}`] : c.value}`)),
                        ...(action.repayment ? [ovRepayments({ definition: r.proposal.definition,
                            repayments: r.repayments || [], repayment_state: r.repayment_state })] : []))] : []),
                    card(L.reason, text(draft.reason)),
                    button(L.confirm, confirm, 'check2-circle'), button(L.revise_draft, () => { invalidate(); freeze(false); submit.focus(); }, 'pencil'));
                review.focus();
            }, submit);
        });
    }
    function schoolDetails(c) {
        if (!c) return node('div');
        return card(L.school_title, alert(L[`school_${c.result.status}`], c.result.status === 'action_required' ? 'warning' : 'info'),
            text(`${L.school_reviewed_on}: ${c.reviewed_on}`), text(L.rec_dated), text(L.school_boundary),
            text(`${L.school_discovered_on}: ${c.discovered_on}`), text(`${L.school_reference}: ${c.reference}`),
            text(`${L.school_overpayment}: ${usd(c.result.overpayment_minor)}`),
            text(`${L.rec_returned}: ${usd(c.result.returned_minor)}`), text(`${L.school_remaining}: ${usd(c.result.remaining_minor)}`),
            ...(c.completed ? [text(`${L.school_completed_on}: ${c.completed_on}`),
                text(`${L.school_completion_reference}: ${c.completion_reference}`)] : []),
            text(`${L.rule_edition}: ${c.rules.edition}`));
    }
    async function schoolEditor(id, student, back, old = null) {
        const body = open(back), withdrawn = Boolean(old);
        const context = old || await call(body, `${encodeURIComponent(id)}/institutional-correction/context/`);
        if (!body.isConnected) return;
        const form = node('form'); body.append(summary(context.summary), alert(L.school_boundary), form);
        const values = {};
        if (withdrawn) form.append(alert(L.school_withdraw_help));
        else {
            form.append(alert(L.school_help), reconciliationDetails(context.definition.pell_review.payment_reconciliation));
            values.discovered_on = field(form, L.school_discovered_on, context.definition.pell_review.institutional_correction?.discovered_on || '', 'date');
            values.discovered_on.max = context.today;
            values.reference = field(form, L.school_reference, '', 'text', 200);
            values.stage = select(form, L.school_completed, [{ value: 'pending', label: L.school_pending_choice },
                { value: 'complete', label: L.school_complete_choice }]);
            values.completed_on = field(form, L.school_completed_on, '', 'date'); values.completed_on.max = context.today;
            values.completion_reference = field(form, L.school_completion_reference, '', 'text', 200);
            values.completion_qualified = checkbox(form, L.school_completion_qualified);
            values.error_qualified = checkbox(form, L.school_error_qualified); values.error_qualified.required = true;
        }
        const reason = field(form, L.reason, '', 'textarea');
        values.qualified = checkbox(form, withdrawn ? L.school_withdraw_qualified : L.school_qualified); values.qualified.required = true;
        const submit = node('button', { type: 'submit', class: 'btn btn-primary mb-3' }, L.review); form.append(submit);
        const review = node('div', { 'aria-live': 'polite', tabIndex: -1 }); body.append(review);
        const restore = () => {
            if (withdrawn) return;
            const complete = values.stage.value === 'complete';
            for (const key of ['completed_on', 'completion_reference', 'completion_qualified']) {
                const control = values[key]; control.disabled = !complete; control.required = complete;
                control.parentElement.hidden = !complete;
            }
        };
        let generation = 0;
        const invalidate = event => {
            ++generation; review.replaceChildren();
            if (![values.qualified, values.error_qualified, values.completion_qualified].includes(event?.target)) {
                for (const key of ['qualified', 'error_qualified', 'completion_qualified']) if (values[key]) values[key].checked = false;
            }
        };
        values.stage?.addEventListener('change', restore); restore();
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const current = ++generation, completed = values.stage?.value === 'complete';
                const draft = { id, version: context.version, student_id: student,
                    kind: withdrawn ? 'withdraw_pell_error' : 'review_pell_error', reason: reason.value, qualified: values.qualified.checked,
                    ...(withdrawn ? {} : { discovered_on: values.discovered_on.value, reference: values.reference.value,
                        error_qualified: values.error_qualified.checked, completed,
                        completed_on: completed ? values.completed_on.value : null,
                        completion_reference: completed ? values.completion_reference.value : null,
                        completion_qualified: completed && values.completion_qualified.checked }) };
                review.replaceChildren();
                const r = await call(body, 'review/', 'POST', draft);
                if (!body.isConnected || generation !== current) return;
                const payload = { ...draft, operation_id: r.operation_id, review_token: r.review_token };
                const freeze = disabled => { for (const control of form.elements) control.disabled = disabled; if (!disabled) restore(); };
                const confirm = async () => {
                    if (current !== generation) return;
                    freeze(true);
                    try {
                        const saved = await call(body, 'confirm/', 'POST', payload);
                        if (body.isConnected) await show(saved.id, student, back);
                    } catch (error) {
                        if (body.isConnected && current === generation && ![401, 403].includes(error.status)) {
                            if (!error.status || error.status >= 500) review.replaceChildren(alert(L.uncertain, 'warning'),
                                button(L.retry, confirm, 'arrow-clockwise'), button(L.check_saved, () => show(id, student, back), 'eye'));
                            else { freeze(false); invalidate(); }
                        }
                        throw error;
                    }
                };
                review.replaceChildren(alert(withdrawn ? L.school_withdraw_help : L.confirm_help),
                    schoolDetails(r.proposal.definition.pell_review?.institutional_correction), card(L.reason, text(draft.reason)),
                    button(L.confirm, confirm, 'check2-circle'), button(L.revise_draft, () => { invalidate(); freeze(false); submit.focus(); }, 'pencil'));
                review.focus();
            }, submit);
        });
    }
    function reconciliationDetails(c) {
        if (!c) return node('div');
        return card(L.rec_title, alert(L[`rec_${c.result.status}`], c.result.status === 'net_zero' ? 'info' : 'warning'),
            text(`${L.rec_reviewed_on}: ${c.reviewed_on}`), text(L.rec_dated), text(L.rec_boundary),
            text(`${L.rec_gross}: ${usd(c.result.gross_minor)}`), text(`${L.rec_returned}: ${usd(c.result.returned_minor)}`),
            text(`${L.rec_net}: ${usd(c.result.net_minor)}`), text(`${L.rec_reference}: ${c.reference}`),
            ...(c.pending_reference ? [text(`${L.rec_pending_reference}: ${c.pending_reference}`)] : []),
            ...c.entries.map((entry, i) => card(`${L.rec_observation} ${i + 1}`,
                text(L[`rec_${entry.kind}`]), text(entry.id), text(`${L.rec_date}: ${entry.occurred_on}`),
                text(`${L.rec_amount}: ${usd(entry.amount_minor)}`),
                ...(entry.parent_id ? [text(`${L.rec_parent}: ${entry.parent_id}`)] : []),
                ...['source_reference', 'evidence_reference', 'cod_reference'].map(key => text(`${L[`rec_${key}`]}: ${entry[key]}`)),
                ...(entry.replaces_id ? [text(`${L.rec_replaces}: ${entry.replaces_id}`)] : []),
                ...(entry.voided ? [text(`${L.rec_voided}: ${entry.voided_on}`), text(entry.void_reason)] : []))));
    }
    async function reconcileEditor(id, student, back) {
        const body = open(back), context = await call(body, `${encodeURIComponent(id)}/payments/context/`);
        if (!body.isConnected) return;
        const form = node('form'); body.append(alert(L.rec_help), summary(context.summary), form);
        const rowsBox = node('div'), rows = [], available = [...context.entry_ids];
        const old = context.definition.pell_review.payment_reconciliation;
        form.append(alert(L.rec_boundary), alert(L.school_reset), rowsBox);
        const add = button(L.rec_add, () => addRow(), 'plus-circle'); form.append(add, text(L.rec_limit));
        const noneBox = node('div'), none = checkbox(noneBox, L.rec_none); form.append(noneBox);
        const pending = select(form, L.rec_pending, [{ value: 'yes', label: L.rec_pending_yes }, { value: 'no', label: L.rec_pending_no }]);
        const pendingReference = field(form, L.rec_pending_reference, '', 'text', 200);
        const reference = field(form, L.rec_reference, '', 'text', 200), reason = field(form, L.reason, '', 'textarea');
        const qualified = checkbox(form, L.rec_qualified); qualified.required = true;
        const submit = node('button', { type: 'submit', class: 'btn btn-primary mb-3' }, L.review); form.append(submit);
        const review = node('div', { 'aria-live': 'polite', tabIndex: -1 }); body.append(review);
        let generation = 0;
        const invalidate = event => {
            ++generation; review.replaceChildren();
            if (event?.target !== qualified) qualified.checked = false;
        };
        const restore = () => {
            noneBox.hidden = rows.length > 0; none.disabled = rows.length > 0; none.required = rows.length === 0;
            pendingReference.disabled = pending.value !== 'yes'; pendingReference.required = pending.value === 'yes';
            pendingReference.parentElement.hidden = pending.value !== 'yes';
            add.disabled = rows.length >= 20 || available.length === 0;
            for (const row of rows) {
                for (const [key, control] of Object.entries(row.controls)) control.disabled = Boolean(row.saved) && !['voided', 'void_reason'].includes(key);
                row.controls.kind.disabled = Boolean(row.saved || row.entry.replaces_id);
                row.controls.parent_id.disabled = Boolean(row.saved) || row.controls.kind.value !== 'return';
                row.controls.parent_id.required = row.controls.kind.value === 'return';
                row.controls.parent_id.parentElement.hidden = row.controls.kind.value !== 'return';
                row.controls.voided.disabled = !row.saved || row.saved.voided;
                row.controls.void_reason.disabled = !row.controls.voided.checked || Boolean(row.saved?.voided);
                row.controls.void_reason.required = row.controls.voided.checked;
                row.controls.void_reason.parentElement.hidden = !row.controls.voided.checked;
                if (row.correct) row.correct.disabled = row.controls.voided.checked || rows.length >= 20 || available.length === 0;
            }
        };
        const parents = () => {
            const options = rows.filter(row => row.controls.kind.value === 'payment');
            for (const row of rows) {
                const control = row.controls.parent_id, selected = control.value || row.entry.parent_id;
                control.replaceChildren(node('option', { value: '' }, L.choose), ...options.filter(p => p !== row).map(p =>
                    node('option', { value: p.entry.id }, `${L.rec_payment} · ${p.entry.id}`)));
                control.value = selected || '';
            }
        };
        function addRow(saved = null, replacement = null) {
            if (rows.length >= 20 || (!saved && !available.length)) return;
            const entry = saved ? { ...saved } : replacement ? { ...replacement, id: available.shift(),
                voided: false, void_reason: null, replaces_id: replacement.id } : { id: available.shift(), kind: 'payment',
                parent_id: null, occurred_on: '', amount_minor: null, source_reference: '', evidence_reference: '',
                cod_reference: '', voided: false, void_reason: null, replaces_id: null };
            const box = node('fieldset', { class: 'card card-body bg-white border mb-3' });
            box.append(node('legend', { class: 'float-none w-auto h6 px-1' }, L.rec_observation), text(entry.id));
            if (entry.replaces_id) box.append(text(`${L.rec_replaces}: ${entry.replaces_id}`));
            const controls = {};
            controls.kind = select(box, L.rec_kind, ['payment', 'return'].map(value => ({ value, label: L[`rec_${value}`] })), entry.kind);
            controls.parent_id = select(box, L.rec_parent, []);
            controls.occurred_on = field(box, L.rec_date, entry.occurred_on, 'date'); controls.occurred_on.max = context.today;
            controls.occurred_on.min = `${context.definition.year}-07-01`;
            controls.amount_minor = field(box, L.rec_amount, entry.amount_minor == null ? '' : (entry.amount_minor / 100).toFixed(2));
            controls.amount_minor.inputMode = 'decimal'; controls.amount_minor.pattern = '(0|[1-9][0-9]{0,5})(\\.[0-9]{1,2})?';
            for (const key of ['source_reference', 'evidence_reference', 'cod_reference']) controls[key] = field(box, L[`rec_${key}`], entry[key], 'text', 200);
            controls.voided = checkbox(box, L.rec_void, entry.voided);
            controls.void_reason = field(box, L.rec_void_reason, entry.void_reason || '', 'text', 200);
            const row = { entry, saved, controls, box }; rows.push(row); rowsBox.append(box);
            if (saved && !saved.voided) {
                row.correct = button(L.rec_correct, () => {
                    if (rows.length >= 20 || !available.length) return;
                    controls.voided.checked = true; addRow(null, saved); invalidate(); restore(); controls.void_reason.focus();
                }, 'pencil'); box.append(row.correct);
            } else if (!saved) box.append(button(L.rec_remove, () => {
                available.push(entry.id); rows.splice(rows.indexOf(row), 1); box.remove(); parents(); restore(); invalidate(); add.focus();
            }, 'x-circle'));
            controls.kind.addEventListener('change', () => { parents(); restore(); });
            controls.voided.addEventListener('change', restore);
            parents(); restore();
            if (!saved) { none.checked = false; invalidate(); controls.source_reference.focus(); }
        }
        for (const entry of old?.entries || []) addRow(entry);
        restore(); pending.addEventListener('change', restore);
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const current = ++generation, entries = rows.map(row => {
                    const c = row.controls;
                    return { id: row.entry.id, kind: c.kind.value, parent_id: c.kind.value === 'return' ? c.parent_id.value : null,
                        occurred_on: c.occurred_on.value, amount_minor: minor(c.amount_minor.value),
                        source_reference: c.source_reference.value, evidence_reference: c.evidence_reference.value,
                        cod_reference: c.cod_reference.value, voided: c.voided.checked,
                        void_reason: c.voided.checked ? c.void_reason.value : null, replaces_id: row.entry.replaces_id };
                });
                const draft = { id, version: context.version, student_id: student, kind: 'reconcile_pell', entries,
                    pending: pending.value === 'yes', pending_reference: pending.value === 'yes' ? pendingReference.value : null,
                    reference: reference.value, qualified: qualified.checked, reason: reason.value };
                review.replaceChildren();
                const r = await call(body, 'review/', 'POST', draft);
                if (!body.isConnected || current !== generation) return;
                const payload = { ...draft, operation_id: r.operation_id, review_token: r.review_token };
                const freeze = disabled => { for (const control of form.elements) control.disabled = disabled; if (!disabled) restore(); };
                const confirm = async () => {
                    if (current !== generation) return;
                    freeze(true);
                    try {
                        const saved = await call(body, 'confirm/', 'POST', payload);
                        if (body.isConnected) await show(saved.id, student, back);
                    } catch (error) {
                        if (body.isConnected && current === generation && ![401, 403].includes(error.status)) {
                            if (!error.status || error.status >= 500) review.replaceChildren(alert(L.uncertain, 'warning'),
                                button(L.retry, confirm, 'arrow-clockwise'), button(L.check_saved, () => show(id, student, back), 'eye'));
                            else { freeze(false); invalidate(); }
                        }
                        throw error;
                    }
                };
                review.replaceChildren(alert(L.confirm_help), reconciliationDetails(r.proposal.definition.pell_review.payment_reconciliation),
                    card(L.reason, text(draft.reason)), button(L.confirm, confirm, 'check2-circle'),
                    button(L.revise_draft, () => { invalidate(); freeze(false); submit.focus(); }, 'pencil'));
                review.focus();
            }, submit);
        });
    }
    async function yearSetup(student, back, years) {
        const body = open(back), form = node('form'); body.append(form);
        form.append(alert(L.year_help));
        const year = select(form, L.year, years.map(y => ({ value: String(y), label: `${y}–${String(y + 1).slice(-2)}` })), String(years[0]));
        const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.year_load); form.append(submit);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const list = await call(body, `year/?${new URLSearchParams({ student_id: student, year: year.value })}`);
                if (body.isConnected) await yearEditor(student, back, list);
            }, submit);
        });
    }
    async function yearEditor(student, back, worklist) {
        const body = open(back), reload = async () => {
            const list = await call(body, `year/?${new URLSearchParams({ student_id: student, year: worklist.year })}`);
            if (body.isConnected) await yearEditor(student, back, list);
        };
        body.append(alert(L.year_help), alert(worklist.coordinated_current ? L.year_current : L.year_needs_review, worklist.coordinated_current ? 'success' : 'warning'),
            button(L.year_reload, reload, 'arrow-clockwise'));
        for (const item of worklist.items) body.append(card(`${item.summary.period.code} · ${L.version} ${item.version}`,
            text(`${item.summary.program.code} · ${item.summary.period.starts_on} – ${item.summary.period.ends_on}`),
            text(L[`year_${item.status}`]),
            ...(item.summary.pell_calculation_outcome === 'no_award' ? [alert(L.pell_no_award_help, 'warning')] : []),
            ...(item.summary.pell_recalculated_on ? [text(`${L.pell_recalculated_on}: ${item.summary.pell_recalculated_on}`)] : []),
            ...(item.scheduled_minor == null ? [] : [text(`${L.scheduled_title}: ${usd(item.scheduled_minor)}`)]),
            ...(item.term_minor == null ? [] : [text(`${L.pell_term_amount}: ${usd(item.term_minor)}`)]),
            button(L.year_open_case, () => show(item.id, student, reload), 'eye')));
        if (worklist.issue || !worklist.anchor_id) { body.append(alert(worklist.issue || L.year_no_cases, 'warning')); return; }
        const form = node('form'); body.append(form);
        const source = select(form, L.recalculation_isir, []);
        const sourcePaging = node('div'); form.append(sourcePaging);
        const loadSources = async (after = null) => {
            const query = new URLSearchParams({ student_id: student, kind: 'isir', year: worklist.year });
            if (after) query.set('after', after);
            const r = await call(body, `choices/?${query}`);
            if (!body.isConnected) return;
            for (const item of r.items) source.append(node('option', { value: item.id },
                `${item.year} · ${L.source_isir} ${item.number} · ${L[item.disposition]}`));
            if (r.next_after) sourcePaging.replaceChildren(button(L.more, () => loadSources(r.next_after), 'plus-circle'));
            else sourcePaging.replaceChildren();
        };
        await loadSources(); if (!body.isConnected) return;
        const reference = field(form, L.year_reference, '', 'text', 200), reason = field(form, L.reason, '', 'textarea');
        const complete = checkbox(form, L.year_complete), qualified = checkbox(form, L.year_qualified);
        complete.required = qualified.required = true;
        const submit = node('button', { type: 'submit', class: 'btn btn-primary mb-3' }, L.year_review); form.append(submit);
        const review = node('div', { 'aria-live': 'polite', tabIndex: -1 }); body.append(review);
        let generation = 0;
        const invalidate = event => {
            ++generation; review.replaceChildren();
            if (![complete, qualified].includes(event?.target)) complete.checked = qualified.checked = false;
        };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const current = ++generation, draft = { student_id: student, year: worklist.year,
                    source_id: source.value, anchor_id: worklist.anchor_id, inventory_hash: worklist.inventory_hash,
                    reference: reference.value, reason: reason.value, complete_qualified: complete.checked, qualified: qualified.checked };
                review.replaceChildren();
                const r = await call(body, 'year/review/', 'POST', draft);
                if (!body.isConnected || current !== generation) return;
                const payload = { ...draft, operation_id: r.operation_id, review_token: r.review_token };
                const freeze = disabled => { for (const control of form.elements) control.disabled = disabled; };
                const confirm = async () => {
                    if (current !== generation) return;
                    freeze(true);
                    try {
                        const saved = await call(body, 'year/confirm/', 'POST', payload);
                        if (!body.isConnected) return;
                        body.replaceChildren(alert(L.year_saved, 'success'), button(L.back_list, back, 'arrow-left'),
                            ...saved.items.map(item => button(`${L.year_open_case} · ${worklist.items.find(row => row.id === item.id)?.summary.period.code || L.term}`,
                                () => show(item.id, student, back), 'eye')));
                    } catch (error) {
                        if (body.isConnected && current === generation && ![401, 403].includes(error.status)) {
                            if (!error.status || error.status >= 500) review.replaceChildren(alert(L.uncertain, 'warning'),
                                button(L.retry, confirm, 'arrow-clockwise'), button(L.check_saved, back, 'eye'));
                            else { freeze(false); invalidate(); }
                        }
                        throw error;
                    }
                };
                const previews = r.proposal.items.map(item => {
                    const d = item.definition, previous = worklist.items.find(row => row.id === item.id);
                    const annual = d.pell_review.recalculation?.annual_outcome;
                    return card(`${d.period.code} · ${L.version} ${item.version} → ${item.version + 1}`,
                        ...(annual?.result.status === 'no_award' ? [alert(L.pell_no_award_help, 'warning'),
                            text(L[`annual_${annual.result.reason}`]), text(`${L.rule_edition}: ${annual.rules.edition}`)] : []),
                        text(`${L.year_previous_term}: ${usd(previous.term_minor)}`),
                        scheduledDetails(d.pell_review.scheduled_review), termDetails(d.pell_review.term_review),
                        node('details', {}, node('summary', { class: 'mb-2' }, L.year_retained_evidence),
                            evidence(d), findings(d), costDetails(d.pell_review.cost_review)));
                });
                review.replaceChildren(alert(L.year_confirm_help), text(`${L.year_reference}: ${draft.reference}`),
                    card(L.reason, text(draft.reason)), ...previews,
                    button(L.year_confirm, confirm, 'check2-circle'),
                    button(L.revise_draft, () => { invalidate(); freeze(false); submit.focus(); }, 'pencil'));
                review.focus();
            }, submit);
        });
    }
    async function setup(student, back, old, years) {
        const body = open(back, L.back_review), form = node('form', { class: 'card card-body bg-white border' });
        body.append(form);
        const d = old?.definition;
        const year = select(form, L.year, years.map(y => ({ value: String(y), label: `${y}–${String(y + 1).slice(-2)}` })), String(d?.year || years[0]));
        year.disabled = true;
        const controls = {};
        const choices = async (kind, label, selected, describe) => {
            const group = node('div'), control = select(group, label, [], selected || ''); form.append(group);
            const load = async (after = null) => {
                const query = new URLSearchParams({ student_id: student, kind, year: year.value });
                if (after) query.set('after', after);
                const r = await call(body, `choices/?${query}`);
                if (!body.isConnected) return;
                for (const item of r.items) control.append(node('option', { value: item.id }, describe(item)));
                if (!after) control.value = selected || '';
                if (r.next_after) {
                    const more = button(`${L.more} · ${label}`, async () => { await load(r.next_after); more.remove(); }, 'plus-circle'); group.append(more);
                }
            };
            await load(); return control;
        };
        controls.pursuit = await choices('pursuits', L.pursuit, d?.pursuit_id, p => `${p.program.code} · ${p.program.title} · ${L[p.status]}`);
        controls.period = await choices('terms', L.term, d?.period.id, p => `${p.code} · ${p.starts_on} – ${p.ends_on}`);
        controls.source = await choices('isir', L.isir, d?.sources.isir.id, p => `${p.year} · ${L.source_isir} ${p.number} · ${L[p.disposition]}`);
        if (!body.isConnected) return;
        // A correction retains its pursuit/year/term; its current matched ISIR may change.
        year.disabled = Boolean(d);
        if (!d) year.addEventListener('change', () => task(() => setup(student, back, null,
            [Number(year.value), ...years.filter(value => value !== Number(year.value))])));
        if (d) { controls.pursuit.disabled = true; controls.period.disabled = true; }
        const submit = node('button', { type: 'submit', class: 'btn btn-primary align-self-start' }, L.load);
        const result = node('div', { class: 'mt-3', 'aria-live': 'polite' }); form.append(submit); body.append(result);
        let generation = 0;
        form.addEventListener('change', () => { ++generation; result.replaceChildren(); });
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const current = ++generation;
                const query = new URLSearchParams({ student_id: student, year: year.value, pursuit_id: controls.pursuit.value,
                    period_id: controls.period.value, source_id: controls.source.value });
                const context = await call(body, `context/?${query}`);
                if (!body.isConnected || generation !== current) return;
                if (old && (context.id !== old.id || context.version !== old.version)) throw new Error(L.refresh);
                if (!old && context.version > 0) result.replaceChildren(alert(L.existing),
                    button(L.open_existing, () => show(context.id, student, back), 'eye'));
                else await edit(student, back, old, context);
            }, submit);
        });
    }
    function findingFields(parent, rules, saved, values, today) {
        for (const code of Object.keys(rules.requirements)) {
            const f = saved?.findings[code], box = node('fieldset', { class: 'card card-body bg-white border mb-3' },
                node('legend', { class: 'float-none w-auto h6 px-1' }, rules.requirements[code]));
            const status = select(box, `${L.finding} · ${rules.requirements[code]}`,
                (code === 'pell_lifetime' ? ['unknown', 'satisfied', 'not_satisfied'] : ['unknown', 'satisfied', 'not_satisfied', 'documented_exception']).map(value => ({ value, label: L[value] })), f?.status || 'unknown');
            const date = field(box, `${L.date} · ${rules.requirements[code]}`, f?.reviewed_on || '', 'date'); date.max = today;
            const reference = field(box, `${L.reference} · ${rules.requirements[code]}`, f?.reference || '', 'text', 200);
            const update = () => {
                const unknown = status.value === 'unknown'; date.disabled = reference.disabled = unknown;
                date.required = reference.required = !unknown;
                if (unknown) { date.value = ''; reference.value = ''; }
            };
            status.addEventListener('change', update); update(); parent.append(box);
            values[`${code}_status`] = status; values[`${code}_date`] = date; values[`${code}_reference`] = reference;
        }
    }
    function checkbox(parent, label, checked = false) {
        const id = `eligibility-${++sequence}`, control = node('input', { id, type: 'checkbox', class: 'form-check-input', checked });
        parent.append(node('div', { class: 'form-check mb-3' }, control, node('label', { for: id, class: 'form-check-label text-break' }, label)));
        return control;
    }
    async function edit(student, back, old, context, voided = false, recalculation = false) {
        const body = open(back, L.back_review), d = old?.definition;
        const form = node('form'), values = {};
        let restorePell = () => {}, restoreCosts = () => {};
        const priorOptions = { context, read: () => [], load: async after => {
            const query = new URLSearchParams({ student_id: student, kind: 'prior_terms', year: context.rules.year });
            if (after) query.set('after', after);
            return call(body, `choices/?${query}`);
        } };
        body.append(form);
        if (voided) form.append(alert(L.void_help, 'warning'), summary(old.summary));
        else if (recalculation) {
            form.append(alert(L.recalculation_help), summary(old.summary), termDetails(d.pell_review.term_review));
            values.source_id = select(form, L.recalculation_isir, []);
            const load = async (after = null) => {
                const query = new URLSearchParams({ student_id: student, kind: 'isir', year: d.year });
                if (after) query.set('after', after);
                const r = await call(body, `choices/?${query}`);
                if (!body.isConnected) return;
                for (const item of r.items) values.source_id.append(node('option', { value: item.id },
                    `${item.year} · ${L.source_isir} ${item.number} · ${L[item.disposition]}`));
                if (r.next_after) {
                    const more = button(L.more, async () => { await load(r.next_after); more.remove(); }, 'plus-circle');
                    form.append(more);
                }
            };
            await load();
            if (!body.isConnected) return;
        } else {
            form.append(evidence(context), alert(L.reference_help), text(L.exception_help));
            findingFields(form, context.rules, d, values, context.today);
            values.outcome = select(form, L.outcome, ['follow_up', 'clear'].map(value => ({ value, label: L[value] })), d?.outcome || 'follow_up');
            values.include_pell = checkbox(form, L.include_pell, Boolean(d?.pell_review));
            const pellBox = node('fieldset', { class: 'card card-body bg-white border mb-3' });
            const removalBox = node('div');
            form.append(pellBox, removalBox);
            values.remove_pell = checkbox(removalBox, L.remove_pell);
            if (d?.pell_review?.payment_reconciliation) values.remove_payment_reconciliation = checkbox(form, L.rec_remove_current);
            const renderPell = () => {
                pellBox.hidden = !values.include_pell.checked;
                removalBox.hidden = values.include_pell.checked || !d?.pell_review;
                values.remove_pell.required = !removalBox.hidden;
                if (values.include_pell.checked) values.remove_pell.checked = false;
                if (values.include_pell.checked && !pellBox.children.length) {
                    const saved = d?.pell_review;
                    pellBox.append(node('legend', { class: 'float-none w-auto h6 px-1' }, L.pell), text(L.pell_help));
                    findingFields(pellBox, context.pell_rules, saved, values, context.today);
                    values.pell_leu = field(pellBox, L.pell_leu, saved?.leu_milli == null ? '' : percentage(saved.leu_milli), 'text', 8);
                    values.pell_leu.required = false;
                    values.pell_leu.inputMode = 'decimal';
                    values.pell_leu.pattern = '(0|[1-9][0-9]{0,3})(\\.[0-9]{1,3})?';
                    pellBox.append(text(L.pell_leu_help));
                    values.pell_outcome = select(pellBox, L.pell_outcome,
                        ['follow_up', 'clear'].map(value => ({ value, label: L[`pell_${value}`] })), saved?.outcome || 'follow_up');
                    values.pell_qualified = checkbox(pellBox, L.pell_qualified);
                    values.pell_qualified.required = true;
                    if (canCosts() && context.capabilities.cost_review_available) {
                        restoreCosts = costEditor(pellBox, saved?.cost_review, values, saved?.scheduled_review,
                            context.scheduled_source, saved?.term_review, saved?.payment_review, priorOptions,
                            context.cost_rules, context.capabilities.calculations_available);
                    } else if (canCosts()) pellBox.append(alert(L.calculations_pending));
                }
                // Disabled hidden controls cannot block native form validation.
                for (const control of pellBox.querySelectorAll('input, select')) {
                    control.disabled = !values.include_pell.checked || (control.type !== 'checkbox' &&
                        [...Object.keys(L.pell_checks)].some(code =>
                            [values[`${code}_date`], values[`${code}_reference`]].includes(control) && values[`${code}_status`].value === 'unknown'));
                }
                restoreCosts();
            };
            restorePell = renderPell;
            values.include_pell.addEventListener('change', renderPell); renderPell();

        }
        if (!recalculation) values.owner_message = field(form, L.message, d?.owner_message || '', 'textarea');
        values.reason = field(form, L.reason, '', 'textarea');
        if (!voided) {
            const id = `eligibility-${++sequence}`;
            values.qualified = node('input', { id, type: 'checkbox', class: 'form-check-input', required: true });
            form.append(node('div', { class: 'form-check mb-3' }, values.qualified, node('label', { for: id, class: 'form-check-label text-break' }, recalculation ? L.recalculation_qualified : L.qualified)));
        }
        const submit = node('button', { type: 'submit', class: 'btn btn-primary mb-3' }, L.review);
        const review = node('div', { 'aria-live': 'polite', tabIndex: -1 }); form.append(submit); body.append(review);
        let generation = 0;
        const invalidate = event => {
            ++generation; review.replaceChildren();
            if (recalculation && event?.target !== values.qualified) values.qualified.checked = false;
            if (![values.qualified, values.pell_qualified, values.pell_cost_qualified, values.pell_lth_qualified, values.pell_separate_qualified, values.scheduled_qualified, values.pell_term_qualified, values.pell_payment_qualified].includes(event?.target)) {
                if (values.pell_qualified) values.pell_qualified.checked = false;
                if (values.pell_cost_qualified) values.pell_cost_qualified.checked = false;
                if (values.scheduled_qualified) values.scheduled_qualified.checked = false;
                if (values.pell_term_qualified) values.pell_term_qualified.checked = false;
                if (values.pell_payment_qualified) values.pell_payment_qualified.checked = false;
            }
        };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const current = ++generation, draft = { id: voided || recalculation ? old.id : context.id,
                    version: voided || recalculation ? old.version : context.version, student_id: student,
                    kind: recalculation ? 'recalculate_pell' : voided ? 'void' : 'review' };
                for (const [key, control] of Object.entries(values)) if (!key.startsWith('pell_lth_') && !key.startsWith('pell_separate_')) draft[key] = control.type === 'checkbox' ? control.checked : (control.value === '' ? null : control.value);
                if (!voided && !recalculation) {
                    draft.include_pell_costs = Boolean(draft.include_pell && values.include_pell_costs?.checked);
                    draft.remove_pell_costs = Boolean(draft.include_pell && values.remove_pell_costs?.checked);
                    draft.include_scheduled = Boolean(draft.include_pell_costs && values.include_scheduled?.checked);
                    draft.remove_scheduled = Boolean(draft.include_pell_costs && values.remove_scheduled?.checked);
                    draft.include_pell_term = Boolean(draft.include_scheduled && values.include_pell_term?.checked);
                    draft.remove_term_calculation = Boolean(draft.include_scheduled && values.remove_term_calculation?.checked);
                    draft.include_pell_payment = Boolean(draft.include_pell_term && values.include_pell_payment?.checked);
                    draft.remove_payment_reconciliation = Boolean(values.remove_payment_reconciliation?.checked);
                    draft.remove_payment_review = Boolean(draft.include_pell_term && values.remove_payment_review?.checked);
                    if (draft.include_pell_payment) {
                        const linked = draft.pell_payment_scope === 'reviewed_formula_one_terms';
                        draft.pell_payment_prior_reviews = linked ? priorOptions.read() : null;
                        draft.pell_payment_previous_periods = linked ? null : draft.pell_payment_previous_periods;
                        draft.pell_payment_previous_paid = linked ? null : minor(values.pell_payment_previous_paid.value);
                        draft.pell_payment_current_paid = minor(values.pell_payment_current_paid.value);
                    }
                    if (draft.include_pell_costs) for (const key of Object.keys(L.cost_components)) {
                        draft[`pell_cost_${key}`] = minor(values[`pell_cost_${key}`].value);
                    }
                    if (draft.include_pell_costs && draft.pell_cost_method === 'separate_hours_weeks') {
                        draft.pell_separate_licensing = draft.pell_cost_licensing > 0 ? values.pell_separate_licensing.value : null;
                        draft.pell_separate_qualified = values.pell_separate_qualified.checked;
                    }
                    if (draft.include_pell_costs && draft.pell_cost_scope === 'ordinary_less_than_half_time') {
                        draft.pell_lth_include_living = values.pell_lth_include_living.checked;
                        if (draft.pell_lth_include_living) {
                            for (const kind of ['total', 'consecutive']) draft[`pell_lth_prior_${kind}`] =
                                Number(values[`pell_lth_${kind}_semesters`].value) * 3 + Number(values[`pell_lth_${kind}_quarters`].value) * 2;
                            draft.pell_lth_observed_on = values.pell_lth_observed_on.value;
                            draft.pell_lth_reference = values.pell_lth_reference.value;
                            draft.pell_lth_qualified = values.pell_lth_qualified.checked;
                        }
                    }
                }
                if (!voided && !recalculation) Object.assign(draft, { year: context.rules.year, pursuit_id: context.sources.pursuit.assignment_id,
                    period_id: context.period.id, source_id: context.sources.isir.id });
                review.replaceChildren();
                const r = await call(body, 'review/', 'POST', draft);
                if (!body.isConnected || generation !== current) return;
                const payload = { ...draft, id: r.proposal.id, operation_id: r.operation_id, review_token: r.review_token };
                const freeze = disabled => {
                    for (const control of form.elements) control.disabled = disabled;
                    if (!disabled) restorePell();
                };
                const confirm = async () => {
                    if (generation !== current) return;
                    freeze(true);
                    try {
                        const saved = await call(body, 'confirm/', 'POST', payload);
                        if (body.isConnected) await show(saved.id, student, back);
                    } catch (error) {
                        if (body.isConnected && generation === current && ![401, 403].includes(error.status)) {
                            if (!error.status || error.status >= 500) review.replaceChildren(alert(L.uncertain, 'warning'),
                                button(L.retry, confirm, 'arrow-clockwise'), button(L.check_saved, () => show(payload.id, student, back), 'eye'));
                            else { freeze(false); invalidate(); }
                        }
                        throw error;
                    }
                };
                review.replaceChildren(alert(L.confirm_help), summary(r.proposal.definition),
                    recalculationDetails(r.proposal.definition.pell_review?.recalculation), evidence(r.proposal.definition), findings(r.proposal.definition), costDetails(r.proposal.definition.pell_review?.cost_review), scheduledDetails(r.proposal.definition.pell_review?.scheduled_review), termDetails(r.proposal.definition.pell_review?.term_review), paymentDetails(r.proposal.definition.pell_review?.payment_review), card(L.reason, text(draft.reason)),
                    button(L.confirm, confirm, 'check2-circle'), button(L.revise_draft, async () => { invalidate(); freeze(false); submit.focus(); }, 'pencil'));
                review.focus();
            }, submit);
        });
    }
    return { list, show };
};
