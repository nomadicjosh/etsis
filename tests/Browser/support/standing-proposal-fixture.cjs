'use strict';
const { expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');

async function fixture(page) {
    const definitions = [{ id: id(11), code: 'REVIEW', title: 'Fictional academic review', active: true, version: 1 },
        { id: id(12), code: 'GOOD', title: 'Fictional <Good>', active: true, version: 1 }];
    const targets = { program: [{ id: id(4), code: 'ARTS.UG', title: 'Fictional <Arts>', active: true }],
        academic_level: [{ id: id(70), code: 'UG', title: 'Fictional undergraduate', active: true }] };
    const terms = Array.from({ length: 23 }, (_, n) => ({ id: id(200 + n), code: `TERM.${n}`,
        starts_on: '2026-01-01', ends_on: '2026-05-31' }));
    const state = { definitions, targets, terms, faults: {}, gates: {}, release: {}, damage: null, lost: false, receipts: new Map(), accepted: 0, policySequence: 50, standingSequence: 60, standingReceipts: new Map(), definitionReceipts: new Map(), operationSequence: 900, definitionSequence: 800, many: null, rows: [], requests: [], errors: [], failed: false, denied: false,
        rules: { enabled: false, minimum_gpa_credits_milli: 0, bands: [] }, version: 0, sequence: 30 };
    state.pause = stage => { state.gates[stage] = new Promise(resolve => { state.release[stage] = resolve; }); };
    state.publish = data => {
        if (!state.receipts.has(data.publication_id)) {
            state.rules = structuredClone(data.rules); state.version++; state.policyPublication = data.publication_id; state.accepted++;
            state.receipts.set(data.publication_id, {
                publication_id: data.publication_id, version: state.version, rules: structuredClone(data.rules),
            });
        }
        const saved = state.receipts.get(data.publication_id);
        return { status: 'published', publication_id: saved.publication_id, version: saved.version };
    };
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : {};
        const stage = path.endsWith('/proposal-policy/') ? 'view' : path.endsWith('/proposal-policy/targets/') ? data.kind
            : path.endsWith('/definitions/') ? 'definition' : path.endsWith('/proposal-policy/review/') ? 'review'
                : path.endsWith('/proposal-policy/publish/') ? 'publish'
                : path.endsWith('/proposal-policy/receipt/') ? 'policy_receipt'
                : path.endsWith('/standing/') ? 'standing_view' : path.endsWith('/standing/proposal-terms/') ? 'terms'
                : path.endsWith('/load/determinations/') ? 'loads' : path.endsWith('/standing/propose/') ? 'calculate'
                : path.endsWith('/standing/review/') ? 'standing_review' : path.endsWith('/standing/commit/') ? 'standing_commit'
                : path.endsWith('/standing/history/') ? 'standing_history'
                : /\/academic-standing\/definitions\/[^/]+\/$/.test(path) ? 'definition_current'
                : path.endsWith('/academic-standing/save/') ? 'definition_save' : path.endsWith('/academic-standing/choices/') ? 'choice'
                : path.endsWith('/operation-id/') ? 'operation' : 'other';
        const fault = state.faults[stage], gate = state.gates[stage]; delete state.faults[stage];
        state.requests.push({ path, data, stage, csrf: route.request().headers()['x-csrf-token'] });
        if (fault && [400, 401, 403, 404, 409, 410, 422].includes(fault)) {
            if (gate) await gate;
            return route.fulfill({ status: fault, json: { error: 'Fictional private upstream standing policy details.' } });
        }
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/operation-id/') result = { id: id(++state.operationSequence) };
        else if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/students/') result = { items: [{ id: id(1), person_id: id(2), given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL', active: true }], next_after: null };
        else if (path === `/sis/students/${id(1)}/directory-privacy/`) result = {
            student_id: id(1), name: 'Alex Example', institutional_id: 'S-FICTIONAL', status: 'none_recorded',
            directory_sharing_restricted: false, as_of: '2026-08-10', timezone: 'UTC',
        };
        else if (path === `/sis/students/${id(1)}/record/`) result = { id: id(1), person_id: id(2), given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL', active: true,
            primary_program: { id: id(4), code: 'ARTS.UG', title: 'Fictional Arts' }, entry_term: { id: id(5), code: '26/FA' }, revision: 'a'.repeat(64) };
        else if (path.endsWith('/programs/')) result = { items: [{ id: id(3), program_id: id(4), program_code: 'ARTS.UG', program_title: 'Fictional Arts', term_code: '26/FA', status: 'active', is_primary: true }], next_after: null };
        else if (stage === 'definition_current') { result = state.definitions.find(row => row.id === path.split('/').at(-2)); }
        else if (stage === 'definition_save') {
            if (!state.definitionReceipts.has(data.operation_id)) {
                const row = state.definitions.find(row => row.id === data.id);
                if (row && row.version !== data.version) return route.fulfill({ status: 409, json: { error: 'Fictional stale definition.' } });
                const next = { id: data.id || id(++state.definitionSequence), code: data.code.trim().toUpperCase(), title: data.title.trim(), active: data.active, version: (data.version || 0) + 1 };
                if (row) Object.assign(row, next); else state.definitions.push(next);
                state.definitionReceipts.set(data.operation_id, { operation_id: data.operation_id, definition: structuredClone(next) });
            }
            result = state.definitionReceipts.get(data.operation_id);
            if (state.definitionLost) { state.definitionLost = false; return route.abort('failed'); }
        }
        else if (path === '/sis/academic-standing/definitions/' || stage === 'choice') {
            const rows = state.definitions.filter(item => (stage !== 'choice' || item.active) && `${item.code} ${item.title}`.toLowerCase().includes((data.search || '').toLowerCase()) && (!data.after || item.id > data.after));
            result = { items: rows.slice(0, 20), next_after: rows.length > 20 ? rows[19].id : null };
        }
        else if (path.startsWith('/sis/academic-standing/proposal-policy/') && state.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access denied.' } });
        else if (path.endsWith('/proposal-policy/targets/')) {
            const items = (state.targets[data.kind] || []).filter(item => `${item.code} ${item.title}`.toLowerCase().includes((data.search || '').toLowerCase()) && (!data.after || item.id > data.after));
            result = { kind: data.kind, search: data.search, after: data.after,
                items: items.slice(0, 20), next_after: items.length > 20 ? items[19].id : null };
        } else if (path.endsWith('/proposal-policy/')) result = { rules: state.rules, version: state.version, publication_id: state.version ? state.policyPublication || id(20) : null };
        else if (path.endsWith('/proposal-policy/review/')) {
            if (state.failed) return route.fulfill({ status: 409, json: { error: 'Fictional policy changed; review again.' } });
            result = { ...data, reason: data.reason.trim(), publication_id: id(++state.policySequence), review_token: `fictional-policy-proof-${state.policySequence}` };
        } else if (path.endsWith('/proposal-policy/publish/')) {
            result = state.publish(data);
            if (state.lost) { state.lost = false; return route.abort('failed'); }
        } else if (stage === 'policy_receipt') {
            const saved = state.receipts.get(data.publication_id);
            if (!saved) return route.fulfill({ status: 404, json: {} });
            result = { ...saved, current: {
                publication_id: state.policyPublication, version: state.version, rules: state.rules,
            } };
        } else if (path.endsWith('/standing/')) result = { rows: state.rows, version: state.standingReceipts.size,
            revision: 'a'.repeat(64), editable: true, historical_correction: false,
            program: { code: 'ARTS.UG', title: 'Fictional Arts' }, status: 'active' };
        else if (path.endsWith('/standing/proposal-terms/')) {
            if (state.termsDenied) return route.fulfill({ status: 403, json: { error: 'Fictional standing access lost.' } });
            const items = state.terms.filter(t => t.code.toLowerCase().includes((data.search || '').toLowerCase()) && (!data.after || t.id > data.after));
            result = { items: items.slice(0, 20), next_after: items.length > 20 ? items[19].id : null };
        } else if (path.endsWith('/standing/propose/')) {
            if (state.loadDenied) return route.fulfill({ status: 403, json: { error: 'Fictional load access lost.' } });
            if (state.termRequired && !data.term_id) return route.fulfill({ status: 422, json: { error: 'Select a posting term for this term-GPA policy.' } });
            state.lastAssessment = data.term_id ? { basis: 'term', term_code: state.terms.find(t => t.id === data.term_id).code } : { basis: 'cumulative' };
            state.lastLoad = data.load_id ? { record_id: data.load_id, term_code: 'TERM.0', determined_on: '2026-05-01',
                credits_milli: state.loadCredits ?? 12000, classification: state.loadClassification === undefined ? { code: 'FULL', label: 'Fictional full time' } : state.loadClassification } : null;
            result = { student_id: id(1), pursuit_id: id(3),
                ...(state.lastLoad ? { load: state.lastLoad } : {}), standing: { ...definitions[1], definition_id: definitions[1].id },
            scope: state.proposalScope || { kind: 'institution' }, assessment: state.lastAssessment, gpa_milli: 2000, gpa_credits_milli: 3000, as_of: '2026-11-25', policy_version: 1, policy_publication_id: id(20),
            proposal: { ...(data.load_id ? { load_id: data.load_id } : {}), ...(data.term_id ? { term_id: data.term_id } : {}), period_id: id(state.sequence++), revision: 'b'.repeat(64), token: 'fictional-proposal-proof' } };
        }
        else if (path.endsWith('/load/determinations/')) {
            if (state.loadDenied) return route.fulfill({ status: 403, json: { error: 'Fictional load access lost.' } });
            const items = Array.from({ length: 12 }, (_, n) => ({ id: id(400+n), term: { id: data.term_id, code: 'TERM.0' },
                as_of_date: '2026-05-01', credits_milli: 12000, classification: { code: 'FULL', label: 'Fictional full time' } }))
                .filter(item => !data.after || item.id < data.after).sort((a,b) => b.id.localeCompare(a.id));
            result = { items: items.slice(0,10), next_after: items.length > 10 ? items[9].id : null };
        }
        else if (path.endsWith('/standing/review/')) {
            if (state.loadDenied) return route.fulfill({ status: 403, json: { error: 'Fictional load access lost.' } });
            if (state.failed) return route.fulfill({ status: 409, json: { error: 'Fictional academic work changed.' } });
            result = { ...data, before: state.rows, after: data.rows, operation_id: id(++state.standingSequence), review_token: 'fictional-standing-proof' };
        } else if (path.endsWith('/standing/commit/')) {
            if (!state.standingReceipts.has(data.operation_id)) {
                state.rows = data.rows; state.historyAssessment = state.lastAssessment; state.historyLoad = state.lastLoad;
                state.historyPeriod = data.proposal?.period_id;
                state.standingReceipts.set(data.operation_id, { status: 'updated', operation_id: data.operation_id, version: state.standingReceipts.size + 1 });
            }
            result = state.standingReceipts.get(data.operation_id);
            if (state.standingLost) { state.standingLost = false; return route.abort('failed'); }
        }
        else if (path.endsWith('/standing/history/')) result = state.historyPage ? state.historyPage(data) : { items: [{ version: 1, rows: state.rows, reason: 'Fictional accepted decision.', recorded_at: '2026-11-25T10:00:00Z',
            proposal: { period_id: state.historyPeriod, ...(state.historyLoad ? { load: state.historyLoad } : {}),
                scope: state.historyScope, assessment: state.historyAssessment, gpa_milli: 2000, gpa_credits_milli: 3000,
                as_of: '2026-11-25', policy_version: 1 } }], next_cursor: null };
        else if (path.endsWith('/degree-requirements/progress/')) result = { status: 'needs_selection' };
        if (state.many === stage) {
            const next = id(data.after ? Number(data.after) + 1 : 1000);
            result = { items: [{ id: next, code: 'FICT', title: 'Fictional bounded choice', active: true, version: 1,
                ...(stage === 'terms' ? { starts_on: '2026-01-01', ends_on: '2026-05-31' } : {}),
                ...(stage === 'loads' ? { term: { id: data.term_id, code: 'FICT' }, as_of_date: '2026-05-01', credits_milli: 0, classification: null } : {}) }], next_after: next };
            // Policy target pages echo kind, search and after, as StandingProposalPolicyService::targets does.
            if (path.endsWith('/proposal-policy/targets/')) Object.assign(result, { kind: data.kind, search: data.search, after: data.after });
        }
        if (stage === 'loads') {
            const full = { code: 'FULL', label: 'Fictional full time', min_credits_milli: 12000 };
            for (const item of result.items) {
                Object.assign(item.term, { starts_on: '2026-01-01', ends_on: '2026-05-31' });
                item.program = { code: 'ART', title: 'Fictional Arts' };
                item.recorded_at = '2026-05-01T12:00:00Z';
                item.enrollment_count = item.classification ? 4 : 0;
                item.classification = item.classification ? { ...full } : null;
                item.policy = { source: 'global', version_id: id(99), definition: { bands: [
                    { code: 'PART', label: 'Fictional part time', min_credits_milli: 0 }, full,
                ] } };
            }
        }
        result = structuredClone(result);
        if (['standing_view', 'standing_review', 'standing_history', 'terms', 'loads'].includes(stage)) {
            Object.assign(result, { student_id: id(1), pursuit_id: id(3) });
            if (stage === 'standing_history') {
                result.cursor = data.cursor;
                result.items.forEach(item => { item.kind ??= 'determination'; });
            }
            if (stage === 'terms') Object.assign(result, { search: data.search, after: data.after });
            if (stage === 'loads') Object.assign(result, { term_id: data.term_id, after: data.after });
        }
        if (state.damage?.stage === stage) state.damage.change(result, data);
        if (gate) await gate;
        if (fault) return route.fulfill({ status: fault, json: { error: 'Fictional standing policy outage.' } });
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    return state;
}

async function policy(page) {
    await page.goto('/admin/workspace/students/');
    await page.getByRole('button', { name: 'Configure academic standing definitions', exact: true }).click();
    await page.getByRole('button', { name: 'Standing proposal policy', exact: true }).click();
}
async function standing(page) {
    await page.goto('/admin/workspace/students/');
    await page.locator('#directory-search').fill('Alex');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    await recordAction(page, 'Academic standing');
}
async function band(page, index) {
    await page.getByRole('button', { name: 'Add GPA band', exact: true }).click();
    await page.getByRole('button', { name: 'Choose standing definition', exact: true }).nth(index).click();
    await page.getByRole('button', { name: 'Choose standing definition', exact: true }).nth(index).click();
}
async function reflow(page) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    const scan = await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => item.id)).toEqual([]);
}


module.exports = { fixture, policy, standing, band, reflow, id };
