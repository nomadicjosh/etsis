const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => `01K000000000000000000000${String(n).padStart(2, '0')}`;
function copiedGraph(base, aliases) {
    const graph = structuredClone(base);
    for (const [key, copy] of Object.entries(aliases)) {
        const mapping = { [copy.relation]: key };
        for (const name of Object.keys(base.relationships)) {
            for (let current = name; base.relationships[current]; current = base.relationships[current].parent)
                if (current === copy.relation && name !== current) { mapping[name] = `${key}__${name}`; break; }
        }
        for (const [name, alias] of Object.entries(mapping)) graph.relationships[alias] = {
            ...base.relationships[name], parent: mapping[base.relationships[name].parent] || base.relationships[name].parent,
            label: name === copy.relation ? copy.label : `${copy.label} · ${base.relationships[name].label}`,
            copy_of: name, copy_group: key,
        };
        for (const [name, alias] of Object.entries(mapping)) if (base.relationships[name].date_fields)
            graph.relationships[alias].date_fields = Object.fromEntries(Object.entries(base.relationships[name].date_fields)
                .map(([field, label]) => [`${key}__${field}`, label]));
        for (const [name, field] of Object.entries(base.fields))
            if (mapping[field.relation]) graph.fields[`${key}__${name}`] = {
                ...field, relation: mapping[field.relation], copy_group: key,
            };
    }
    return graph;
}
async function previewDefinition(scope, fixture) {
    const start = fixture.calls.length;
    const submitted = () => fixture.calls.slice(start).find(call => call.path.endsWith('/preview/'));
    await scope.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect.poll(() => Boolean(submitted())).toBe(true);
    return submitted().data.definition;
}

async function accessible(page) {
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => ({ id: item.id, targets: item.nodes.map(node => node.target) }))).toEqual([]);
}
async function fixture(page, options = {}) {
    if (options.historical) options.accounts = true;
    const calls = [], errors = []; let definition = null, version = 0, name = '', operation = 1;
    const fields = options.dataset ? structuredClone(options.dataset.fields) : options.curriculum ? {
        student_id: { label: 'Student reference', type: 'string', relation: 'student' },
        pursuit_id: { label: 'Program pursuit reference', type: 'string', relation: 'component' },
        institutional_id: { label: 'Institutional ID', type: 'string', relation: 'identity' },
        full_name: { label: 'Student full name', type: 'string', relation: 'person' },
        component_row_id: { label: 'Selection row reference', type: 'string', relation: 'component' },
        component_code: { label: 'Component code', type: 'string', relation: 'component' },
        component_title: { label: 'Component name', type: 'string', relation: 'component' },
        component_kind: { label: 'Component type', type: 'string', relation: 'component', choices: { major: 'Major', minor: 'Minor', concentration: 'Concentration' } },
        component_active: { label: 'Available in current setup', type: 'boolean', relation: 'component' },
        program_code: { label: 'Program code', type: 'string', relation: 'component' },
        academic_year_code: { label: 'Selected catalog year', type: 'string', relation: 'component' },
        department_title: { label: 'Responsible department', type: 'string', relation: 'component' },
        school_title: { label: 'Department school', type: 'string', relation: 'component' },
        parent_major_code: { label: 'Required major', type: 'string', relation: 'component' },
        pursuit_status: { label: 'Program pursuit status', type: 'string', relation: 'pursuit' },
        cohort_matches: { label: 'Selection matches current cohort', type: 'boolean', relation: 'component' },
    } : options.followups ? {
        checkin_id: { label: 'Check-in reference', type: 'string', relation: 'checkin' },
        held_on: { label: 'Check-in held on', type: 'date', relation: 'checkin' },
        due_on: { label: 'Follow-up due', type: 'date', relation: 'checkin' },
        followup_status: { label: 'Follow-up status', type: 'string', relation: 'checkin', choices: { open: 'Awaiting student response', responded: 'Ready for advisor review', closed: 'Closed', cancelled: 'Cancelled' } },
        student_id: { label: 'Student reference', type: 'string', relation: 'student' },
        institutional_id: { label: 'Institutional ID', type: 'string', relation: 'identity' },
        full_name: { label: 'Student full name', type: 'string', relation: 'person' },
        active: { label: 'Active student', type: 'boolean', relation: 'student' },
        program_code: { label: 'Current program code', type: 'string', relation: 'program' },
    } : options.attendance ? {
        attendance_id: { label: 'Attendance mark reference', type: 'string', relation: 'attendance' },
        held_on: { label: 'Class date', type: 'date', relation: 'attendance' },
        attendance_status: { label: 'Recorded attendance', type: 'string', relation: 'attendance',
            choices: { present: 'Present', absent: 'Absent', late: 'Late', excused: 'Excused' } },
        student_id: { label: 'Student reference', type: 'string', relation: 'student' },
        institutional_id: { label: 'Institutional ID', type: 'string', relation: 'identity' },
        full_name: { label: 'Student full name', type: 'string', relation: 'person' },
        active: { label: 'Active student', type: 'boolean', relation: 'student' },
        section_code: { label: 'Current section code', type: 'string', relation: 'section' },
        term_code: { label: 'Current section term', type: 'string', relation: 'term' },
    } : options.load ? {
        determination_id: { label: 'Determination reference', type: 'string', relation: 'determination' },
        determined_on: { label: 'Determination date', type: 'date', relation: 'determination' },
        classification_title: { label: 'Recorded load label', type: 'string', relation: 'determination' },
        registered_credits: { label: 'Recorded registered credits', type: 'double', relation: 'determination' },
        student_id: { label: 'Student reference', type: 'string', relation: 'student' },
        institutional_id: { label: 'Institutional ID', type: 'string', relation: 'identity' },
        full_name: { label: 'Student full name', type: 'string', relation: 'person' },
        term_code: { label: 'Recorded registration term', type: 'string', relation: 'determination' },
    } : options.postings ? {
        institutional_id: { label: 'Institutional ID', type: 'string', relation: 'identity' },
        full_name: { label: 'Student full name', type: 'string', relation: 'person' },
        term_code: { label: 'Billing term', type: 'string', relation: 'term' },
        currency: { label: 'Currency', type: 'string', relation: 'account' },
    } : options.scheduling ? {
        meeting_id: { label: 'Meeting reference', type: 'string', relation: 'meeting' },
        room_code: { label: 'Room code', type: 'string', relation: 'room' },
        room_name: { label: 'Room name', type: 'string', relation: 'room' },
        building_name: { label: 'Building name', type: 'string', relation: 'building' },
        room_capacity: { label: 'Room capacity', type: 'integer', relation: 'room' },
        booking_title: { label: 'Booking title', type: 'string', relation: 'booking' },
        booking_status: { label: 'Booking status', type: 'string', relation: 'booking',
            choices: { approved: 'Approved', requested: 'Requested', cancelled: 'Cancelled' } },
        starts_at: { label: 'Meeting starts UTC', type: 'datetime', relation: 'meeting' },
        ends_at: { label: 'Meeting ends UTC', type: 'datetime', relation: 'meeting' },
        elapsed_minutes: { label: 'Scheduled elapsed minutes', type: 'double', relation: 'meeting',
            constant_calculation: true, help: 'The full elapsed UTC interval in minutes, including breaks. Apply booking approval and cancellation filters explicitly. This does not calculate instructional contact hours or certify attendance.' },
        cancelled_at: { label: 'Meeting cancelled UTC', type: 'datetime', relation: 'meeting' },
    } : options.accounts ? {
        account_id: { label: 'Account reference', type: 'string', relation: 'account' },
        institutional_id: { label: 'Institutional ID', type: 'string', relation: 'identity' },
        full_name: { label: 'Student full name', type: 'string', relation: 'person' },
        term_code: { label: 'Billing term', type: 'string', relation: 'term' },
        currency: { label: 'Currency', type: 'string', relation: 'account' },
        balance: { label: 'Account balance', type: 'double', relation: 'balance' },
        charges: { label: 'Charges', type: 'double', relation: 'balance' },
        payments: { label: 'Payments', type: 'double', relation: 'balance' },
        refunds: { label: 'Refunds', type: 'double', relation: 'balance' },
    } : options.applications ? {
        application_id: { label: 'Application reference', type: 'string', relation: 'application' },
        status: { label: 'Application status', type: 'string', relation: 'application',
            choices: { submitted: 'Submitted', accepted: 'Accepted', rejected: 'Rejected', matriculated: 'Matriculated' } },
        institutional_id: { label: 'Institutional ID', type: 'string', relation: 'identity' },
        full_name: { label: 'Applicant full name', type: 'string', relation: 'person' },
        program_code: { label: 'Current program code', type: 'string', relation: 'program' },
        entry_term: { label: 'Intended entry term', type: 'string', relation: 'term' },
        term_starts_on: { label: 'Intended entry term starts', type: 'date', relation: 'term' },
        submitted_on: { label: 'Submitted on', type: 'date', relation: 'submission' },
        submission_channel: { label: 'Submission channel', type: 'string', relation: 'submission',
            choices: { direct: 'Direct staff entry', form: 'Application form' } },
    } : options.students ? {
        student_id: { label: 'Student reference', type: 'string', relation: 'student' },
        institutional_id: { label: 'Institutional ID', type: 'string', relation: 'identity' },
        full_name: { label: 'Student full name', type: 'string', relation: 'person' },
        active: { label: 'Active student', type: 'boolean', relation: 'student' },
        program_code: { label: 'Primary program code', type: 'string', relation: 'program' },
        entry_term: { label: 'Institutional entry term', type: 'string', relation: 'term' },
        latest_term_code: { label: 'Latest registered term', type: 'string', relation: 'latest_registration' },
        latest_term_starts_on: { label: 'Latest registered term starts', type: 'date', relation: 'latest_registration' },
        registration_status: { label: 'Registration status', type: 'string', relation: 'registration',
            choices: { A: 'Registered by staff', N: 'Self-registered', D: 'Dropped', W: 'Withdrawn', C: 'Cancelled' } },
        registration_term_code: { label: 'Registration term', type: 'string', relation: 'registration_term' },
        registration_term_starts_on: { label: 'Registration term starts', type: 'date', relation: 'registration_term' },
        registration_section_code: { label: 'Registered section code', type: 'string', relation: 'registered_section' },
    } : {
        section_code: { label: 'Section code', type: 'string', relation: 'section' },
        term_code: { label: 'Academic term', type: 'string', relation: 'term' },
        capacity: { label: 'Section capacity', type: 'integer', relation: 'section' },
        enrollment_id: { label: 'Enrollment reference', type: 'string', relation: 'enrollment' },
        enrollment_status: { label: 'Enrollment status', type: 'string', relation: 'enrollment' },
        course_title: { label: 'Course title', type: 'string', relation: 'course' },
    };
    if (options.postings || options.postingLinks) Object.assign(fields, {
        posting_id: { label: 'Posting reference', type: 'string', relation: 'entry' },
        posting_type: { label: 'Posting type', type: 'string', relation: 'entry',
            choices: { charge: 'Charge', payment: 'Payment', refund: 'Refund', charge_credit: 'Charge credit' } },
        posting_charge_source: { label: 'Retained charge source', type: 'string', relation: 'entry', choices: { manual_charge: 'Staff-recorded charge', credit_tuition: 'Per-credit tuition' } },
        posting_effect: { label: 'Balance effect', type: 'double', relation: 'entry' },
        posting_amount: { label: 'Posting amount', type: 'double', relation: 'entry' },
        posting_reversed: { label: 'Posting reversed', type: 'boolean', relation: 'entry' },
        posting_payment_method: { label: 'Current receipt method', type: 'string', relation: 'entry',
            choices: { cash: 'Cash', check: 'Check', loan: 'Loan', grant: 'Grant', scholarship: 'Scholarship', other: 'Other' } },
        posting_recorded_at: { label: 'Posting event recorded UTC', type: 'datetime', relation: 'entry' },
    });
    if (options.casework) Object.assign(fields, {
        case_office: { label: 'Casework office', type: 'string', relation: 'casework' },
        case_work_status: { label: 'Casework status', type: 'string', relation: 'casework', choices: {open:'Open',waiting:'Waiting',done:'Done'} },
        case_due_on: { label: 'Next casework due date', type: 'date', relation: 'casework' },
        case_reference: { label: 'Casework reference', type: 'string', relation: 'casework' },
    });
    if (options.numericOperands) fields.numeric_course_credits = { label: 'Fictional course credits', type: 'double', relation: 'course' };
    for (const field of Object.values(fields)) field.constant_calculation =
        ['integer', 'double'].includes(field.type) && !['account', 'balance', 'entry'].includes(field.relation);
    const dataset = options.dataset ? { ...structuredClone(options.dataset), fields } : options.curriculum ? {
        id: options.curriculum === 'catalog' ? 'catalog_components' : 'selected_components',
        label: options.curriculum === 'catalog' ? 'Current curriculum components' : 'Selected student curriculum',
        description: 'One row per component; count distinct students within each group.', fields,
        relationships: {
            student: { label: 'Student records', parent: 'component', many: false },
            person: { label: 'Student names', parent: 'student', many: false },
            identity: { label: 'Institutional IDs', parent: 'person', many: false },
            pursuit: { label: 'Program pursuits', parent: 'component', many: false },
        },
    } : options.followups ? {
        id: 'advising_followups', label: 'Advising follow-up', description: 'Dates and statuses only; no conversation text.', fields,
        relationships: {
            student: { label: 'Student records', parent: 'checkin', many: false },
            person: { label: 'Student names', parent: 'student', many: false },
            identity: { label: 'Institutional IDs', parent: 'person', many: false },
            pursuit: { label: 'Program pursuits', parent: 'checkin', many: false },
            program: { label: 'Current programs', parent: 'pursuit', many: false },
        },
    } : options.attendance ? {
        id: 'attendance', label: 'Recorded attendance', description: 'Recorded working marks for active registrations.', fields,
        relationships: {
            student: { label: 'Student records', parent: 'attendance', many: false },
            person: { label: 'Student names', parent: 'student', many: false },
            identity: { label: 'Institutional IDs', parent: 'person', many: false },
            section: { label: 'Current sections', parent: 'attendance', many: false },
            term: { label: 'Academic terms', parent: 'section', many: false },
        },
    } : options.load ? {
        id: 'load_determinations', label: 'Recorded enrollment load', description: 'One row per retained determination.', fields,
        relationships: {
            student: { label: 'Student records', parent: 'determination', many: false },
            person: { label: 'Student names', parent: 'student', many: false },
            identity: { label: 'Institutional IDs', parent: 'person', many: false },
        },
    } : options.postings ? {
        id: 'postings', label: 'Financial postings', description: 'One row per original or replacement posting.', fields,
        relationships: {
            account: { label: 'Student accounts', parent: 'entry', many: false },
            student: { label: 'Student records', parent: 'account', many: false },
            person: { label: 'Student names', parent: 'student', many: false },
            identity: { label: 'Institutional IDs', parent: 'person', many: false },
            term: { label: 'Academic terms', parent: 'account', many: false },
        },
    } : options.scheduling ? {
        id: options.scheduling, label: options.scheduling === 'rooms' ? 'Rooms and bookings' : 'Scheduled meetings',
        description: 'Booking occurrences. Times and filters use UTC.', fields,
        relationships: options.scheduling === 'rooms' ? {
            building: { label: 'Buildings', parent: 'room', many: false },
            meeting: { label: 'Room meetings', parent: 'room', many: true,
                date_fields: { starts_at: 'Meeting starts UTC', ends_at: 'Meeting ends UTC' } },
            booking: { label: 'Bookings', parent: 'meeting', many: false },
        } : {
            booking: { label: 'Bookings', parent: 'meeting', many: false },
            room: { label: 'Rooms', parent: 'meeting', many: false },
            building: { label: 'Buildings', parent: 'room', many: false },
        },
    } : options.accounts ? {
        id: 'accounts', label: 'Student account balances',
        description: 'One row per student and billing term. Currency stays with every amount.', fields,
        relationships: {
            balance: { label: 'Current balance', parent: 'account', many: false },
            student: { label: 'Student records', parent: 'account', many: false },
            person: { label: 'Student names', parent: 'student', many: false },
            identity: { label: 'Institutional IDs', parent: 'person', many: false },
            term: { label: 'Academic terms', parent: 'account', many: false },
        },
    } : options.applications ? {
        id: 'applications', label: 'Applications & admissions', description: 'One row per application.', fields,
        relationships: {
            person: { label: 'Applicant', parent: 'application', many: false },
            identity: { label: 'Institutional IDs', parent: 'person', many: false },
            program: { label: 'Academic programs', parent: 'application', many: false },
            term: { label: 'Academic terms', parent: 'application', many: false },
            submission: { label: 'Recorded submissions', parent: 'application', many: false },
        },
    } : options.students ? {
        id: 'students', label: 'Students & current primary program',
        description: 'One row per student, with the current primary program and institutional entry term.', fields,
        relationships: {
            person: { label: 'Student names', parent: 'student', many: false },
            identity: { label: 'Institutional IDs', parent: 'person', many: false },
            program: { label: 'Academic programs', parent: 'student', many: false },
            term: { label: 'Academic terms', parent: 'student', many: false },
            latest_registration: { label: 'Latest registered term', parent: 'student', many: false },
            registration: { label: 'Registrations', parent: 'student', many: true,
                date_fields: { registration_term_starts_on: 'Registration term starts' } },
            registration_term: { label: 'Registration terms', parent: 'registration', many: false },
            registered_section: { label: 'Registered sections', parent: 'registration', many: false },
        },
    } : { id: 'sections', label: 'Sections, teaching & enrollment counts', description: 'Explore sections and their registration relationships.', fields,
        relationships: { term: { label: 'Term', parent: 'section', many: false }, course: { label: 'Course', parent: 'section', many: false }, enrollment: { label: 'Enrollment', parent: 'section', many: true } } };
    if (options.historical) {
        dataset.id = 'historical_accounts'; dataset.label = 'Student balances at a cutoff';
        dataset.financial_as_of = true;
        delete dataset.relationships.balance;
        for (const key of ['balance', 'charges', 'payments', 'refunds']) fields[key].relation = 'account';
        fields.cutoff_utc = { label: 'Recorded cutoff UTC', type: 'datetime', relation: 'account' };
    }
    if (options.transferCompletion) {
        Object.assign(fields, {
            academic_credit_id: { label: 'Academic credit reference', type: 'string', relation: 'academic_credit' },
            recorded_transfer_completed_on: { label: 'Current transfer completion date', type: 'date', relation: 'credit_transfer_completion' },
            original_recorded_transfer_completed_on: { label: 'Original transfer completion date', type: 'date', relation: 'credit_transfer_completion' },
        });
        Object.assign(dataset.relationships, {
            academic_credit: { label: 'Recorded academic credits', parent: 'student', many: true,
                date_fields: { recorded_transfer_completed_on: 'Current transfer completion date',
                    original_recorded_transfer_completed_on: 'Original transfer completion date' } },
            credit_transfer_completion: { label: 'Transfer completion dates', parent: 'academic_credit', many: false },
        });
    }
    if (options.institutionalCompletion) {
        Object.assign(fields, {
            academic_credit_id: { label: 'Academic credit reference', type: 'string', relation: 'academic_credit' },
            recorded_institutional_completed_on: { label: 'Recorded institutional completion date', type: 'date', relation: 'credit_institutional_dates' },
            recorded_institutional_academic_on: { label: 'Recorded institutional source start date', type: 'date', relation: 'credit_institutional_dates' },
        });
        Object.assign(dataset.relationships, {
            academic_credit: { label: 'Recorded academic credits', parent: 'student', many: true,
                date_fields: { recorded_institutional_completed_on: 'Recorded institutional completion date',
                    recorded_institutional_academic_on: 'Recorded institutional source start date' } },
            credit_institutional_dates: { label: 'Institutional academic dates', parent: 'academic_credit', many: false },
        });
    }
    if (options.accounts) {
        for (const [key, label] of Object.entries({ tuition: 'Net tuition', fees: 'Net fees',
            manual_charges: 'Net staff-recorded charges', unclassified_charges: 'Net unclassified charges' }))
            fields[key] = { label: label + (options.historical ? ' at cutoff' : ''), type: 'double', relation: 'account' };
    }
    if (options.casework) dataset.relationships.casework = {label:'Current admissions casework',parent:'application',many:false};
    if (options.postingLinks) dataset.relationships.entry = {
        label: 'Financial postings', parent: 'account', many: true,
        date_fields: { posting_recorded_at: 'Posting event recorded UTC' },
    };
    const selectionSummary = query => {
        const schema = copiedGraph(dataset, query?.aliases || {});
        return Object.entries(query?.record_selection || {}).map(([relation, selection]) => ({
            record: schema.relationships[relation].label, date: schema.fields[selection.date_field].label,
            direction: selection.direction, ties: selection.ties,
        }));
    };
    const visited = [];
    if (options.recipient) {
        name = 'Fictional report from the registrar';
        definition = { dataset: 'sections', columns: [
            { field: 'section_code', label: 'Section', aggregate: 'none' },
            { field: 'term_code', label: 'Term', aggregate: 'none' },
            { field: 'enrollment_id', label: 'Students', aggregate: 'count_distinct' },
        ], joins: { enrollment: 'left' }, sort: [] };
    }
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname, raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        visited.push(path);
        if (data) calls.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        let result = {};
        if (path === `/sis/accounts/${id(15)}/`) {
            if (options.denyAccount) return route.fulfill({ status: 403, json: { error: 'Access denied.' } });
            result = { id: id(15), student_id: id(91), term_id: id(94), balance_minor: 99999, currency: 'USD', institutional_id: 'S-FICTIONAL', entries: [] };
        }
        else if (path === `/sis/students/${id(91)}/programs/${id(92)}/specializations/`) {
            if (options.denyCurriculum) return route.fulfill({ status: 403, json: { error: 'Access denied.' } });
            return route.fulfill({ json: { student_id: id(91), person_id: id(96), assignment_id: id(92), version: 0, scope: { student_id: id(91), assignment_id: id(92), program_id: id(93), entry_term_id: id(94), status: 'active', status_position: 0, academic_year_id: null, program_version_id: null, cohort_binding_revision: null }, revision: 'a'.repeat(64), selection: null, cohort_changed: false, can_manage: false, program: null }, headers: { 'Cache-Control': 'private, no-store' } });
        }
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/operation-id/') result = { id: id(operation++) };
        else if (path.startsWith('/sis/ui/data/')) result = { items: options.recipient ? [{ id: id(71), name }] : [], next_after: null };
        else if (path === `/sis/reports/${id(71)}/`) result = { id: id(71), name, relational: true };
        else if (path === `/sis/accounts/${id(15)}/directory-privacy/`) result = {
            account_id: id(16), person_id: id(96), student_id: id(91),
            name: 'Fictional other account holder', institutional_id: 'S-FICTIONAL',
            directory_sharing_restricted: false, status: 'restricted', as_of: '2026-08-10', timezone: 'UTC',
        };
        else if (path === `/sis/applications/${id(80)}/directory-privacy/`) result = {
            application_id: id(options.wrongPrivacyApplication ? 82 : 80), person_id: id(81),
            student_id: options.linkedApplicant ? id(91) : null,
            name: 'Fictional linked student', institutional_id: 'S-FICTIONAL', directory_sharing_restricted: false,
            status: 'restricted', as_of: '2026-08-10', timezone: 'UTC',
        };
        else if (path === `/sis/applications/${id(80)}/review/`) {
            if (options.denyApplication) return route.fulfill({status:403,json:{error:'Access denied.'}});
            result = {application:{id:{value:id(80)},status:'submitted',version:0},
                person:{id:{value:id(81)},givenName:'Fictional',familyName:'Applicant',institutionalId:{value:'APP.EXAMPLE'}},
                labels:{program_code:'BS.CS',program_title:'Computing',term_code:'26/FA'}};
        }
        else if (path === `/sis/applications/${id(80)}/casework/`) result = {case:{application_id:id(80),version:0,office:'',work_status:'open',follow_up_on:'',private_notes:'',next_step:'',items:[]},assignee_name:'Unassigned',program_id:id(82)};
        else if ((options.attendance || options.followups) && path.endsWith('/population/')) result = {
            items: [{ id: id(91), institutional_id: 'S-FICTIONAL', name: 'Alex Example', active: true }],
            report_id: path.split('/')[3], offset: 0, next_offset: null, report_version: version, action: 'messaging',
        };
        else if ((options.attendance || options.followups) && path.endsWith('/population/select/')) result = {
            report_id: path.split('/')[3], offset: 0, next_offset: null, action: 'messaging',
            items: [{ id: id(91), institutional_id: 'S-FICTIONAL', name: 'Alex Example', active: true }], report_version: version,
        };
        else if ((options.attendance || options.followups) && path === '/sis/campaigns/recipients/students/') result = {
            items: [{ id: id(92), user_id: id(93), institutional_id: 'S-FICTIONAL', given_name: 'Alex', family_name: 'Example' }],
        };
        else if (path === '/sis/report-studio/catalog/') result = { datasets: [dataset] };
        else if (path === '/sis/report-studio/graph/') result = { dataset: copiedGraph(dataset, data.aliases) };
        else if (path === '/sis/report-studio/save/') {
            definition = data.definition;
            if (options.mappedIdentity) {
                const source = definition.columns.find(column => column.field === options.mappedIdentity);
                source.label_mapping = { branches: [{ label: id(88), when: { condition: 'AND', rules: [
                    { id: options.mappedIdentity, operator: 'is_null' },
                ] } }], otherwise: id(89) };
            }
            name = data.name; version = data.version + 1; result = { id: data.report_id }; }
        else if (path.endsWith('/preview/') || path.endsWith('/run/')) {
            const query = data.definition || definition;
            if (options.previewGate) await options.previewGate;
            if (options.previewFailure) return route.fulfill({ status: options.previewFailure,
                json: { error: options.previewFailure === 403 ? 'Access denied.' : 'Graduation reporting needs reconciliation before this report can run. No partial result was returned.' },
                headers: { 'Cache-Control': 'private, no-store' } });
            const values = { tuition: 25, fees: 3, manual_charges: 2, unclassified_charges: 0, cutoff_utc: query.financial_as_of?.replace('T', ' ').replace('Z', ''), pursuit_id: id(92), component_row_id: id(93), component_code: 'ART', component_title: 'Retained <b>concentration</b>', component_kind: 'concentration', component_active: true, department_title: 'English <b>department</b>', school_title: 'Arts <college>', parent_major_code: 'ENG', academic_year_code: '2026-2027', pursuit_status: 'active', cohort_matches: true, checkin_id: id(95), due_on: '2026-11-25', followup_status: 'responded', attendance_id: id(94), held_on: '2026-11-21', attendance_status: 'absent', section_code: 'MATH.101.A', determined_on: '2026-11-21', classification_title: 'Full time', registered_credits: 6.25, determination_id: id(90), student_id: id(91), application_id: id(80), case_office:'Admissions <b>fictional</b>', case_work_status:'waiting', case_due_on:'2026-09-01', posting_payment_method: 'scholarship', posting_amount: 12.5, posting_type: 'payment', posting_reversed: false, posting_recorded_at: '2026-11-19 18:00:00', elapsed_minutes: 50.5, booking_title: 'Fictional seminar', starts_at: '2026-11-19 18:00:00', ends_at: '2026-11-19 19:00:00', room_code: 'SCI.101', room_name: 'Science laboratory', building_name: 'Science building', room_capacity: 30, booking_status: 'approved', account_id: id(15), term_code: '26/FA', currency: 'USD', balance: 12.34, charges: 30, payments: 20.66, refunds: 3, institutional_id: 'S-FICTIONAL', full_name: 'Alex Example', program_code: 'BS.CS',
                entry_term: '26/FA', latest_term_code: options.never ? null : '27/SP',
                latest_term_starts_on: options.never ? null : '2027-01-04', status: 'accepted', term_starts_on: '2027-01-04',
                submitted_on: options.unknownSubmission ? null : '2026-08-10', submission_channel: 'form',
                academic_credit_id: id(96), recorded_transfer_completed_on: '2026-06-12',
                original_recorded_transfer_completed_on: '2026-05-01' };
            Object.assign(values, options.previewValues || {});
            if (options.mappedIdentity) values[options.mappedIdentity] = id(89);
            const rows = options.dataset || options.curriculum || options.followups || options.attendance || options.load || options.postings || options.scheduling || options.students || options.applications || options.accounts ? [Object.fromEntries(query.columns.map((column, i) => [`c${i}`, column.date_bucket && values[column.field] != null
                    ? String(values[column.field]).slice(0, { day: 10, month: 7, year: 4 }[column.date_bucket])
                    : (options.attendance || options.followups) && column.aggregate.startsWith('count') ? 1 : values[column.field] ?? null]))]
                : data.offset ? [{ c0: 'CHEM.101.A', c1: '26/FA', c2: 5 }] : [{ c0: 'MATH.101.A', c1: '26/FA', c2: 8 }, { c0: 'ENG.101.A', c1: '26/FA', c2: 0 }];
            result = { report_version: version, export_revision: 'a'.repeat(64), conditional_columns: query.columns.filter(column => column.conditions).map(column => column.label), row_selection: selectionSummary(query), financial_as_of: query.financial_as_of || null, columns: query.columns.map(column => column.label), items: rows, offset: data.offset,
                next_offset: options.dataset || options.curriculum || options.followups || options.attendance || options.load || options.postings || options.scheduling || options.students || options.applications || options.accounts || data.offset ? null : 50, limit: 50,
                grouped: options.dataset || options.curriculum || options.followups || options.attendance || options.load || options.casework || options.postings || options.scheduling || options.accounts ? query.columns.some(column => column.aggregate !== 'none') : !options.students && !options.applications };
        } else if (path.endsWith('/export/')) { await route.fulfill({ body: 'Section,Term,Students\nMATH.101.A,26/FA,8\n', contentType: 'text/csv' }); return; }
        else if (/\/sis\/report-studio\/[^/]+\/$/.test(path)) result = { conditional_columns: definition.columns.filter(column => column.conditions).map(column => column.label), row_selection: selectionSummary(definition), id: path.split('/').at(-2), name, version, definition, student_actions: (options.attendance || options.followups) && !definition.columns.some(c => c.aggregate !== 'none') ? ['messaging'] : [], can_manage: !options.recipient };
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto(options.recipient ? '/admin/report-fixture/' : '/admin/');
    await page.locator(`.workspace-nav-link[data-workspace="${options.recipient ? 'sharedreports' : 'reports'}"]`).click();
    await page.getByRole('button', { name: options.recipient ? name : 'Open Report Studio', exact: true }).click();
    if (!options.recipient && !options.collapsedTemplates) await page.getByText('Start from a template', { exact: true }).click();
    return { calls, errors, visited };
}

