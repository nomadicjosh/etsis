const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const path = require('node:path');
const assets = path.resolve(__dirname, '../../public/assets') + path.sep;
const id = n => String(n).padStart(26, '0');
const pellCodes = ['pell_program', 'pell_isir', 'pell_enrollment', 'pell_costs', 'pell_lifetime', 'pell_coordination', 'pell_other'];
const pellLabels = Object.fromEntries(pellCodes.map(code => [code, ({ pell_program: 'Pell program qualification', pell_isir: 'Pell ISIR qualification', pell_enrollment: 'Pell enrollment qualification', pell_costs: 'Pell cost qualification', pell_lifetime: 'Current COD lifetime use', pell_coordination: 'Pell coordination qualification', pell_other: 'Other Pell qualifications' })[code]]));
const codes = ['institution_program', 'education', 'citizenship', 'identity', 'aid_history', 'certifications', 'sap_qualification', 'other_conditions'];
async function fixture(page, owner = false, seeded = false, pellSeed = false, costSeed = false, scheduledSeed = false, termSeed = false, paymentSeed = false, priorSeed = false, recalculationSeed = false, noAwardSeed = false, releaseYear = false) {
    const year = releaseYear ? 2027 : 2026, today = releaseYear ? '2027-08-01' : '2026-12-21';
    const s = { calls: [], errors: [], record: null, uncertain: false, changed: false, late: false, sequence: 10, accepted: new Map(), priorVersion: 1, paginatePrior: false, yearRevision: 1, yearAccepted: new Map(), noAward: noAwardSeed };
    const program = { id: id(2), code: 'FICT.UG', title: 'Fictional undergraduate program' };
    const period = releaseYear ? { id: id(7), code: 'FICT.2728.FALL', starts_on: '2027-08-15', ends_on: '2027-12-20' }
        : { id: id(7), code: 'FICT.SPRING', starts_on: '2027-01-05', ends_on: '2027-05-20' };
    const student = { id: id(1), primary_program_id: program.id, name: 'Alex Example', given_name: 'Alex', family_name: 'Example', institutional_id: 'FICT.001', active: true };
    const labels = { institution_program: 'Eligible institution, program and regular-student enrollment', education: 'Educational qualification or documented eligible pathway',
        citizenship: 'Citizenship or eligible-noncitizen requirements', identity: 'Identity and applicable Social Security number matching',
        aid_history: 'Federal aid history and applicable restrictions', certifications: 'Required certifications and application requirements',
        sap_qualification: 'Complete federal SAP and institutional notice qualification', other_conditions: 'Other applicable general requirements and special circumstances' };
    const context = { id: id(6), version: 0, program, period, today, rules: { year, edition: `fictional-reviewed-${year}-edition`, requirements: labels },
        capabilities: { general_review_available: true, pell_review_available: true, cost_review_available: true, calculations_available: !releaseYear },
        cost_rules: { year, edition: `fictional-reviewed-cost-${year}-edition`, rules_reviewed_on: releaseYear ? '2026-12-02' : '2026-11-30',
            scopes: releaseYear ? ['ordinary_at_least_half_time', 'ordinary_less_than_half_time'] : ['ordinary_at_least_half_time'],
            methods: releaseYear ? ['total_lesser_fraction', 'separate_hours_weeks'] : ['total_lesser_fraction'] },
        scheduled_source: { sai: -1500, pell: { eligible: 'Y', maximum: '1', minimum: '', iasg: '', cfh: '', version: '1' } },
        pell_rules: { year, edition: `fictional-pell-${year}-edition`, requirements: pellLabels },
        sources: { pursuit: { assignment_id: id(5), status: 'active' }, isir: { id: id(8), number: 1, version: 3, disposition: 'reviewed', intake_ready: true },
            sap: { outcome: 'satisfactory', version: 2, period, notice_pending: false, plan_required: false, plan_active: false } } };
    if (releaseYear) delete context.scheduled_source;
    const summary = d => ({ ...(d.pell_review?.institutional_correction ? { pell_school_status: d.pell_review.institutional_correction.result.status, pell_school_reviewed_on: d.pell_review.institutional_correction.reviewed_on } : {}), ...(d.pell_review?.payment_reconciliation ? { pell_payment_status: d.pell_review.payment_reconciliation.result.status, pell_payment_reviewed_on: d.pell_review.payment_reconciliation.reviewed_on } : {}), ...(d.pell_review?.recalculation?.annual_outcome ? { pell_calculation_outcome: d.pell_review.recalculation.annual_outcome.result.status } : {}), ...(d.pell_review?.recalculation ? { pell_recalculated_on: d.pell_review.recalculation.reviewed_on } : {}), pell_outcome: d.pell_review?.outcome ?? null, ...Object.fromEntries(['year', 'program', 'period', 'outcome', 'reviewed_on', 'owner_message', 'voided', 'action_on'].map(k => [k, d[k]])) });
    function annualOutcome() {
        return { rules: { edition: 'fictional-annual-outcome-edition' }, result: {
            status: s.noAward ? 'no_award' : 'award', reason: s.noAward ? 'sai_ceiling' : null } };
    }
    function revisedScheduled(pell) {
        return { ...pell.scheduled_review, source: { sai: s.noAward ? 14790 : 1000,
            pell: { ...context.scheduled_source.pell, eligible: s.noAward ? '' : 'Y', maximum: '' } },
            result: { ...pell.scheduled_review.result, route: s.noAward ? 'no_award' : 'calculated',
                scheduled_display_minor: s.noAward ? 0 : 639500 } };
    }
    function definition(data) {
        if (data.kind === 'withdraw_pell_error') return { ...s.record.definition, pell_review: { ...s.record.definition.pell_review, institutional_correction: null } };
        if (data.kind === 'review_pell_error') {
            const payment = s.record.definition.pell_review.payment_reconciliation.result;
            const fact = { discovered_on: data.discovered_on, reference: data.reference, reviewed_on: '2026-12-21',
                completed: data.completed, completed_on: data.completed_on, completion_reference: data.completion_reference,
                rules: { edition: 'fictional-reviewed-school-error-edition' }, result: { responsibility: 'institution',
                    status: data.completed ? 'completion_recorded' : 'action_required', overpayment_minor: payment.gross_minor,
                    returned_minor: payment.returned_minor, remaining_minor: payment.net_minor, student_title_iv_debt: false } };
            return { ...s.record.definition, pell_review: { ...s.record.definition.pell_review, institutional_correction: fact } };
        }
        if (data.kind === 'reconcile_pell') {
            const entries = data.entries.map(row => ({ ...row, voided_on: row.voided ? '2026-12-21' : null }));
            const active = entries.filter(row => !row.voided), gross = active.filter(row => row.kind === 'payment').reduce((n, row) => n + row.amount_minor, 0);
            const returned = active.filter(row => row.kind === 'return').reduce((n, row) => n + row.amount_minor, 0);
            const fact = { entries, pending: data.pending, pending_reference: data.pending_reference, reference: data.reference,
                reviewed_on: '2026-12-21', result: { gross_minor: gross, returned_minor: returned, net_minor: gross - returned,
                    status: gross === returned && !data.pending ? 'net_zero' : 'follow_up' } };
            return { ...s.record.definition, pell_review: { ...s.record.definition.pell_review, payment_reconciliation: fact, institutional_correction: null } };
        }
        if (data.kind === 'recalculate_pell') {
            const original = s.record.definition, pell = original.pell_review;
            return { ...original, action_on: '2026-12-21', pell_review: { ...pell, payment_review: null, payment_reconciliation: null, institutional_correction: null,
                recalculation: { reviewed_on: '2026-12-21', basis: { version: s.record.version },
                    annual_outcome: annualOutcome(), isir: { id: id(8), number: 2, version: 5 }, private_reference: 'FICTIONAL.PRIVATE.RECALCULATION' },
                scheduled_review: revisedScheduled(pell),
                term_review: { ...pell.term_review, result: { ...pell.term_review.result, annual_display_minor: s.noAward ? 0 : 479625, term_display_minor: s.noAward ? 0 : 239813,
                    term_numerator: s.noAward ? '0' : '479625', term_denominator: s.noAward ? '1' : '2' } }
            } };
        }
        if (data.kind === 'void') return { ...s.record.definition, voided: true, action_on: '2026-12-21', owner_message: data.owner_message };
        return { ...context, year, pursuit_id: id(5), reviewed_on: today, action_on: today,
            findings: Object.fromEntries(codes.map(code => [code, { status: data[`${code}_status`], reviewed_on: data[`${code}_date`] || null, reference: data[`${code}_reference`] || null }])),
            pell_review: data.include_pell ? { payment_review: data.include_pell_payment ? paymentDefinition(data) : null, term_review: data.include_pell_term ? termDefinition(data) : null, scheduled_review: data.include_scheduled ? { source: context.scheduled_source, rules: { edition: 'fictional-scheduled-edition', maximum_minor: 739500, minimum_minor: 74000 }, result: { route: 'maximum', scheduled_display_minor: 739500, coa_limited: false } } : null, cost_review: data.include_pell_costs ? costDefinition(data) : null, rules: context.pell_rules, leu_milli: Math.round(Number(data.pell_leu) * 1000), outcome: data.pell_outcome, findings: Object.fromEntries(pellCodes.map(code => [code, { status: data[`${code}_status`], reviewed_on: data[`${code}_date`] || null, reference: data[`${code}_reference`] || null }])) } : null,
            outcome: data.outcome, owner_message: data.owner_message, voided: false };
    }
    const priorPeriod = { id: id(19), code: 'FICT.FALL', starts_on: '2026-08-01', ends_on: '2026-12-20' };
    function priorSnapshots(data) {
        return data.pell_payment_scope === 'reviewed_formula_one_terms' ? (data.pell_payment_prior_reviews || []).map(row => ({
            ...row, period: priorPeriod, source_hash: 'fictional-private-source-hash',
            scheduled_numerator: '739500', scheduled_denominator: '1', intensity_percent: 100,
            term_numerator: '369750', term_denominator: '1'
        })) : null;
    }
    const yearHash = () => (s.yearRevision === 1 ? 'a' : 'b').repeat(64);
    function yearRecords() {
        if (!s.yearRecords) {
            const original = structuredClone(s.record.definition);
            const prior = { ...original, period: priorPeriod, reviewed_on: '2026-12-01',
                sources: { ...original.sources, sap: { ...original.sources.sap, period: priorPeriod } },
                pell_review: { ...original.pell_review, payment_review: null, term_review: {
                    ...original.pell_review.term_review, term_role: 'fall', enrolled_credits_milli: 12000,
                    result: { ...original.pell_review.term_review.result, term_display_minor: 369750 } } } };
            s.yearRecords = [{ id: id(6), version: s.record.version, definition: original },
                { id: id(20), version: 1, definition: prior }];
        }
        return s.yearRecords;
    }
    function yearWorklist() {
        const items = yearRecords().map(row => ({ id: row.id, version: row.version, summary: summary(row.definition),
            status: s.yearBlocked && row.id === id(20) ? 'blocked' : 'included',
            scheduled_minor: row.definition.pell_review.scheduled_review.result.scheduled_display_minor,
            term_minor: row.definition.pell_review.term_review.result.term_display_minor }));
        items.push({ id: id(21), version: 1, summary: { ...summary(s.record.definition),
            period: { ...period, code: 'FICT.NO.PELL' } }, status: 'excluded_no_pell', scheduled_minor: null, term_minor: null });
        return { year: 2026, items, coordinated_current: s.yearAppliedRevision === s.yearRevision, inventory_hash: yearHash(), anchor_id: s.yearBlocked ? null : id(6),
            issue: s.yearBlocked ? 'Fictional incomplete Pell case requires review.' : null };
    }
    function yearProposal(data, operation) {
        return { student_id: id(1), input: data, items: yearRecords().map(row => {
            const original = row.definition, pell = original.pell_review;
            return { id: row.id, version: row.version, definition: { ...original, pell_review: { ...pell,
                payment_review: null, recalculation: { reviewed_on: '2026-12-21', basis: { version: row.version },
                    annual_outcome: annualOutcome(), isir: { number: 2, version: 5 }, year_review: { operation_id: operation, case_ids: [id(6), id(20)], reference: data.reference } },
                scheduled_review: revisedScheduled(pell),
                term_review: { ...pell.term_review, result: { ...pell.term_review.result,
                    annual_display_minor: s.noAward ? 0 : 479625, term_display_minor: s.noAward ? 0 : row.id === id(6) ? 239813 : 319750,
                    term_numerator: s.noAward ? '0' : row.id === id(6) ? '479625' : '319750',
                    term_denominator: s.noAward || row.id !== id(6) ? '1' : '2' } }
            } } };
        }) };
    }
    function paymentDefinition(data) {
        return { prior_reviews: priorSnapshots(data), scope: data.pell_payment_scope, annual_limit_percent: Number(data.pell_payment_annual_limit),
            annual_used_units: Math.round(Number(data.pell_payment_annual_used) * 10000000), rounding: data.pell_payment_rounding,
            previous_periods: Number(data.pell_payment_previous_periods), previous_paid_minor: data.pell_payment_previous_paid,
            current_paid_minor: data.pell_payment_current_paid, reference: data.pell_payment_reference, policy_reference: data.pell_payment_policy_reference,
            rules: { edition: 'fictional-reviewed-limit-edition' }, result: { prior_periods: data.pell_payment_prior_reviews?.length || 0, prior_observed_minor: (data.pell_payment_prior_reviews || []).reduce((n, row) => n + row.paid_minor, 0), rounding_chain_periods: 0, rounding_resets: 1, additional_minor: data.pell_payment_annual_used === '149.9999999' ? 0 : 7, prior_target_minor: 0,
                cumulative_target_minor: 277313, rounded_term_minor: 277313, binding: [data.pell_payment_annual_used === '149.9999999' ? 'annual' : 'lifetime'],
                annual_remaining_numerator: data.pell_payment_annual_used === '149.9999999' ? '1479' : '739500', annual_remaining_denominator: data.pell_payment_annual_used === '149.9999999' ? '2000000' : '1',
                lifetime_remaining_numerator: '1479', lifetime_remaining_denominator: '200',
                sequence_remaining_numerator: '739500', sequence_remaining_denominator: '1' } };
    }
    function termDefinition(data) {
        return { scope: data.pell_term_scope, term_role: data.pell_term_role, fall_spring_weeks: Number(data.pell_term_fall_spring_weeks),
            full_time_credits_milli: Number(data.pell_term_full_time) * 1000, enrolled_credits_milli: Number(data.pell_term_enrolled) * 1000,
            evidence_on: data.pell_term_evidence_on, reference: data.pell_term_reference,
            rules: { edition: 'fictional-reviewed-term-edition' },
            result: { intensity_percent: 75, term_divisor: 2, annual_display_minor: 554625, term_display_minor: 277313,
                term_numerator: '554625', term_denominator: '2' } };
    }
    function costDefinition(data) {
        const costs = Object.fromEntries(['tuition', 'fees', 'books', 'housing', 'food', 'transportation', 'personal', 'dependent_care', 'disability', 'loan_fees', 'licensing'].map(key => [key, Number(data[`pell_cost_${key}`] || 0)]));
        const total = Object.values(costs).reduce((sum, n) => sum + n, 0);
        const less = data.pell_cost_scope === 'ordinary_less_than_half_time';
        const history = data.pell_lth_include_living ? { observed_on: data.pell_lth_observed_on,
            prior_total_thirds: data.pell_lth_prior_total, prior_consecutive_thirds: data.pell_lth_prior_consecutive,
            reference: data.pell_lth_reference, qualified: data.pell_lth_qualified, institution: [], period } : null;
        const separate = data.pell_cost_method === 'separate_hours_weeks';
        const groups = separate ? {
            hours: { components: ['tuition', 'fees', 'books', 'loan_fees'], source_total_minor: 450000,
                multiplier_numerator: '4', multiplier_denominator: '3', annual_numerator: '600000', annual_denominator: '1' },
            weeks: { components: ['housing', 'food', 'transportation', 'personal', 'dependent_care', 'disability'], source_total_minor: 600000,
                multiplier_numerator: '3', multiplier_denominator: '2', annual_numerator: '900000', annual_denominator: '1' }
        } : null;
        return { calendar: 'semester', year_hours_milli: 24000, period_hours_milli: separate ? 18000 : 12000, year_weeks: 30, period_weeks: separate ? 20 : 15,
            costs, reference: 'FICTIONAL.PRIVATE.COST.REFERENCE', scope: data.pell_cost_scope || 'ordinary_at_least_half_time', edition: context.cost_rules.edition,
            method: separate ? 'separate_hours_weeks' : 'total_lesser_fraction',
            ...(separate ? { separate: { licensing_basis: data.pell_separate_licensing, qualified: data.pell_separate_qualified } } : {}),
            ...(less ? { less_half: { include_living: Boolean(data.pell_lth_include_living), history } } : {}),
            rules_reviewed_on: context.cost_rules.rules_reviewed_on, references: ['https://fsa.example.invalid/fictional-cost-rules/'],
            result: { source_total_minor: total,
                ...(separate ? { groups, annual_display_minor: 1500000, annual_numerator: '1500000', annual_denominator: '1' }
                    : { annual_display_minor: total * 2, multiplier_numerator: '2', multiplier_denominator: '1', annual_numerator: String(total * 2), annual_denominator: '1' }),
                ...(less ? { housing_food: { included: Boolean(history), term_thirds: history ? 3 : 0,
                    total_after_thirds: history ? history.prior_total_thirds + 3 : null,
                    consecutive_after_thirds: history ? history.prior_consecutive_thirds + 3 : null,
                    known_prior_thirds: 0, future_reserved_thirds: 0 } } : {}) } };
    }
    function save(d) {
        const version = (s.record?.version || 0) + 1;
        s.record = { id: id(6), version, selected_version: version, definition: d, summary: summary(d), today,
            history: [{ version, recorded_at: `${today}T12:00:00Z`, summary: summary(d), definition: d }, ...(s.record?.history || [])], next_before: null,
            sources_current: !s.changed, reason: 'FICTIONAL.PRIVATE.REASON', blockers: [] };
    }
    function visible(version) {
        const out = { ...s.record, sources_current: !s.changed };
        if (version) {
            const h = out.history.find(h => h.version === Number(version));
            Object.assign(out, { selected_version: h.version, summary: h.summary, definition: h.definition });
        }
        if (owner && out.definition.pell_review?.cost_review) out.pell_cost = { annual_display_minor: out.definition.pell_review.cost_review.result.annual_display_minor, currency: 'USD' };
        if (owner && out.definition.pell_review?.payment_review) out.pell_payment = { additional_minor: out.definition.pell_review.payment_review.result.additional_minor, currency: 'USD' };
        if (owner && out.definition.pell_review?.term_review) out.pell_term = { annual_display_minor: out.definition.pell_review.term_review.result.annual_display_minor, term_display_minor: out.definition.pell_review.term_review.result.term_display_minor, currency: 'USD' };
        if (owner && out.definition.pell_review?.scheduled_review) out.pell_scheduled = { scheduled_display_minor: out.definition.pell_review.scheduled_review.result.scheduled_display_minor, currency: 'USD' };
        if (owner) { delete out.definition; delete out.reason; delete out.blockers; }
        out.history = out.history.map(({ definition, ...h }) => h);
        return out;
    }
    if (seeded || owner) save(definition({ include_pell_payment: paymentSeed, pell_payment_scope: priorSeed ? 'reviewed_formula_one_terms' : 'settled_constant_formula_one', pell_payment_prior_reviews: priorSeed ? [{ id: id(20), version: 1, paid_minor: 369750, reference: 'FICTIONAL.PRIVATE.PRIOR' }] : null, pell_payment_annual_limit: '100', pell_payment_annual_used: '0', pell_payment_rounding: 'cents', pell_payment_previous_periods: '0', pell_payment_previous_paid: 0, pell_payment_current_paid: 0, pell_payment_reference: 'FICTIONAL.PRIVATE.PAYMENTS', pell_payment_policy_reference: 'FICTIONAL.PRIVATE.POLICY', include_pell_term: termSeed, pell_term_scope: 'traditional_formula_one', pell_term_role: 'spring', pell_term_fall_spring_weeks: '30', pell_term_full_time: '12', pell_term_enrolled: '9', pell_term_evidence_on: '2026-12-21', pell_term_reference: 'FICTIONAL.PRIVATE.TERM.REVIEW', include_scheduled: scheduledSeed, include_pell: pellSeed, include_pell_costs: costSeed, pell_cost_tuition: 900000, pell_cost_food: 50000, pell_cost_housing: 100000, pell_leu: '599.999', pell_outcome: 'clear',
        ...Object.fromEntries(pellCodes.flatMap(code => [[`${code}_status`, 'satisfied'], [`${code}_date`, '2026-12-21'], [`${code}_reference`, 'FICTIONAL.PRIVATE.PELL']])), outcome: 'clear', owner_message: 'Your general review is complete.',
        ...Object.fromEntries(codes.flatMap(code => [[`${code}_status`, 'satisfied'], [`${code}_date`, '2026-12-21'], [`${code}_reference`, 'FICTIONAL.PRIVATE.REFERENCE']])) }));
    if (recalculationSeed) save(definition({ kind: 'recalculate_pell' }));
    page.on('pageerror', e => s.errors.push(e.message));
    await page.route(/https?:\/\/(?!127\.0\.0\.1:8127)/, route => route.abort());
    // Serve the unchanged local assets directly; avoid serializing a large workspace
    // script graph through PHP's single-threaded fixture server on busy machines.
    await page.route('**/assets/**', async route => {
        const file = path.resolve(assets, '.' + new URL(route.request().url()).pathname.slice('/assets'.length));
        if (!file.startsWith(assets)) return route.abort();
        await route.fulfill({ path: file });
    });
    await page.route(/\/(sis|portal\/api)\//, async route => {
        const req = route.request(), u = new URL(req.url()), path = u.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json') || '{}') : {};
        s.calls.push({ path, data, query: Object.fromEntries(u.searchParams), csrf: req.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path.endsWith('/degree-programs/')) result = { student_id: student.id, after: data.after ?? null, items: [], next_after: null };
        if (path === '/sis/ui/data/students/') result.items = [student];
        if (path === `/sis/students/${student.id}/record/`) result = { ...student, person_id: id(10), primary_program: program, entry_term: period };
        if (['/portal/api/me/', '/portal/api/student-links/'].includes(path)) result = { person: { id: id(10), given_name: 'Alex', family_name: 'Example', institutional_id: 'FICT.001' }, contact: {}, students: [student], applications: [], restrictions: [], accounts: [], transcript_requests: [], news: [] };
        if (path.includes('/pell-overpayments/')) {
            const gross = s.ovOriginal ?? 3000, returned = s.ovReturned ?? 0;
            const source = { reviewed_on: '2027-01-06', case_ids: [id(20), id(6)], inventory: [], members: [
                { id: id(20), version: 3, program, period: priorPeriod, observations: [{ kind: 'payment', amount_minor: Math.floor(gross / 2) }] },
                { id: id(6), version: 3, program, period, observations: [{ kind: 'payment', amount_minor: gross - Math.floor(gross / 2) }] }
            ] };
            const calculated = { original_minor: gross, returned_minor: returned, remaining_minor: gross - returned,
                review_minor: gross < 2500 ? 0 : gross - returned, currency: 'USD',
                status: gross === returned ? 'no_balance' : gross < 2500 ? 'small_original' : 'repayment_review' };
            const rules = { edition: 'fictional-reviewed-student-overpayment-edition' };
            const repaymentState = rows => {
                const plans = {}, receipts = {};
                for (const r of rows || []) {
                    if (r.kind === 'repayment_plan') plans[r.id] = { definition: r, voided: false,
                        status: 'agreement_recorded', reviewed_on: null, received_minor: 0 };
                    if (r.kind === 'repayment_receipt') { receipts[r.id] = { definition: r, voided: false }; plans[r.plan_id].received_minor += r.amount_minor; }
                    if (r.kind === 'repayment_review') Object.assign(plans[r.plan_id], { status: r.outcome, reviewed_on: r.on });
                    if (r.kind === 'void_pell_plan') plans[r.plan_id].voided = true;
                    if (r.kind === 'void_pell_receipt') { receipts[r.receipt_id].voided = true;
                        plans[receipts[r.receipt_id].definition.plan_id].received_minor -= receipts[r.receipt_id].definition.amount_minor; }
                }
                return { plans, receipts };
            };
            const repaymentSummary = state => Object.entries(state.plans).map(([id, p]) => ({ agreed_on: p.definition.on,
                resolve_by: p.definition.resolve_by, voided: p.voided, status: p.status, reviewed_on: p.reviewed_on,
                receipts: Object.values(state.receipts).filter(r => r.definition.plan_id === id).map(r => ({ on: r.definition.on, voided: r.voided })) }));
            const noticeSummary = notices => (notices || []).map(n => {
                const objections = [];
                for (const a of n.actions) {
                    if (a.kind === 'objection') objections.push({ id: a.id, received_on: a.on, outcome: 'pending', considered_on: null });
                    if (a.kind === 'consider') Object.assign(objections.find(o => o.id === a.objection_id), { outcome: a.outcome, considered_on: a.on });
                }
                return { sent_on: n.sent_on, channel: n.channel, voided: n.actions.some(a => a.kind === 'void_notice'),
                    deliveries: n.actions.filter(a => a.kind === 'delivery').map(a => ({ on: a.on, outcome: a.outcome })),
                    objections: objections.map(({ id, ...o }) => o) };
            });
            const view = version => {
                if (!s.ovRecord) return { id: id(90), version: 0, selected_version: 0, summary: null, history: [], sources_current: false };
                const chosen = version ? s.ovRecord.history.find(h => h.version === Number(version)) : s.ovRecord;
                const state = repaymentState(chosen.definition.repayments);
                const summary = d => ({ year: 2026, reviewed_on: d.reviewed_on, action_on: d.action_on, withdrawn: d.withdrawn, status: d.result.status });
                return { id: id(90), version: s.ovRecord.version, selected_version: chosen.version, summary: summary(chosen.definition),
                    notices: noticeSummary(chosen.definition.notices),
                    repayments: repaymentSummary(state),
                    sources_current: !s.ovChanged && !chosen.definition.withdrawn, history: s.ovRecord.history.map(h => ({ version: h.version, recorded_at: '2027-01-06T12:00:00Z', summary: summary(h.definition) })),
                    ...(owner ? {} : { definition: chosen.definition, repayment_state: state, reason: 'FICTIONAL.PRIVATE.ANNUAL.REASON' }) };
            };
            if (s.ovDenied) return route.fulfill({ status: 403, json: { error: 'Fictional denied annual review.' } });
            if (path.endsWith('/procedures/context/')) result = { ...view(), action_id: id(++s.sequence), procedure_rules: rules };
            else if (path.endsWith('/context/')) result = { ...view(), sources: source, result: calculated, rules };
            else if (path.endsWith('/review/')) {
                if (s.late) await new Promise(resolve => setTimeout(resolve, 250));
                s.ovProposal = data.kind === 'withdraw' ? { ...s.ovRecord.definition, withdrawn: true } : data.kind === 'assess' ? {
                    year: 2026, reviewed_on: '2027-01-06', action_on: '2027-01-06', withdrawn: false, reference: data.reference,
                    sources: source, rules, result: calculated, notices: s.ovRecord?.definition.notices || [],
                    repayments: s.ovRecord?.definition.repayments || []
                } : structuredClone(s.ovRecord.definition);
                if (data.kind === 'notice') s.ovProposal.notices.push({ id: data.id, sent_on: data.on, channel: data.channel,
                    reference: data.reference, dispatch_reference: data.dispatch_reference, amount_minor: calculated.review_minor,
                    basis: { version: s.ovRecord.version }, actions: [] });
                else if (['delivery', 'objection', 'consider', 'void_notice'].includes(data.kind)) {
                    s.ovProposal.notices.find(n => n.id === data.notice_id).actions.push(Object.fromEntries(Object.entries(data)
                        .filter(([key]) => !['student_id', 'year', 'version', 'notice_id', 'reason'].includes(key))));
                }
                else if (['repayment_plan', 'repayment_receipt', 'repayment_review', 'void_pell_plan', 'void_pell_receipt'].includes(data.kind)) {
                    const fact = Object.fromEntries(Object.entries(data).filter(([key]) => !['student_id', 'year', 'version', 'reason'].includes(key)));
                    if (data.kind === 'repayment_plan') Object.assign(fact, { schedule: JSON.parse(data.schedule),
                        basis: { version: s.ovRecord.version }, currency: 'USD' });
                    s.ovProposal.repayments.push(fact);
                }
                const state = repaymentState(s.ovProposal.repayments);
                result = { proposal: { definition: s.ovProposal }, repayments: repaymentSummary(state), repayment_state: state,
                    operation_id: id(++s.sequence), review_token: 'fictional-annual-assessment-proof' };
            } else if (path.endsWith('/confirm/')) {
                if (s.ovChanged && ['assess', 'notice', 'repayment_plan'].includes(data.kind)) return route.fulfill({ status: 409, json: { error: 'Fictional annual evidence changed.' } });
                s.ovAccepted ??= new Map();
                if (!s.ovAccepted.has(data.operation_id)) {
                    const version = (s.ovRecord?.version || 0) + 1;
                    const item = { version, definition: s.ovProposal };
                    s.ovRecord = { ...item, history: [item, ...(s.ovRecord?.history || [])] };
                    s.ovAccepted.set(data.operation_id, { id: id(90), version });
                }
                if (s.uncertain) { s.uncertain = false; return route.fulfill({ status: 503, json: { error: 'Fictional lost assessment reply.' } }); }
                result = s.ovAccepted.get(data.operation_id);
            } else result = view(u.searchParams.get('version'));
        }
        if (path.includes('/aid-eligibility/')) {
            if (path.endsWith('/year/')) {
                if (s.denyYear) return route.fulfill({ status: 403, json: { error: 'Fictional denied year inventory.' } });
                result = yearWorklist();
            } else if (path.endsWith('/year/review/')) {
                if (s.late) await new Promise(resolve => setTimeout(resolve, 250));
                const operation = id(++s.sequence);
                s.yearProposal = yearProposal(data, operation);
                result = { proposal: s.yearProposal, operation_id: operation, review_token: 'fictional-year-proof' };
            } else if (path.endsWith('/year/confirm/')) {
                if (!s.yearAccepted.has(data.operation_id)) {
                    if (data.inventory_hash !== yearHash()) return route.fulfill({ status: 409, json: { error: 'Fictional year inventory changed.' } });
                    const items = s.yearProposal.items.map(item => {
                        if (item.id === id(6)) save(item.definition);
                        const row = yearRecords().find(row => row.id === item.id);
                        row.definition = item.definition; row.version += 1;
                        return { id: item.id, version: row.version };
                    });
                    s.yearAccepted.set(data.operation_id, { items }); s.yearAppliedRevision = s.yearRevision;
                }
                if (s.uncertain) { s.uncertain = false; return route.fulfill({ status: 503, json: { error: 'Fictional lost year reply.' } }); }
                result = s.yearAccepted.get(data.operation_id);
            } else if (path.endsWith('/choices/')) {
                const kind = u.searchParams.get('kind');
                if (kind === 'isir' && s.denyRecalculation) return route.fulfill({ status: 403, json: { error: 'Fictional denied calculation source.' } });
                if (kind === 'prior_terms') {
                    if (s.denyPrior) return route.fulfill({ status: 403, json: { error: 'Fictional denied prior-source read.' } });
                    result = s.paginatePrior && !u.searchParams.has('after') ? { items: [], next_after: id(18) }
                        : { items: [
                            { id: id(20), version: s.priorVersion, pursuit_id: id(5), summary: { period: priorPeriod, ...(s.noAwardPrior ? { pell_calculation_outcome: 'no_award' } : {}) } },
                            { id: id(21), version: 1, pursuit_id: id(99), summary: { period: { ...priorPeriod, code: 'FICT.OTHER.PROGRAM' } } },
                            { id: id(6), version: 1, pursuit_id: id(5), summary: { period } }
                        ], next_after: null };
                } else result.items = kind === 'pursuits' ? [{ id: id(5), program, status: 'active' }]
                    : kind === 'terms' ? [period] : [{ id: id(8), year: Number(u.searchParams.get('year')), number: 1, disposition: 'reviewed' }];
            } else if (path.endsWith('/institutional-correction/context/')) {
                if (s.denySchool) return route.fulfill({ status: 403, json: { error: 'Fictional denied financial review.' } });
                if (s.schoolStale) return route.fulfill({ status: 409, json: { error: 'Fictional annual calculations need review.' } });
                result = visible();
            } else if (path.endsWith('/payments/context/')) {
                if (s.denyReconcile) return route.fulfill({ status: 403, json: { error: 'Fictional denied private evidence.' } });
                result = { ...visible(), entry_ids: Array.from({ length: 20 }, (_, n) => id(100 + n + s.record.version * 20)) };
            } else if (path.endsWith('/context/')) {
                if (s.denyContext) return route.fulfill({ status: 403, json: { error: 'Fictional denied release-year context.' } });
                result = { ...context, version: s.record?.version || 0 };
            }
            else if (path.endsWith('/review/')) {
                if (s.late) await new Promise(resolve => setTimeout(resolve, 250));
                s.proposal = definition(data); result = { proposal: { id: id(6), definition: s.proposal }, operation_id: id(++s.sequence), review_token: 'fictional-eligibility-proof' };
            } else if (path.endsWith('/confirm/')) {
                if (s.denyReconcile || s.denySchool || s.denyContext) return route.fulfill({ status: 403, json: { error: 'Fictional denied private evidence.' } });
                if (data.pell_payment_scope === 'reviewed_formula_one_terms' && (data.pell_payment_prior_reviews || []).some(row => row.version !== s.priorVersion)) return route.fulfill({ status: 409, json: { error: 'Fictional prior source changed.' } });
                if (!s.accepted.has(data.operation_id)) {
                    save(s.proposal); s.accepted.set(data.operation_id, { id: id(6), version: s.record.version });
                }
                if (s.uncertain) { s.uncertain = false; return route.fulfill({ status: 503, json: { error: 'Fictional lost reply.' } }); }
                result = s.accepted.get(data.operation_id);
            } else if (path.endsWith(`/${id(6)}/`)) result = visible(u.searchParams.get('version'));
            else result = { items: s.record ? [visible()] : [], next_after: null, years: owner ? [] : releaseYear ? [2027, 2026] : [2026], calculation_years: [2026] };
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    if (owner) {
        await page.goto('/portal/student/progress/', { waitUntil: 'domcontentloaded' });
        await page.getByRole('button', { name: 'Federal aid eligibility', exact: true }).click();
    } else {
        await page.goto('/admin/workspace/students/', { waitUntil: 'domcontentloaded' });
        await page.getByRole('searchbox', { name: 'Search this workspace' }).fill('Alex');
        await page.getByRole('button', { name: 'Search', exact: true }).click();
        await page.locator('.record-link').first().click(); await recordAction(page, 'Federal aid eligibility');
    }
    return s;
}
async function begin(page) {
    await page.getByRole('button', { name: 'Start eligibility review', exact: true }).click();
    await page.getByLabel('Program pursuit', { exact: true }).selectOption(id(5));
    await page.getByLabel('Covered term', { exact: true }).selectOption(id(7));
    await page.getByLabel('Matched ISIR application', { exact: true }).selectOption(id(8));
    await page.getByRole('button', { name: 'Load review evidence', exact: true }).click();
    await expect(page.getByLabel('General review outcome', { exact: true })).toBeVisible();
}
async function fill(page, today = '2026-12-21') {
    const statuses = page.locator('select').filter({ has: page.locator('option[value="unknown"]') });
    for (const control of await statuses.all()) await control.selectOption('satisfied');
    for (const control of await page.locator('input[type="date"]:enabled').all()) await control.fill(today);
    for (const control of await page.locator('input[type="text"]:not([inputmode="decimal"]):enabled').all()) await control.fill('FICTIONAL.PRIVATE.<script>reference</script>');
    if (await page.getByLabel('Actual COD lifetime use (%)', { exact: true }).count()) {
        await page.getByLabel('Actual COD lifetime use (%)', { exact: true }).fill('599.999');
        await page.getByLabel('Pell review outcome', { exact: true }).selectOption('clear');
    }
    await page.getByLabel('General review outcome', { exact: true }).selectOption('clear');
    await page.getByLabel('Message visible to the student', { exact: true }).fill('Your general review is complete.');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional qualified review.');
    await page.getByLabel('I am authorized and qualified', { exact: false }).check();
    if (await page.getByLabel('I qualified the Pell-specific findings', { exact: false }).count()) await page.getByLabel('I qualified the Pell-specific findings', { exact: false }).check();
}
async function review(page) { await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click(); }

async function releaseFixture(page, owner = false, cost = false) {
    return fixture(page, owner, owner, owner, cost, false, false, false, false, false, false, true);
}

test('2027 release-year selection reloads its own choices and clears earlier selections', async ({ page }) => {
    const s = await releaseFixture(page);
    await page.getByRole('button', { name: 'Start eligibility review', exact: true }).click();
    const year = page.getByLabel('Award year', { exact: true });
    await expect(year).toBeEnabled(); await expect(year).toHaveValue('2027');
    await page.getByLabel('Program pursuit', { exact: true }).selectOption(id(5));
    await page.getByLabel('Covered term', { exact: true }).selectOption(id(7));
    await year.selectOption('2026'); await expect(year).toBeEnabled();
    await expect(page.getByLabel('Program pursuit', { exact: true })).toHaveValue('');
    await expect(page.getByLabel('Covered term', { exact: true })).toHaveValue('');
    await expect(page.getByLabel('Matched ISIR application', { exact: true })).toHaveValue('');
    await year.selectOption('2027'); await expect(year).toBeEnabled();
    for (const value of ['2026', '2027']) expect(s.calls.filter(c => c.path.endsWith('/choices/') && c.query.year === value)).toHaveLength(value === '2027' ? 6 : 3);
    expect(s.calls.filter(c => c.path.endsWith('/context/'))).toEqual([]);
    expect(s.errors).toEqual([]);
});

test('2027 release-year Pell evidence excludes unqualified calculations and preserves its exact uncertain receipt', async ({ page }) => {
    const s = await releaseFixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await expect(page.getByLabel('Include an annual Pell cost calculation', { exact: true })).toBeVisible();
    for (const label of ['Include a Pell Scheduled Award calculation', 'Include a Pell Formula 1 term calculation', 'Include a Pell payment-limit review']) {
        await expect(page.getByLabel(label, { exact: true })).toHaveCount(0);
    }
    await fill(page, '2027-08-01'); await review(page); s.uncertain = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry confirmation', exact: true })).toBeVisible();
    await expect(page.getByLabel('Private staff reason', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Retry confirmation', exact: true }).click();
    await expect(page.getByText('Pell review clear', { exact: true })).toBeVisible();
    expect(s.record.definition.year).toBe(2027); expect(s.record.definition.pell_review.cost_review).toBeNull();
    const calls = s.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(calls).toHaveLength(2); expect(calls[0].data).toEqual(calls[1].data);
    expect(calls[0].data.year).toBe(2027); expect(calls[0].csrf).toBe('fictional-test-token');
    expect(s.errors).toEqual([]);
});

test('2027 release-year evidence clears denied private drafts and supports narrow enlarged keyboard review', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await releaseFixture(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' }); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page, '2027-08-01');
    await page.getByLabel('Actual COD lifetime use (%)', { exact: true }).focus(); await page.keyboard.press('Tab');
    await expect(page.getByLabel('Pell review outcome', { exact: true })).toBeFocused();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await review(page); s.denyContext = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByLabel('Private staff reason', { exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Actual COD lifetime use (%)', { exact: true })).toHaveCount(0);
    expect(s.record).toBeNull(); expect(s.errors).toEqual([]);
});

test('2027 release-year owner sees only the dated private summary and no staff mutation', async ({ page }) => {
    const s = await releaseFixture(page, true);
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    await expect(page.getByText('Pell review clear', { exact: true })).toBeVisible();
    const text = await page.locator('#campus-dialog').innerText();
    expect(text).toContain('2027'); expect(text).not.toContain('PRIVATE'); expect(text).not.toContain('599.999');
    await expect(page.getByRole('button', { name: 'Record new review', exact: true })).toHaveCount(0);
    expect(s.calls.every(c => !c.path.endsWith('/review/') && !c.path.endsWith('/confirm/'))).toBe(true);
    expect((await new AxeBuilder({ page }).include('#campus-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await page.getByRole('button', { name: 'Back to eligibility reviews', exact: true }).click();
    await page.getByRole('button', { name: 'Annual Pell overpayment assessment', exact: true }).click();
    await expect(page.getByLabel('Award year', { exact: true })).toHaveValue('2026');
    await expect(page.getByLabel('Award year', { exact: true }).locator('option[value="2027"]')).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

test('staff reviews exact evidence, revises the draft and confirms with contextual returns', async ({ page }) => {
    const s = await fixture(page); await begin(page); await fill(page); await review(page);
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toBeVisible();
    await page.getByLabel('Private staff reason', { exact: true }).fill('A revised fictional review.');
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await review(page); await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByText('Recorded sources are current', { exact: true })).toBeVisible();
    expect(s.record.summary.outcome).toBe('clear'); expect(s.errors).toEqual([]);
    expect(s.calls.find(c => c.path.endsWith('/confirm/')).csrf).toBe('fictional-test-token');
    await page.getByRole('button', { name: 'Back to eligibility reviews', exact: true }).click();
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByText('Student activity', { exact: true })).toBeVisible();
});

test('uncertain confirmation retains the exact original operation for retry', async ({ page }) => {
    const s = await fixture(page); await begin(page); await fill(page); await review(page); s.uncertain = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry confirmation', exact: true })).toBeVisible();
    await expect(page.getByLabel('Private staff reason', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Retry confirmation', exact: true }).click();
    await expect(page.getByText('Recorded sources are current', { exact: true })).toBeVisible();
    const calls = s.calls.filter(c => c.path.endsWith('/confirm/')); expect(calls).toHaveLength(2); expect(calls[0].data).toEqual(calls[1].data);
});

test('owner sees a private read-only summary and its retained history', async ({ page }) => {
    const s = await fixture(page, true); await page.getByRole('button', { name: 'View review', exact: true }).click();
    await expect(page.getByText('Your general review is complete.', { exact: true })).toBeVisible();
    expect(await page.locator('#campus-dialog').innerText()).not.toContain('PRIVATE');
    await expect(page.getByRole('button', { name: 'Record new review', exact: true })).toHaveCount(0);
    expect(s.calls.every(c => !c.path.endsWith('/review/') && !c.path.endsWith('/confirm/'))).toBe(true);
    await page.getByRole('button', { name: /Review version 1/ }).click(); expect(s.errors).toEqual([]);
    expect((await new AxeBuilder({ page }).include('#campus-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
});

test('narrow enlarged review is labeled, reflows and supports keyboard review', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await fixture(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' }); await begin(page);
    const first = page.locator('select').first(); await first.focus(); await page.keyboard.press('Tab');
    await expect(page.getByLabel('Private staff reason', { exact: true })).toHaveValue('');
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('stale sources remain visible while a reasoned void preserves earlier review access', async ({ page }) => {
    const s = await fixture(page, false, true); s.changed = true;
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    await expect(page.getByText('Source evidence has changed', { exact: false })).toBeVisible();
    if (process.env.ETSIS_ELIGIBILITY_PREVIEW) await page.locator('#record-drawer').screenshot({ path: process.env.ETSIS_ELIGIBILITY_PREVIEW });
    await page.getByRole('button', { name: 'Void mistaken review', exact: true }).click();
    await page.getByLabel('Message visible to the student', { exact: true }).fill('A mistaken review was withdrawn.');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional correction.');
    await review(page); await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Review voided', exact: true })).toBeVisible();
    await page.getByRole('button', { name: /Review version 1/ }).click();
    await expect(page.getByText('Earlier recorded review.', { exact: false })).toBeVisible(); expect(s.errors).toEqual([]);
});


test('Pell findings review, correction and explicit removal retain the earlier outcome', async ({ page }) => {
    const s = await fixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page); await review(page);
    await expect(page.getByText('Pell review clear', { exact: true }).last()).toBeVisible();
    await page.getByLabel('Actual COD lifetime use (%)', { exact: true }).fill('500.125');
    await expect(page.getByLabel('I qualified the Pell-specific findings', { exact: false })).not.toBeChecked();
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await page.getByLabel('I qualified the Pell-specific findings', { exact: false }).check();
    await review(page); await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    expect(s.record.definition.pell_review.leu_milli).toBe(500125);
    await page.getByRole('button', { name: 'Record new review', exact: true }).click();
    await page.getByRole('button', { name: 'Load review evidence', exact: true }).click();
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).uncheck();
    const remove = page.getByLabel('Remove the current Pell review and retain its earlier history', { exact: true });
    await expect(remove).toBeVisible(); expect(await remove.evaluate(el => el.required)).toBe(true);
    await remove.check(); await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional mistaken Pell association.');
    await page.getByLabel('I am authorized and qualified', { exact: false }).check();
    await review(page); await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByText('No Pell review recorded in this version', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: /Review version 1/ }).click();
    await expect(page.getByText('Pell review clear', { exact: true })).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('Pell owner summary withholds lifetime use and private findings', async ({ page }) => {
    const s = await fixture(page, true, true, true);
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    await expect(page.getByText('Pell review clear', { exact: true })).toBeVisible();
    const text = await page.locator('#campus-dialog').innerText();
    expect(text).not.toContain('599.999'); expect(text).not.toContain('PRIVATE');
    await expect(page.getByLabel('Actual COD lifetime use (%)', { exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

test('Pell enlarged narrow editor is labeled and reflows', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await fixture(page); await begin(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await page.getByLabel('Actual COD lifetime use (%)', { exact: true }).focus();
    await page.keyboard.press('Tab'); await expect(page.getByLabel('Pell review outcome', { exact: true })).toBeFocused();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(s.errors).toEqual([]);
});


async function annualFields(page) {
    await page.getByLabel('Include an annual Pell cost calculation', { exact: true }).check();
    await page.getByLabel('Supported cost circumstances', { exact: true }).selectOption('ordinary_at_least_half_time');
    await page.getByLabel('Academic-year credit unit', { exact: true }).selectOption('semester');
    for (const [label, value] of [['Credit hours in the academic year', '24'], ['Full-time credit hours in the covered term', '12'],
        ['Instructional weeks in the academic year', '30'], ['Instructional weeks in the covered term', '15'],
        ['Tuition (USD)', '9000.00'], ['Housing (USD)', '1000.00'], ['Food (USD)', '500.00'],
        ['Private annual-cost qualification reference', 'FICTIONAL.PRIVATE.COST.REVIEW']]) await page.getByLabel(label, { exact: true }).fill(value);
    await page.getByLabel('I verified the supported circumstances', { exact: false }).check();
    await page.getByLabel('I qualified the Pell-specific findings', { exact: false }).check();
}

async function separateCostFields(page) {
    await page.getByLabel('Annual cost proration method', { exact: true }).selectOption('separate_hours_weeks');
    for (const [label, value] of [['Full-time credit hours in the covered term', '18'],
        ['Instructional weeks in the covered term', '20'], ['Tuition (USD)', '4500.00'],
        ['Housing (USD)', '5000.00'], ['Food (USD)', '1000.00']]) {
        await page.getByLabel(label, { exact: true }).fill(value);
    }
    await page.getByLabel('I verified the separate hours and weeks associations', { exact: false }).check();
    await page.getByLabel('I verified the supported circumstances', { exact: false }).check();
    await page.getByLabel('I qualified the Pell-specific findings', { exact: false }).check();
}

test('2027 separate cost proration reviews both exact groups and retries the same confirmed operation', async ({ page }) => {
    const s = await releaseFixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page, '2027-08-01'); await annualFields(page); await separateCostFields(page);
    await review(page);
    await expect(page.getByText('$15,000.00', { exact: true })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Costs associated with credit hours', exact: true })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Costs associated with instructional weeks', exact: true })).toBeVisible();
    await expect(page.getByText(/undefined\/undefined/)).toHaveCount(0);
    s.uncertain = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry confirmation', exact: true })).toBeVisible();
    await expect(page.getByLabel('Annual cost proration method', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Retry confirmation', exact: true }).click();
    const calls = s.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(calls).toHaveLength(2); expect(calls[0].data).toEqual(calls[1].data);
    expect(calls[0].data.pell_cost_method).toBe('separate_hours_weeks');
    expect(calls[0].data.pell_separate_licensing).toBeNull();
    expect(calls[0].data.pell_separate_qualified).toBe(true);
    expect(calls[0].data.include_scheduled).toBe(false); expect(s.errors).toEqual([]);
});

test('2027 separate cost proration requires an actual licensing association and renewed component qualification', async ({ page }) => {
    const s = await releaseFixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page, '2027-08-01'); await annualFields(page); await separateCostFields(page);
    const licensing = page.getByLabel('Qualified licensing cost association', { exact: true });
    await expect(licensing).toBeDisabled();
    await page.getByLabel('Professional licensing or certification (USD)', { exact: true }).fill('300.00');
    await expect(licensing).toBeEnabled(); await expect(licensing).toHaveValue('');
    await expect(page.getByLabel('I verified the separate hours and weeks associations', { exact: false })).not.toBeChecked();
    for (const label of ['I verified the separate hours and weeks associations', 'I verified the supported circumstances', 'I qualified the Pell-specific findings']) {
        await page.getByLabel(label, { exact: false }).check();
    }
    await review(page); expect(s.calls.filter(c => c.path.endsWith('/review/'))).toHaveLength(0);
    await licensing.selectOption('hours');
    for (const label of ['I verified the separate hours and weeks associations', 'I verified the supported circumstances', 'I qualified the Pell-specific findings']) {
        await page.getByLabel(label, { exact: false }).check();
    }
    await review(page);
    expect(s.calls.find(c => c.path.endsWith('/review/')).data.pell_separate_licensing).toBe('hours');
    expect(s.errors).toEqual([]);
});

test('2027 separate cost proration clears changed proofs and omits unused component classifications', async ({ page }) => {
    const s = await releaseFixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page, '2027-08-01'); await annualFields(page); await separateCostFields(page);
    await review(page);
    await page.getByLabel('Private annual-cost qualification reference', { exact: true }).fill('FICTIONAL.PRIVATE.CHANGED.COST');
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('I verified the separate hours and weeks associations', { exact: false })).not.toBeChecked();
    await page.getByLabel('Annual cost proration method', { exact: true }).selectOption('total_lesser_fraction');
    await expect(page.getByLabel('I verified the separate hours and weeks associations', { exact: false })).toBeHidden();
    await page.getByLabel('I verified the supported circumstances', { exact: false }).check();
    await page.getByLabel('I qualified the Pell-specific findings', { exact: false }).check();
    await review(page);
    const data = s.calls.filter(c => c.path.endsWith('/review/')).at(-1).data;
    expect(data.pell_cost_method).toBe('total_lesser_fraction');
    expect(data).not.toHaveProperty('pell_separate_licensing');
    expect(data).not.toHaveProperty('pell_separate_qualified'); expect(s.errors).toEqual([]);
});

test('2027 separate cost proration clears denied private drafts and classifications', async ({ page }) => {
    const s = await releaseFixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page, '2027-08-01'); await annualFields(page); await separateCostFields(page);
    await review(page); s.denyContext = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByLabel('Qualified licensing cost association', { exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Private annual-cost qualification reference', { exact: true })).toHaveCount(0);
    expect(s.record).toBeNull(); expect(s.errors).toEqual([]);
});

test('2027 separate cost proration supports narrow enlarged keyboard controls and exact group disclosures', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await releaseFixture(page); await begin(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page, '2027-08-01'); await annualFields(page); await separateCostFields(page);
    await page.getByLabel('Annual cost proration method', { exact: true }).focus(); await page.keyboard.press('Tab');
    await expect(page.getByLabel('Academic-year credit unit', { exact: true })).toBeFocused();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await review(page);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('2027 separate cost proration owner view withholds method groups and component qualifications', async ({ page }) => {
    const s = await releaseFixture(page, true, true);
    const cost = s.record.definition.pell_review.cost_review;
    cost.method = 'separate_hours_weeks';
    cost.separate = { licensing_basis: 'hours', qualified: true };
    cost.result.annual_display_minor = 1500000;
    cost.result.groups = { hours: { source_total_minor: 450000 }, weeks: { source_total_minor: 600000 } };
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    await expect(page.getByText('$15,000.00', { exact: true })).toBeVisible();
    const text = await page.locator('#campus-dialog').innerText();
    for (const privateText of ['PRIVATE', 'licensing', 'associations', 'Costs associated', 'Annual cost proration method']) expect(text).not.toContain(privateText);
    expect(s.calls.every(c => !c.path.endsWith('/review/') && !c.path.endsWith('/confirm/'))).toBe(true);
    expect(s.errors).toEqual([]);
});

test('annual Pell costs review exact values and require explicit removal with retained history', async ({ page }) => {
    const s = await fixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check(); await fill(page); await annualFields(page);
    await review(page); await expect(page.getByRole('heading', { name: 'Annual Pell cost basis (USD)', exact: true })).toBeVisible();
    await expect(page.getByText('$21,000.00', { exact: true })).toBeVisible();
    await page.getByLabel('Tuition (USD)', { exact: true }).fill('9000.01');
    await expect(page.getByLabel('I verified the supported circumstances', { exact: false })).not.toBeChecked();
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await page.getByLabel('I verified the supported circumstances', { exact: false }).check();
    await page.getByLabel('I qualified the Pell-specific findings', { exact: false }).check();
    await review(page); await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    expect(s.record.definition.pell_review.cost_review.costs.tuition).toBe(900001);
    await page.getByRole('button', { name: 'Record new review', exact: true }).click();
    await page.getByRole('button', { name: 'Load review evidence', exact: true }).click();
    await page.getByLabel('Include an annual Pell cost calculation', { exact: true }).uncheck();
    const remove = page.getByLabel('Remove the annual Pell cost calculation and retain its history', { exact: true });
    await expect(remove).toBeVisible(); expect(await remove.evaluate(el => el.required)).toBe(true);
    await remove.check(); await fill(page); await review(page);
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    expect(s.record.definition.pell_review.cost_review).toBeNull();
    await page.getByRole('button', { name: /Review version 1/ }).click();
    await expect(page.getByText('$21,000.02', { exact: true })).toBeVisible(); expect(s.errors).toEqual([]);
});

test('2027 annual costs review their own publication without exposing award or payment controls', async ({ page }) => {
    const s = await releaseFixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page, '2027-08-01'); await annualFields(page);
    await expect(page.getByText('fictional-reviewed-cost-2027-edition', { exact: false })).toBeVisible();
    await expect(page.getByText('Annual award and payment calculations remain unavailable', { exact: false })).toBeVisible();
    await expect(page.getByLabel('Include a Pell Scheduled Award calculation', { exact: true })).toHaveCount(0);
    await review(page); await expect(page.getByText('$21,000.00', { exact: true })).toBeVisible();
    s.uncertain = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry confirmation', exact: true })).toBeVisible();
    await expect(page.getByLabel('Tuition (USD)', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Retry confirmation', exact: true }).click();
    const cost = s.record.definition.pell_review.cost_review;
    expect(cost.edition).toBe('fictional-reviewed-cost-2027-edition'); expect(cost.result.annual_display_minor).toBe(2100000);
    const calls = s.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(calls).toHaveLength(2); expect(calls[0].data).toEqual(calls[1].data); expect(calls[0].data.include_scheduled).toBe(false);
    await page.getByRole('button', { name: 'Record new review', exact: true }).click();
    await page.getByRole('button', { name: 'Load review evidence', exact: true }).click();
    await page.getByLabel('Include an annual Pell cost calculation', { exact: true }).uncheck();
    await page.getByLabel('Remove the annual Pell cost calculation and retain its history', { exact: true }).check();
    await fill(page, '2027-08-01'); await review(page);
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    expect(s.record.definition.pell_review.cost_review).toBeNull();
    await page.getByRole('button', { name: /Review version 1/ }).click();
    await expect(page.getByText('$21,000.00', { exact: true })).toBeVisible(); expect(s.errors).toEqual([]);
});

test('2027 annual costs keep a minimized owner result without institutional expense evidence', async ({ page }) => {
    const s = await releaseFixture(page, true, true);
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    await expect(page.getByText('$21,000.00', { exact: true })).toBeVisible();
    const text = await page.locator('#campus-dialog').innerText();
    for (const privateText of ['PRIVATE', '9,000', 'Academic-year credit unit', 'fictional-reviewed-cost', 'Retained cost rule sources']) expect(text).not.toContain(privateText);
    expect(s.calls.every(c => !c.path.endsWith('/review/') && !c.path.endsWith('/confirm/'))).toBe(true);
    expect(s.errors).toEqual([]);
});

async function lessHalfFields(page, living = true) {
    await page.getByLabel('Supported cost circumstances', { exact: true }).selectOption('ordinary_less_than_half_time');
    await page.getByLabel('Personal expenses (USD)', { exact: true }).fill('0.00');
    if (living) {
        await page.getByLabel('Include the institution-approved housing and food allowance', { exact: true }).check();
        for (const [label, value] of [['Prior allowance semesters, all schools', '2'],
            ['Additional prior allowance quarters, all schools', '0'],
            ['Consecutive prior allowance semesters at this school', '1'],
            ['Additional consecutive prior allowance quarters at this school', '0'],
            ['Actual allowance-history review date', '2027-08-01'],
            ['Private complete allowance-history reference', 'FICTIONAL.PRIVATE.COMPLETE.ALLOWANCE']]) {
            await page.getByLabel(label, { exact: true }).fill(value);
        }
        await page.getByLabel('I verified complete prior housing and food allowance use', { exact: false }).check();
    } else {
        await page.getByLabel('Housing (USD)', { exact: true }).fill('0.00');
        await page.getByLabel('Food (USD)', { exact: true }).fill('0.00');
    }
    await page.getByLabel('I verified the supported circumstances', { exact: false }).check();
    await page.getByLabel('I qualified the Pell-specific findings', { exact: false }).check();
}

test('2027 less-than-half-time costs review exact allowance limits and retry the original operation', async ({ page }) => {
    const s = await releaseFixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page, '2027-08-01'); await annualFields(page); await lessHalfFields(page);
    await review(page);
    await expect(page.getByText('Semester-equivalent total including this term: 3 / 3', { exact: true })).toBeVisible();
    await expect(page.getByText('Semester-equivalent consecutive use including this term: 2 / 2', { exact: true })).toBeVisible();
    s.uncertain = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry confirmation', exact: true })).toBeVisible();
    await expect(page.getByLabel('Private complete allowance-history reference', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Retry confirmation', exact: true }).click();
    const calls = s.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(calls).toHaveLength(2); expect(calls[0].data).toEqual(calls[1].data);
    expect(calls[0].data.pell_lth_prior_total).toBe(6); expect(calls[0].data.pell_lth_prior_consecutive).toBe(3);
    expect(calls[0].data).not.toHaveProperty('pell_lth_total_semesters');
    expect(s.record.definition.pell_review.cost_review.less_half.history.prior_total_thirds).toBe(6);
    expect(s.errors).toEqual([]);
});

test('2027 less-than-half-time costs can deliberately exclude living expenses without supplying history', async ({ page }) => {
    const s = await releaseFixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page, '2027-08-01'); await annualFields(page); await lessHalfFields(page, false);
    await expect(page.getByLabel('Private complete allowance-history reference', { exact: true })).toBeDisabled();
    await review(page); await expect(page.getByText('$18,000.00', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    expect(s.record.definition.pell_review.cost_review.less_half.history).toBeNull();
    const data = s.calls.find(c => c.path.endsWith('/confirm/')).data;
    expect(data.pell_lth_include_living).toBe(false); expect(data).not.toHaveProperty('pell_lth_reference');
    expect(s.errors).toEqual([]);
});

test('2027 less-than-half-time costs require deliberate history and clear changed qualifications and denied evidence', async ({ page }) => {
    const s = await releaseFixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page, '2027-08-01'); await annualFields(page);
    await page.getByLabel('Supported cost circumstances', { exact: true }).selectOption('ordinary_less_than_half_time');
    await page.getByLabel('Include the institution-approved housing and food allowance', { exact: true }).check();
    await review(page); expect(s.calls.filter(c => c.path.endsWith('/review/'))).toHaveLength(0);
    await lessHalfFields(page); await review(page);
    await page.getByLabel('Additional prior allowance quarters, all schools', { exact: true }).fill('1');
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('I verified complete prior housing and food allowance use', { exact: false })).not.toBeChecked();
    await page.getByLabel('Additional prior allowance quarters, all schools', { exact: true }).fill('0');
    await page.getByLabel('I verified complete prior housing and food allowance use', { exact: false }).check();
    await page.getByLabel('I verified the supported circumstances', { exact: false }).check();
    await page.getByLabel('I qualified the Pell-specific findings', { exact: false }).check();
    await review(page); s.denyContext = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByLabel('Private complete allowance-history reference', { exact: true })).toHaveCount(0);
    expect(s.record).toBeNull(); expect(s.errors).toEqual([]);
});

test('2027 less-than-half-time history controls and reviewed disclosures support enlarged narrow keyboard use', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await releaseFixture(page); await begin(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page, '2027-08-01'); await annualFields(page); await lessHalfFields(page);
    await page.getByLabel('Private complete allowance-history reference', { exact: true }).focus();
    await page.keyboard.press('Tab');
    await expect(page.getByLabel('I verified complete prior housing and food allowance use', { exact: false })).toBeFocused();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await review(page); await page.getByText('Inspect retained institutional allowance decisions', { exact: true }).click();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('2027 less-than-half-time prior semester and quarter counts preserve exact equivalence', async ({ page }) => {
    const s = await releaseFixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page, '2027-08-01'); await annualFields(page); await lessHalfFields(page);
    await page.getByLabel('Prior allowance semesters, all schools', { exact: true }).fill('1');
    await page.getByLabel('Additional prior allowance quarters, all schools', { exact: true }).fill('1');
    await page.getByLabel('Consecutive prior allowance semesters at this school', { exact: true }).fill('0');
    await page.getByLabel('Additional consecutive prior allowance quarters at this school', { exact: true }).fill('1');
    await page.getByLabel('I verified complete prior housing and food allowance use', { exact: false }).check();
    await page.getByLabel('I verified the supported circumstances', { exact: false }).check();
    await page.getByLabel('I qualified the Pell-specific findings', { exact: false }).check();
    await review(page);
    await expect(page.getByText('Semester-equivalent total including this term: 2 ⅔ / 3', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    const data = s.calls.find(c => c.path.endsWith('/confirm/')).data;
    expect(data.pell_lth_prior_total).toBe(5); expect(data.pell_lth_prior_consecutive).toBe(2);
    expect(s.errors).toEqual([]);
});

test('2027 less-than-half-time owner amounts withhold allowance history and staff controls', async ({ page }) => {
    const s = await releaseFixture(page, true, true);
    const cost = s.record.definition.pell_review.cost_review;
    cost.scope = 'ordinary_less_than_half_time';
    cost.less_half = { include_living: true, history: { reference: 'FICTIONAL.PRIVATE.ALLOWANCE.OWNER',
        prior_total_thirds: 6, prior_consecutive_thirds: 3 } };
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    await expect(page.getByText('$21,000.00', { exact: true })).toBeVisible();
    const text = await page.locator('#campus-dialog').innerText();
    for (const privateText of ['PRIVATE', 'Prior allowance', 'Semester-equivalent', 'allowance decisions']) expect(text).not.toContain(privateText);
    await expect(page.getByLabel('Include the institution-approved housing and food allowance', { exact: true })).toHaveCount(0);
    expect(s.calls.every(c => !c.path.endsWith('/review/') && !c.path.endsWith('/confirm/'))).toBe(true);
    expect(s.errors).toEqual([]);
});

test('2027 annual costs reflow with enlarged text and clear changed qualifications and denied drafts', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await releaseFixture(page); await begin(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page, '2027-08-01'); await annualFields(page);
    await page.getByLabel('Food (USD)', { exact: true }).focus(); await page.keyboard.press('Tab');
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await review(page);
    await page.getByText('Retained cost rule sources', { exact: true }).click();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await page.getByLabel('Tuition (USD)', { exact: true }).fill('8000.00');
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('I verified the supported circumstances', { exact: false })).not.toBeChecked();
    await page.getByLabel('I verified the supported circumstances', { exact: false }).check();
    await page.getByLabel('I qualified the Pell-specific findings', { exact: false }).check();
    await review(page); s.denyContext = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByLabel('Private annual-cost qualification reference', { exact: true })).toHaveCount(0);
    expect(s.record).toBeNull(); expect(s.errors).toEqual([]);
});

test('annual Pell owner result withholds costs and qualification evidence', async ({ page }) => {
    const s = await fixture(page, true, true, true, true);
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    await expect(page.getByText('$21,000.00', { exact: true })).toBeVisible();
    const text = await page.locator('#campus-dialog').innerText();
    expect(text).not.toContain('PRIVATE'); expect(text).not.toContain('9,000');
    expect(text).not.toContain('Academic-year credit unit'); expect(s.errors).toEqual([]);
});

test('annual Pell editor supports enlarged narrow keyboard use and accessible labels', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await fixture(page); await begin(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await page.getByLabel('Include an annual Pell cost calculation', { exact: true }).check();
    await page.getByLabel('Supported cost circumstances', { exact: true }).focus(); await page.keyboard.press('Tab');
    await expect(page.getByLabel('Annual cost proration method', { exact: true })).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(page.getByLabel('Academic-year credit unit', { exact: true })).toBeFocused();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true); expect(s.errors).toEqual([]);
});


async function scheduledFields(page) {
    await page.getByLabel('Include a Pell Scheduled Award calculation', { exact: true }).check();
    await page.getByLabel('I reviewed the actual ISIR indicators', { exact: false }).check();
    await page.getByLabel('I verified the supported circumstances', { exact: false }).check();
    await page.getByLabel('I qualified the Pell-specific findings', { exact: false }).check();
}

test('Scheduled Award review binds actual sources, invalidates changes and retains explicit removal history', async ({ page }) => {
    const s = await fixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page); await annualFields(page); await scheduledFields(page); await review(page);
    await expect(page.getByRole('heading', { name: 'Full-time Pell Scheduled Award calculation', exact: true })).toBeVisible();
    await expect(page.getByText('$7,395.00', { exact: true }).first()).toBeVisible();
    await page.getByLabel('Private staff reason', { exact: true }).fill('A revised fictional calculation review.');
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('I reviewed the actual ISIR indicators', { exact: false })).not.toBeChecked();
    await scheduledFields(page); await review(page);
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    expect(s.calls.find(c => c.path.endsWith('/confirm/')).data.include_scheduled).toBe(true);
    await page.getByRole('button', { name: 'Record new review', exact: true }).click();
    await page.getByRole('button', { name: 'Load review evidence', exact: true }).click();
    await page.getByLabel('Include a Pell Scheduled Award calculation', { exact: true }).uncheck();
    const remove = page.getByLabel('Remove the Scheduled Award calculation and retain its history', { exact: true });
    await expect(remove).toBeVisible(); expect(await remove.evaluate(el => el.required)).toBe(true); await remove.check();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional scheduled calculation removal.');
    await page.getByLabel('I am authorized and qualified', { exact: false }).check();
    await page.getByLabel('I verified the supported circumstances', { exact: false }).check();
    await page.getByLabel('I qualified the Pell-specific findings', { exact: false }).check();
    await review(page); await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    expect(s.record.definition.pell_review.scheduled_review).toBeNull();
    await page.getByRole('button', { name: /Review version 1/ }).click();
    await expect(page.getByRole('heading', { name: 'Full-time Pell Scheduled Award calculation', exact: true })).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('Scheduled Award owner summary withholds raw FAFSA data and explains payment limits', async ({ page }) => {
    const s = await fixture(page, true, true, true, true, true);
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    await expect(page.getByText('$7,395.00', { exact: true }).first()).toBeVisible();
    const text = await page.locator('#campus-dialog').innerText();
    expect(text).not.toContain('PRIVATE'); expect(text).not.toContain('Recorded SAI');
    expect(text).not.toContain('Maximum Pell indicator'); expect(text).toContain('not an aid offer');
    expect(s.errors).toEqual([]);
});

test('Scheduled Award editor supports narrow enlarged keyboard use and accessible qualification', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await fixture(page); await begin(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await page.getByLabel('Include an annual Pell cost calculation', { exact: true }).check();
    const enabled = page.getByLabel('Include a Pell Scheduled Award calculation', { exact: true });
    await enabled.check(); await enabled.focus(); await page.keyboard.press('Tab');
    await expect(page.getByLabel('I reviewed the actual ISIR indicators', { exact: false })).toBeFocused();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(s.errors).toEqual([]);
});

async function termFields(page) {
    await page.getByLabel('Include a Pell Formula 1 term calculation', { exact: true }).check();
    await page.getByLabel('Supported term circumstances', { exact: true }).selectOption('traditional_formula_one');
    await page.getByLabel('Covered term in the traditional calendar', { exact: true }).selectOption('spring');
    for (const [label, value] of [['Actual instructional weeks from fall through spring', '30'],
        ['Minimum eligible credits for full-time Pell enrollment', '12'], ['Reviewed eligible credits for this term', '9'],
        ['Enrollment evidence date', '2026-12-21'], ['Private term and enrollment qualification reference', 'FICTIONAL.PRIVATE.<script>TERM</script>']]) {
        await page.getByLabel(label, { exact: true }).fill(value);
    }
    await page.getByLabel('I verified the actual Formula 1 program/calendar', { exact: false }).check();
    await scheduledFields(page);
}

test('Formula 1 term review invalidates changed evidence, retries its original operation and retains removal history', async ({ page }) => {
    const s = await fixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page); await annualFields(page); await scheduledFields(page); await termFields(page); await review(page);
    await expect(page.getByRole('heading', { name: 'Pell Formula 1 term calculation', exact: true })).toBeVisible();
    await expect(page.getByText('Covered-term formula basis (USD): $2,773.13', { exact: true })).toBeVisible();
    await page.getByLabel('Reviewed eligible credits for this term', { exact: true }).fill('7');
    await expect(page.getByLabel('I verified the actual Formula 1 program/calendar', { exact: false })).not.toBeChecked();
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await termFields(page); await review(page); s.uncertain = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByLabel('Reviewed eligible credits for this term', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Retry confirmation', exact: true }).click();
    const accepted = s.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(accepted[0].data).toEqual(accepted[1].data); expect(accepted[0].csrf).toBe('fictional-test-token');
    await page.getByRole('button', { name: 'Record new review', exact: true }).click();
    await page.getByRole('button', { name: 'Load review evidence', exact: true }).click();
    await page.getByLabel('Include a Pell Formula 1 term calculation', { exact: true }).uncheck();
    const remove = page.getByLabel('Remove the Pell term calculation and retain its history', { exact: true });
    await expect(remove).toBeVisible(); expect(await remove.evaluate(el => el.required)).toBe(true); await remove.check();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional term calculation removal.');
    await page.getByLabel('I am authorized and qualified', { exact: false }).check();
    await scheduledFields(page); await review(page);
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    expect(s.record.definition.pell_review.term_review).toBeNull();
    await page.getByRole('button', { name: /Review version 1/ }).click();
    await expect(page.getByText('Covered-term formula basis (USD): $2,773.13', { exact: true })).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('Formula 1 owner result withholds enrollment evidence and explains remaining payment limits', async ({ page }) => {
    const s = await fixture(page, true, true, true, true, true, true);
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    await expect(page.getByText('Covered-term formula basis (USD): $2,773.13', { exact: true })).toBeVisible();
    const text = await page.locator('#campus-dialog').innerText();
    expect(text).not.toContain('PRIVATE'); expect(text).not.toContain('Enrollment evidence date');
    expect(text).not.toContain('Rounded Pell enrollment intensity'); expect(text).toContain('before remaining annual-use and lifetime limits');
    expect(s.errors).toEqual([]);
});

test('Formula 1 term editor supports narrow enlarged keyboard use and accessible evidence fields', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await fixture(page); await begin(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await page.getByLabel('Include an annual Pell cost calculation', { exact: true }).check();
    await page.getByLabel('Include a Pell Scheduled Award calculation', { exact: true }).check();
    await page.getByLabel('Include a Pell Formula 1 term calculation', { exact: true }).check();
    await page.getByLabel('Supported term circumstances', { exact: true }).focus(); await page.keyboard.press('Tab');
    await expect(page.getByLabel('Covered term in the traditional calendar', { exact: true })).toBeFocused();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(s.errors).toEqual([]);
});

async function paymentQualifications(page, withTerm = true) {
    await page.getByLabel('I am authorized and qualified', { exact: false }).check();
    await page.getByLabel('I qualified the Pell-specific findings', { exact: false }).check();
    await page.getByLabel('I verified the supported circumstances', { exact: false }).check();
    await page.getByLabel('I reviewed the actual ISIR indicators', { exact: false }).check();
    if (withTerm) await page.getByLabel('I verified the actual Formula 1 program/calendar', { exact: false }).check();
    const payment = page.getByLabel('I reconciled the actual payment history', { exact: false });
    if (await payment.isVisible()) await payment.check();
}

async function paymentFields(page) {
    await page.getByLabel('Include a Pell payment-limit review', { exact: true }).check();
    await page.getByLabel('Supported payment review circumstances', { exact: true }).selectOption('settled_constant_formula_one');
    await page.getByLabel('Qualified award-year limit', { exact: true }).selectOption('150');
    await page.getByLabel('Actual award-year eligibility used across all schools (%)', { exact: true }).fill('0');
    await page.getByLabel('Applicable institutional cumulative rounding policy', { exact: true }).selectOption('cents');
    for (const [label, value] of [['Number of preceding comparable paid periods in this program', '0'],
        ['Actual net payments for those preceding periods (USD)', '0.00'], ['Actual net payments already made for this term (USD)', '0.00'],
        ['Private payment history qualification reference', 'FICTIONAL.PRIVATE.<script>PAYMENTS</script>'],
        ['Applicable written rounding-policy reference', 'FICTIONAL.PRIVATE.ROUNDING.POLICY']]) await page.getByLabel(label, { exact: true }).fill(value);
    await paymentQualifications(page);
}

test('Pell payment-limit review requires Year-Round qualification, invalidates changes and retains original retries and removal', async ({ page }) => {
    const s = await fixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page); await annualFields(page); await scheduledFields(page); await termFields(page); await paymentFields(page);
    const yearRound = page.getByLabel('I separately verified the applicable Year-Round Pell eligibility', { exact: false });
    expect(await yearRound.evaluate(el => el.required)).toBe(true);
    await review(page); await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await yearRound.check(); await paymentQualifications(page); await review(page);
    await expect(page.getByText('Reviewed additional-payment ceiling (USD): $0.07', { exact: true })).toBeVisible();
    await page.getByLabel('Actual award-year eligibility used across all schools (%)', { exact: true }).fill('149.9999999');
    await expect(page.getByLabel('I reconciled the actual payment history', { exact: false })).not.toBeChecked();
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await paymentQualifications(page); await review(page);
    await expect(page.getByText('Reviewed additional-payment ceiling (USD): $0.00', { exact: true })).toBeVisible();
    s.uncertain = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByLabel('Actual net payments already made for this term (USD)', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Retry confirmation', exact: true }).click();
    const accepted = s.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(accepted[0].data).toEqual(accepted[1].data);
    expect(accepted[0].data.pell_payment_annual_used).toBe('149.9999999');
    expect(accepted[0].data.pell_payment_current_paid).toBe(0); expect(accepted[0].csrf).toBe('fictional-test-token');
    await page.getByRole('button', { name: 'Record new review', exact: true }).click();
    await page.getByRole('button', { name: 'Load review evidence', exact: true }).click();
    await page.getByLabel('Include a Pell payment-limit review', { exact: true }).uncheck();
    const remove = page.getByLabel('Remove the Pell payment-limit review and retain its history', { exact: true });
    await expect(remove).toBeVisible(); expect(await remove.evaluate(el => el.required)).toBe(true); await remove.check();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional payment-limit review removal.');
    await paymentQualifications(page); await review(page);
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    expect(s.record.definition.pell_review.payment_review).toBeNull();
    await page.getByRole('button', { name: /Review version 1/ }).click();
    await expect(page.getByText('Reviewed additional-payment ceiling (USD): $0.00', { exact: true })).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('Pell payment-limit owner result withholds usage and payment history and explains the funding boundary', async ({ page }) => {
    const s = await fixture(page, true, true, true, true, true, true, true);
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    await expect(page.getByText('Reviewed additional-payment ceiling (USD): $0.07', { exact: true })).toBeVisible();
    const text = await page.locator('#campus-dialog').innerText();
    expect(text).not.toContain('PRIVATE'); expect(text).not.toContain('Actual award-year eligibility used');
    expect(text).not.toContain('Actual net payments'); expect(text).not.toContain('Limiting basis');
    expect(text).toContain('does not reserve funds'); expect(s.errors).toEqual([]);
});

test('Pell payment-limit editor supports narrow enlarged keyboard use and accessible qualification', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await fixture(page); await begin(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    for (const label of ['Include a Pell-specific evidence review', 'Include an annual Pell cost calculation',
        'Include a Pell Scheduled Award calculation', 'Include a Pell Formula 1 term calculation', 'Include a Pell payment-limit review']) {
        await page.getByLabel(label, { exact: true }).check();
    }
    await page.getByLabel('Supported payment review circumstances', { exact: true }).focus(); await page.keyboard.press('Tab');
    await expect(page.getByLabel('Qualified award-year limit', { exact: true })).toBeFocused();
    await page.getByLabel('Qualified award-year limit', { exact: true }).selectOption('150');
    const yearRound = page.getByLabel('I separately verified the applicable Year-Round Pell eligibility', { exact: false });
    await yearRound.focus(); await page.keyboard.press('Space'); await expect(yearRound).toBeChecked();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('Pell payment-limit removal follows explicit upstream term removal without hidden validation blockers', async ({ page }) => {
    const s = await fixture(page, false, true, true, true, true, true, true);
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    await page.getByRole('button', { name: 'Record new review', exact: true }).click();
    await page.getByRole('button', { name: 'Load review evidence', exact: true }).click();
    await page.getByLabel('Include a Pell Formula 1 term calculation', { exact: true }).uncheck();
    await page.getByLabel('Remove the Pell term calculation and retain its history', { exact: true }).check();
    await expect(page.getByLabel('Actual award-year eligibility used across all schools (%)', { exact: true })).toBeDisabled();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional upstream term removal.');
    await paymentQualifications(page, false); await review(page);
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    const data = s.calls.find(c => c.path.endsWith('/confirm/')).data;
    expect(data.remove_term_calculation).toBe(true); expect(data.include_pell_payment).toBe(false);
    expect(data.remove_payment_review).toBe(false); expect(s.record.definition.pell_review.payment_review).toBeNull();
    expect(s.errors).toEqual([]);
});

async function startPriorReview(page) {
    const state = await fixture(page); await begin(page);
    await page.getByLabel('Include a Pell-specific evidence review', { exact: true }).check();
    await fill(page); await annualFields(page); await scheduledFields(page); await termFields(page); await paymentFields(page);
    await page.getByLabel('Qualified award-year limit', { exact: true }).selectOption('100');
    await page.getByLabel('Supported payment review circumstances', { exact: true }).selectOption('reviewed_formula_one_terms');
    return state;
}

test('Recorded prior terms preserve paged selection and require explicit refresh after a changed version', async ({ page }) => {
    const s = await startPriorReview(page); s.paginatePrior = true;
    await page.getByRole('button', { name: 'Load prior term reviews', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Add prior term', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Load more prior term reviews', exact: true }).click();
    await page.getByRole('button', { name: 'Add prior term', exact: true }).click();
    const selection = page.getByLabel('Prior accepted term review', { exact: true });
    await expect(selection.locator('option')).toHaveCount(2);
    expect(s.calls.some(c => c.path.endsWith('/choices/'))).toBe(true);
    await selection.selectOption(`${id(20)}.1`);
    await page.getByLabel('Settled net payment for this prior term (USD)', { exact: true }).fill('3697.50');
    await page.getByLabel('Private evidence reference for this prior payment', { exact: true }).fill('FICTIONAL.PRIVATE.<script>PRIOR</script>');
    await paymentQualifications(page); await review(page);
    await expect(page.getByRole('heading', { name: 'Recorded prior term sources', exact: true })).toBeVisible();
    s.priorVersion = 2;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await expect(selection).toHaveValue(`${id(20)}.1`);
    s.paginatePrior = false;
    await page.getByRole('button', { name: 'Load prior term reviews', exact: true }).click();
    await expect(selection).toHaveValue(`${id(20)}.1`);
    await selection.selectOption(`${id(20)}.2`); await paymentQualifications(page); await review(page);
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    const data = s.calls.filter(c => c.path.endsWith('/confirm/')).at(-1).data;
    expect(data.pell_payment_previous_periods).toBeNull(); expect(data.pell_payment_previous_paid).toBeNull();
    expect(data.pell_payment_prior_reviews).toEqual([{ id: id(20), version: 2, paid_minor: 369750,
        reference: 'FICTIONAL.PRIVATE.<script>PRIOR</script>' }]);
    expect(s.record.definition.pell_review.payment_review.prior_reviews[0].version).toBe(2);
    expect(s.errors).toEqual([]);
});

test('Recorded prior term owner summary withholds source versions, private references and paid amounts', async ({ page }) => {
    const s = await fixture(page, true, true, true, true, true, true, true, true);
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    await expect(page.getByText('Reviewed additional-payment ceiling (USD): $0.07', { exact: true })).toBeVisible();
    const text = await page.locator('#campus-dialog').innerText();
    for (const privateText of ['PRIVATE', 'FICT.FALL', 'Recorded prior term sources', '3,697.50', 'rounding sequence']) {
        expect(text).not.toContain(privateText);
    }
    expect(s.errors).toEqual([]);
});

test('Recorded prior term editor supports narrow enlarged keyboard use and deliberate empty selection', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await startPriorReview(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByRole('button', { name: 'Load prior term reviews', exact: true }).click();
    await page.getByRole('button', { name: 'Add prior term', exact: true }).click();
    await expect(page.getByLabel('Prior accepted term review', { exact: true })).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(page.getByLabel('Settled net payment for this prior term (USD)', { exact: true })).toBeFocused();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await page.getByRole('button', { name: 'Remove selected prior term', exact: true }).click();
    const none = page.getByLabel('I verified that there are no earlier Pell payment periods', { exact: false });
    await expect(none).toBeFocused(); expect(await none.evaluate(el => el.required)).toBe(true);
    await page.keyboard.press('Space'); await expect(none).toBeChecked(); expect(s.errors).toEqual([]);
});

test('Recorded prior term read denial removes the private editor before any late choices can render', async ({ page }) => {
    const s = await startPriorReview(page); s.denyPrior = true;
    await page.getByRole('button', { name: 'Load prior term reviews', exact: true }).click();
    await expect(page.getByLabel('Private payment history qualification reference', { exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Add prior term', exact: true })).toHaveCount(0);
    expect(s.record).toBeNull(); expect(s.errors).toEqual([]);
});

async function startRecalculation(page) {
    const s = await fixture(page, false, true, true, true, true, true, true);
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    await page.getByRole('button', { name: 'Recalculate the recorded Pell term', exact: true }).click();
    return s;
}
const recalculationQualification = page => page.getByLabel('I verified the valid annual ISIR inputs', { exact: false });

test('Pell recalculation reviews deliberate annual source changes and preserves the original term facts', async ({ page }) => {
    const s = await startRecalculation(page), before = structuredClone(s.record.definition);
    await expect(page.getByLabel('General review outcome', { exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Message for this student', { exact: true })).toHaveCount(0);
    await page.getByLabel('Reviewed ISIR for the Pell recalculation', { exact: true }).selectOption(id(8));
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional corrected annual inputs.');
    await recalculationQualification(page).check(); await review(page);
    await expect(page.getByText('Preceding recorded case version: 1', { exact: true })).toBeVisible();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional deliberate requalification.');
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await expect(recalculationQualification(page)).not.toBeChecked();
    await recalculationQualification(page).check(); await review(page); s.uncertain = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Retry confirmation', exact: true }).click();
    expect(s.record.definition.sources).toEqual(before.sources);
    expect(s.record.definition.reviewed_on).toEqual(before.reviewed_on);
    expect(s.record.definition.pell_review.cost_review).toEqual(before.pell_review.cost_review);
    expect(s.record.definition.pell_review.payment_review).toBeNull();
    expect(s.record.version).toBe(2);
    const requests = s.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(requests[0].data).toEqual(requests[1].data);
    expect(requests[0].data.kind).toBe('recalculate_pell');
    expect(requests[0].data).not.toHaveProperty('findings');
    await expect(page.getByText('Pell calculation revised on: 2026-12-21', { exact: true }).first()).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('Pell recalculation owners see revised bases and dates without private annual source evidence', async ({ page }) => {
    const s = await fixture(page, true, true, true, true, true, true, true, false, true);
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    const drawer = page.locator('#campus-dialog');
    await expect(drawer.getByText('Pell calculation revised on: 2026-12-21', { exact: true })).toBeVisible();
    expect(await drawer.innerText()).not.toContain('PRIVATE');
    await expect(page.getByRole('button', { name: 'Recalculate the recorded Pell term', exact: true })).toHaveCount(0);
    expect(s.calls.some(c => c.path.endsWith('/choices/'))).toBe(false);
    await page.getByRole('button', { name: /Review version 1/ }).click();
    await expect(page.getByText('Reviewed additional-payment ceiling (USD): $0.07', { exact: true })).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('Pell recalculation supports narrow enlarged keyboard use and accessible confirmation', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await startRecalculation(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    const source = page.getByLabel('Reviewed ISIR for the Pell recalculation', { exact: true });
    await source.selectOption(id(8)); await source.focus(); await page.keyboard.press('Tab');
    const reason = page.getByLabel('Private staff reason', { exact: true }); await expect(reason).toBeFocused();
    await reason.fill('Fictional keyboard recalculation.'); await page.keyboard.press('Tab');
    await expect(recalculationQualification(page)).toBeFocused(); await page.keyboard.press('Space');
    await page.keyboard.press('Tab'); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('Pell recalculation source denial removes private calculation controls', async ({ page }) => {
    const s = await fixture(page, false, true, true, true, true, true, true);
    await page.getByRole('button', { name: 'View review', exact: true }).click(); s.denyRecalculation = true;
    await page.getByRole('button', { name: 'Recalculate the recorded Pell term', exact: true }).click();
    await expect(page.getByLabel('Reviewed ISIR for the Pell recalculation', { exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Private staff reason', { exact: true })).toHaveCount(0);
    expect(s.record.version).toBe(1); expect(s.errors).toEqual([]);
});

const yearComplete = page => page.getByLabel('I reviewed every applicable Pell payment period', { exact: false });
const yearQualified = page => page.getByLabel('I verified the valid annual ISIR inputs', { exact: false });
async function openYear(page) {
    const s = await fixture(page, false, true, true, true, true, true, true);
    await page.getByRole('button', { name: 'Coordinate Pell award-year recalculation', exact: true }).click();
    return s;
}
async function fillYear(page) {
    await page.getByLabel('Reviewed ISIR for the Pell recalculation', { exact: true }).selectOption(id(8));
    await page.getByLabel('Private complete-period inventory reference', { exact: true }).fill('FICTIONAL.PRIVATE.COMPLETE.<script>inventory</script>');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional whole-year recalculation.');
    await yearComplete(page).check(); await yearQualified(page).check();
}
async function reviewYear(page) {
    await page.getByRole('button', { name: 'Review all Pell term recalculations', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm all Pell term recalculations', exact: true })).toBeVisible();
}

test('Pell award-year review includes every term, requires requalification, and retries one atomic operation', async ({ page }) => {
    const s = await openYear(page);
    await page.getByRole('button', { name: 'Load award-year cases', exact: true }).click();
    await expect(page.getByText('Excluded: no recorded Pell review; verify actual applicability', { exact: true })).toBeVisible();
    await fillYear(page); await reviewYear(page);
    expect(s.calls.filter(c => c.path.endsWith('/year/review/'))[0].data.complete_qualified).toBe(true);
    await expect(page.getByText('Previously displayed term basis (USD): $3,697.50', { exact: true })).toBeVisible();
    const reference = page.getByLabel('Private complete-period inventory reference', { exact: true });
    await reference.fill('FICTIONAL.PRIVATE.REVIEWED.AGAIN');
    await expect(yearComplete(page)).not.toBeChecked(); await expect(yearQualified(page)).not.toBeChecked();
    await expect(page.getByRole('button', { name: 'Confirm all Pell term recalculations', exact: true })).toHaveCount(0);
    s.late = true;
    await yearComplete(page).check(); await yearQualified(page).check();
    const response = page.waitForResponse(r => r.url().endsWith('/year/review/'));
    await page.getByRole('button', { name: 'Review all Pell term recalculations', exact: true }).click();
    await reference.fill('FICTIONAL.PRIVATE.LATE.INPUT'); await response;
    await expect(page.getByRole('button', { name: 'Confirm all Pell term recalculations', exact: true })).toHaveCount(0);
    s.late = false;
    await yearComplete(page).check(); await yearQualified(page).check(); await reviewYear(page); s.uncertain = true;
    await page.getByRole('button', { name: 'Confirm all Pell term recalculations', exact: true }).click();
    await page.getByRole('button', { name: 'Retry confirmation', exact: true }).click();
    await expect(page.getByText(/All included term recalculations were recorded together/)).toBeVisible();
    expect(s.yearRecords.map(row => row.version)).toEqual([2, 2]);
    expect(s.yearAccepted.size).toBe(1);
    const confirmations = s.calls.filter(c => c.path.endsWith('/year/confirm/'));
    expect(confirmations[0].data).toEqual(confirmations[1].data);
    expect(s.errors).toEqual([]);
});

test('Pell award-year inventory changes stop confirmation and require an explicit reload', async ({ page }) => {
    const s = await openYear(page);
    await page.getByRole('button', { name: 'Load award-year cases', exact: true }).click();
    await fillYear(page); await reviewYear(page); s.yearRevision = 2;
    await page.getByRole('button', { name: 'Confirm all Pell term recalculations', exact: true }).click();
    await expect(yearComplete(page)).not.toBeChecked(); expect(s.record.version).toBe(1);
    await expect(page.getByLabel('Private staff reason', { exact: true })).toHaveValue('Fictional whole-year recalculation.');
    await page.getByRole('button', { name: 'Reload award-year inventory', exact: true }).click();
    await expect(page.getByLabel('Reviewed ISIR for the Pell recalculation', { exact: true })).toHaveValue('');
    await fillYear(page); await reviewYear(page);
    await page.getByRole('button', { name: 'Confirm all Pell term recalculations', exact: true }).click();
    expect(s.yearRecords.map(row => row.version)).toEqual([2, 2]); expect(s.errors).toEqual([]);
});

test('Pell award-year blockers prevent partial review and owner pages offer no coordination action', async ({ page }) => {
    const s = await openYear(page); s.yearBlocked = true;
    await page.getByRole('button', { name: 'Load award-year cases', exact: true }).click();
    await expect(page.getByText('Fictional incomplete Pell case requires review.', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Review all Pell term recalculations', exact: true })).toHaveCount(0);
    expect(s.calls.some(c => c.path.endsWith('/year/review/'))).toBe(false);
    const owner = await fixture(page, true, true, true, true, true, true, true);
    await expect(page.getByRole('button', { name: 'Coordinate Pell award-year recalculation', exact: true })).toHaveCount(0);
    expect(owner.calls.some(c => c.path.includes('/year/'))).toBe(false);
});

test('Pell award-year review supports narrow enlarged keyboard use and retained-evidence disclosure', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await openYear(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByRole('button', { name: 'Load award-year cases', exact: true }).click();
    await page.getByLabel('Reviewed ISIR for the Pell recalculation', { exact: true }).selectOption(id(8));
    const reference = page.getByLabel('Private complete-period inventory reference', { exact: true });
    await reference.focus(); await page.keyboard.type('FICTIONAL.KEYBOARD.INVENTORY'); await page.keyboard.press('Tab');
    await expect(page.getByLabel('Private staff reason', { exact: true })).toBeFocused();
    await page.keyboard.type('Fictional keyboard year review.'); await page.keyboard.press('Tab');
    await expect(yearComplete(page)).toBeFocused(); await page.keyboard.press('Space'); await page.keyboard.press('Tab');
    await expect(yearQualified(page)).toBeFocused(); await page.keyboard.press('Space'); await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm all Pell term recalculations', exact: true })).toBeVisible();
    const disclosure = page.locator('details').filter({ has: page.getByText('Inspect retained eligibility, SAP and cost evidence', { exact: true }) }).first();
    await disclosure.locator(':scope > summary').focus(); await page.keyboard.press('Enter'); await expect(disclosure).toHaveAttribute('open', '');
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('Pell award-year read denial removes the private inventory and mutation controls', async ({ page }) => {
    const s = await openYear(page); s.denyYear = true;
    await page.getByRole('button', { name: 'Load award-year cases', exact: true }).click();
    await expect(page.getByLabel('Private complete-period inventory reference', { exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Load award-year cases', exact: true })).toHaveCount(0);
    expect(s.record.version).toBe(1); expect(s.errors).toEqual([]);
});

test('Pell no-award recalculation displays its result and can later restore an award without rewriting history', async ({ page }) => {
    const s = await startRecalculation(page); s.noAward = true;
    await page.getByLabel('Reviewed ISIR for the Pell recalculation', { exact: true }).selectOption(id(8));
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional supported financial no-award finding.');
    await recalculationQualification(page).check(); await review(page);
    await expect(page.getByText('No Pell award in the revised annual calculation', { exact: true }).first()).toBeVisible();
    await expect(page.getByText('The ordinary SAI reaches twice the published maximum Pell amount.', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    expect(s.record.definition.pell_review.payment_review).toBeNull();
    expect(s.record.definition.pell_review.scheduled_review.result.scheduled_display_minor).toBe(0);
    await page.getByRole('button', { name: 'Recalculate the recorded Pell term', exact: true }).click(); s.noAward = false;
    await page.getByLabel('Reviewed ISIR for the Pell recalculation', { exact: true }).selectOption(id(8));
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional later valid award inputs.');
    await recalculationQualification(page).check(); await review(page);
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    expect(s.record.definition.pell_review.scheduled_review.result.scheduled_display_minor).toBe(639500);
    await page.getByRole('button', { name: /Review version 2/ }).click();
    await expect(page.getByText('No Pell award in the revised annual calculation', { exact: true }).first()).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('Pell no-award owner view keeps original amounts in history and withholds the private financial reason', async ({ page }) => {
    const s = await fixture(page, true, true, true, true, true, true, true, false, true, true);
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    const drawer = page.locator('#campus-dialog');
    await expect(drawer.getByText('No Pell award in the revised annual calculation', { exact: true })).toBeVisible();
    await expect(drawer.getByText('Covered-term formula basis (USD): $0.00', { exact: true })).toBeVisible();
    expect(await drawer.innerText()).toContain('does not calculate a debt');
    expect(await drawer.innerText()).not.toContain('14790'); expect(await drawer.innerText()).not.toContain('PRIVATE');
    expect(await drawer.innerText()).not.toContain('ordinary SAI');
    await page.getByRole('button', { name: /Review version 1/ }).click();
    await expect(page.getByText('Covered-term formula basis (USD): $2,773.13', { exact: true })).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('Pell no-award coordinated review retains every term and warns before atomic confirmation', async ({ page }) => {
    const s = await openYear(page); s.noAward = true;
    await page.getByRole('button', { name: 'Load award-year cases', exact: true }).click();
    await fillYear(page); await reviewYear(page);
    await expect(page.getByText('Covered-term formula basis (USD): $0.00', { exact: true })).toHaveCount(2);
    await expect(page.getByText(/The revised annual inputs support no Pell award/).first()).toBeVisible();
    await page.getByRole('button', { name: 'Confirm all Pell term recalculations', exact: true }).click();
    expect(s.yearRecords.map(row => row.definition.pell_review.scheduled_review.result.scheduled_display_minor)).toEqual([0, 0]);
    expect(s.yearRecords.map(row => row.version)).toEqual([2, 2]); expect(s.errors).toEqual([]);
});

test('Pell no-award warning and confirmation support narrow enlarged keyboard use', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await startRecalculation(page); s.noAward = true;
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    const source = page.getByLabel('Reviewed ISIR for the Pell recalculation', { exact: true });
    await source.selectOption(id(8)); await source.focus(); await page.keyboard.press('Tab');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional keyboard no-award review.');
    await page.keyboard.press('Tab'); await expect(recalculationQualification(page)).toBeFocused();
    await page.keyboard.press('Space'); await page.keyboard.press('Tab'); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('Pell no-award prior sources are identified and disabled in the positive payment-review selector', async ({ page }) => {
    const s = await startPriorReview(page); s.noAwardPrior = true;
    await page.getByRole('button', { name: 'Load prior term reviews', exact: true }).click();
    await page.getByRole('button', { name: 'Add prior term', exact: true }).click();
    const option = page.getByRole('option', { name: /FICT.FALL.*No Pell award in the revised annual calculation/ });
    await expect(option).toBeDisabled(); expect(s.errors).toEqual([]);
});

async function openPaymentEvidence(page) {
    const s = await fixture(page, false, true, true, true, true, true, true, false, true, true);
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    await page.getByRole('button', { name: 'Reconcile external Pell payment evidence', exact: true }).click();
    await expect(page.getByLabel('Is any payment, cash or COD work still pending?', { exact: true })).toBeVisible();
    return s;
}
const paymentQualification = page => page.getByLabel(/^I am qualified and authorized to reconcile this term/);
async function completePaymentEvidence(page, pending = 'no') {
    await page.getByLabel('Is any payment, cash or COD work still pending?', { exact: true }).selectOption(pending);
    if (pending === 'yes') await page.getByLabel('Private pending-work reference', { exact: true }).fill('FICTIONAL.PRIVATE.PENDING');
    await page.getByLabel('Private complete-term payment evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.COMPLETE.TERM');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional completed evidence review.');
    await paymentQualification(page).check();
}
async function addPaymentObservation(page, kind = 'payment', parent = null) {
    await page.getByRole('button', { name: 'Add completed observation', exact: true }).click();
    const row = page.locator('fieldset').last();
    await row.getByLabel('Observation type', { exact: true }).selectOption(kind);
    if (parent) await row.getByLabel('Actual disbursement for this return allocation', { exact: true }).selectOption(parent);
    await row.getByLabel('Actual completion date', { exact: true }).fill('2026-12-20');
    await row.getByLabel('Actual amount (USD)', { exact: true }).fill(kind === 'payment' ? '100.00' : '40.00');
    await row.getByLabel('Private distinct payment or return-allocation identity', { exact: true }).fill(`FICTIONAL.PRIVATE.${kind}.IDENTITY`);
    await row.getByLabel('Private settled cash evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.SETTLED.CASH');
    await row.getByLabel('Private accepted COD reference', { exact: true }).fill('FICTIONAL.PRIVATE.ACCEPTED.COD');
    return row;
}

test('Pell payment evidence records matched observations and retries the exact confirmation after an uncertain reply', async ({ page }) => {
    const s = await openPaymentEvidence(page);
    const first = await addPaymentObservation(page), parent = (await first.locator('p').first().innerText());
    await addPaymentObservation(page, 'return', parent); await completePaymentEvidence(page, 'yes');
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await expect(page.getByText('Observed net position (USD): $60.00', { exact: true })).toBeVisible();
    s.uncertain = true; await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Retry confirmation', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Reconcile external Pell payment evidence', exact: true })).toBeVisible();
    const confirmations = s.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(confirmations).toHaveLength(2); expect(confirmations[0].data).toEqual(confirmations[1].data);
    expect(confirmations[0].csrf).toBeTruthy(); expect(s.record.version).toBe(3);
    expect(confirmations[0].data.entries.map(e => e.amount_minor)).toEqual([10000, 4000]);
    expect(confirmations[0].data.entries[1].parent_id).toBe(parent);
    expect(s.record.definition.pell_review.payment_reconciliation.result.net_minor).toBe(6000); expect(s.errors).toEqual([]);
});

test('Pell payment evidence corrections lock accepted fields and retain a linked original', async ({ page }) => {
    const s = await openPaymentEvidence(page); await addPaymentObservation(page); await completePaymentEvidence(page);
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    const original = s.record.definition.pell_review.payment_reconciliation.entries[0];
    await page.getByRole('button', { name: 'Reconcile external Pell payment evidence', exact: true }).click();
    await expect(page.getByLabel('Actual amount (USD)', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Create linked correction', exact: true }).click();
    await page.getByLabel('Private observation correction reason', { exact: true }).first().fill('Fictional transcription correction.');
    await page.getByLabel('Actual amount (USD)', { exact: true }).last().fill('90.00'); await completePaymentEvidence(page);
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    const entries = s.record.definition.pell_review.payment_reconciliation.entries;
    expect(entries).toHaveLength(2); expect(entries[0].amount_minor).toBe(original.amount_minor);
    expect(entries[0].voided).toBe(true); expect(entries[1].replaces_id).toBe(original.id);
    expect(s.record.definition.pell_review.payment_reconciliation.result.net_minor).toBe(9000); expect(s.errors).toEqual([]);
});

test('Pell payment evidence requires explicit empty and pending choices, invalidates changed drafts and clears denied evidence', async ({ page }) => {
    const s = await openPaymentEvidence(page);
    await expect(page.getByLabel('Is any payment, cash or COD work still pending?', { exact: true })).toHaveValue('');
    await completePaymentEvidence(page);
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    expect(s.calls.filter(c => c.path.endsWith('/review/'))).toHaveLength(0);
    await page.getByLabel(/^I verified that this term has no completed disbursement/).check();
    await paymentQualification(page).check(); s.late = true;
    const response = page.waitForResponse(r => r.url().endsWith('/review/'));
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await page.getByLabel('Private complete-term payment evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.CHANGED');
    await response; await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await expect(paymentQualification(page)).not.toBeChecked(); s.late = false; await paymentQualification(page).check();
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    s.denyReconcile = true; await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByLabel('Private complete-term payment evidence reference', { exact: true })).toHaveCount(0);
    expect(await page.locator('#record-drawer').innerText()).not.toContain('FICTIONAL.PRIVATE.CHANGED'); expect(s.errors).toEqual([]);
});

test('Pell payment evidence owner summaries show a dated status without private amounts, references or controls', async ({ page }) => {
    const s = await fixture(page, true, true, true, true, true, true, true, false, true, true);
    s.record.summary.pell_payment_status = 'follow_up'; s.record.summary.pell_payment_reviewed_on = '2026-12-20';
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    const drawer = page.locator('#campus-dialog');
    await expect(drawer.getByText('Payment evidence requires follow-up', { exact: true })).toBeVisible();
    expect(await drawer.innerText()).toContain('Payment evidence reviewed on: 2026-12-20');
    expect(await drawer.innerText()).not.toContain('PRIVATE'); expect(await drawer.innerText()).not.toContain('Observed net position');
    await expect(page.getByRole('button', { name: 'Reconcile external Pell payment evidence', exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

test('Pell payment evidence supports narrow enlarged keyboard review and accessible errors and fields', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await openPaymentEvidence(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' }); await addPaymentObservation(page);
    await completePaymentEvidence(page); await paymentQualification(page).uncheck(); await paymentQualification(page).focus();
    await page.keyboard.press('Space'); await page.keyboard.press('Tab'); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true); expect(s.errors).toEqual([]);
});

test('Pell payment evidence explicit removal is sent on a fresh review and denied context clears the drawer', async ({ page }) => {
    const s = await openPaymentEvidence(page);
    await page.getByLabel(/^I verified that this term has no completed disbursement/).check(); await completePaymentEvidence(page);
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Record new review', exact: true }).click();
    await page.getByRole('button', { name: 'Load review evidence', exact: true }).click();
    await page.getByLabel('Remove the current payment evidence reconciliation; retain its history', { exact: true }).check();
    await fill(page);
    for (const [label, value] of [['Instructional weeks in the academic year', '30'], ['Instructional weeks in the covered term', '15'], ['Actual instructional weeks from fall through spring', '30']]) await page.getByLabel(label, { exact: true }).fill(value);
    await paymentQualifications(page);
    expect(await page.locator('#drawer-body form').evaluate(form => [...form.elements].filter(control => !control.checkValidity()).map(control => ({ label: control.labels?.[0]?.textContent, message: control.validationMessage })))).toEqual([]);
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toBeVisible();
    const request = s.calls.filter(c => c.path.endsWith('/review/')).at(-1);
    expect(request.data.remove_payment_reconciliation).toBe(true);
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    expect(s.record.definition.pell_review.payment_reconciliation).toBeUndefined();
    await page.getByRole('button', { name: /Review version 3/ }).click();
    await expect(page.getByText('Reviewed evidence has a zero net position; no pending work reported', { exact: true }).first()).toBeVisible();
    s.record.summary.pell_calculation_outcome = 'no_award'; s.denyReconcile = true;
    await page.getByRole('button', { name: 'Back to current review', exact: true }).click();
    await page.getByRole('button', { name: 'Reconcile external Pell payment evidence', exact: true }).click();
    await expect(page.getByLabel('Private complete-term payment evidence reference', { exact: true })).toHaveCount(0);
    expect(await page.locator('#record-drawer').innerText()).not.toContain('FICTIONAL.PRIVATE'); expect(s.errors).toEqual([]);
});

async function openSchoolCorrection(page, returned = false) {
    const s = await openPaymentEvidence(page);
    const payment = await addPaymentObservation(page), parent = await payment.locator('p').first().innerText();
    if (returned) {
        const row = await addPaymentObservation(page, 'return', parent);
        await row.getByLabel('Actual amount (USD)', { exact: true }).fill('100.00');
    }
    await completePaymentEvidence(page); await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Review a school-error Pell correction', exact: true }).click();
    await expect(page.getByLabel('Institutional correction stage', { exact: true })).toBeVisible();
    return s;
}
const schoolQualification = page => page.getByLabel(/^I am authorized and qualified to record this institutional correction review/);
const schoolCause = page => page.getByLabel(/^I confirmed with the responsible offices that the institution/);
const schoolComplete = page => page.getByLabel(/^I verified actual completed restoration and accepted COD correction/);
async function fillSchoolCorrection(page, complete = false) {
    await page.getByLabel('Actual school-error overpayment discovery date', { exact: true }).fill('2026-12-19');
    await page.getByLabel('Private institutional-error determination reference', { exact: true }).fill('FICTIONAL.PRIVATE.CONFIRMED.SCHOOL.ERROR');
    await page.getByLabel('Institutional correction stage', { exact: true }).selectOption(complete ? 'complete' : 'pending');
    if (complete) {
        await page.getByLabel('Actual cash and COD correction completion date', { exact: true }).fill('2026-12-21');
        await page.getByLabel('Private complete cash and COD correction reference', { exact: true }).fill('FICTIONAL.PRIVATE.CONFIRMED.CASH.COD');
    }
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional qualified school-error finding.');
    await schoolCause(page).check(); if (complete) await schoolComplete(page).check(); await schoolQualification(page).check();
}

test('Pell school-error review requires deliberate responsibility and stage, records follow-up and retries its exact receipt', async ({ page }) => {
    const s = await openSchoolCorrection(page);
    await expect(page.getByLabel('Institutional correction stage', { exact: true })).toHaveValue('');
    await expect(schoolCause(page)).not.toBeChecked(); await fillSchoolCorrection(page);
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await expect(page.getByText('Reviewed school-responsible overpayment (USD): $100.00', { exact: true })).toBeVisible();
    s.uncertain = true; await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Retry confirmation', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Withdraw the institutional correction review', exact: true })).toBeVisible();
    const requests = s.calls.filter(c => c.path.endsWith('/confirm/') && c.data.kind === 'review_pell_error');
    expect(requests).toHaveLength(2); expect(requests[0].data).toEqual(requests[1].data); expect(requests[0].csrf).toBeTruthy();
    expect(requests[0].data.completed).toBe(false); expect(requests[0].data.completed_on).toBeNull();
    expect(s.record.definition.pell_review.institutional_correction.result.student_title_iv_debt).toBe(false);
    expect(s.record.version).toBe(4); expect(s.errors).toEqual([]);
});

test('Pell school-error completion has separate evidence and qualification and withdrawal retains historical completion', async ({ page }) => {
    const s = await openSchoolCorrection(page, true); await fillSchoolCorrection(page, true);
    await schoolComplete(page).uncheck(); await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    expect(s.calls.filter(c => c.path.endsWith('/review/') && c.data.kind === 'review_pell_error')).toHaveLength(0);
    await schoolComplete(page).check(); await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByText('School correction completion evidence recorded', { exact: true }).first()).toBeVisible();
    await page.getByRole('button', { name: 'Withdraw the institutional correction review', exact: true }).click();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional mistaken correction review withdrawn.');
    await page.getByLabel(/^I am authorized to withdraw this institutional correction review/).check();
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    expect(s.record.definition.pell_review.institutional_correction).toBeNull();
    await page.getByRole('button', { name: /Review version 4/ }).click();
    await expect(page.getByText('School correction completion evidence recorded', { exact: true }).first()).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('Pell school-error changed drafts invalidate qualifications and denied confirmation clears private inputs', async ({ page }) => {
    const s = await openSchoolCorrection(page); await fillSchoolCorrection(page); s.late = true;
    const response = page.waitForResponse(r => r.url().endsWith('/review/'));
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await page.getByLabel('Private institutional-error determination reference', { exact: true }).fill('FICTIONAL.PRIVATE.CHANGED');
    await response; await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await expect(schoolCause(page)).not.toBeChecked(); await expect(schoolQualification(page)).not.toBeChecked();
    s.late = false; await schoolCause(page).check(); await schoolQualification(page).check();
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click(); s.denySchool = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByLabel('Private institutional-error determination reference', { exact: true })).toHaveCount(0);
    expect(await page.locator('#record-drawer').innerText()).not.toContain('FICTIONAL.PRIVATE.CHANGED'); expect(s.errors).toEqual([]);
});

test('Pell school-error owner status is dated and withholds responsibility amounts, causes and controls', async ({ page }) => {
    const s = await fixture(page, true, true, true, true, true, true, true, false, true, true);
    s.record.summary.pell_school_status = 'action_required'; s.record.summary.pell_school_reviewed_on = '2026-12-20';
    await page.getByRole('button', { name: 'View review', exact: true }).click();
    const drawer = page.locator('#campus-dialog');
    await expect(drawer.getByText('School correction requires follow-up', { exact: true })).toBeVisible();
    expect(await drawer.innerText()).toContain('School correction reviewed on: 2026-12-20');
    expect(await drawer.innerText()).not.toContain('PRIVATE'); expect(await drawer.innerText()).not.toContain('school-responsible overpayment');
    await expect(page.getByRole('button', { name: 'Review a school-error Pell correction', exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

test('Pell school-error review and completion support narrow enlarged keyboard use and accessible labels', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await openSchoolCorrection(page, true);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' }); await fillSchoolCorrection(page, true);
    await schoolQualification(page).uncheck(); await schoolQualification(page).focus();
    await page.keyboard.press('Space'); await page.keyboard.press('Tab'); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true); expect(s.errors).toEqual([]);
});

async function openAnnualOverpayment(page, owner = false) {
    const s = await fixture(page, owner);
    await page.getByRole('button', { name: 'Annual Pell overpayment assessment', exact: true }).click();
    await page.getByRole('button', { name: 'Load annual assessment', exact: true }).click();
    return s;
}
async function beginAnnualOverpayment(page) {
    await page.getByRole('button', { name: 'Review an annual student-responsibility assessment', exact: true }).click();
    await expect(page.getByLabel('Private complete initial overpayment assessment reference', { exact: true })).toBeVisible();
}
async function qualifyAnnualOverpayment(page) {
    for (const label of [/^I verified every applicable period and program pursuit/, /^This is the complete original overpayment/,
        /^I verified that corrected student data caused/, /^I am qualified and authorized to record this assessment/]) await page.getByLabel(label).check();
}
async function fillAnnualOverpayment(page) {
    await page.getByLabel('Private complete initial overpayment assessment reference', { exact: true }).fill('FICTIONAL.PRIVATE.COMPLETE.ANNUAL.ASSESSMENT');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional complete initial student-data correction assessment.');
    await qualifyAnnualOverpayment(page);
}

test('Pell annual assessment combines all periods and retains one exact confirmation after an uncertain reply', async ({ page }) => {
    const s = await openAnnualOverpayment(page); await beginAnnualOverpayment(page); await fillAnnualOverpayment(page);
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await expect(page.getByText('Amount requiring repayment review (USD): $30.00', { exact: true }).last()).toBeVisible();
    s.uncertain = true; await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Retry confirmation', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Withdraw this annual assessment', exact: true })).toBeVisible();
    const sent = s.calls.filter(c => c.path === '/sis/pell-overpayments/confirm/');
    expect(sent).toHaveLength(2); expect(sent[0].data).toEqual(sent[1].data); expect(sent[0].csrf).toBeTruthy();
    expect(s.ovRecord.version).toBe(1); expect(s.ovRecord.definition.result.review_minor).toBe(3000); expect(s.errors).toEqual([]);
});

test('Pell annual assessment distinguishes a small original amount from a small remainder and preserves withdrawal history', async ({ page }) => {
    const s = await openAnnualOverpayment(page); s.ovOriginal = 3000; s.ovReturned = 2999;
    await beginAnnualOverpayment(page); await fillAnnualOverpayment(page);
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await expect(page.getByText('Amount requiring repayment review (USD): $0.01', { exact: true }).last()).toBeVisible();
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Withdraw this annual assessment', exact: true }).click();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional assessment correction.');
    await page.getByLabel(/^I am authorized to withdraw this assessment/).check();
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByText('Annual assessment withdrawn; original findings retained in history', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: /Review version 1/ }).click();
    await expect(page.getByText('Amount requiring repayment review (USD): $0.01', { exact: true })).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('Pell annual assessment changed drafts require renewed qualifications and denied confirmations clear private inputs', async ({ page }) => {
    const s = await openAnnualOverpayment(page); await beginAnnualOverpayment(page); await fillAnnualOverpayment(page); s.late = true;
    const response = page.waitForResponse(r => r.url().endsWith('/pell-overpayments/review/'));
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional changed annual reason.'); await response;
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await expect(page.getByLabel(/^This is the complete original overpayment/)).not.toBeChecked();
    s.late = false; await qualifyAnnualOverpayment(page);
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click(); s.ovDenied = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByLabel('Private complete initial overpayment assessment reference', { exact: true })).toHaveCount(0);
    expect(await page.locator('#record-drawer').innerText()).not.toContain('FICTIONAL.PRIVATE'); expect(s.errors).toEqual([]);
});

test('Pell annual assessment owner view exposes only a dated status and no private amount, evidence or mutation', async ({ page }) => {
    const s = await fixture(page, true);
    const definition = { year: 2026, reviewed_on: '2027-01-06', action_on: '2027-01-06', withdrawn: false,
        result: { status: 'repayment_review', review_minor: 3000 }, reference: 'FICTIONAL.PRIVATE.REFERENCE' };
    s.ovRecord = { version: 1, definition, history: [{ version: 1, definition }] };
    await page.getByRole('button', { name: 'Annual Pell overpayment assessment', exact: true }).click();
    await page.getByRole('button', { name: 'Load annual assessment', exact: true }).click();
    const drawer = page.locator('#campus-dialog');
    await expect(drawer.getByText('Aid office repayment review required', { exact: true })).toBeVisible();
    expect(await drawer.innerText()).not.toContain('PRIVATE'); expect(await drawer.innerText()).not.toContain('$30.00');
    await expect(page.getByRole('button', { name: 'Review an annual student-responsibility assessment', exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

test('Pell annual assessment supports narrow enlarged keyboard review and accessible qualifications', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await openAnnualOverpayment(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' }); await beginAnnualOverpayment(page); await fillAnnualOverpayment(page);
    const qualification = page.getByLabel(/^I am qualified and authorized to record this assessment/);
    await qualification.uncheck(); await qualification.focus(); await page.keyboard.press('Space'); await page.keyboard.press('Tab'); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true); expect(s.errors).toEqual([]);
});

async function acceptedAnnualAssessment(page) {
    const s = await openAnnualOverpayment(page); await beginAnnualOverpayment(page); await fillAnnualOverpayment(page);
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    return s;
}
async function fillNoticeAction(page, kind, outcome = null) {
    await page.getByLabel('Actual action date', { exact: true }).fill('2027-01-06');
    await page.getByLabel('Private approved evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.EXTERNAL.EVIDENCE');
    if (kind === 'notice') {
        await page.getByLabel('Actual written notice channel', { exact: true }).selectOption('electronic');
        await page.getByLabel('Private distinct notice dispatch reference', { exact: true }).fill('FICTIONAL.PRIVATE.UNIQUE.DISPATCH');
    }
    if (outcome) await page.getByLabel(kind === 'delivery' ? 'Actual delivery evidence outcome' : 'Supported objection determination', { exact: true }).selectOption(outcome);
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional supported external action.');
    if (kind === 'notice') await page.getByLabel(/^I verified the retained written notice/).check();
    if (kind === 'consider') await page.getByLabel(/^I considered all information supplied/).check();
    await page.getByLabel(/^I am authorized and qualified to record this actual external action/).check();
}
async function confirmNoticeAction(page) {
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
}
async function acceptedNotice(page) {
    const s = await acceptedAnnualAssessment(page);
    await page.getByRole('button', { name: 'Record an externally sent repayment notice', exact: true }).click();
    await fillNoticeAction(page, 'notice'); await confirmNoticeAction(page);
    return s;
}

test('Pell notice evidence preserves the exact uncertain operation and separately records failed delivery, objection and consideration', async ({ page }) => {
    const s = await acceptedAnnualAssessment(page);
    await page.getByRole('button', { name: 'Record an externally sent repayment notice', exact: true }).click();
    await fillNoticeAction(page, 'notice'); await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    s.uncertain = true; await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Retry confirmation', exact: true }).click();
    await expect(page.getByText('Delivery remains unconfirmed', { exact: true })).toBeVisible();
    const sent = s.calls.filter(c => c.path.endsWith('/confirm/') && c.data.kind === 'notice');
    expect(sent).toHaveLength(2); expect(sent[0].data).toEqual(sent[1].data); expect(sent[0].csrf).toBeTruthy();
    await page.getByRole('button', { name: 'Record delivery evidence', exact: true }).click();
    await fillNoticeAction(page, 'delivery', 'failed'); await confirmNoticeAction(page);
    await page.getByRole('button', { name: 'Record a received objection', exact: true }).click();
    await fillNoticeAction(page, 'objection'); await confirmNoticeAction(page);
    await expect(page.getByText('Objection awaiting consideration', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: /^Record consideration of this objection/ }).click();
    await fillNoticeAction(page, 'consider', 'warranted'); await confirmNoticeAction(page);
    expect(s.ovRecord.definition.notices[0].actions.map(a => a.kind)).toEqual(['delivery', 'objection', 'consider']);
    expect(s.ovRecord.definition.result.review_minor).toBe(3000); expect(s.errors).toEqual([]);
});

test('Pell notice evidence rejects late draft proofs, renews qualifications and clears denied private context', async ({ page }) => {
    const s = await acceptedAnnualAssessment(page);
    await page.getByRole('button', { name: 'Record an externally sent repayment notice', exact: true }).click();
    await fillNoticeAction(page, 'notice'); s.late = true;
    const response = page.waitForResponse(r => r.url().endsWith('/pell-overpayments/review/'));
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await page.getByLabel('Private distinct notice dispatch reference', { exact: true }).fill('FICTIONAL.PRIVATE.CHANGED'); await response;
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await expect(page.getByLabel(/^I verified the retained written notice/)).not.toBeChecked();
    s.late = false; await page.getByLabel(/^I verified the retained written notice/).check();
    await page.getByLabel(/^I am authorized and qualified to record this actual external action/).check();
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click(); s.ovDenied = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByLabel('Private distinct notice dispatch reference', { exact: true })).toHaveCount(0);
    expect(await page.locator('#record-drawer').innerText()).not.toContain('FICTIONAL.PRIVATE');
    expect(s.errors).toEqual([]);
});

test('Pell notice evidence remains available for received objections after withdrawal and preserves the voided notice', async ({ page }) => {
    const s = await acceptedNotice(page);
    await page.getByRole('button', { name: 'Withdraw this annual assessment', exact: true }).click();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional assessment withdrawal.');
    await page.getByLabel(/^I am authorized to withdraw this assessment/).check(); await confirmNoticeAction(page);
    await expect(page.getByRole('button', { name: 'Record an externally sent repayment notice', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Record a received objection', exact: true }).click();
    await fillNoticeAction(page, 'objection'); await confirmNoticeAction(page);
    await page.getByRole('button', { name: 'Void this notice record; retain its evidence', exact: true }).click();
    await fillNoticeAction(page, 'void_notice'); await confirmNoticeAction(page);
    await expect(page.getByText('Notice record voided; original evidence retained', { exact: true })).toBeVisible();
    expect(s.ovRecord.definition.notices[0].actions.map(a => a.kind)).toEqual(['objection', 'void_notice']);
    expect(s.errors).toEqual([]);
});

test('Pell notice evidence owner sees dated notice and pending objection status without amounts, references or staff controls', async ({ page }) => {
    const s = await fixture(page, true);
    const definition = { year: 2026, reviewed_on: '2027-01-06', action_on: '2027-01-06', withdrawn: false,
        result: { status: 'repayment_review', review_minor: 3000 }, notices: [{ id: id(90), sent_on: '2027-01-06', channel: 'paper',
            amount_minor: 3000, reference: 'FICTIONAL.PRIVATE.NOTICE', dispatch_reference: 'FICTIONAL.PRIVATE.DISPATCH',
            actions: [{ kind: 'objection', id: id(91), on: '2027-01-06', reference: 'FICTIONAL.PRIVATE.OBJECTION' }] }] };
    s.ovRecord = { version: 3, definition, history: [{ version: 3, definition }] };
    await page.getByRole('button', { name: 'Annual Pell overpayment assessment', exact: true }).click();
    await page.getByRole('button', { name: 'Load annual assessment', exact: true }).click();
    await expect(page.getByText('Objection awaiting consideration', { exact: true })).toBeVisible();
    const drawer = await page.locator('#campus-dialog').innerText();
    expect(drawer).not.toContain('PRIVATE'); expect(drawer).not.toContain('$30.00');
    await expect(page.getByRole('button', { name: 'Record a received objection', exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

test('Pell notice evidence supports narrow enlarged keyboard review and accessible explicit qualifications', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await acceptedAnnualAssessment(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByRole('button', { name: 'Record an externally sent repayment notice', exact: true }).click(); await fillNoticeAction(page, 'notice');
    const q = page.getByLabel(/^I verified the retained written notice/); await q.focus(); await page.keyboard.press('Space');
    await expect(q).not.toBeChecked(); await page.keyboard.press('Space');
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true); expect(s.errors).toEqual([]);
});

async function qualifyRepaymentPlan(page) {
    for (const text of [/^I verified that the institution holds this debt/, /^The student and authorized institution actually agreed/,
        /^I verified the complete actual outstanding student principal/, /^I am authorized and qualified to record this actual external action/]) await page.getByLabel(text).check();
}
async function fillRepaymentPlan(page) {
    await page.getByLabel('Actual action date', { exact: true }).fill('2027-01-06');
    await page.getByLabel('Private approved evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.AGREEMENT');
    await page.getByLabel('Actual agreed outstanding principal (USD)', { exact: true }).fill('30.00');
    await page.getByLabel('Verified original resolution-period start', { exact: true }).fill('2027-01-01');
    await page.getByLabel('Actual required resolution date', { exact: true }).fill('2028-12-31');
    await page.getByLabel('Actual installment due date', { exact: true }).fill('2027-02-01');
    await page.getByLabel('Actual installment amount (USD)', { exact: true }).fill('10.00');
    await page.getByRole('button', { name: 'Add an actual installment', exact: true }).click();
    await page.getByLabel('Actual installment due date', { exact: true }).nth(1).fill('2027-03-01');
    await page.getByLabel('Actual installment amount (USD)', { exact: true }).nth(1).fill('20.00');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional actual signed agreement.');
    await qualifyRepaymentPlan(page);
}
async function acceptedRepaymentPlan(page) {
    const s = await acceptedNotice(page);
    await page.getByRole('button', { name: 'Record an actual repayment agreement', exact: true }).click();
    await fillRepaymentPlan(page); await confirmNoticeAction(page);
    return s;
}
async function fillRepaymentReceipt(page, replaces = 'new', amount = '10.00') {
    await page.getByLabel('Actual action date', { exact: true }).fill('2027-01-06');
    await page.getByLabel('Private approved evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.RECEIPT');
    await page.getByLabel('Actual settled student repayment allocation (USD)', { exact: true }).fill(amount);
    await page.getByLabel('Private distinct student repayment allocation reference', { exact: true }).fill('FICTIONAL.PRIVATE.ALLOCATION');
    await page.getByLabel('Private actual settled cash evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.CASH');
    await page.getByLabel('Original voided receipt being corrected', { exact: true }).selectOption(replaces);
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional settled repayment evidence.');
    await page.getByLabel(/^I verified an actual settled student repayment/).check();
    await page.getByLabel(/^I am authorized and qualified to record this actual external action/).check();
}

test('Pell repayment evidence reviews exact installments and preserves one uncertain agreement operation before separate student cash', async ({ page }) => {
    const s = await acceptedNotice(page);
    await page.getByRole('button', { name: 'Record an actual repayment agreement', exact: true }).click(); await fillRepaymentPlan(page);
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await expect(page.getByText('2027-02-01 · $10.00', { exact: true })).toBeVisible();
    await expect(page.getByText('2027-03-01 · $20.00', { exact: true })).toBeVisible();
    s.uncertain = true; await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await page.getByRole('button', { name: 'Retry confirmation', exact: true }).click();
    await page.getByRole('button', { name: 'Record settled student repayment evidence', exact: true }).click();
    await fillRepaymentReceipt(page); await confirmNoticeAction(page);
    await expect(page.getByText('Net settled receipts observed under this agreement (USD): $10.00', { exact: true })).toBeVisible();
    const sent = s.calls.filter(c => c.path.endsWith('/confirm/') && c.data.kind === 'repayment_plan');
    expect(sent).toHaveLength(2); expect(sent[0].data).toEqual(sent[1].data); expect(sent[0].csrf).toBeTruthy();
    expect(s.ovRecord.definition.result.returned_minor).toBe(0); expect(s.ovRecord.definition.result.review_minor).toBe(3000);
    expect(s.errors).toEqual([]);
});

test('Pell repayment evidence retains a voided receipt and its explicitly linked corrected allocation', async ({ page }) => {
    const s = await acceptedRepaymentPlan(page);
    await page.getByRole('button', { name: 'Record settled student repayment evidence', exact: true }).click();
    await fillRepaymentReceipt(page); await confirmNoticeAction(page);
    const original = s.ovRecord.definition.repayments.find(r => r.kind === 'repayment_receipt');
    await page.getByRole('button', { name: /^Void this receipt record; retain its evidence/ }).click();
    await fillNoticeAction(page, 'void_pell_receipt'); await confirmNoticeAction(page);
    await page.getByRole('button', { name: 'Record settled student repayment evidence', exact: true }).click();
    await fillRepaymentReceipt(page, original.id, '5.00'); await confirmNoticeAction(page);
    await expect(page.getByText('Net settled receipts observed under this agreement (USD): $5.00', { exact: true })).toBeVisible();
    const rows = s.ovRecord.definition.repayments;
    expect(rows.filter(r => r.kind === 'repayment_receipt')).toHaveLength(2);
    expect(rows.at(-1).replaces_id).toBe(original.id); expect(original.amount_minor).toBe(1000); expect(s.errors).toEqual([]);
});

test('Pell repayment evidence invalidates a changed schedule proof and clears denied agreement data', async ({ page }) => {
    const s = await acceptedNotice(page);
    await page.getByRole('button', { name: 'Record an actual repayment agreement', exact: true }).click(); await fillRepaymentPlan(page); s.late = true;
    const response = page.waitForResponse(r => r.url().endsWith('/pell-overpayments/review/'));
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await page.getByLabel('Actual installment amount (USD)', { exact: true }).nth(1).fill('19.00'); await response;
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toHaveCount(0);
    await expect(page.getByLabel(/^The student and authorized institution actually agreed/)).not.toBeChecked();
    await page.getByLabel('Actual installment amount (USD)', { exact: true }).nth(1).fill('20.00'); await qualifyRepaymentPlan(page); s.late = false;
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click(); s.ovDenied = true;
    await page.getByRole('button', { name: 'Confirm eligibility action', exact: true }).click();
    await expect(page.getByLabel('Actual agreed outstanding principal (USD)', { exact: true })).toHaveCount(0);
    expect(await page.locator('#record-drawer').innerText()).not.toContain('FICTIONAL.PRIVATE'); expect(s.errors).toEqual([]);
});

test('Pell repayment evidence owner sees dated agreement performance and receipt statuses without private terms or mutations', async ({ page }) => {
    const s = await fixture(page, true);
    const definition = { year: 2026, reviewed_on: '2027-01-06', action_on: '2027-01-06', withdrawn: false,
        result: { status: 'repayment_review', review_minor: 3000 }, repayments: [{ kind: 'repayment_plan', id: id(90),
            on: '2027-01-06', principal_minor: 3000, resolve_by: '2028-12-31', reference: 'FICTIONAL.PRIVATE.AGREEMENT' },
        { kind: 'repayment_receipt', id: id(91), plan_id: id(90), on: '2027-01-06', amount_minor: 1000,
            source_reference: 'FICTIONAL.PRIVATE.ALLOCATION' },
        { kind: 'repayment_review', id: id(92), plan_id: id(90), on: '2027-01-06', outcome: 'not_performing' }] };
    s.ovRecord = { version: 5, definition, history: [{ version: 5, definition }] };
    await page.getByRole('button', { name: 'Annual Pell overpayment assessment', exact: true }).click();
    await page.getByRole('button', { name: 'Load annual assessment', exact: true }).click();
    await expect(page.getByText('Qualified external review records unsatisfactory performance', { exact: true })).toBeVisible();
    const drawer = await page.locator('#campus-dialog').innerText(); expect(drawer).not.toContain('PRIVATE'); expect(drawer).not.toContain('$30.00');
    await expect(page.getByRole('button', { name: 'Record settled student repayment evidence', exact: true })).toHaveCount(0); expect(s.errors).toEqual([]);
});

test('Pell repayment evidence supports narrow enlarged keyboard schedules and accessible qualifications', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await acceptedNotice(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByRole('button', { name: 'Record an actual repayment agreement', exact: true }).click(); await fillRepaymentPlan(page);
    const q = page.getByLabel(/^The student and authorized institution actually agreed/); await q.focus();
    await page.keyboard.press('Space'); await expect(q).not.toBeChecked(); await page.keyboard.press('Space');
    await page.getByRole('button', { name: 'Review eligibility action', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm eligibility action', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true); expect(s.errors).toEqual([]);
});

async function awardFixture(page, owner = false, seeded = false, federalBlocked = false, paidMinor = 0, options = {}) {
    const state = await fixture(page, owner);
    Object.assign(state, { awardVersion: seeded ? 1 : 0, awardCalls: [], awardAccepted: new Map(), awardHistory: [], awardDeny: false, awardLate: false });
    const period = { starts_on: '2027-01-05', ends_on: '2027-05-20' };
    const source = { id: id(6), version: 1, ...period };
    const initial = { year: 2026, institution: { attended_routing_id: '22222222', participation_reference: 'FICTIONAL.PRIVATE.PARTICIPATION' },
        periods: [{ source, amount_minor: 369750 }], reference: 'FICTIONAL.PRIVATE.AUTHORIZATION', cancelled: false, action_on: '2026-12-21', total_minor: 369750 };
    state.awardDefinition = seeded ? initial : null;
    if (seeded) state.awardHistory.push({ version: 1, definition: initial });
    const summary = d => d ? { year: d.year, action_on: paidMinor ? '2027-01-06' : d.action_on,
        status: d.cancelled ? 'cancelled' : paidMinor ? 'partially_disbursed' : 'authorized', paid_minor: paidMinor,
        reserved_minor: d.cancelled ? 0 : d.total_minor - paidMinor, currency: 'USD',
        periods: d.periods.map(p => ({ ...period, authorized_minor: p.amount_minor, paid_minor: paidMinor })) } : null;
    const view = () => ({ id: id(40), version: state.awardVersion, selected_version: state.awardVersion,
        summary: summary(state.awardDefinition), sources_current: true, history: state.awardHistory.map(h => ({ version: h.version, summary: summary(h.definition) })),
        ...(!owner && state.awardDefinition ? { definition: state.awardDefinition, federal_blocked: federalBlocked,
            financial_blocked: paidMinor > 0 } : {}) });
    state.cashCalls = []; state.cashMismatch = options.cashMismatch || false;
    if (owner && paidMinor > 0) await page.route('**/portal/api/pell-cash/**', async route => {
        state.cashCalls.push(new URL(route.request().url()).pathname);
        return route.fulfill({ json: { version: state.awardVersion + (state.cashMismatch ? 1 : 0),
            gross_pell_minor: paidMinor, program_reduced_minor: 500, net_pell_minor: paidMinor - 500,
            items: [{ id: id(90), version: 1,
            amount_minor: 2500, issued_on: '2027-01-06', received_on: null, restored_minor: 0, status: 'issued' },
            { id: id(91), version: 3, amount_minor: 2500, issued_on: '2027-01-06', received_on: null,
                restored_minor: 2500, status: 'restored_pending_resolution' },
            { id: id(92), version: 4, amount_minor: 1000, issued_on: '2027-01-06', received_on: null,
                restored_minor: 1000, reissued_minor: 1000, status: 'reissued' },
            { id: id(93), version: 1, amount_minor: 1000, issued_on: '2027-01-07', received_on: null,
                restored_minor: 0, reissued_minor: 0, is_reissue: true, status: 'issued' },
            { id: id(94), version: 4, amount_minor: 500, issued_on: '2027-01-06', received_on: null,
                restored_minor: 500, program_reduced_minor: 500, status: options.cod ? 'program_returned_cod_reconciled' : 'program_return_bank_reconciliation',
                program_returns: [{ amount_minor: 500, on: '2027-01-08', settled_on: null,
                    cod_reconciliation_current: options.cod ? true : null, cod_reconciled_on: options.cod ? '2027-01-09' : null,
                    bank: { current_attempt_minor: options.cod ? 500 : 0, settled_minor: 0,
                        failed_unrecovered_minor: options.cod ? 0 : 200, held_minor: options.cod ? 0 : 300, attempts: [] } }] },
            { id: id(95), version: 2, amount_minor: 500, issued_on: '2027-01-06', received_on: null,
                restored_minor: 0, voided_minor: 500, unclaimed_on: '2027-01-25', voided_on: '2027-01-26',
                status: 'unclaimed_pending_return' }] },
            headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.route('**/pell-awards/**', async route => {
        const request = route.request(), pathname = new URL(request.url()).pathname;
        const data = request.postData() ? JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json') || '{}') : {};
        state.awardCalls.push({ path: pathname, data, csrf: request.headers()['x-csrf-token'] });
        if (state.awardDeny) return route.fulfill({ status: 403, json: { error: 'Fictional denied.' } });
        let response = view();
        if (pathname.endsWith('/context/')) response = { ...response, institution_ready: true, items: [{ id: id(6), version: 1, eligible: true,
            additional_minor: 369750, quantum_minor: 1, summary: { program: { code: 'FICT.UG' }, period: { code: 'FICT.SPRING', ...period } } }] };
        if (pathname.endsWith('/review/')) {
            const definition = data.kind === 'cancel' ? { ...state.awardDefinition, cancelled: true }
                : { ...initial, reference: data.reference, periods: JSON.parse(data.periods).map(p => ({ source, amount_minor: p.amount_minor })),
                    total_minor: JSON.parse(data.periods).reduce((n, p) => n + p.amount_minor, 0) };
            state.awardProposal = definition;
            if (state.awardLate) await new Promise(resolve => setTimeout(resolve, 300));
            response = { proposal: { definition }, operation_id: id(41 + state.awardVersion), review_token: 'FICTIONAL.PROTECTED.PROOF' };
        }
        if (pathname.endsWith('/confirm/')) {
            if (!state.awardAccepted.has(data.operation_id)) {
                state.awardVersion++;
                state.awardDefinition = state.awardProposal;
                state.awardHistory.push({ version: state.awardVersion, definition: state.awardDefinition });
                state.awardAccepted.set(data.operation_id, { id: id(40), version: state.awardVersion });
            }
            if (state.uncertain) { state.uncertain = false; return route.fulfill({ status: 503, json: { error: 'Fictional lost reply.' } }); }
            response = state.awardAccepted.get(data.operation_id);
        }
        await route.fulfill({ json: response, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.getByRole('button', { name: 'Pell award authorization', exact: true }).click();
    await page.getByRole('button', { name: 'Load Pell award', exact: true }).click();
    return state;
}
async function fillAward(page) {
    await page.getByRole('button', { name: 'Authorize or amend unpaid Pell periods', exact: true }).click();
    await page.getByLabel('Include this payment period', { exact: true }).check();
    await page.getByLabel('Amount to authorize in USD', { exact: true }).fill('100.01');
    await page.getByLabel('Private institutional authorization reference', { exact: true }).fill('FICTIONAL.PRIVATE.AUTHORIZATION');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional current unpaid authorization.');
    for (const control of await page.locator('#drawer-body form .form-check-input[required]').all()) await control.check();
}

test('Pell award retains readable history while a federal file controls amendments and cancellation', async ({ page }) => {
    const s = await awardFixture(page, false, true, true);
    await expect(page.locator('#drawer-body')).toContainText('A retained federal file controls this authorization.');
    await expect(page.locator('#drawer-body')).toContainText('$3,697.50');
    await expect(page.getByRole('button', { name: 'Authorize or amend unpaid Pell periods', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Cancel this unpaid authorization', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'View version 1', exact: true })).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('Pell award actual credits keep amounts visible and block ordinary unpaid mutation', async ({ page }) => {
    const s = await awardFixture(page, false, true, false, 5000);
    const drawer = page.locator('#drawer-body');
    await expect(drawer).toContainText('Pell partly credited to student accounts');
    await expect(drawer).toContainText('Pell credited to student accounts: $50.00');
    await expect(drawer).toContainText('Current reserved amount: $3,647.50');
    await expect(page.getByRole('button', { name: 'Authorize or amend unpaid Pell periods', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Cancel this unpaid authorization', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'View version 1', exact: true })).toBeVisible();
    expect(s.errors).toEqual([]);
});

test('Pell award owner sees actual credited and remaining amounts without private funding facts', async ({ page }) => {
    const s = await awardFixture(page, true, true, false, 5000);
    const dialog = page.locator('#campus-dialog');
    await expect(dialog).toContainText('Pell credited to student accounts: $50.00');
    await expect(dialog).toContainText('Current reserved amount: $3,647.50');
    await expect(dialog).toContainText('2027-01-06');
    await expect(dialog).toContainText('Recipient payment issued; actual receipt not yet confirmed');
    await expect(dialog).toContainText('Recipient funds restored to institution; resolution pending');
    await expect(dialog).toContainText('Actual funds restored to institution: $25.00');
    await expect(dialog).toContainText('Original failed recipient payment reissued');
    await expect(dialog).toContainText('Restored funds actually reissued: $10.00');
    await expect(dialog).toContainText('Actual recipient reissue');
    await expect(dialog).toContainText('Unclaimed check cancelled; actual program return pending');
    await expect(dialog).toContainText('Original check amount actually cancelled: $5.00');
    await expect(dialog).toContainText('Actual unclaimed-check determination: 2027-01-25');
    await expect(dialog).toContainText('Actual effective check cancellation: 2027-01-26');
    await expect(dialog).toContainText('Pell credits reduced for program returns: $5.00');
    await expect(dialog).toContainText('Current net Pell credits after program returns: $45.00');
    await expect(dialog).toContainText('Actual program return initiated: 2027-01-08');
    await expect(dialog).toContainText('Bank settlement is not yet confirmed');
    await expect(dialog).toContainText('Program return requires bank reconciliation');
    await expect(dialog).toContainText('Failed program return awaiting actual fund recovery: $2.00');
    await expect(dialog).toContainText('Recovered funds awaiting an actual program-return retry: $3.00');
    await expect(dialog).toContainText('The separate downward COD adjustment still requires reconciliation.');
    await expect(dialog).toContainText('$25.00');
    await expect(dialog).toContainText('These actual recipient payments are separate from the Pell credits on your student account.');
    await expect(dialog.getByRole('button', { name: 'Record an actual recipient payment', exact: true })).toHaveCount(0);
    await expect(dialog).not.toContainText('PRIVATE');
    await expect(dialog).not.toContainText('22222222');
    expect(s.awardCalls.every(c => c.path.startsWith('/portal/api/'))).toBe(true);
    expect(s.cashCalls).toEqual(['/portal/api/pell-cash/']);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(s.errors).toEqual([]);
});

test('Pell award owner reloads changed cash versions before displaying combined current amounts', async ({ page }) => {
    const s = await awardFixture(page, true, true, false, 5000, { cashMismatch: true });
    const dialog = page.locator('#campus-dialog');
    await expect(dialog).toContainText('Pell payment records changed. Reload this award to view current amounts together.');
    await expect(dialog).not.toContainText('Current net Pell credits after program returns');
    await expect(dialog).not.toContainText('Pell credits reduced for program returns');
    s.cashMismatch = false;
    await dialog.getByRole('button', { name: 'Reload current Pell award', exact: true }).click();
    await expect(dialog).toContainText('Current net Pell credits after program returns: $45.00');
    expect(s.cashCalls).toEqual(['/portal/api/pell-cash/', '/portal/api/pell-cash/']); expect(s.errors).toEqual([]);
});

test('Pell award authorization preserves exact uncertain receipts and separately cancels unpaid reservations', async ({ page }) => {
    const s = await awardFixture(page); await fillAward(page);
    await page.getByRole('button', { name: 'Review Pell authorization', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('$100.01');
    s.uncertain = true;
    await page.getByRole('button', { name: 'Confirm Pell authorization', exact: true }).click();
    await page.getByRole('button', { name: 'Retry confirmation', exact: true }).click();
    const confirmations = s.awardCalls.filter(c => c.path.endsWith('/confirm/'));
    expect(confirmations).toHaveLength(2); expect(confirmations[0].data).toEqual(confirmations[1].data);
    expect(confirmations.every(c => Boolean(c.csrf))).toBe(true); expect(s.awardVersion).toBe(1);
    await page.getByRole('button', { name: 'Cancel this unpaid authorization', exact: true }).click();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional release.');
    await page.getByLabel(/^I verified this unpaid reservation can be released/).check();
    await page.getByRole('button', { name: 'Review Pell authorization', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm Pell authorization', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Authorization cancelled');
    expect(s.awardVersion).toBe(2); expect(s.errors).toEqual([]);
});

test('Pell award authorization rejects late proofs resets changed qualifications and clears denied private forms', async ({ page }) => {
    const s = await awardFixture(page); await fillAward(page); s.awardLate = true;
    const review = page.getByRole('button', { name: 'Review Pell authorization', exact: true });
    await review.click();
    await page.getByLabel('Amount to authorize in USD', { exact: true }).fill('90.00');
    await expect(page.locator('#drawer-body form .form-check-input[required]:checked')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Confirm Pell authorization', exact: true })).toHaveCount(0);
    s.awardDeny = true;
    for (const control of await page.locator('#drawer-body form .form-check-input[required]').all()) await control.check();
    await review.click();
    await expect(page.getByLabel('Private institutional authorization reference', { exact: true })).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText('FICTIONAL.PRIVATE.AUTHORIZATION');
});

test('Pell award owner sees only their authorized unpaid amounts and dated retained outcomes', async ({ page }) => {
    const s = await awardFixture(page, true, true);
    await expect(page.locator('#campus-dialog')).toContainText('$3,697.50');
    await expect(page.getByRole('button', { name: 'Authorize or amend unpaid Pell periods', exact: true })).toHaveCount(0);
    await expect(page.locator('#campus-dialog')).not.toContainText('PRIVATE');
    await expect(page.locator('#campus-dialog')).not.toContainText('22222222');
    expect(s.awardCalls.every(c => c.path.startsWith('/portal/api/'))).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('Pell award authorization supports narrow enlarged keyboard review and accessible explicit amounts', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await awardFixture(page); await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await fillAward(page);
    const qualified = page.getByLabel(/^I authorize the exact reviewed unpaid Pell reservation/);
    await qualified.uncheck(); await qualified.focus(); await page.keyboard.press('Space');
    await page.keyboard.press('Tab'); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm Pell authorization', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(s.errors).toEqual([]);
});


test('Pell award owner sees verified original-return COD status while bank settlement remains unknown', async ({ page }) => {
    const s = await awardFixture(page, true, true, false, 5000, { cod: true });
    const dialog = page.locator('#campus-dialog');
    await expect(dialog).toContainText('Pell return has verified COD reconciliation; bank outcomes remain separate');
    await expect(dialog).toContainText('The original return has current verified COD reconciliation.');
    await expect(dialog).toContainText('Last recorded COD reconciliation date: 2027-01-09');
    await expect(dialog).toContainText('Bank settlement is not yet confirmed');
    await expect(dialog.getByRole('button', { name: /Reconcile original return/ })).toHaveCount(0);
    await expect(dialog).not.toContainText('PRIVATE');
    expect(s.cashCalls).toEqual(['/portal/api/pell-cash/']);
    expect(s.awardCalls.every(c => c.path.startsWith('/portal/api/'))).toBe(true);
    expect(s.errors).toEqual([]);
});