test('financial posting templates keep reversed originals explicit and summarize payments by currency', async ({ page }) => {
    const f = await fixture(page, { postings: true });
    await page.getByRole('button', { name: 'Payments by billing term', exact: true }).click();
    await page.getByLabel('Report name', { exact: true }).fill('Fictional payment summary');
    const query = await previewDefinition(page, f);
    expect(query.columns.map(column => [column.field, column.aggregate])).toEqual([
        ['term_code', 'none'], ['currency', 'none'], ['posting_amount', 'sum'],
    ]);
    expect(query.filters.rules).toEqual([
        { id: 'posting_reversed', operator: 'equal', value: false },
        { id: 'posting_type', operator: 'equal', value: 'payment' },
    ]);
    await expect(page.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('USD');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await expect(page.getByLabel('Column 3 label', { exact: true })).toHaveValue('Payments');
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});

for (const missing of [false, true]) test(`payment-method template ${missing ? 'finds unclassified receipts' : 'groups current funding sources'} and preserves its saved definition`, async ({ page }) => {
    const f = await fixture(page, { postings: true });
    await page.getByRole('button', { name: missing ? 'Missing payment methods' : 'Payments by method', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Preview', exact: true })).toBeEnabled();
    await page.getByLabel('Report name', { exact: true }).fill('Fictional payment method review');
    const query = await previewDefinition(page, f);
    expect(query.filters.rules).toEqual([
        { id: 'posting_reversed', operator: 'equal', value: false },
        { id: 'posting_type', operator: 'equal', value: 'payment' },
        ...(missing ? [{ id: 'posting_payment_method', operator: 'is_null', value: null }] : []),
    ]);
    if (!missing) {
        expect(query.columns.map(column => [column.field, column.aggregate])).toEqual([
            ['term_code', 'none'], ['currency', 'none'], ['posting_payment_method', 'none'],
            ['posting_id', 'count'], ['posting_amount', 'sum'],
        ]);
        await expect(page.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('scholarship');
    }
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await expect(page.getByLabel('Column 3 label', { exact: true })).toHaveValue(missing ? 'Billing term' : 'Method');
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.calls.filter(call => call.data).every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('latest account payments retain candidate filters and explicit timestamp ties after reopening', async ({ page }) => {
    const f = await fixture(page, { accounts: true, postingLinks: true });
    await page.getByRole('button', { name: 'Latest payment postings', exact: true }).click();
    await page.getByLabel('Report name', { exact: true }).fill('Fictional latest payments');
    const query = await previewDefinition(page, f);
    expect(query.record_selection.entry).toEqual({ date_field: 'posting_recorded_at', direction: 'latest', ties: 'all' });
    expect(query.join_filters.entry.rules).toEqual([
        { id: 'posting_type', operator: 'equal', value: 'payment' },
        { id: 'posting_reversed', operator: 'equal', value: false },
    ]);
    await expect(page.getByRole('complementary', { name: 'Related row selection' })).toContainText('Equal dates are kept');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    const chooser = page.locator('[data-record-selection="entry"]');
    await chooser.locator('summary').click();
    await expect(chooser.getByLabel('Financial postings: date', { exact: true })).toHaveValue('posting_recorded_at');
    expect(f.errors).toEqual([]);
});

test('conditional summaries edit independently and retain their rules through save and reopening', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Active and withdrawn registrations', exact: true }).click();
    await page.getByLabel('Report name', { exact: true }).fill('Fictional registration comparison');
    await page.getByRole('button', { name: /^Column 2 settings:/ }).click();
    await page.getByRole('button', { name: 'Edit column conditions', exact: true }).click();
    const conditions = page.getByRole('group', { name: 'Column conditions', exact: true });
    await conditions.getByLabel('Column conditions: comparison', { exact: true }).selectOption('equal');
    await conditions.getByLabel('Column conditions: value', { exact: true }).fill('A');
    const query = await previewDefinition(page, f);
    expect(query.columns[1].conditions.rules[0]).toMatchObject({ id: 'enrollment_status', operator: 'equal', value: 'A' });
    expect(query.columns[2].conditions.rules[0]).toMatchObject({ id: 'enrollment_status', operator: 'equal', value: 'W' });
    await expect(page.getByRole('complementary', { name: 'Conditional summaries' })).toContainText('Active · Withdrawn');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await page.getByRole('tab', { name: 'Filters', exact: true }).click();
    await expect(page.getByRole('group', { name: 'Column conditions', exact: true })
        .getByLabel('Column conditions: value', { exact: true })).toHaveValue('A');
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});

test('duplicating a conditional column preserves its settings and clearing one does not clear the original', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Active and withdrawn registrations', exact: true }).click();
    await page.getByRole('button', { name: /^Column 2 settings:/ }).click();
    await page.getByRole('button', { name: 'Duplicate column', exact: true }).click();
    await page.getByRole('button', { name: 'Done', exact: true }).click();
    await page.getByLabel('Column 3 label', { exact: true }).fill('Other active');
    await page.getByRole('button', { name: /^Column 3 settings:/ }).click();
    await page.getByRole('button', { name: 'Edit column conditions', exact: true }).click();
    await page.getByRole('button', { name: 'Clear column conditions', exact: true }).click();
    await expect(page.locator('[data-report-column-editor] h3')).toBeFocused();
    const query = await previewDefinition(page, f);
    expect(query.columns).toHaveLength(4);
    expect(query.columns[1].conditions.rules[0].value).toEqual(['A', 'N']);
    expect(query.columns[2].aggregate).toBe('count_distinct');
    expect(query.columns[2].conditions || null).toBeNull();
    expect(query.columns[3].conditions.rules[0].value).toBe('W');
    expect(f.errors).toEqual([]);
});

test('removing a source removes dependent conditional columns instead of widening their totals', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Section headcounts, including empty sections', exact: true }).click();
    await page.getByRole('button', { name: /^Column 3 settings:/ }).click();
    await page.getByRole('button', { name: 'Add column conditions', exact: true }).click();
    const conditions = page.getByRole('group', { name: 'Column conditions', exact: true });
    await conditions.getByLabel('Column conditions: field', { exact: true }).selectOption('term_code');
    await conditions.getByLabel('Column conditions: value', { exact: true }).fill('26/FA');
    await page.getByRole('tab', { name: 'Fields', exact: true }).click();
    await page.getByRole('button', { name: 'Remove Term and its fields', exact: true }).click();
    const query = await previewDefinition(page, f);
    expect(query.columns.map(column => column.field)).toEqual(['section_code']);
    expect(f.errors).toEqual([]);
});

test('scheduled meetings keep UTC timestamp ranges through preview, save and reopening', async ({ page }) => {
    const f = await fixture(page, { scheduling: 'meetings' });
    await page.getByRole('button', { name: 'Approved meeting schedule', exact: true }).click();
    await page.getByLabel('Report name', { exact: true }).fill('Fictional schedule');
    await page.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    const conditions = page.getByRole('group', { name: 'Row conditions', exact: true });
    await conditions.getByLabel('Row conditions: field', { exact: true }).first().selectOption('starts_at');
    await conditions.getByLabel('Row conditions: comparison', { exact: true }).first().selectOption('between');
    const timestamps = conditions.locator('input[type="datetime-local"]');
    await timestamps.nth(0).fill('2026-11-19T00:00');
    await timestamps.nth(1).fill('2026-11-19T23:59:59');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const query = f.calls.find(call => call.path.endsWith('/preview/')).data.definition;
    expect(query.filters.rules[0]).toMatchObject({ id: 'starts_at', operator: 'between',
        value: ['2026-11-19 00:00:00', '2026-11-19 23:59:59'] });
    await expect(page.getByRole('table', { name: 'Relational report results' })).toContainText('2026-11-19 18:00:00');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await page.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    const restored = page.getByRole('group', { name: 'Row conditions', exact: true }).locator('input[type="datetime-local"]');
    await expect(restored.nth(0)).toHaveValue('2026-11-19T00:00');
    await expect(restored.nth(1)).toHaveValue('2026-11-19T23:59:59');
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});

test('rooms without approved meetings use one independent matching card and can choose latest timestamps', async ({ page }) => {
    const f = await fixture(page, { scheduling: 'rooms' });
    await page.getByRole('button', { name: 'Rooms without approved meetings', exact: true }).click();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const query = f.calls.find(call => call.path.endsWith('/preview/')).data.definition;
    expect(query.existence.meeting).toMatchObject({ mode: 'none', filters: { rules: [
        { id: 'booking_status', operator: 'equal', value: 'approved' },
        { id: 'cancelled_at', operator: 'is_null' },
    ] } });
    await page.getByRole('tab', { name: 'Fields', exact: true }).click();
    await page.getByRole('button', { name: 'Add Room meetings', exact: true }).click();
    const chooser = page.locator('[data-record-selection="meeting"]');
    await chooser.locator('summary').click();
    await chooser.getByRole('button', { name: 'Latest', exact: true }).click();
    await expect(chooser.getByLabel('Room meetings: date', { exact: true })).toHaveValue('starts_at');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const latest = f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition;
    expect(latest.record_selection.meeting).toEqual({ date_field: 'starts_at', direction: 'latest', ties: 'all' });
    expect(latest.existence.meeting).toEqual(query.existence.meeting);
    expect(f.errors).toEqual([]);
});

test('the Students source opens with useful columns and supports preview, save and reopening', async ({ page }) => {
    const f = await fixture(page, { students: true });
    await page.getByRole('button', { name: 'Start report: Students & current primary program', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await expect(studio.getByRole('button', { name: 'Back to reports', exact: true }).locator('.bi')).toHaveCount(1);
    await expect(studio.locator('.report-local-error')).toBeHidden();
    await expect(studio.getByLabel('Column 1 label', { exact: true })).toHaveValue('Institutional ID');
    await expect(studio.getByLabel('Column 2 label', { exact: true })).toHaveValue('Student full name');
    await expect(studio.getByLabel('Column 3 label', { exact: true })).toHaveValue('Primary program code');
    await expect(studio.getByLabel('Column 4 label', { exact: true })).toHaveValue('Institutional entry term');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional current students');
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(studio.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('Alex Example');
    expect(f.calls.find(call => call.path.endsWith('/preview/')).data.definition).toMatchObject({
        dataset: 'students', columns: [
            { field: 'institutional_id', aggregate: 'none' },
            { field: 'full_name', aggregate: 'none' },
            { field: 'program_code', aggregate: 'none' },
            { field: 'entry_term', aggregate: 'none' },
        ],
    });
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(studio).toContainText('Definition revision 1');
    await expect(studio.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('Alex Example');
    await studio.getByRole('button', { name: 'Edit', exact: true }).click();
    await expect(studio.getByLabel('Report name', { exact: true })).toHaveValue('Fictional current students');
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.calls.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(f.errors).toEqual([]);
    await studio.getByRole('button', { name: 'Back to reports', exact: true }).click();
    await expect(studio).toHaveCount(0);
});

for (const never of [false, true]) {
    test(`the latest-registration starting point supports ${never ? 'students with no retained registration' : 'latest terms'} without SQL`, async ({ page }) => {
        const f = await fixture(page, { students: true, never });
        await page.getByRole('button', { name: never ? 'Students with no retained registration'
            : 'Students and their latest registered term', exact: true }).click();
        const studio = page.locator('dialog.report-studio');
        await expect(studio.getByLabel('Column 4 label', { exact: true })).toHaveValue('Latest registered term');
        await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
        await expect(studio.getByLabel('Row conditions: field', { exact: true })
            .locator('option[value="latest_term_code"]')).toHaveText('Latest registered term');
        await studio.getByRole('button', { name: 'Preview', exact: true }).click();
        await expect(studio.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('Alex Example');
        const definition = f.calls.find(call => call.path.endsWith('/preview/')).data.definition;
        expect(definition.joins).toMatchObject({ latest_registration: 'left' });
        if (never) expect(definition.filters.rules[0]).toMatchObject({ id: 'latest_term_code', operator: 'is_null' });
        else {
            expect(definition.filters).toBeNull();
            await expect(studio.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('27/SP');
        }
        await page.setViewportSize({ width: 375, height: 812 });
        await accessible(page);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        expect(f.errors).toEqual([]);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    });
}

test('date conditions use native date inputs and submit typed ranges and date lists', async ({ page }) => {
    const f = await fixture(page, { students: true });
    await page.getByRole('button', { name: 'Students and their latest registered term', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional latest-term dates');
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    const conditions = studio.getByRole('group', { name: 'Row conditions', exact: true });
    await conditions.getByLabel('Row conditions: field', { exact: true }).selectOption('latest_term_starts_on');
    await conditions.getByLabel('Row conditions: comparison', { exact: true }).selectOption('between');
    const values = conditions.getByLabel('Row conditions: value', { exact: true });
    await expect(values).toHaveCount(2);
    await expect(values.first()).toHaveAttribute('type', 'date');
    await values.first().fill('2027-01-01');
    await values.nth(1).fill('2027-06-30');
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(studio.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('Alex Example');
    expect(f.calls.find(call => call.path.endsWith('/preview/')).data.definition.filters.rules[0])
        .toMatchObject({ id: 'latest_term_starts_on', operator: 'between', value: ['2027-01-01', '2027-06-30'] });
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    await conditions.getByLabel('Row conditions: comparison', { exact: true }).selectOption('in');
    await expect(values).toHaveCount(1);
    await expect(values).toHaveAttribute('type', 'text');
    await values.fill('2027-01-01,2028-01-01');
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(studio.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('Alex Example');
    expect(f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.filters.rules[0])
        .toMatchObject({ id: 'latest_term_starts_on', operator: 'in', value: ['2027-01-01', '2028-01-01'] });
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(studio).toContainText('Definition revision 1');
    await studio.getByRole('button', { name: 'Edit', exact: true }).click();
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    await expect(conditions.getByLabel('Row conditions: value', { exact: true }))
        .toHaveValue('2027-01-01,2028-01-01');
    await expect(studio.locator('.report-local-error')).toBeHidden();
    expect(f.errors).toEqual([]);
});

test('related-record cards preserve same-record conditions, modes and editable saves without adding output joins', async ({ page }) => {
    const f = await fixture(page, { students: true });
    await page.getByRole('button', { name: 'Students with active registrations', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional matching students');
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    const panel = studio.locator('[data-report-match="registration"]');
    await expect(panel.getByRole('button', { name: 'Has a match', exact: true })).toHaveAttribute('aria-pressed', 'true');
    const matching = panel.getByRole('group', { name: 'Matching registrations', exact: true });
    await matching.getByRole('button', { name: 'Add condition', exact: true }).click();
    await matching.getByLabel('Matching registrations: field', { exact: true }).nth(1)
        .selectOption('registration_term_code');
    await matching.getByLabel('Matching registrations: value', { exact: true }).nth(1).fill('26/FA');
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(studio.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('Alex Example');
    const preview = f.calls.find(c => c.path.endsWith('/preview/')).data.definition;
    expect(preview.existence.registration).toMatchObject({ mode: 'any', filters: { condition: 'AND', rules: [
        { id: 'registration_status', operator: 'in', value: ['A', 'N'] },
        { id: 'registration_term_code', operator: 'equal', value: '26/FA' },
    ] } });
    expect(preview.joins).not.toHaveProperty('registration');
    expect(preview.joins).not.toHaveProperty('registration_term');
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    await panel.getByRole('button', { name: 'No match', exact: true }).click();
    await expect(panel.getByRole('button', { name: 'No match', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await expect(matching.getByLabel('Matching registrations: value', { exact: true }).nth(1)).toHaveValue('26/FA');
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(studio).toContainText('Definition revision 1');
    await studio.getByRole('button', { name: 'Edit', exact: true }).click();
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    await expect(panel.getByRole('button', { name: 'No match', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await studio.getByLabel('Record source', { exact: true }).selectOption('latest_registration');
    await studio.getByRole('button', { name: 'Add match', exact: true }).click();
    const added = studio.locator('[data-report-match="latest_registration"]');
    await expect(added.getByRole('heading', { name: 'Latest registered term', exact: true })).toBeFocused();
    await added.getByRole('button', { name: 'Remove Latest registered term condition', exact: true }).click();
    await expect(added).toHaveCount(0);
    await expect(studio.getByLabel('Record source', { exact: true })).toBeFocused();
    await panel.getByRole('button', { name: 'Remove Registrations condition', exact: true }).click();
    await expect(panel).toHaveCount(0);
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(studio.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('Alex Example');
    expect(f.calls.filter(c => c.path.endsWith('/preview/')).at(-1).data.definition.existence).toEqual({});
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('staff add named join copies, compare independent terms, save and reopen them without SQL', async ({ page }) => {
    const f = await fixture(page, { students: true });
    await page.getByRole('button', { name: 'Start report: Students & current primary program', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional Fall and Spring comparison');
    await studio.getByRole('button', { name: 'Add another Registrations', exact: true }).click();
    const copy = studio.locator('[data-relation="copy1"]');
    await expect(copy.getByLabel('Name this record copy', { exact: true })).toBeFocused();
    await copy.getByLabel('Name this record copy', { exact: true }).fill('Spring registrations');
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    for (const [source, label, field, value] of [
        ['registration', 'registrations', 'registration_term_code', '26/FA'],
        ['copy1', 'spring registrations', 'copy1__registration_term_code', '27/SP'],
    ]) {
        await studio.getByLabel('Record source', { exact: true }).selectOption(source);
        await studio.getByRole('button', { name: 'Add match', exact: true }).click();
        const panel = studio.locator(`[data-report-match="${source}"]`);
        await panel.getByLabel(`Matching ${label}: field`, { exact: true }).selectOption(field);
        await panel.getByLabel(`Matching ${label}: value`, { exact: true }).fill(value);
    }
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(studio.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('Alex Example');
    const query = f.calls.find(c => c.path.endsWith('/preview/')).data.definition;
    expect(query.aliases).toEqual({ copy1: { relation: 'registration', label: 'Spring registrations' } });
    expect(query.existence.copy1.filters.rules[0]).toMatchObject({ id: 'copy1__registration_term_code', value: '27/SP' });
    expect(query.joins).not.toHaveProperty('copy1');
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(studio).toContainText('Definition revision 1');
    await studio.getByRole('button', { name: 'Edit', exact: true }).click();
    await expect(copy.getByLabel('Name this record copy', { exact: true })).toHaveValue('Spring registrations');
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    await expect(studio.locator('[data-report-match="copy1"]').getByLabel('Matching spring registrations: value', { exact: true }))
        .toHaveValue('27/SP');
    await studio.getByRole('tab', { name: 'Fields', exact: true }).click();
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await copy.getByRole('button', { name: 'Remove Spring registrations and its fields', exact: true }).click();
    await expect(copy).toHaveCount(0);
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(studio.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('Alex Example');
    const removed = f.calls.filter(c => c.path.endsWith('/preview/')).at(-1).data.definition;
    expect(removed.aliases).toEqual({});
    expect(removed.existence).not.toHaveProperty('copy1');
    expect(f.calls.filter(c => c.path.endsWith('/graph/')).every(c => c.csrf === 'fictional-test-token')).toBe(true);
    expect(f.errors).toEqual([]);
});

test('copied fields become ordinary output columns and removing the copy removes those references', async ({ page }) => {
    const f = await fixture(page, { students: true });
    await page.getByRole('button', { name: 'Start report: Students & current primary program', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByRole('button', { name: 'Add another Registrations', exact: true }).click();
    const copy = studio.locator('[data-relation="copy1"]');
    await copy.getByRole('checkbox', { name: 'Registration status', exact: true }).check();
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(studio.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('Alex Example');
    expect(f.calls.find(c => c.path.endsWith('/preview/')).data.definition.columns.at(-1).field)
        .toBe('copy1__registration_status');
    await studio.getByRole('tab', { name: 'Fields', exact: true }).click();
    await copy.getByRole('button', { name: 'Remove Registrations 2 and its fields', exact: true }).click();
    await expect(copy).toHaveCount(0);
    await expect(studio.getByLabel('Column 5 label', { exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

test('admissions opens in the same field and condition builder and saves a configurable outcome report', async ({ page }) => {
    const f = await fixture(page, { applications: true });
    await page.getByRole('button', { name: 'Start report: Applications & admissions', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await expect(studio.getByLabel('Column 2 label', { exact: true })).toHaveValue('Applicant full name');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional accepted applications');
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    const rows = studio.getByRole('group', { name: 'Row conditions', exact: true });
    await rows.getByLabel('Row conditions: field', { exact: true }).selectOption('status');
    await rows.getByLabel('Row conditions: value', { exact: true }).selectOption('accepted');
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(studio.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('accepted');
    expect(f.calls.find(c => c.path.endsWith('/preview/')).data.definition).toMatchObject({
        dataset: 'applications', filters: { rules: [{ id: 'status', operator: 'equal', value: 'accepted' }] },
    });
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(studio).toContainText('Definition revision 1');
    expect(f.errors).toEqual([]);
});

test('readable status choices preserve codes, multiple values and saved custom text comparisons', async ({ page }) => {
    const f = await fixture(page, { students: true });
    await page.getByRole('button', { name: 'Students with active registrations', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional custom status');
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    const matching = studio.getByRole('group', { name: 'Matching registrations', exact: true });
    const comparison = matching.getByLabel('Matching registrations: comparison', { exact: true });
    const value = matching.getByLabel('Matching registrations: value', { exact: true });
    await expect(value).toHaveValues(['A', 'N']);
    await expect(value.getByRole('option', { name: 'Registered by staff', exact: true })).toHaveAttribute('value', 'A');
    await comparison.selectOption('equal');
    await value.selectOption({ label: 'Dropped' });
    await comparison.selectOption('in');
    await value.selectOption(['D', 'W']);
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    expect(f.calls.find(c => c.path.endsWith('/preview/')).data.definition.existence.registration.filters.rules[0])
        .toMatchObject({ id: 'registration_status', operator: 'in', value: ['D', 'W'] });
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    await comparison.selectOption('contains');
    await value.fill('X');
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(studio).toContainText('Definition revision 1');
    await studio.getByRole('button', { name: 'Edit', exact: true }).click();
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    await expect(value).toHaveValue('X');
    await comparison.selectOption('equal');
    await expect(value).toHaveValue('X');
    await value.selectOption('A');
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test('submission dates use native date conditions and survive save and reopening without exposing history', async ({ page }) => {
    const f = await fixture(page, { applications: true });
    await page.getByRole('button', { name: 'Applications with recorded submission dates', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await expect(studio.getByLabel('Column 6 label', { exact: true })).toHaveValue('Submitted on');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional August intake');
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    const rows = studio.getByRole('group', { name: 'Row conditions', exact: true });
    await rows.getByLabel('Row conditions: comparison', { exact: true }).selectOption('between');
    const dates = rows.locator('input[type="date"]');
    await expect(dates).toHaveCount(2);
    await dates.nth(0).fill('2026-08-01');
    await dates.nth(1).fill('2026-08-31');
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(studio.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('2026-08-10');
    const query = f.calls.find(call => call.path.endsWith('/preview/')).data.definition;
    expect(query.filters.rules[0]).toMatchObject({ id: 'submitted_on', operator: 'between', value: ['2026-08-01', '2026-08-31'] });
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(studio).toContainText('Definition revision 1');
    await studio.getByRole('button', { name: 'Edit', exact: true }).click();
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    await expect(studio.locator('input[type="date"]').nth(0)).toHaveValue('2026-08-01');
    await expect(studio.locator('input[type="date"]').nth(1)).toHaveValue('2026-08-31');
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(f.errors).toEqual([]);
    expect(JSON.stringify(query)).not.toMatch(/sis_history|source_event_id|sealed_event/);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('unknown submission dates are an explicit missing-date choice, separate from intended entry terms', async ({ page }) => {
    const f = await fixture(page, { applications: true, unknownSubmission: true });
    await expect(page.locator('dialog.report-studio')).toContainText('Earlier unknown dates stay blank');
    await page.getByRole('button', { name: 'Applications with unknown submission dates', exact: true }).click();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const query = f.calls.find(call => call.path.endsWith('/preview/')).data.definition;
    expect(query.filters.rules[0]).toMatchObject({ id: 'submitted_on', operator: 'is_null' });
    expect(query.columns.map(c => c.field)).toContain('entry_term');
    const results = page.getByRole('region', { name: 'Relational report results', exact: true });
    await expect(results).toContainText('26/FA');
    await expect(results).not.toContainText('2026-08-10');
    expect(f.errors).toEqual([]);
});

test('sections with no active registrations use an absence condition rather than grouped output', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Sections with no active registrations', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    const panel = studio.locator('[data-report-match="enrollment"]');
    await expect(panel.getByRole('button', { name: 'No match', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(studio.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('MATH.101.A');
    const definition = f.calls.find(c => c.path.endsWith('/preview/')).data.definition;
    expect(definition.existence.enrollment).toMatchObject({ mode: 'none', filters: { rules: [
        { id: 'enrollment_status', operator: 'in', value: ['A', 'N'] },
    ] } });
    expect(definition.columns.every(column => column.aggregate === 'none')).toBe(true);
    expect(definition.joins).not.toHaveProperty('enrollment');
    expect(f.errors).toEqual([]);
});

test('staff build a joined headcount report with visual conditions, live preview, charts, versioned save and page export', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Section headcounts, including empty sections', exact: true }).click();
    await page.getByLabel('Report name', { exact: true }).fill('Fictional section headcounts');
    await page.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    await expect(page.getByRole('group', { name: 'Enrollment conditions', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('ENG.101.A');
    await expect(page.getByRole('img', { name: /Bar chart/ })).toBeVisible();
    const preview = f.calls.find(call => call.path.endsWith('/preview/'));
    expect(preview).toMatchObject({ data: { offset: 0, definition: { dataset: 'sections', joins: { enrollment: 'left' }, join_filters: { enrollment: { condition: 'AND', rules: [{ id: 'enrollment_status', operator: 'in', value: ['A', 'N'] }] } } } }, csrf: 'fictional-test-token' });
    await page.getByRole('button', { name: 'Next result page', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('CHEM.101.A');
    await page.getByRole('button', { name: 'Previous result page', exact: true }).click();
    await page.screenshot({ path: test.info().outputPath('report-studio-desktop.png'), fullPage: true });
    await page.setViewportSize({ width: 375, height: 812 }); await accessible(page);
    await page.screenshot({ path: test.info().outputPath('report-studio-mobile.png'), fullPage: true });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.locator('.report-workbench')).toContainText('Definition revision 1');
    const download = page.waitForEvent('download'); await page.getByRole('button', { name: 'Export page', exact: true }).click();
    expect((await download).suggestedFilename()).toBe('report-studio-page.csv');
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await expect(page.getByLabel('Report name', { exact: true })).toHaveValue('Fictional section headcounts');
    await page.getByLabel('Column 3 label', { exact: true }).fill('Students <img src=x onerror=alert(1)>');
    await page.getByRole('button', { name: /^Column 3 settings:/ }).click();
    await page.getByRole('group', { name: 'Column 3 summary', exact: true }).getByRole('button', { name: 'Count', exact: true }).click();
    await expect(page.locator('.report-workbench img')).toHaveCount(0);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.locator('.report-workbench')).toContainText('Definition revision 2');
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('report filters stay in the editor and support nested field comparisons without navigating away', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Section headcounts, including empty sections', exact: true }).click();
    await page.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    const rows = page.getByRole('group', { name: 'Row conditions', exact: true });
    await rows.getByLabel('Row conditions: field', { exact: true }).selectOption('term_code');
    await rows.getByLabel('Row conditions: value', { exact: true }).fill('26/FA');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    expect(f.calls.find(call => call.path.endsWith('/preview/')).data.definition.filters.rules[0]).toMatchObject({ id: 'term_code', operator: 'equal', value: '26/FA' });
    await expect(page.getByLabel('Row conditions: value', { exact: true })).toHaveValue('26/FA');
    await page.setViewportSize({ width: 375, height: 812 }); await accessible(page);
    expect(f.errors).toEqual([]);
});

test('an uncertain save retains exactly the captured definition for a safe retry', async ({ page }) => {
    const f = await fixture(page);
    const attempts = [];
    await page.route('**/sis/report-studio/save/', async route => {
        attempts.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        if (attempts.length === 1) {
            await route.fulfill({ status: 500, json: { error: 'Fictional interrupted save' } });
            return;
        }
        await route.fallback();
    });
    await page.getByRole('button', { name: 'Section headcounts, including empty sections', exact: true }).click();
    await page.getByLabel('Report name', { exact: true }).fill('Fictional retry report');
    const save = page.getByRole('button', { name: 'Save', exact: true });
    await save.click();
    await expect(page.getByLabel('Report name', { exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Preview', exact: true })).toBeDisabled();
    await expect(save).toBeEnabled();
    await save.click();
    await expect(page.locator('.report-workbench')).toContainText('Definition revision 1');
    expect(attempts).toHaveLength(2);
    expect(attempts[1]).toEqual(attempts[0]);
    expect(f.errors).toEqual([]);
});

test('an old preview response cannot replace the results after the report draft changes', async ({ page }) => {
    const f = await fixture(page);
    let release;
    const hold = new Promise(resolve => { release = resolve; });
    let started;
    const pending = new Promise(resolve => { started = resolve; });
    await page.route('**/sis/report-studio/preview/', async route => {
        started();
        await hold;
        await route.fallback();
    });
    await page.getByRole('button', { name: 'Section headcounts, including empty sections', exact: true }).click();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    await pending;
    await page.getByLabel('Column 3 label', { exact: true }).fill('Changed during request');
    release();
    await expect(page.locator('.report-workbench')).toContainText('The draft changed during the preview');
    await expect(page.getByRole('region', { name: 'Relational report results', exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

test('the full-width visual map supports field checkboxes, field drops, column reordering and movable cards', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Section headcounts, including empty sections', exact: true }).click();
    const workspace = page.locator('.report-workbench');
    expect((await workspace.boundingBox()).width).toBeGreaterThan(1400);
    await expect(workspace.locator('select:visible')).toHaveCount(0);
    const capacity = page.locator('[data-report-field="capacity"] input');
    await capacity.check();
    await expect(page.getByLabel('Column 4 label', { exact: true })).toHaveValue('Section capacity');
    const dropArea = page.getByRole('list', { name: 'Selected report columns' });
    const dropBox = await dropArea.boundingBox();
    await page.locator('[data-report-field="term_code"] .report-field-grip').dragTo(dropArea, { targetPosition: { x: 20, y: dropBox.height - 2 } });
    await expect(page.getByLabel('Column 5 label', { exact: true })).toHaveValue('Academic term');
    await page.getByRole('button', { name: 'Move column 5', exact: true }).dragTo(page.locator('[data-column-index="0"]'));
    await expect(page.getByLabel('Column 1 label', { exact: true })).toHaveValue('Academic term');
    await expect(page.getByLabel('Column 2 label', { exact: true })).toHaveValue('Section');
    const card = page.locator('[data-relation="section"]');
    const before = await card.evaluate(element => element.style.left);
    const handle = page.getByRole('button', { name: 'Move Sections card', exact: true });
    await handle.focus(); await page.keyboard.press('ArrowRight');
    expect(await card.evaluate(element => element.style.left)).not.toBe(before);
    const box = await handle.boundingBox();
    await page.mouse.move(box.x + 50, box.y + 20); await page.mouse.down();
    await page.mouse.move(box.x + 110, box.y + 55, { steps: 6 }); await page.mouse.up();
    await expect(page.locator('.report-map-connections path')).toHaveCount(2);
    await page.getByRole('button', { name: 'Auto arrange', exact: true }).click();
    await workspace.evaluate(element => { element.scrollTop = 0; });
    await page.screenshot({ path: test.info().outputPath('visual-report-builder-desktop.png'), fullPage: true });
    await accessible(page);
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    await page.screenshot({ path: test.info().outputPath('visual-report-builder-mobile.png'), fullPage: true });
    expect(await workspace.evaluate(element => element.scrollWidth <= element.clientWidth)).toBe(true);
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Relational report results', exact: true })).toBeVisible();
    expect(f.calls.find(call => call.path.endsWith('/preview/')).data.definition.columns.map(c => c.label)).toEqual(['Academic term', 'Section', 'Term', 'Students', 'Section capacity']);
    await page.keyboard.press('Escape');
    await expect(workspace).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Open Report Studio', exact: true })).toBeFocused();
    expect(f.errors).toEqual([]);
});

test('summary filters and sort priorities follow their columns when a creator changes the output order', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Section headcounts, including empty sections', exact: true }).click();
    await page.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    const totals = page.getByRole('group', { name: 'Summary conditions', exact: true });
    await totals.getByLabel('Summary conditions: field', { exact: true }).selectOption('c2');
    await totals.getByLabel('Summary conditions: comparison', { exact: true }).selectOption('less');
    await totals.getByLabel('Summary conditions: value', { exact: true }).fill('12');
    await page.getByRole('tab', { name: 'Fields', exact: true }).click();
    await page.getByRole('button', { name: 'Sort column 3: off', exact: true }).click();
    await page.getByRole('button', { name: 'Move column 3 up', exact: true }).click();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const query = f.calls.find(call => call.path.endsWith('/preview/')).data.definition;
    expect(query.columns[1].label).toBe('Students');
    expect(query.having.rules[0]).toMatchObject({ id: 'c1', operator: 'less', value: 12 });
    expect(query.sort).toEqual([{ column: 1, direction: 'asc' }]);
    expect(f.errors).toEqual([]);
});

test('a faculty recipient opens a shared report without creator controls and revoked access clears results', async ({ page }) => {
    const f = await fixture(page, { recipient: true });
    const viewer = page.locator('.report-workbench');
    await expect(viewer).toContainText('SHARED WITH YOU');
    await expect(page.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('MATH.101.A');
    await expect(page.getByRole('button', { name: 'Edit', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Manage report sharing', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Open Report Studio', exact: true })).toHaveCount(0);
    await expect(viewer.locator('input, select')).toHaveCount(0);
    expect(f.visited).not.toContain('/sis/report-studio/catalog/');
    await page.setViewportSize({ width: 375, height: 812 }); await accessible(page);
    await page.route('**/sis/report-studio/*/export/', route => route.fulfill({ status: 403, json: { error: 'Access denied.' } }));
    await page.getByRole('button', { name: 'Export page', exact: true }).click();
    await expect(viewer.getByRole('alert')).toContainText('Access denied.');
    await expect(viewer.locator('table')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Export page', exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('removing a related record also removes its dependent columns, summaries and matching conditions', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Section headcounts, including empty sections', exact: true }).click();
    await page.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.locator('.report-advanced-filters > summary').click();
    const rows = page.getByRole('group', { name: 'Row conditions', exact: true });
    await rows.getByLabel('Row conditions: field', { exact: true }).selectOption('term_code');
    await rows.getByLabel('Row conditions: value', { exact: true }).fill('26/FA');
    await page.getByRole('tab', { name: 'Fields', exact: true }).click();
    await page.getByRole('button', { name: 'Remove Term and its fields', exact: true }).click();
    await expect(page.locator('[data-relation="term"]')).toHaveCount(0);
    await page.getByRole('button', { name: 'Remove Enrollment and its fields', exact: true }).click();
    await expect(page.locator('[data-relation="enrollment"]')).toHaveCount(0);
    await expect(page.getByLabel('Column 1 label', { exact: true })).toHaveValue('Section');
    await expect(page.getByLabel('Column 2 label', { exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const query = f.calls.find(call => call.path.endsWith('/preview/')).data.definition;
    expect(query.joins).toEqual({});
    expect(query.join_filters).toEqual({});
    expect(query.filters).toBeNull();
    expect(query.columns).toEqual([{ field: 'section_code', label: 'Section', aggregate: 'none' }]);
    expect(f.errors).toEqual([]);
});

test('a late page response cannot restore private results after a newer refresh denies access', async ({ page }) => {
    const f = await fixture(page, { recipient: true });
    await expect(page.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('MATH.101.A');
    let release, started;
    const hold = new Promise(resolve => { release = resolve; });
    const waiting = new Promise(resolve => { started = resolve; });
    await page.route('**/sis/report-studio/*/run/', async route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (data.offset === 50) { started(); await hold; await route.fallback(); }
        else await route.fulfill({ status: 403, json: { error: 'Access denied.' } });
    });
    await page.getByRole('button', { name: 'Next result page', exact: true }).click();
    await waiting;
    await page.getByRole('button', { name: 'Refresh results', exact: true }).click();
    const viewer = page.locator('.report-workbench');
    await expect(viewer.getByRole('alert')).toContainText('Access denied.');
    const response = page.waitForResponse(r => r.url().endsWith('/run/') && r.status() === 200);
    release(); await response;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(viewer.locator('table')).toHaveCount(0);
    await expect(viewer).not.toContainText('CHEM.101.A');
    expect(f.errors).toEqual([]);
});

for (const startingPoint of ['Outstanding student balances', 'Available student credit', 'Balances by billing term']) {
    test(`account balances open ${startingPoint} in the shared visual builder`, async ({ page }) => {
        const f = await fixture(page, { accounts: true });
        await expect(page.getByRole('button', { name: 'Applications with recorded submission dates', exact: true })).toHaveCount(0);
        await page.getByRole('button', { name: startingPoint, exact: true }).click();
        const studio = page.locator('dialog.report-studio');
        await expect(studio.locator('.report-local-error')).toBeHidden();
        await expect(studio).toContainText('Keep Currency in the results.');
        await studio.getByRole('button', { name: 'Preview', exact: true }).click();
        await expect(studio.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('USD');
        const query = f.calls.find(call => call.path.endsWith('/preview/')).data.definition;
        expect(query.dataset).toBe('accounts');
        expect(query.columns).toContainEqual({ field: 'currency', label: 'Currency', aggregate: 'none' });
        if (startingPoint === 'Balances by billing term') {
            expect(query.columns).toContainEqual({ field: 'balance', label: 'Net balance', aggregate: 'sum' });
            expect(query.columns.map(column => column.field)).toEqual(['term_code', 'currency', 'charges', 'payments', 'refunds', 'balance', 'account_id']);
            for (const field of ['charges', 'payments', 'refunds']) {
                expect(query.columns.find(column => column.field === field).aggregate).toBe('sum');
            }
        } else {
            expect(query.filters.rules).toEqual([{ id: 'balance', operator: startingPoint.startsWith('Outstanding') ? 'greater' : 'less', value: 0 }]);
            expect(query.columns.map(column => column.field)).toEqual(['institutional_id', 'full_name', 'term_code', 'currency', 'balance']);
        }
        await studio.getByLabel('Report name', { exact: true }).fill('Fictional account report');
        await studio.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(studio).toContainText('Definition revision 1');
        await page.setViewportSize({ width: 320, height: 812 });
        await accessible(page);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
        expect(f.calls.every(call => call.csrf === 'fictional-test-token')).toBe(true);
        expect(f.errors).toEqual([]);
    });
}

test('the workspace presents short primary actions and discloses templates and saved options', async ({ page }) => {
    const f = await fixture(page, { students: true, collapsedTemplates: true });
    const studio = page.locator('dialog.report-studio');
    await expect(studio.locator('.report-templates')).not.toHaveAttribute('open');
    await studio.getByRole('button', { name: 'Start report: Students & current primary program', exact: true }).click();
    await expect(studio.getByRole('tab', { name: 'Fields', exact: true })).toHaveAttribute('aria-selected', 'true');
    await expect(studio.locator('.report-editor-actions').getByRole('button', { name: 'Preview', exact: true })).toBeVisible();
    await expect(studio.getByRole('button', { name: 'Check save', exact: true })).toBeHidden();
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await expect(studio.getByRole('heading', { name: 'Summary filters', exact: true })).toHaveCount(0);
    await expect(studio.locator('.report-advanced-filters')).not.toHaveAttribute('open');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional clear controls');
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await studio.getByRole('button', { name: 'Report options', exact: true }).click();
    await expect(studio.getByRole('button', { name: 'Share', exact: true })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(studio).toBeVisible();
    await expect(studio.getByRole('button', { name: 'Report options', exact: true })).toHaveAttribute('aria-expanded', 'false');
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test('nested related-record groups support keyboard moves, preserve criteria and reopen after saving', async ({ page }) => {
    const f = await fixture(page, { students: true });
    await page.getByRole('button', { name: 'Start report: Students & current primary program', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    for (const source of ['registration', 'program']) {
        await studio.locator('[data-report-match-picker]').selectOption(source);
        await studio.getByRole('button', { name: 'Add match', exact: true }).click();
    }
    const registered = studio.locator('[data-report-match="registration"]');
    const criteria = registered.getByRole('group', { name: 'Matching registrations', exact: true });
    await criteria.getByRole('button', { name: 'Add condition', exact: true }).click();
    await criteria.getByLabel('Matching registrations: field', { exact: true }).last().selectOption('registration_term_code');
    await criteria.getByLabel('Matching registrations: value', { exact: true }).last().fill('26/FA');
    await studio.locator('[data-match-group=""] > .report-match-group-tools').getByRole('button', { name: 'Add group', exact: true }).click();
    for (const source of ['registration', 'program']) {
        const card = studio.locator(`[data-report-match="${source}"]`);
        await card.locator('.report-match-move > summary').click();
        await card.getByLabel(/Move .* to group/).selectOption('1');
        await card.getByRole('button', { name: 'Move to group', exact: true }).click();
    }
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    const definition = f.calls.filter(c => c.path.endsWith('/preview/')).at(-1).data.definition;
    expect(definition.existence_logic).toEqual({ condition: 'AND', rules: [{ condition: 'OR', rules: [
        { relation: 'registration' }, { relation: 'program' },
    ] }] });
    expect(definition.existence.registration.filters.rules.some(rule => rule.value === '26/FA')).toBe(true);
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional Any records');
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await studio.getByRole('button', { name: 'Edit', exact: true }).click();
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await expect(studio.getByRole('group', { name: 'Group 1 logic', exact: true }).getByRole('button', { name: 'Any', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await studio.locator('.report-match-group').first().scrollIntoViewIfNeeded();
    await expect(studio.getByRole('button', { name: 'Preview', exact: true })).toBeInViewport();
    await page.setViewportSize({ width: 375, height: 812 });
    await studio.locator('[data-report-match="registration"] .report-match-move > summary').click();
    await accessible(page);
    expect(await studio.evaluate(element => element.scrollWidth <= element.clientWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});

test('match cards drag into a group and empty groups stop preview without losing filters', async ({ page }) => {
    const f = await fixture(page, { students: true });
    await page.getByRole('button', { name: 'Start report: Students & current primary program', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await studio.locator('[data-report-match-picker]').selectOption('registration');
    await studio.getByRole('button', { name: 'Add match', exact: true }).click();
    await studio.locator('[data-match-group=""] > .report-match-group-tools').getByRole('button', { name: 'Add group', exact: true }).click();
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(studio.locator('.report-local-error')).toContainText('empty groups');
    expect(f.calls.filter(c => c.path.endsWith('/preview/'))).toHaveLength(0);
    const grip = studio.locator('[data-report-match="registration"] .report-match-grip');
    await grip.scrollIntoViewIfNeeded();
    const handle = await grip.boundingBox();
    await page.mouse.move(handle.x + handle.width / 2, handle.y + handle.height / 2);
    await page.mouse.down();
    await page.mouse.move(handle.x + handle.width / 2 + 12, handle.y + handle.height / 2 + 12);
    const destination = studio.locator('[data-match-group="1"] > .report-match-group-content');
    await destination.scrollIntoViewIfNeeded();
    const target = await destination.boundingBox();
    await page.mouse.move(target.x + target.width / 2, target.y + target.height / 2, { steps: 10 });
    await page.mouse.up();
    await expect(studio.locator('[data-match-group="0"] [data-report-match="registration"]')).toBeVisible();
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    expect(f.calls.filter(c => c.path.endsWith('/preview/')).at(-1).data.definition.existence_logic).toEqual({
        condition: 'AND', rules: [{ condition: 'OR', rules: [{ relation: 'registration' }] }],
    });
    expect(f.errors).toEqual([]);
});


test('latest related rows use compact controls, keep ties by default and survive save and reopening', async ({ page }) => {
    const f = await fixture(page, { students: true });
    await page.getByRole('button', { name: 'Start report: Students & current primary program', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByRole('button', { name: 'Add Registrations', exact: true }).click();
    const chooser = studio.locator('[data-record-selection="registration"]');
    await expect(chooser).not.toHaveAttribute('open');
    await chooser.locator('summary').click();
    await chooser.getByRole('button', { name: 'Latest', exact: true }).click();
    await expect(chooser.getByLabel('Keep equal dates', { exact: true })).toBeChecked();
    await expect(chooser.getByLabel('Registrations: date', { exact: true })).toHaveValue('registration_term_starts_on');
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(studio.getByRole('complementary', { name: 'Related row selection' })).toContainText('Equal dates are kept');
    expect(f.calls.filter(c => c.path.endsWith('/preview/')).at(-1).data.definition.record_selection.registration)
        .toEqual({ date_field: 'registration_term_starts_on', direction: 'latest', ties: 'all' });
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional latest related rows');
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await studio.getByRole('button', { name: 'Edit', exact: true }).click();
    await chooser.locator('summary').click();
    await expect(chooser.getByRole('button', { name: 'Latest', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await chooser.getByLabel('Keep equal dates', { exact: true }).uncheck();
    await expect(chooser).toContainText('does not establish which happened first');
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await studio.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true);
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    expect(f.calls.filter(c => c.path.endsWith('/preview/')).at(-1).data.definition.record_selection.registration.ties).toBe('one');
    expect(f.errors).toEqual([]);
});

test('transfer completion dates keep corrected and original chronology through selection and saved calendar columns', async ({ page }) => {
    const f = await fixture(page, { students: true, transferCompletion: true });
    await page.getByRole('button', { name: 'Start report: Students & current primary program', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByRole('button', { name: 'Add Recorded academic credits', exact: true }).click();
    await studio.getByRole('button', { name: 'Add Transfer completion dates', exact: true }).click();
    const chooser = studio.locator('[data-record-selection="academic_credit"]');
    await chooser.locator('summary').click();
    await chooser.getByRole('button', { name: 'Latest', exact: true }).click();
    await chooser.getByLabel('Recorded academic credits: date', { exact: true }).selectOption('recorded_transfer_completed_on');
    await expect(chooser.getByLabel('Keep equal dates', { exact: true })).toBeChecked();
    await studio.getByRole('checkbox', { name: 'Current transfer completion date', exact: true }).check();
    await studio.getByRole('checkbox', { name: 'Original transfer completion date', exact: true }).check();
    await studio.getByRole('button', { name: 'Column 5 settings: Each value', exact: true }).click();
    const periods = studio.getByRole('group', { name: 'Calendar grouping', exact: true });
    await periods.getByRole('button', { name: 'Month', exact: true }).click();
    await studio.getByRole('button', { name: 'Done', exact: true }).click();
    const query = await previewDefinition(studio, f);
    expect(query.record_selection.academic_credit).toEqual({ date_field: 'recorded_transfer_completed_on', direction: 'latest', ties: 'all' });
    expect(query.columns.find(column => column.field === 'recorded_transfer_completed_on')).toMatchObject({ date_bucket: 'month' });
    expect(query.columns.find(column => column.field === 'original_recorded_transfer_completed_on')).not.toHaveProperty('date_bucket');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional transfer chronology');
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await studio.getByRole('button', { name: 'Edit', exact: true }).click();
    await chooser.locator('summary').click();
    await expect(chooser.getByLabel('Recorded academic credits: date', { exact: true })).toHaveValue('recorded_transfer_completed_on');
    await chooser.getByLabel('Recorded academic credits: date', { exact: true }).selectOption('original_recorded_transfer_completed_on');
    await chooser.getByRole('button', { name: 'Earliest', exact: true }).click();
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    expect(await studio.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});

test('institutional recorded dates keep explicit chronology through selection and saved calendar columns', async ({ page }) => {
    const f = await fixture(page, { students: true, institutionalCompletion: true });
    await page.getByRole('button', { name: 'Start report: Students & current primary program', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByRole('button', { name: 'Add Recorded academic credits', exact: true }).click();
    await studio.getByRole('button', { name: 'Add Institutional academic dates', exact: true }).click();
    const chooser = studio.locator('[data-record-selection="academic_credit"]');
    await chooser.locator('summary').click();
    await chooser.getByRole('button', { name: 'Latest', exact: true }).click();
    await chooser.getByLabel('Recorded academic credits: date', { exact: true }).selectOption('recorded_institutional_completed_on');
    await expect(chooser.getByLabel('Keep equal dates', { exact: true })).toBeChecked();
    await studio.getByRole('checkbox', { name: 'Recorded institutional completion date', exact: true }).check();
    await studio.getByRole('checkbox', { name: 'Recorded institutional source start date', exact: true }).check();
    await studio.getByRole('button', { name: 'Column 5 settings: Each value', exact: true }).click();
    const periods = studio.getByRole('group', { name: 'Calendar grouping', exact: true });
    await periods.getByRole('button', { name: 'Month', exact: true }).click();
    await studio.getByRole('button', { name: 'Done', exact: true }).click();
    const query = await previewDefinition(studio, f);
    expect(query.record_selection.academic_credit).toEqual({ date_field: 'recorded_institutional_completed_on', direction: 'latest', ties: 'all' });
    expect(query.columns.find(column => column.field === 'recorded_institutional_completed_on')).toMatchObject({ date_bucket: 'month' });
    expect(query.columns.find(column => column.field === 'recorded_institutional_academic_on')).not.toHaveProperty('date_bucket');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional institutional chronology');
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await studio.getByRole('button', { name: 'Edit', exact: true }).click();
    await chooser.locator('summary').click();
    await expect(chooser.getByLabel('Recorded academic credits: date', { exact: true })).toHaveValue('recorded_institutional_completed_on');
    await chooser.getByLabel('Recorded academic credits: date', { exact: true }).selectOption('recorded_institutional_academic_on');
    await chooser.getByRole('button', { name: 'Earliest', exact: true }).click();
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    expect(await studio.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});


test('record copies keep separate date choices and removing one clears only its selector', async ({ page }) => {
    const f = await fixture(page, { students: true });
    await page.getByRole('button', { name: 'Start report: Students & current primary program', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByRole('button', { name: 'Add Registrations', exact: true }).click();
    const original = studio.locator('[data-record-selection="registration"]');
    await original.locator('summary').click();
    await original.getByRole('button', { name: 'Latest', exact: true }).click();
    await studio.getByRole('button', { name: 'Add another Registrations', exact: true }).click();
    const copyCard = studio.locator('[data-relation="copy1"]');
    await copyCard.getByLabel('Name this record copy', { exact: true }).fill('First registration');
    const copied = studio.locator('[data-record-selection="copy1"]');
    await copied.locator('summary').click();
    await copied.getByRole('button', { name: 'Earliest', exact: true }).click();
    await expect(copied.getByLabel('First registration: date', { exact: true })).toHaveValue('copy1__registration_term_starts_on');
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    let query = f.calls.filter(c => c.path.endsWith('/preview/')).at(-1).data.definition;
    expect(query.record_selection.registration.direction).toBe('latest');
    expect(query.record_selection.copy1.direction).toBe('earliest');
    await studio.getByRole('tab', { name: 'Fields', exact: true }).click();
    await copyCard.getByRole('button', { name: 'Remove First registration and its fields', exact: true }).click();
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    query = f.calls.filter(c => c.path.endsWith('/preview/')).at(-1).data.definition;
    expect(query.record_selection).not.toHaveProperty('copy1');
    expect(query.record_selection.registration.direction).toBe('latest');
    expect(f.errors).toEqual([]);
});

test('a date-selection change invalidates an older in-flight preview', async ({ page }) => {
    const f = await fixture(page, { students: true });
    await page.getByRole('button', { name: 'Start report: Students & current primary program', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByRole('button', { name: 'Add Registrations', exact: true }).click();
    const chooser = studio.locator('[data-record-selection="registration"]');
    await chooser.locator('summary').click();
    await chooser.getByRole('button', { name: 'Latest', exact: true }).click();
    let release, started;
    const waiting = new Promise(resolve => { release = resolve; });
    const pending = new Promise(resolve => { started = resolve; });
    await page.route('**/sis/report-studio/preview/', async route => { started(); await waiting; await route.fallback(); });
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await pending;
    await chooser.getByRole('button', { name: 'Earliest', exact: true }).click();
    release();
    await expect(studio).toContainText('The draft changed during the preview');
    await expect(studio.getByRole('tab', { name: 'Fields', exact: true })).toHaveAttribute('aria-selected', 'true');
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(studio.getByRole('complementary', { name: 'Related row selection' })).toContainText('earliest');
    expect(f.calls.filter(c => c.path.endsWith('/preview/')).at(-1).data.definition.record_selection.registration.direction).toBe('earliest');
    expect(f.errors).toEqual([]);
});

for (const [name, options, dateField] of [
    ['Applications by submission month', { applications: true }, 'submitted_on'],
    ['Approved meetings by month', { scheduling: 'meetings' }, 'starts_at'],
    ['Payments by posting month', { postings: true }, 'posting_recorded_at'],
]) test(`calendar starter ${name} keeps period controls in the shared saved-report workflow`, async ({ page }) => {
    const f = await fixture(page, options);
    await page.getByRole('button', { name, exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional calendar review');
    const settings = studio.getByRole('button', { name: 'Column 1 settings: Month · Each value', exact: true });
    await settings.click();
    const periods = studio.getByRole('group', { name: 'Calendar grouping', exact: true });
    await expect(periods.getByRole('button', { name: 'Month', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await periods.getByRole('button', { name: 'Year', exact: true }).click();
    await expect(periods.getByRole('button', { name: 'Year', exact: true })).toBeFocused();
    await expect(periods.getByRole('button', { name: 'Year', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await studio.getByRole('button', { name: 'Done', exact: true }).click();
    const query = await previewDefinition(studio, f);
    expect(query.columns[0]).toMatchObject({ field: dateField, date_bucket: 'year' });
    if (options.postings) {
        expect(query.columns[1]).toMatchObject({ field: 'currency', aggregate: 'none' });
        expect(query.filters.rules).toEqual([
            { id: 'posting_reversed', operator: 'equal', value: false },
            { id: 'posting_type', operator: 'equal', value: 'payment' },
        ]);
    }
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await studio.getByRole('button', { name: 'Edit', exact: true }).click();
    await studio.getByRole('button', { name: 'Column 1 settings: Year · Each value', exact: true }).click();
    await expect(periods.getByRole('button', { name: 'Year', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await page.setViewportSize({ width: 320, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await accessible(page);
    await periods.getByRole('button', { name: 'Original value', exact: true }).click();
    await studio.getByRole('button', { name: 'Done', exact: true }).click();
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    expect(f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.columns[0]).not.toHaveProperty('date_bucket');
    expect(f.calls.filter(call => call.path.endsWith('/preview/')).every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('calendar changes invalidate an older preview and non-date fields have no calendar controls', async ({ page }) => {
    const f = await fixture(page, { applications: true });
    await page.getByRole('button', { name: 'Applications by submission month', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByRole('button', { name: 'Column 1 settings: Month · Each value', exact: true }).click();
    let release, started;
    const waiting = new Promise(resolve => { release = resolve; });
    const pending = new Promise(resolve => { started = resolve; });
    await page.route('**/sis/report-studio/preview/', async route => { started(); await waiting; await route.fallback(); });
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await pending;
    await studio.getByRole('group', { name: 'Calendar grouping', exact: true }).getByRole('button', { name: 'Day', exact: true }).click();
    release();
    await expect(studio).toContainText('The draft changed during the preview');
    await studio.getByRole('button', { name: 'Done', exact: true }).click();
    await studio.getByRole('button', { name: 'Column 2 settings: Distinct count', exact: true }).click();
    await expect(studio.getByRole('group', { name: 'Calendar grouping', exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

for (const starter of ['Admissions follow-up', 'Admissions workload by office', 'Applications without casework']) {
    test(`admissions casework starter ${starter} retains typed filters and a saved definition`, async ({page}) => {
        const f = await fixture(page, {applications:true,casework:true});
        await page.getByRole('button',{name:starter,exact:true}).click();
        const studio = page.locator('dialog.report-studio');
        await studio.getByLabel('Report name',{exact:true}).fill('Fictional admissions follow-up');
        await studio.getByRole('button',{name:'Preview',exact:true}).click();
        const query = f.calls.find(c=>c.path.endsWith('/preview/')).data.definition;
        expect(query.dataset).toBe('applications');
        if (starter === 'Applications without casework') {
            expect(query.filters.rules).toEqual([{id:'case_reference',operator:'is_null'}]);
        } else {
            expect(query.filters.rules).toEqual([
                {id:'case_work_status',operator:'in',value:['open','waiting']},
                {id:'status',operator:'not_equal',value:'withdrawn'},
            ]);
        }
        if (starter === 'Admissions workload by office') {
            expect(query.columns.at(-1)).toMatchObject({field:'application_id',aggregate:'count_distinct'});
        }
        await studio.getByRole('button',{name:'Save',exact:true}).click();
        await expect(studio).toContainText('Definition revision 1');
        if (starter === 'Admissions follow-up') {
            await studio.getByText('Open an application from these results',{exact:true}).click();
            await studio.getByRole('button',{name:'Open application · row 1',exact:true}).click();
            await expect(page.locator('#drawer-body')).toContainText('APP.EXAMPLE');
            await page.getByRole('button',{name:'Checklist & follow-up',exact:true}).click();
            await page.getByText('Routing & next steps',{exact:true}).click();
            await page.getByLabel('Private staff notes',{exact:true}).fill('Fictional unfinished note');
            await page.getByRole('button',{name:'Back to report',exact:true}).click();
            await expect(page.getByLabel('Private staff notes',{exact:true})).toHaveValue('Fictional unfinished note');
            await page.getByLabel('Private staff notes',{exact:true}).fill('');
            await page.getByRole('button',{name:'Back to report',exact:true}).click();
            await expect(page.locator('dialog.report-studio')).toContainText('Fictional admissions follow-up');
            expect(f.visited.filter(path=>path===`/sis/applications/${id(80)}/review/`)).toHaveLength(1);
        } else if (starter === 'Admissions workload by office') {
            await expect(studio.getByText('Open an application from these results',{exact:true})).toHaveCount(0);
        }
        await page.setViewportSize({width:320,height:812});
        await accessible(page);
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
        expect(f.errors).toEqual([]);
        expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    });
}

test('denied report-to-application navigation restores the saved report without acting on the application', async ({page}) => {
    const f = await fixture(page, {applications:true,casework:true,denyApplication:true});
    await page.getByRole('button',{name:'Admissions follow-up',exact:true}).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByLabel('Report name',{exact:true}).fill('Fictional admissions follow-up');
    await studio.getByRole('button',{name:'Save',exact:true}).click();
    await studio.getByText('Open an application from these results',{exact:true}).click();
    await studio.getByRole('button',{name:'Open application · row 1',exact:true}).click();
    await expect(page.locator('dialog.report-studio')).toContainText('Fictional admissions follow-up');
    await expect(page.locator('dialog.report-studio .report-local-error')).toBeVisible();
    expect(f.calls.some(c=>c.path.includes('/applications/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('admissions results verify the selected application before showing current directory privacy', async ({ page }) => {
    const options = { applications: true, casework: true };
    const f = await fixture(page, options);
    await page.getByRole('button', { name: 'Admissions follow-up', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional admissions privacy report');
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    const privacyPath = `/sis/applications/${id(80)}/directory-privacy/`;
    const row = studio.getByRole('button', { name: 'Check directory privacy for report row 1', exact: true });
    const notice = studio.getByRole('region', { name: 'Student directory privacy', exact: true });
    await expect(row).toBeVisible();
    expect(f.visited).not.toContain(privacyPath);
    await row.press('Enter');
    await expect(notice).toContainText('No student record is linked to this applicant.');
    await expect(notice).not.toContainText('Fictional linked student');
    await studio.getByRole('button', { name: 'Close privacy notice', exact: true }).press('Enter');
    await expect(row).toBeFocused();

    options.linkedApplicant = true;
    await row.press('Enter');
    await expect(notice).toContainText('FERPA directory restriction recorded');
    await expect(notice).toContainText('Fictional linked student · S-FICTIONAL');
    await studio.getByRole('button', { name: 'Refresh results', exact: true }).click();
    await expect(notice).toHaveCount(0);
    options.wrongPrivacyApplication = true;
    await row.press('Enter');
    await expect(notice).toContainText('Privacy status is unavailable.');
    await expect(notice).not.toContainText('Fictional linked student');
    expect(f.visited.filter(path => path.endsWith('/directory-privacy/'))).toEqual(Array(3).fill(privacyPath));
});

for (const missing of [false, true]) test(`charge-source template ${missing ? 'finds unknown charges' : 'nets credits by retained category'}`, async ({ page }) => {
    const f = await fixture(page, { postings: true });
    await page.getByRole('button', { name: missing ? 'Charges without source details' : 'Net charges by source', exact: true }).click();
    await page.getByLabel('Report name', { exact: true }).fill('Fictional charge sources');
    const query = await previewDefinition(page, f);
    expect(query.filters.rules).toEqual([
        { id: 'posting_reversed', operator: 'equal', value: false },
        { id: 'posting_type', operator: missing ? 'equal' : 'in', value: missing ? 'charge' : ['charge', 'charge_credit'] },
        ...(missing ? [{ id: 'posting_charge_source', operator: 'is_null', value: null }] : []),
    ]);
    if (!missing) expect(query.columns.map(column => [column.field, column.aggregate])).toEqual([
        ['posting_charge_source', 'none'], ['currency', 'none'], ['posting_effect', 'sum'],
    ]);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await expect(page.getByLabel('Column 3 label', { exact: true })).toHaveValue(missing ? 'Billing term' : 'Net charges');
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.errors).toEqual([]);
});

for (const starter of ['Recorded enrollment load', 'Recorded load by date']) {
    test(`retained load starter ${starter} saves and reopens its historical grain`, async ({ page }) => {
        const f = await fixture(page, { load: true });
        await expect(page.getByText(/One student may have several determinations/)).toBeVisible();
        await page.getByRole('button', { name: starter, exact: true }).click();
        const studio = page.locator('dialog.report-studio');
        await studio.getByLabel('Report name', { exact: true }).fill('Fictional retained load report');
        await studio.getByRole('button', { name: 'Preview', exact: true }).click();
        const d = f.calls.find(c => c.path.endsWith('/preview/')).data.definition;
        expect(d.dataset).toBe('load_determinations');
        if (starter === 'Recorded load by date') {
            expect(d.columns.at(-2)).toMatchObject({ field: 'student_id', aggregate: 'count_distinct' });
            expect(d.columns.at(-1)).toMatchObject({ field: 'determination_id', aggregate: 'count' });
        } else {
            expect(d.columns.some(c => c.field === 'registered_credits' && c.aggregate === 'none')).toBe(true);
            await expect(studio).toContainText('6.25');
        }
        await studio.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(studio).toContainText('Definition revision 1');
        expect(f.calls.find(c => c.path.endsWith('/save/')).data.definition).toEqual(d);
        await page.setViewportSize({ width: 320, height: 812 });
        await accessible(page);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        expect(f.calls.every(c => c.csrf === 'fictional-test-token')).toBe(true);
        expect(f.errors).toEqual([]);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    });
}

for (const starter of ['Recorded attendance', 'Attendance by class date', 'Attendance follow-up']) {
    test(`attendance starter ${starter} preserves mark grain and reviewed outreach`, async ({ page }) => {
        const f = await fixture(page, { attendance: true });
        await expect(page.getByText(/Unmarked dates are not absences/)).toBeVisible();
        await page.getByRole('button', { name: starter, exact: true }).click();
        const studio = page.locator('dialog.report-studio');
        await studio.getByLabel('Report name', { exact: true }).fill('Fictional attendance follow-up');
        await studio.getByRole('button', { name: 'Preview', exact: true }).click();
        const definition = f.calls.find(c => c.path.endsWith('/preview/')).data.definition;
        expect(definition.dataset).toBe('attendance');
        if (starter === 'Attendance by class date') {
            expect(definition.columns.at(-2)).toMatchObject({ field: 'attendance_id', aggregate: 'count_distinct' });
            expect(definition.columns.at(-1)).toMatchObject({ field: 'student_id', aggregate: 'count_distinct' });
        } else {
            expect(definition.columns.some(c => c.field === 'held_on' && c.aggregate === 'none')).toBe(true);
            await expect(studio).toContainText('2026-11-21');
        }
        if (starter === 'Attendance follow-up') {
            expect(definition.filters.rules).toEqual([{ id: 'attendance_status', operator: 'in', value: ['absent', 'late'] }]);
        }
        await studio.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(studio).toContainText('Definition revision 1');
        expect(f.calls.find(c => c.path.endsWith('/save/')).data.definition).toEqual(definition);
        await page.setViewportSize({ width: 320, height: 812 });
        await accessible(page);
        if (starter === 'Attendance follow-up') {
            await page.getByRole('button', { name: 'Use students', exact: true }).click();
            await page.getByRole('button', { name: 'Choose students for messaging', exact: true }).click();
            await studio.getByRole('checkbox', { name: /^Select S-FICTIONAL / }).check();
            await studio.getByRole('button', { name: 'Review selected students for messaging', exact: true }).click();
            const drawer = page.locator('#record-drawer');
            await expect(drawer).toContainText('To: Alex Example · S-FICTIONAL.');
            await expect(drawer.getByRole('textbox', { name: 'Subject', exact: true })).toHaveValue('');
            await expect(drawer.getByRole('textbox', { name: 'Message', exact: true })).toHaveValue('');
            await expect(drawer).not.toContainText('absent');
            expect(f.calls.find(c => c.path.endsWith('/population/select/')).data.action).toBe('messaging');
            expect(f.calls.find(c => c.path.endsWith('/recipients/students/')).data).toEqual({ students: [{ student_id: id(91) }] });
            expect(f.calls.some(c => c.path.endsWith('/queue/') || c.path.endsWith('/delivery-confirm/') || c.path === '/sis/campaigns/')).toBe(false);
            await accessible(page);
            await drawer.getByRole('button', { name: 'Back to report selection', exact: true }).click();
            await expect(studio.getByRole('checkbox', { name: /^Select S-FICTIONAL / })).toBeChecked();
        }
        expect(f.errors).toEqual([]);
        expect(f.calls.every(c => c.csrf === 'fictional-test-token')).toBe(true);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    });
}

for (const starter of ['Advising follow-up', 'Advising responses to review', 'Advising follow-up by due date']) {
    test(`advising starter ${starter} keeps conversations private and messaging deliberate`, async ({ page }) => {
        const f = await fixture(page, { followups: true });
        const studio = page.locator('dialog.report-studio');
        await studio.getByRole('button', { name: starter, exact: true }).click();
        await studio.getByLabel('Report name', { exact: true }).fill('Fictional advising follow-up');
        await studio.getByRole('button', { name: 'Preview', exact: true }).click();
        const definition = f.calls.filter(c => c.path.endsWith('/preview/')).at(-1).data.definition;
        expect(definition.dataset).toBe('advising_followups');
        expect(JSON.stringify(definition)).not.toMatch(/private_note|next_step|resolution|sealed_data/);
        if (starter === 'Advising responses to review') expect(definition.filters.rules).toEqual([{ id: 'followup_status', operator: 'equal', value: 'responded' }]);
        else expect(definition.filters.rules).toEqual([{ id: 'followup_status', operator: 'in', value: ['open', 'responded'] }]);
        if (starter.endsWith('by due date')) {
            expect(definition.columns.map(c => c.field)).toEqual(['due_on', 'followup_status', 'checkin_id', 'student_id']);
            expect(definition.columns.slice(-2).every(c => c.aggregate === 'count_distinct')).toBe(true);
        } else {
            expect(definition.columns.map(c => c.field)).toContain('due_on');
            expect(definition.columns.every(c => c.aggregate === 'none')).toBe(true);
        }
        await studio.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(studio).toContainText('Definition revision 1');
        await page.setViewportSize({ width: 320, height: 812 });
        await accessible(page);
        if (starter === 'Advising follow-up') {
            await page.getByRole('button', { name: 'Use students', exact: true }).click();
            await expect(studio.getByRole('button', { name: 'Choose students for billing', exact: true })).toHaveCount(0);
            await expect(studio.getByRole('button', { name: 'Choose students for registration', exact: true })).toHaveCount(0);
            await page.getByRole('button', { name: 'Choose students for messaging', exact: true }).click();
            await studio.getByRole('checkbox', { name: /^Select S-FICTIONAL / }).check();
            await studio.getByRole('button', { name: 'Review selected students for messaging', exact: true }).click();
            const drawer = page.locator('#record-drawer');
            await expect(drawer).toContainText('To: Alex Example · S-FICTIONAL.');
            await expect(drawer.getByRole('textbox', { name: 'Subject', exact: true })).toHaveValue('');
            await expect(drawer.getByRole('textbox', { name: 'Message', exact: true })).toHaveValue('');
            expect(f.calls.some(c => c.path.endsWith('/queue/') || c.path.endsWith('/delivery-confirm/') || c.path === '/sis/campaigns/')).toBe(false);
            await accessible(page);
        }
        expect(f.errors).toEqual([]);
        expect(f.calls.every(c => c.csrf === 'fictional-test-token')).toBe(true);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    });
}


for (const summary of [false, true]) test(`curriculum ${summary ? 'headcount' : 'current ownership'} starter preserves its grain and saved columns`, async ({ page }) => {
    const f = await fixture(page, { curriculum: summary ? 'selected' : 'catalog' });
    await page.getByRole('button', { name: summary ? 'Students by major and department' : 'Current component ownership', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional curriculum report');
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    const query = f.calls.filter(c => c.path.endsWith('/preview/')).at(-1).data.definition;
    expect(query.dataset).toBe(summary ? 'selected_components' : 'catalog_components');
    if (summary) expect(query.columns.slice(-2).map(c => [c.field, c.aggregate])).toEqual([['student_id', 'count_distinct'], ['component_row_id', 'count']]);
    else expect(query.columns.map(c => c.field)).toContain('parent_major_code');
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(studio.getByText("Open a student's selected curriculum", { exact: true })).toHaveCount(0);
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(f.errors).toEqual([]);
});

for (const denied of [false, true]) test(`saved curriculum report opens the exact pursuit and ${denied ? 'recovers denied access' : 'returns to refreshed results'}`, async ({ page }) => {
    const f = await fixture(page, { curriculum: 'selected', denyCurriculum: denied });
    await page.getByRole('button', { name: 'Selected student curriculum', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional selected curriculum');
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await studio.getByText("Open a student's selected curriculum", { exact: true }).click();
    await studio.getByRole('button', { name: 'Open curriculum · row 1', exact: true }).click();
    if (denied) await expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    else await expect(page.locator('#drawer-body')).toContainText('This pursuit has no retained program publication.');
    await page.getByRole('button', { name: 'Back to report', exact: true }).click();
    await expect(page.locator('dialog.report-studio')).toContainText('Fictional selected curriculum');
    expect(f.visited.filter(path => path === `/sis/students/${id(91)}/programs/${id(92)}/specializations/`)).toHaveLength(1);
    await expect.poll(() => f.calls.filter(c => c.path.endsWith('/run/')).length).toBeGreaterThanOrEqual(2);
    expect(f.calls.some(c => c.path.includes('/specializations/') && c.data)).toBe(false);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});


test('a dismissed report curriculum request cannot reopen the drawer when its response arrives', async ({ page }) => {
    const f = await fixture(page, { curriculum: 'selected' });
    await page.getByRole('button', { name: 'Selected student curriculum', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional delayed curriculum');
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    let release, started;
    const waiting = new Promise(resolve => { release = resolve; });
    const pending = new Promise(resolve => { started = resolve; });
    const path = `/sis/students/${id(91)}/programs/${id(92)}/specializations/`;
    await page.route(`**${path}`, async route => { started(); await waiting; await route.fallback(); });
    await studio.getByText("Open a student's selected curriculum", { exact: true }).click();
    await studio.getByRole('button', { name: 'Open curriculum · row 1', exact: true }).click();
    await pending;
    await expect(page.getByRole('status').filter({ hasText: 'Reading the retained curriculum' })).toBeVisible();
    await page.locator('#record-drawer [data-bs-dismiss="offcanvas"]').click();
    await expect(page.locator('#drawer-body > *')).toHaveCount(0);
    const received = page.waitForResponse(response => new URL(response.url()).pathname === path);
    release(); await received;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(resolve)));
    await expect(page.locator('#drawer-body > *')).toHaveCount(0);
    await expect(page.locator('dialog.report-studio')).toHaveCount(0);
    expect(f.errors).toEqual([]);
});


for (const denied of [false, true]) test(`historical student balances preserve cutoff and ${denied ? 'recover denied current account access' : 'return from current account review'}`, async ({ page }) => {
    const f = await fixture(page, { historical: true, denyAccount: denied });
    await page.getByRole('button', { name: 'Student balances at a cutoff', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional historical student balances');
    const cutoff = studio.getByLabel('Recorded activity through (UTC, inclusive second)', { exact: true });
    await cutoff.fill('2026-08-03T10:00:00');
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(studio).toContainText('Recorded activity through 2026-08-03T10:00:00Z');
    expect(f.calls.filter(c => c.path.endsWith('/preview/')).at(-1).data.definition.financial_as_of).toBe('2026-08-03T10:00:00Z');
    await cutoff.fill('2026-08-02T10:00:00');
    await expect(studio).toContainText('Unsaved changes. Preview to see the updated report.');
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await studio.getByText("Open a student's current account", { exact: true }).click();
    if (!denied) {
        await studio.getByRole('button', { name: 'Check directory privacy for report row 1', exact: true }).press('Enter');
        const notice = studio.getByRole('region', { name: 'Student directory privacy', exact: true });
        await expect(notice).toContainText('Privacy status is unavailable.');
        await expect(notice).not.toContainText('Fictional other account holder');
    }
    await studio.getByRole('button', { name: 'Open current account · row 1', exact: true }).click();
    if (denied) await expect(page.locator('dialog.report-studio .report-local-error')).toBeVisible();
    else {
        await expect(page.locator('#drawer-body')).toContainText('Balance:');
        await page.getByRole('button', { name: 'Back to report', exact: true }).click();
    }
    await expect(page.locator('dialog.report-studio')).toContainText('Fictional historical student balances');
    await expect(page.locator('dialog.report-studio')).toContainText('2026-08-02T10:00:00Z');
    await page.setViewportSize({ width: 320, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await accessible(page);
    expect(f.visited.filter(path => path === `/sis/accounts/${id(15)}/`)).toHaveLength(1);
    await expect.poll(() => f.calls.filter(c => c.path.endsWith('/run/')).length).toBeGreaterThanOrEqual(2);
    expect(f.calls.some(c => c.path.startsWith(`/sis/accounts/${id(15)}/`) && c.data)).toBe(false);
    expect(f.calls.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

async function customLabels(page) {
    await page.getByRole('button', { name: 'Active and withdrawn registrations', exact: true }).click();
    await page.getByRole('button', { name: /^Column 1 settings:/ }).click();
    await page.getByRole('button', { name: 'Add custom labels', exact: true }).click();
    await expect(page.locator('[data-report-label-editor] h2')).toBeFocused();
}

async function constantColumn(page) {
    await page.getByRole('button', { name: 'Section headcounts, including empty sections', exact: true }).click();
    await page.locator('[data-report-field="capacity"] input').check();
    await page.getByRole('button', { name: /^Column 4 settings:/ }).click();
    await page.getByRole('button', { name: 'Decimal constant', exact: true }).click();
    await expect(page.getByLabel('Constant value', { exact: true })).toBeFocused();
}

test('decimal constants preserve keyboard edits, operator choice, duplicate columns and saved definitions', async ({ page }) => {
    const f = await fixture(page);
    await constantColumn(page);
    await page.getByLabel('Constant value', { exact: true }).fill('2.500001');
    const divide = page.getByRole('button', { name: 'Divide', exact: true });
    await divide.focus();
    await page.keyboard.press('Space');
    await expect(divide).toHaveAttribute('aria-pressed', 'true');
    await expect(page.getByLabel('Constant value', { exact: true })).toHaveValue('2.500001');
    await page.getByRole('button', { name: 'Duplicate column', exact: true }).click();
    await expect(page.getByLabel('Constant value', { exact: true })).toHaveValue('2.500001');
    await page.getByLabel('Constant value', { exact: true }).fill('-0.5');
    await page.getByLabel('Report name', { exact: true }).fill('Fictional planning calculation');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const columns = f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.columns;
    expect(columns[3].calculation).toEqual({ operator: '/', value: '2.500001' });
    expect(columns[4].calculation).toEqual({ operator: '/', value: '-0.5' });
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await page.getByRole('button', { name: /^Column 4 settings:/ }).click();
    await expect(page.getByLabel('Constant value', { exact: true })).toHaveValue('2.500001');
    await page.getByRole('button', { name: /^Column 5 settings:/ }).click();
    await expect(page.getByLabel('Constant value', { exact: true })).toHaveValue('-0.5');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('incomplete decimal constants block preview and save while preserving drafts at phone size', async ({ page }) => {
    const f = await fixture(page);
    await constantColumn(page);
    await page.getByLabel('Report name', { exact: true }).fill('Fictional incomplete calculation');
    await page.getByLabel('Constant value', { exact: true }).fill('1e3');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(page.locator('.report-local-error')).toContainText('Complete each decimal constant');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    expect(f.calls.filter(call => /\/(preview|save)\/$/.test(call.path))).toEqual([]);
    await page.getByRole('button', { name: /^Column 1 settings:/ }).click();
    await page.getByRole('button', { name: /^Column 4 settings:/ }).click();
    await expect(page.getByLabel('Constant value', { exact: true })).toHaveValue('1e3');
    await page.getByLabel('Constant value', { exact: true }).fill('0');
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole('button', { name: 'Remove calculation', exact: true }).click();
    await expect(page.getByLabel('Constant value', { exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    expect(f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.columns[3].calculation).toBeUndefined();
    expect(f.errors).toEqual([]);
});

test('decimal constants can return to the existing field calculation without stale literal operands', async ({ page }) => {
    const f = await fixture(page);
    await constantColumn(page);
    await page.getByLabel('Constant value', { exact: true }).fill('0.125');
    await page.getByRole('button', { name: 'Multiply', exact: true }).click();
    await page.getByRole('button', { name: 'Another field', exact: true }).click();
    await page.getByRole('complementary', { name: 'Column settings', exact: true })
        .getByRole('button', { name: 'Section capacity', exact: true }).click();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    expect(f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.columns[3].calculation)
        .toEqual({ operator: '*', field: 'capacity' });
    expect(f.errors).toEqual([]);
});
async function labelRule(page, label, field = 'capacity', value = '15') {
    const editor = page.locator('[data-report-label-editor]');
    await editor.locator('[aria-label^="Label rule "]').filter({ has: page.getByRole('button', { name: 'Edit rule', pressed: true }) })
        .getByLabel('Show this label', { exact: true }).fill(label);
    const conditions = page.getByRole('group', { name: 'When these conditions match', exact: true });
    await conditions.getByLabel('When these conditions match: field', { exact: true }).selectOption(field);
    await conditions.getByLabel('When these conditions match: comparison', { exact: true }).selectOption('greater');
    await conditions.getByLabel('When these conditions match: value', { exact: true }).fill(value);
}

test('custom labels retain ordered branches, fallback, save and reopen without changing row filters', async ({ page }) => {
    const f = await fixture(page);
    await customLabels(page);
    await page.getByLabel('Report name', { exact: true }).fill('Fictional labelled section report');
    await labelRule(page, 'Larger <section>');
    await page.getByRole('button', { name: 'Add label rule', exact: true }).click();
    await labelRule(page, 'Very large', 'capacity', '25');
    await page.getByLabel('Leave unmatched rows blank', { exact: true }).uncheck();
    await page.getByLabel('Label for unmatched rows', { exact: true }).fill('Smaller section');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const definition = f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition;
    expect(definition.columns[0].label_mapping.branches.map(branch => branch.label)).toEqual(['Larger <section>', 'Very large']);
    expect(definition.columns[0].label_mapping.otherwise).toBe('Smaller section');
    expect(definition.filters || null).toBeNull();
    expect(definition.columns[1].conditions.rules[0].id).toBe('enrollment_status');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await page.getByRole('tab', { name: 'Filters', exact: true }).click();
    await expect(page.locator('[data-report-label-editor]').getByLabel('Show this label', { exact: true }).first()).toHaveValue('Larger <section>');
    await expect(page.getByLabel('Label for unmatched rows', { exact: true })).toHaveValue('Smaller section');
    expect(f.errors).toEqual([]);
});

test('custom label reordering and duplication preserve independent conditions and column focus', async ({ page }) => {
    const f = await fixture(page);
    await customLabels(page);
    await labelRule(page, 'First label');
    await page.getByRole('button', { name: 'Add label rule', exact: true }).click();
    await labelRule(page, 'Second label', 'capacity', '25');
    await page.locator('[aria-label="Label rule 2"]').getByRole('button', { name: 'Move rule up', exact: true }).click();
    await page.getByRole('button', { name: 'Back to column settings', exact: true }).click();
    await expect(page.getByRole('complementary', { name: 'Column settings', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Edit custom labels', exact: true })).toBeFocused();
    await page.getByRole('button', { name: 'Duplicate column', exact: true }).click();
    await page.getByRole('button', { name: 'Edit custom labels', exact: true }).click();
    await page.locator('[aria-label="Label rule 1"]').getByLabel('Show this label', { exact: true }).fill('Copy label');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const definition = f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition;
    expect(definition.columns[0].label_mapping.branches[0].label).toBe('Second label');
    expect(definition.columns[1].label_mapping.branches[0].label).toBe('Copy label');
    expect(definition.columns[1].label_mapping.branches[0].when.rules[0].value).toBe(25);
    expect(f.errors).toEqual([]);
});

test('incomplete custom labels stop preview and preserve drafts at phone size', async ({ page }) => {
    const f = await fixture(page);
    await customLabels(page);
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('Complete every label');
    expect(f.calls.some(call => call.path.endsWith('/preview/'))).toBe(false);
    await labelRule(page, 'Fictional phone label');
    await page.setViewportSize({ width: 320, height: 900 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(await page.locator('.report-workbench').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await page.locator('[aria-label="Label rule 1"]').scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-report-custom-labels-phone.png' });
    await page.getByRole('group', { name: 'When these conditions match', exact: true }).scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-report-custom-label-conditions-phone.png' });
    for (const control of await page.locator('[data-report-label-editor] button').all())
        expect(await control.locator('.bi').count()).toBeLessThanOrEqual(1);
    await page.getByLabel('Leave unmatched rows blank', { exact: true }).focus();
    await page.keyboard.press('Space');
    await expect(page.getByLabel('Label for unmatched rows', { exact: true })).toBeEnabled();
    await page.getByLabel('Label for unmatched rows', { exact: true }).fill('Unmatched');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    expect(f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.columns[0].label_mapping.otherwise).toBe('Unmatched');
    await page.getByRole('tab', { name: 'Filters', exact: true }).click();
    await page.getByRole('button', { name: 'Use original field values', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Add custom labels', exact: true })).toBeFocused();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    expect(f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.columns[0].label_mapping).toBeUndefined();
    expect(f.errors).toEqual([]);
});

test('custom labels remove a dependent column when its condition source is disconnected', async ({ page }) => {
    const f = await fixture(page);
    await customLabels(page);
    await page.locator('[aria-label="Label rule 1"]').getByLabel('Show this label', { exact: true }).fill('Fictional term label');
    const rules = page.getByRole('group', { name: 'When these conditions match', exact: true });
    await rules.getByLabel('When these conditions match: field', { exact: true }).selectOption('term_code');
    await rules.getByLabel('When these conditions match: comparison', { exact: true }).selectOption('equal');
    await rules.getByLabel('When these conditions match: value', { exact: true }).fill('26/FA');
    await page.getByRole('tab', { name: 'Fields', exact: true }).click();
    await page.getByRole('button', { name: 'Remove Term and its fields', exact: true }).click();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const definition = f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition;
    expect(definition.columns.map(column => column.field)).toEqual(['enrollment_id', 'enrollment_id']);
    expect(definition.columns.some(column => column.label_mapping)).toBe(false);
    expect(f.errors).toEqual([]);
});

for (const historical of [false, true]) test(`account charge components preserve ${historical ? 'cutoff' : 'current'} source in the existing builder`, async ({ page }) => {
    const f = await fixture(page, { accounts: true, historical });
    await page.getByRole('button', { name: historical ? 'Student balances at a cutoff' : 'Outstanding student balances', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    if (historical) await studio.getByLabel('Recorded activity through (UTC, inclusive second)', { exact: true }).fill('2026-08-03T10:00:00');
    for (const key of ['tuition', 'fees', 'manual_charges', 'unclassified_charges'])
        await studio.locator(`[data-report-field="${key}"] input`).check();
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional account charge breakdown');
    await studio.getByRole('button', { name: 'Preview', exact: true }).click();
    const region = studio.getByRole('region', { name: 'Relational report results', exact: true });
    await expect(region).toContainText(historical ? 'Net tuition at cutoff' : 'Net tuition');
    const preview = f.calls.filter(c => c.path.endsWith('/preview/')).at(-1).data.definition;
    expect(preview.columns.map(c => c.field)).toEqual(expect.arrayContaining(['currency', 'tuition', 'fees', 'manual_charges', 'unclassified_charges']));
    expect(preview.dataset).toBe(historical ? 'historical_accounts' : 'accounts');
    if (historical) expect(preview.financial_as_of).toBe('2026-08-03T10:00:00Z');
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await studio.getByRole('button', { name: 'Edit', exact: true }).click();
    await expect(studio.locator('[data-report-field="tuition"] input')).toBeChecked();
    await page.setViewportSize({ width: 320, height: 812 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await accessible(page);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

async function groupedColumn(page) {
    await constantColumn(page);
    await page.getByLabel('Constant value', { exact: true }).fill('5');
    await page.getByRole('button', { name: 'Subtract', exact: true }).click();
    await page.getByRole('button', { name: 'Add another operation', exact: true }).click();
    await page.getByRole('button', { name: 'Calculation group', exact: true }).click();
    const editor = page.locator('[data-report-group-editor]');
    await editor.getByRole('group', { name: 'Left operand', exact: true }).getByLabel('Constant value', { exact: true }).fill('2');
    await editor.getByRole('group', { name: 'Right operand', exact: true }).getByLabel('Constant value', { exact: true }).fill('2');
    return editor;
}

test('nested numeric groups preserve both branches, explicit parentheses, save, reopen and independent duplicates', async ({ page }) => {
    const f = await fixture(page);
    const editor = await groupedColumn(page);
    await expect(editor.getByLabel('Calculated expression', { exact: true })).toHaveText('(Section capacity − 5) ÷ (2 + 2)');
    await page.getByLabel('Report name', { exact: true }).fill('Fictional grouped calculation');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const calculation = { operator: '/',
        left: { group: { operator: '-', left: { field: 'capacity' }, right: { value: '5' } } },
        group: { operator: '+', left: { value: '2' }, right: { value: '2' } } };
    expect(f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.columns[3].calculation).toEqual(calculation);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await page.getByRole('button', { name: /^Column 4 settings:/ }).click();
    await expect(editor.getByLabel('Calculated expression', { exact: true })).toHaveText('(Section capacity − 5) ÷ (2 + 2)');
    await page.getByRole('button', { name: 'Duplicate column', exact: true }).click();
    await page.getByRole('button', { name: 'Edit starting expression', exact: true }).click();
    await expect(editor.locator('[data-report-group-heading]')).toBeFocused();
    await editor.getByRole('group', { name: 'Right operand', exact: true }).getByLabel('Constant value', { exact: true }).fill('7');
    await page.getByRole('button', { name: 'Back to calculation', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Edit starting expression', exact: true })).toBeFocused();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const columns = f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.columns;
    expect(columns[3].calculation).toEqual(calculation);
    expect(columns[4].calculation.left.group.right).toEqual({ value: '7' });
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('invalid hidden group constants block preview and save, retain drafts and reflow with enlarged text', async ({ page }) => {
    const f = await fixture(page);
    const editor = await groupedColumn(page);
    await page.getByLabel('Report name', { exact: true }).fill('Fictional incomplete group');
    await page.getByRole('button', { name: 'Edit starting expression', exact: true }).click();
    const value = editor.getByRole('group', { name: 'Right operand', exact: true }).getByLabel('Constant value', { exact: true });
    await value.fill('1e3');
    await expect(value).toHaveAttribute('aria-invalid', 'true');
    await page.getByRole('button', { name: 'Back to calculation', exact: true }).click();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(page.locator('.report-local-error')).toContainText('Complete each calculation group');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    expect(f.calls.filter(call => /\/(preview|save)\/$/.test(call.path))).toEqual([]);
    await page.getByRole('button', { name: 'Edit starting expression', exact: true }).click();
    await expect(value).toHaveValue('1e3');
    await value.fill('4.5');
    await page.setViewportSize({ width: 320, height: 812 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await accessible(page);
    await page.screenshot({ path: '/tmp/etsis-nested-calculation-phone.png', fullPage: true });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole('button', { name: 'Back to calculation', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Edit starting expression', exact: true })).toBeFocused();
    await page.getByRole('button', { name: 'Remove calculation', exact: true }).click();
    await expect(editor).toHaveCount(0);
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    expect(f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.columns[3].calculation).toBeUndefined();
    expect(f.errors).toEqual([]);
});

test('nested groups have bounded depth, keyboard parent navigation and a single active editor', async ({ page }) => {
    const f = await fixture(page);
    const editor = await groupedColumn(page);
    for (let depth = 1; depth < 4; depth++) {
        await editor.getByRole('group', { name: 'Left operand', exact: true }).getByLabel('Operand type', { exact: true }).selectOption('group');
        await page.getByRole('button', { name: 'Edit left group', exact: true }).focus();
        await page.keyboard.press('Space');
        await expect(editor.locator('[data-report-group-heading]')).toBeFocused();
    }
    await expect(editor).toHaveCount(1);
    await expect(editor.getByRole('group', { name: 'Left operand', exact: true }).getByLabel('Operand type', { exact: true }).locator('option[value="group"]')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Add another operation', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Back to parent group', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Edit left group', exact: true })).toBeFocused();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    expect(f.calls.filter(call => call.path.endsWith('/preview/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});


test('disconnecting a hidden group operand removes its dependent column and preserves unrelated columns', async ({ page }) => {
    const f = await fixture(page, { numericOperands: true });
    const editor = await groupedColumn(page);
    const left = editor.getByRole('group', { name: 'Left operand', exact: true });
    await left.getByLabel('Operand type', { exact: true }).selectOption('field');
    await left.getByLabel('Numeric field', { exact: true }).selectOption('numeric_course_credits');
    await page.getByRole('button', { name: 'Done', exact: true }).click();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    expect(f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.columns[3].calculation.group.left)
        .toEqual({ field: 'numeric_course_credits' });
    await page.getByRole('tab', { name: 'Fields', exact: true }).click();
    await page.getByRole('button', { name: 'Remove Course and its fields', exact: true }).click();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    expect(f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.columns.map(c => c.field))
        .toEqual(['section_code', 'term_code', 'enrollment_id']);
    expect(f.errors).toEqual([]);
});

test('monetary columns retain field-only calculations without group or chained-operation controls', async ({ page }) => {
    const f = await fixture(page, { accounts: true });
    await page.getByRole('button', { name: 'Outstanding student balances', exact: true }).click();
    await page.getByRole('button', { name: /^Column 5 settings:/ }).click();
    await expect(page.getByRole('button', { name: 'Another field', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Calculation group', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Decimal constant', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Add another operation', exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});


for (const width of [1440, 320]) test(`scheduled elapsed minutes keep numeric authoring, guidance and saved filters at ${width}px`, async ({ page }) => {
    const f = await fixture(page, { scheduling: 'meetings' });
    await page.getByRole('button', { name: 'Approved meeting schedule', exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional class-meeting minutes');
    await studio.locator('[data-report-field="elapsed_minutes"] input').check();
    const column = studio.locator('.report-output-row').filter({ hasText: 'Scheduled elapsed minutes' })
        .getByRole('button', { name: /^Column \d+ settings:/ });
    await column.click();
    const settings = studio.getByRole('complementary', { name: 'Column settings', exact: true });
    await expect(settings).toContainText('The full elapsed UTC interval in minutes, including breaks.');
    await expect(settings).toContainText('does not calculate instructional contact hours or certify attendance');
    await expect(settings.getByRole('group', { name: 'Calendar grouping', exact: true })).toHaveCount(0);
    await settings.getByRole('button', { name: 'Total', exact: true }).click();
    await expect(settings.getByRole('button', { name: 'Total', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await settings.getByRole('button', { name: 'Done', exact: true }).click();
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await studio.locator('.report-advanced-filters > summary').click();
    const rows = studio.getByRole('group', { name: 'Row conditions', exact: true });
    await rows.getByLabel('Row conditions: field', { exact: true }).first().selectOption('elapsed_minutes');
    await rows.getByLabel('Row conditions: comparison', { exact: true }).first().selectOption('greater_or_equal');
    await rows.getByLabel('Row conditions: value', { exact: true }).first().fill('50.5');
    const query = await previewDefinition(studio, f);
    expect(query.columns.find(c => c.field === 'elapsed_minutes')).toMatchObject({ aggregate: 'sum' });
    expect(query.filters.rules[0]).toMatchObject({ id: 'elapsed_minutes', value: 50.5 });
    await expect(studio.getByRole('table', { name: 'Relational report results', exact: true })).toContainText('50.5');
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await studio.getByRole('button', { name: 'Edit', exact: true }).click();
    await column.click();
    await expect(settings.getByRole('button', { name: 'Total', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await page.setViewportSize({ width, height: 920 });
    if (width === 320) await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await settings.getByRole('button', { name: 'Done', exact: true }).click();
    await studio.getByRole('tab', { name: 'Filters', exact: true }).click();
    await studio.locator('.report-advanced-filters > summary').click();
    await expect(rows.getByLabel('Row conditions: value', { exact: true }).first()).toHaveValue('50.5');
    expect(f.calls.filter(call => /\/(preview|save)\/$/.test(call.path)).every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});


test('explicit missing-value operations preserve decimal drafts, exact definitions and independent duplicates', async ({ page }) => {
    const f = await fixture(page);
    await constantColumn(page);
    const value = page.getByLabel('Constant value', { exact: true });
    await value.fill('0');
    await page.getByRole('button', { name: 'Use fallback', exact: true }).click();
    await expect(value).toHaveValue('0');
    await expect(page.locator('.report-inspector')).toContainText('Zero is a specified value.');
    await page.getByLabel('Report name', { exact: true }).fill('Fictional explicit missing-value calculation');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    expect(f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.columns[3].calculation)
        .toEqual({ operator: 'coalesce', value: '0' });
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await page.getByRole('button', { name: /^Column 4 settings:/ }).click();
    await expect(page.getByRole('button', { name: 'Use fallback', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await expect(value).toHaveValue('0');
    await page.getByRole('button', { name: 'Duplicate column', exact: true }).click();
    await page.getByRole('button', { name: 'Blank matching value', exact: true }).click();
    await expect(page.locator('.report-inspector')).toContainText('a match becomes unspecified');
    await value.fill('-0.000000');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const columns = f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.columns;
    expect(columns[3].calculation).toEqual({ operator: 'coalesce', value: '0' });
    expect(columns[4].calculation).toEqual({ operator: 'nullif', value: '-0.000000' });
    expect(f.calls.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('explicit missing-value groups keep nested fallback and blanking on both sides through keyboard returns', async ({ page }) => {
    const f = await fixture(page);
    const editor = await groupedColumn(page);
    await editor.getByLabel('Calculation', { exact: true }).selectOption('nullif');
    await expect(editor).toContainText('a match becomes unspecified');
    await page.getByRole('button', { name: 'Use fallback', exact: true }).click();
    await expect(editor.getByLabel('Calculated expression', { exact: true }))
        .toHaveText('Use fallback((Section capacity − 5), Blank matching value(2, 2))');
    await page.getByRole('button', { name: 'Edit starting expression', exact: true }).click();
    await editor.getByLabel('Calculation', { exact: true }).selectOption('coalesce');
    await expect(editor).toContainText('Zero is a specified value.');
    await page.getByRole('button', { name: 'Back to calculation', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Edit starting expression', exact: true })).toBeFocused();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const calculation = f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.columns[3].calculation;
    expect(calculation).toEqual({ operator: 'coalesce',
        left: { group: { operator: 'coalesce', left: { field: 'capacity' }, right: { value: '5' } } },
        group: { operator: 'nullif', left: { value: '2' }, right: { value: '2' } } });
    expect(f.errors).toEqual([]);
});

test('explicit missing-value choices retain incomplete constants, stop submission and reflow with enlarged text', async ({ page }) => {
    const f = await fixture(page);
    await constantColumn(page);
    await page.getByRole('button', { name: 'Use fallback', exact: true }).click();
    await page.getByLabel('Constant value', { exact: true }).fill('1e');
    await page.getByRole('button', { name: 'Blank matching value', exact: true }).click();
    await expect(page.getByLabel('Constant value', { exact: true })).toHaveValue('1e');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(page.locator('.report-local-error')).toContainText('Complete each decimal constant');
    expect(f.calls.some(call => call.path.endsWith('/preview/'))).toBe(false);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByLabel('Constant value', { exact: true }).fill('0.5');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    expect(f.calls.filter(call => call.path.endsWith('/preview/')).at(-1).data.definition.columns[3].calculation)
        .toEqual({ operator: 'nullif', value: '0.5' });
    expect(f.errors).toEqual([]);
});

test('explicit missing-value controls remain unavailable on monetary columns', async ({ page }) => {
    const f = await fixture(page, { accounts: true });
    await page.getByRole('button', { name: 'Outstanding student balances', exact: true }).click();
    await page.getByRole('button', { name: /^Column 5 settings:/ }).click();
    await expect(page.getByRole('button', { name: 'Use fallback', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Blank matching value', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Calculation group', exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});


const graduationDataset = {
    id: 'graduation', label: 'Recorded graduation decisions',
    description: 'One current recorded decision per program pursuit. Eligibility is not conferral. Credential fields describe only a current conferred credential; a closed pursuit alone proves no award. Student names and pursuit status are current labels.',
    fields: {
        pursuit_id: { label: 'Graduation pursuit reference', type: 'string', relation: 'graduation' },
        status: { label: 'Recorded graduation status', type: 'string', relation: 'graduation', choices: {
            reviewed_eligible: 'Reviewed eligible', reviewed_ineligible: 'Reviewed ineligible', conferred: 'Conferred', revoked: 'Revoked',
        } },
        credential_id: { label: 'Current credential reference', type: 'string', relation: 'graduation' },
        awarded_on: { label: 'Current credential award date', type: 'date', relation: 'graduation' },
        credential_title: { label: 'Current credential title', type: 'string', relation: 'graduation' },
        honors: { label: 'Current credential honors', type: 'string', relation: 'graduation' },
        program_code: { label: 'Retained credential program code', type: 'string', relation: 'graduation' },
        term_code: { label: 'Retained credential term code', type: 'string', relation: 'graduation' },
        student_id: { label: 'Student reference', type: 'string', relation: 'student' },
        institutional_id: { label: 'Current institutional ID', type: 'string', relation: 'identity' },
        full_name: { label: 'Current student full name', type: 'string', relation: 'person' },
    },
    relationships: {
        student: { label: 'Student records', parent: 'graduation', many: false },
        person: { label: 'Current student names', parent: 'student', many: false },
        identity: { label: 'Institutional IDs', parent: 'person', many: false },
    },
};

async function graduationReport(page, options = {}) {
    const config = { dataset: graduationDataset, collapsedTemplates: true,
        previewValues: { status: 'conferred', credential_id: id(97), awarded_on: '2026-11-21',
            credential_title: 'Retained <script>credential</script>', honors: 'With distinction' }, ...options };
    const f = await fixture(page, config);
    await page.getByRole('button', { name: 'Start report: Recorded graduation decisions', exact: true }).click();
    await page.getByLabel('Report name', { exact: true }).fill('Fictional credential review');
    return { ...f, config };
}

test('recorded graduation source retains credential wording and selected fields through preview save and editing', async ({ page }) => {
    const f = await graduationReport(page);
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const query = f.calls.find(call => call.path.endsWith('/preview/')).data.definition;
    expect(query.dataset).toBe('graduation');
    expect(query.columns.map(column => column.field)).toEqual([
        'institutional_id', 'full_name', 'status', 'awarded_on', 'credential_title', 'honors', 'program_code', 'term_code',
    ]);
    const results = page.getByRole('region', { name: 'Relational report results', exact: true });
    await expect(results).toContainText('Retained <script>credential</script>');
    await expect(results).toContainText('2026-11-21');
    await expect(results.locator('script')).toHaveCount(0);
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await expect(page.getByLabel('Report name', { exact: true })).toHaveValue('Fictional credential review');
    await expect(page.getByLabel('Column 5 label', { exact: true })).toHaveValue('Current credential title');
    await page.setViewportSize({ width: 320, height: 900 });
    await accessible(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.calls.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    await page.screenshot({ path: '/tmp/etsis-graduation-report-phone.png' });
});

for (const previewFailure of [422, 403]) test(`graduation report ${previewFailure} withholds results and preserves explicit recovery`, async ({ page }) => {
    const f = await graduationReport(page, { previewFailure });
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(page.locator('.report-local-error')).toBeVisible();
    await expect(page.getByRole('region', { name: 'Relational report results', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Report name', { exact: true })).toHaveValue('Fictional credential review');
    expect(f.calls.some(call => call.path.endsWith('/save/'))).toBe(false);
    f.config.previewFailure = null;
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Relational report results', exact: true })).toContainText('Retained <script>credential</script>');
    expect(f.errors).toEqual([]);
});

test('closing a graduation report before preview returns discards its private response', async ({ page }) => {
    let release;
    const previewGate = new Promise(resolve => { release = resolve; });
    const f = await graduationReport(page, { previewGate });
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect.poll(() => f.calls.some(call => call.path.endsWith('/preview/'))).toBe(true);
    await page.getByRole('button', { name: 'Back to reports', exact: true }).click();
    release();
    await page.waitForLoadState('networkidle');
    await expect(page.locator('dialog.report-studio')).toHaveCount(0);
    await expect(page.getByRole('region', { name: 'Relational report results', exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});


test('a changed saved page clears the table and chart until the reader reopens the report', async ({ page }) => {
    const f = await fixture(page, { recipient: true });
    const action = name => page.getByRole('button', { name, exact: true });
    let downloads = 0;
    page.on('download', () => downloads++);
    await page.route('**/sis/report-studio/*/export/', route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        expect(data).toEqual({ offset: 0, export_revision: 'a'.repeat(64) });
        return route.fulfill({ status: 409, json: { error: 'Changed' } });
    });
    await action('Export page').press('Enter');
    const viewer = page.locator('.report-workbench');
    await expect(viewer.getByText(/^The report changed/)).toBeFocused();
    await expect(viewer.locator('table, canvas')).toHaveCount(0);
    await expect(action('Export page')).toHaveCount(0);
    await action('Reopen report').click();
    await expect(viewer).toContainText('MATH.101.A');
    expect(downloads).toBe(0);
    expect(f.errors).toEqual([]);
});

for (const [field, options, template, command] of [
    ['student_id', { curriculum: 'selected' }, 'Selected student curriculum', 'Open curriculum · row 1'],
    ['pursuit_id', { curriculum: 'selected' }, 'Selected student curriculum', 'Open curriculum · row 1'],
    ['application_id', { applications: true, casework: true }, 'Admissions follow-up', 'Open application · row 1'],
    ['account_id', { historical: true }, 'Student balances at a cutoff', 'Open current account · row 1'],
]) test('a custom ' + field + ' label cannot act as a record reference', async ({ page }) => {
    const f = await fixture(page, { ...options, mappedIdentity: field });
    await page.getByRole('button', { name: template, exact: true }).click();
    const studio = page.locator('dialog.report-studio');
    await studio.getByLabel('Report name', { exact: true }).fill('Fictional labelled reference');
    if (options.historical) {
        await studio.getByLabel('Recorded activity through (UTC, inclusive second)', { exact: true }).fill('2026-08-02T10:00:00');
    }
    await studio.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(studio.getByRole('table', { name: 'Relational report results' })).toContainText(id(89));
    await expect(studio.getByText(command, { exact: true })).toHaveCount(0);
    if (field === 'student_id' || field === 'application_id') {
        await expect(studio.getByText('Check directory privacy', { exact: true })).toHaveCount(0);
    }
    expect(f.errors).toEqual([]);
});
