"use strict";
const test = require("node:test"),
    assert = require("node:assert/strict");
const { messages, workflows } = require("./support/workflows.cjs");
const { node: element, walk } = require("./support/elements.cjs");
const documentId = "00000000000000000000000003";
const deliveryId = "00000000000000000000000004";
const recovery = messages("workflow-recovery-labels");
async function fixture({
    saved = false,
    interrupted = false,
    reviewGate = null,
    deliveryGate = null,
    prepareGate = null,
    previewGate = null,
    contextGate = null,
    contextFailure = null,
    contextReply = null,
    reviewReply = null,
    documentReply = null,
    deniedAt = null,
    malformedAt = null,
    deliveryHolds = [],
} = {}) {
    const window = {},
        sent = [];
    workflows(window, ["workspace-transcripts"]);
    const node = (...args) => {
        const e = element(...args);
        let retired = false;
        Object.defineProperty(e, "isConnected", {
            get: () => !retired && body !== undefined && walk(body).includes(e),
            set: connected => { retired = !connected; },
        });
        Object.defineProperty(e, "childElementCount", {
            get: () => e.children.length,
        });
        return e;
    };
    let body,
        pending,
        prep = 0,
        delivery = 0,
        fulfilled = false, contextReads = 0;
    const privacy = [], opened = [];
    const snapshot = {
        presentation: { code: 'classic-letter', label: 'Classic · Letter', paper: 'letter', revision: 'a'.repeat(64) },
        student: { name: "Fictional Student", institutional_id: "EXAMPLE" },
        program: { code: "BA", title: "Fictional Arts" },
        issuer: { name: "Fictional University" },
        credits: [],
        totals: { attempted_milli: 0, completed_milli: 0, gpa_milli: null },
    };
    const metadata = {
        id: documentId,
        request_id: "request",
        created_at: "2026-08-10",
        prepared_version: 1,
    };
    const close = () => {
        if (body) for (const e of walk(body)) e.isConnected = false;
    };
    const ui = window.createWorkspaceTranscripts({
        node,
        preparationRecoveryHelp: "This review expires after 20 minutes.",
        checkSavedPreparation: "Check saved preparation",
        savedPreparationUnavailable: "The saved transcript could not be verified.",
        deliveryRecoveryHelp: "This review expires after 20 minutes.",
        checkSavedDelivery: "Check saved delivery",
        savedDeliveryUnavailable: "The saved delivery could not be verified.",
        preparationReceiptLabels: { find: 'Find saved preparation' },
        deliveryReceiptLabels: {
            find: 'Find saved delivery', reference: 'Delivery reference', help: 'Keep this reference.',
        },
        privacyLabels: { unavailable: 'Privacy status is unavailable. Verify with the registrar.' },
        studentPrivacy: {
            active: body => body.isConnected && !body.privacyInvalidated,
            bind: (body, student) => { privacy.push({ body, student }); return true; },
            unavailable: () => {},
            invalidate: body => { body.privacyInvalidated = true; },
        },
        openDrawer: (title, label, options) => {
            opened.push({ title, options });
            close();
            body = node("div");
            return body;
        },
        can: () => true,
        badge: (text) => node("span", {}, text),
        table: (headers, rows) => node("table", {}, rows),
        recordSummary: (rows) => node("dl", {}, rows),
        refreshDirectory: async () => {},
        requestHtml: async (path, data) => {
            sent.push({ path, method: 'POST', data });
            if (previewGate) await previewGate;
            return '<p>Fictional private layout preview</p>';
        },
        task: (run) => {
            pending = Promise.resolve().then(run);
            return pending;
        },
        buildForm: async (fields, values) => {
            const form = node("form");
            form.elements = {};
            for (const [name] of fields) {
                const field = node("input", {
                    name,
                    value: values[name] ?? "",
                });
                form.elements[name] = field;
                form.append(field);
            }
            return form;
        },
        formData: (form) => ({
            evidence: form.elements.evidence.value,
            delivered_at: new Date(
                form.elements.delivered_at.value,
            ).toISOString(),
        }),
        request: async (path, method, data) => {
            if (path === "/sis/transcript-policy/") return { revision: 0, checks: [] };
            sent.push({ path, method, data });
            if (contextReads > 1 && malformedAt && path.endsWith(`/${malformedAt}/`)) return null;
            const sourceRequest = /\/portal\/api\/transcripts\/([^/]+)\//.exec(path)?.[1];
            if (sourceRequest) {
                contextReads++;
                if (sourceRequest === 'request' && contextReads > 1 && contextGate) {
                    await contextGate;
                    if (contextFailure) throw Object.assign(new Error('Fictional denied context'), { status: contextFailure });
                }
                return { id: sourceRequest, student_id: sourceRequest === 'request'
                    ? '00000000000000000000000001' : '00000000000000000000000002',
                    status: 'pending', delivery: 'pickup', ...(typeof contextReply === 'function' ? contextReply(contextReads) : contextReply) };
            }
            if (deniedAt && path.endsWith(`/${deniedAt}/`)) throw Object.assign(new Error('Fictional denied action'), { status: 403 });
            if (path.endsWith("/fulfillment/"))
                return {
                    request_id: /\/sis\/transcript-requests\/([^/]+)\//.exec(path)?.[1],
                    status: fulfilled
                        ? "fulfilled"
                        : saved
                          ? "ready"
                          : "pending",
                    version: saved ? 1 : 0,
                    document: saved ? metadata : null,
                };
            if (path.endsWith("/review/")) {
                if (reviewGate) await reviewGate;
                return {
                    request_id: "request", student_id: "00000000000000000000000001",
                    snapshot, release_policy: { revision: 0, checks: [] },
                    layout: snapshot.presentation, layouts: [snapshot.presentation],
                    operation_id: documentId,
                    revision: "revision",
                    review_token: "opaque-preparation-proof",
                    delivery: "pickup", ...reviewReply,
                };
            }
            if (path.endsWith("/prepare/")) {
                if (prepareGate) await prepareGate;
                if (interrupted && ++prep === 1)
                    throw Error("Fictional interrupted preparation");
                saved = true;
                return metadata;
            }
            if (path.endsWith("/delivery-review/")) {
                if (deliveryGate) await deliveryGate;
                return {
                    operation_id: deliveryId,
                    review_token: "opaque-delivery-proof",
                    delivery: { ...data, request_id: "request", document_id: documentId,
                        hold_release: data.hold_release_reason ?? null },
                    release_policy: { revision: 0, checks: [] }, release_holds: deliveryHolds,
                };
            }
            if (path.endsWith("/deliver/")) {
                if (interrupted && ++delivery === 1)
                    throw Error("Fictional interrupted delivery");
                fulfilled = true;
                return { request_id: "request", document_id: documentId, operation_id: data.operation_id,
                    status: "fulfilled", delivered_at: data.delivered_at };
            }
            if (path.includes("/documents/"))
                return {
                    ...metadata,
                    request_id: "request",
                    snapshot,
                    is_latest: true,
                    academic_changed: false,
                    academic_check: 'verified',
                    delivery: null, ...documentReply,
                };
            return { id: "request", student_id: "00000000000000000000000001", status: "pending", delivery: "pickup" };
        },
    });
    await ui.record("request");
    const find = (text) =>
        walk(body).find((e) => e.tag === "button" && e.textContent === text);
    const click = async (text) => {
        const e = find(text);
        assert.ok(e, text);
        await (e.events.click ?? e.attributes.onclick)({ currentTarget: e });
    };
    const submit = async () => {
        walk(body)
            .find((e) => e.tag === "form")
            .events.submit({ preventDefault() {} });
        await pending;
    };
    return {
        get body() {
            return body;
        },
        sent,
        privacy,
        opened,
        openRequest: id => ui.record(id),
        find,
        click,
        submit,
        close,
        field: (name) => walk(body).find((e) => e.name === name),
    };
}
test("preparation requires explicit release review and keeps its exact proof for an interrupted retry", async () => {
    const f = await fixture({ interrupted: true });
    await f.click("Review preparation");
    assert.equal(f.find("Prepare transcript").disabled, true);
    assert.match(f.body.textContent, /20 minutes/);
    const check = walk(f.body).find(
        (e) => e.id === "transcript-release-reviewed",
    );
    check.checked = true;
    check.events.change();
    assert.equal(f.find("Prepare transcript").disabled, false);
    assert.equal(
        f.sent.some((r) => r.path.endsWith("/prepare/")),
        false,
    );
    await f.click("Prepare transcript");
    await f.click(recovery.retry);
    const commands = f.sent.filter((r) => r.path.endsWith("/prepare/"));
    assert.deepEqual(commands[0].data, commands[1].data);
    assert.equal(commands[0].data.review_token, "opaque-preparation-proof");
});
test("delivery has a distinct review, preserves local fields on revision and repeats only the accepted inputs", async () => {
    const f = await fixture({ saved: true, interrupted: true });
    await f.click("Review transcript");
    await f.click("Record delivery");
    f.field("delivered_at").value = "2026-08-10T12:30";
    f.field("evidence").value = "<img> Fictional private evidence";
    await f.submit();
    assert.match(f.body.textContent, /<img> Fictional private evidence/);
    assert.equal(
        walk(f.body).some((e) => e.tag === "img"),
        false,
    );
    assert.equal(
        f.sent.some((r) => r.path.endsWith("/deliver/")),
        false,
    );
    await f.click("Change details");
    assert.equal(f.field("delivered_at").value, "2026-08-10T12:30");
    assert.equal(f.field("evidence").value, "<img> Fictional private evidence");
    await f.submit();
    await f.click("Confirm delivery");
    await f.click(recovery.retry);
    const commands = f.sent.filter((r) => r.path.endsWith("/deliver/"));
    assert.deepEqual(commands[0].data, commands[1].data);
    assert.equal(commands[0].data.review_token, "opaque-delivery-proof");
    assert.equal(
        f.sent.some((r) => r.path === "/sis/ui/operation-id/"),
        false,
    );
});
test("refreshing preparation requires another explicit release acknowledgement", async () => {
    const f = await fixture();
    await f.click("Review preparation");
    const check = walk(f.body).find(
        (e) => e.id === "transcript-release-reviewed",
    );
    check.checked = true;
    check.events.change();
    await f.click("Refresh review");
    assert.equal(f.find("Prepare transcript").disabled, true);
    assert.equal(
        walk(f.body).find((e) => e.id === "transcript-release-reviewed")
            .checked,
        false,
    );
    assert.equal(
        f.sent.some((r) => r.path.endsWith("/prepare/")),
        false,
    );
});
test("dismissed preparation and delivery reviews ignore delayed responses", async () => {
    let resolve;
    const gate = new Promise((r) => {
        resolve = r;
    });
    const f = await fixture({ reviewGate: gate });
    const pending = f.click("Review preparation");
    await Promise.resolve();
    f.close();
    resolve();
    await pending;
    assert.equal(f.find("Prepare transcript"), undefined);
    let finish;
    const deliveryGate = new Promise((r) => {
        finish = r;
    });
    const d = await fixture({ saved: true, deliveryGate });
    await d.click("Review transcript");
    await d.click("Record delivery");
    d.field("delivered_at").value = "2026-08-10T12:30";
    d.field("evidence").value = "Fictional evidence";
    const loading = d.submit();
    await Promise.resolve();
    d.close();
    finish();
    await loading;
    assert.equal(d.find("Confirm delivery"), undefined);
    assert.equal(
        d.sent.some((r) => r.path.endsWith("/deliver/")),
        false,
    );
});
test("a preparation accepted after its screen closes does not reopen private academic content", async () => {
    let finish;
    const gate = new Promise((r) => {
        finish = r;
    });
    const f = await fixture({ prepareGate: gate });
    await f.click("Review preparation");
    const check = walk(f.body).find(
        (e) => e.id === "transcript-release-reviewed",
    );
    check.checked = true;
    check.events.change();
    const saving = f.click("Prepare transcript");
    await Promise.resolve();
    f.close();
    finish();
    await saving;
    assert.equal(
        f.sent.some((r) => r.path.includes("/documents/")),
        false,
    );
});
test('layout preview is explicit, sandboxed and does not prepare or deliver a document', async () => {
    const f = await fixture();
    await f.click('Review preparation');
    assert.equal(walk(f.body).some(e => e.tag === 'iframe'), false);
    await f.click('Preview layout');
    const frame = walk(f.body).find(e => e.tag === 'iframe');
    assert.equal(frame.attributes.sandbox, '');
    assert.match(frame.attributes.title, /Classic/);
    assert.equal(frame.attributes.srcdoc, '<p>Fictional private layout preview</p>');
    assert.equal(f.sent.some(r => r.path.endsWith('/prepare/') || r.path.endsWith('/deliver/')), false);
    assert.equal(f.sent.find(r => r.path.endsWith('/preview/')).data.layout_code, 'classic-letter');
});
test('closing a preparation discards a delayed private layout preview', async () => {
    let finish;
    const gate = new Promise(resolve => { finish = resolve; });
    const f = await fixture({ previewGate: gate });
    await f.click('Review preparation');
    const loading = f.click('Preview layout');
    await Promise.resolve();
    f.close();
    finish();
    await loading;
    assert.equal(walk(f.body).some(e => e.tag === 'iframe'), false);
});

test('every transcript processing screen resolves its own current student before mounting privacy', async () => {
    const f = await fixture({ saved: true });
    await f.click('Review transcript');
    await f.click('Record delivery');
    f.field('delivered_at').value = '2026-08-10T12:30';
    f.field('evidence').value = 'Fictional approved pickup reference';
    await f.submit();
    assert.equal(f.find('Confirm delivery').textContent, 'Confirm delivery');
    assert.deepEqual(f.opened.map(row => row.title), [
        'Transcript request', 'Prepared transcript', 'Record transcript delivery', 'Review transcript delivery',
    ]);
    assert.ok(f.opened.every(row => row.options.pendingPrivacy === true));
    assert.equal(f.privacy.length, 4);
    assert.ok(f.privacy.every(row => row.student === '00000000000000000000000001'));
    assert.equal(f.sent.filter(row => row.path === '/portal/api/transcripts/request/').length, 4);
    assert.equal(f.sent.some(row => row.path.endsWith('/deliver/')), false);
});

for (const contextReply of [{ id: 'different-request' }, { student_id: '<script>wrong student</script>' }, { student_id: null }]) {
    test(`invalid transcript routing ${JSON.stringify(contextReply)} cannot display a student's privacy or enable processing`, async () => {
        const f = await fixture({ contextReply });
        assert.match(f.body.textContent, /Privacy status is unavailable/);
        assert.equal(f.privacy.length, 0);
        assert.equal(f.find('Review preparation'), undefined);
        assert.equal(f.sent.length, 1);
        assert.equal(f.body.privacyInvalidated, true);
    });
}

for (const reviewReply of [{ request_id: 'different-request' }, { student_id: '00000000000000000000000002' }]) {
    test(`mismatched preparation ${JSON.stringify(reviewReply)} removes the privacy context and review controls`, async () => {
        const f = await fixture({ reviewReply });
        await assert.rejects(f.click('Review preparation'), /Privacy status is unavailable/);
        assert.equal(f.body.privacyInvalidated, true);
        assert.equal(f.find('Prepare transcript'), undefined);
        assert.doesNotMatch(f.body.textContent, /Fictional Student/);
        assert.equal(f.sent.some(row => row.path.endsWith('/prepare/')), false);
    });
}

for (const documentReply of [{ request_id: 'different-request' }, { id: 'different-document' }]) {
    test(`mismatched document ${JSON.stringify(documentReply)} cannot display another record or its privacy context`, async () => {
        const f = await fixture({ saved: true, documentReply });
        await assert.rejects(f.click('Review transcript'), /Privacy status is unavailable/);
        assert.equal(f.body.privacyInvalidated, true);
        assert.equal(f.find('Record delivery'), undefined);
        assert.equal(f.find('Download protected PDF'), undefined);
        assert.doesNotMatch(f.body.textContent, /Fictional Student/);
    });
}

for (const contextFailure of [null, 403]) {
    test(`a delayed ${contextFailure || 'successful'} request context cannot restore a closed or replaced privacy scope`, async () => {
        let release;
        const contextGate = new Promise(resolve => { release = resolve; });
        const f = await fixture({ contextGate, contextFailure });
        const pending = f.click('Review preparation');
        await Promise.resolve();
        f.close();
        await f.openRequest('other-request');
        const replacement = f.body;
        assert.equal(f.privacy.at(-1).student, '00000000000000000000000002');
        release();
        await pending;
        assert.equal(f.body, replacement);
        assert.equal(f.privacy.at(-1).student, '00000000000000000000000002');
        assert.equal(f.sent.some(row => row.path.endsWith('/review/')), false);
        assert.doesNotMatch(f.body.textContent, /unavailable/);
    });
}

test('an access denial invalidates pending preview work even while the old drawer body remains connected', async () => {
    let release;
    const previewGate = new Promise(resolve => { release = resolve; });
    const f = await fixture({ previewGate, deniedAt: 'prepare' });
    await f.click('Review preparation');
    const check = walk(f.body).find(e => e.id === 'transcript-release-reviewed');
    check.checked = true; check.events.change();
    const preview = f.click('Preview layout');
    await Promise.resolve();
    await f.click('Prepare transcript');
    assert.equal(f.body.isConnected, true);
    assert.equal(f.body.privacyInvalidated, true);
    release();
    await preview;
    assert.equal(walk(f.body).some(e => e.tag === 'iframe'), false);
    assert.doesNotMatch(f.body.textContent, /Fictional Student/);
    assert.match(f.body.textContent, /Privacy status is unavailable/);
});

for (const changedAt of [3, 4]) {
    test(`delivery context movement at read ${changedAt} cannot relabel retained evidence for another student`, async () => {
        const f = await fixture({ saved: true, contextReply: count => count === changedAt
            ? { student_id: '00000000000000000000000002' } : {} });
        await f.click('Review transcript');
        await f.click('Record delivery');
        if (changedAt === 4) {
            f.field('delivered_at').value = '2026-08-10T12:30';
            f.field('evidence').value = 'Fictional evidence for the original student';
            await f.submit();
        }
        assert.equal(f.find('Confirm delivery'), undefined);
        assert.equal(f.find('Review delivery'), undefined);
        assert.equal(f.body.privacyInvalidated, true);
        assert.ok(f.privacy.every(row => row.student === '00000000000000000000000001'));
        assert.equal(f.sent.some(row => row.path.endsWith('/deliver/')), false);
    });
}

for (const malformedAt of ['review', `documents/${documentId}`, 'fulfillment', 'delivery-review']) {
    test(`an empty ${malformedAt} response clears the verified context and prevents further processing`, async () => {
        const f = await fixture({ saved: malformedAt !== 'review', malformedAt });
        let action;
        if (malformedAt === 'review') action = () => f.click('Review preparation');
        else if (malformedAt === 'delivery-review') {
            await f.click('Review transcript');
            await f.click('Record delivery');
            f.field('delivered_at').value = '2026-08-10T12:30';
            f.field('evidence').value = 'Fictional evidence';
            action = () => f.submit();
        } else action = () => f.click('Review transcript');
        await assert.rejects(action(), /Privacy status is unavailable/);
        assert.equal(f.body.privacyInvalidated, true);
        assert.match(f.body.textContent, /Privacy status is unavailable/);
        assert.doesNotMatch(f.body.textContent, /Fictional Student/);
        for (const label of ['Prepare transcript', 'Record delivery', 'Confirm delivery', 'Download protected PDF'])
            assert.equal(f.find(label), undefined);
        assert.equal(f.sent.some(row => row.path.endsWith('/prepare/') || row.path.endsWith('/deliver/')), false);
    });
}

test("a held preparation shows what holds it and sends a release reason only after one is entered", async () => {
    const f = await fixture({ reviewReply: { release_holds: [
        { rule: "hold", hold_id: "01K00000000000000000000099", code: "LIB", office: "Fictional Library" },
        { rule: "balance", due_minor: 12550, limit_minor: 5000, currency: "USD" },
    ] } });
    await f.click("Review preparation");
    assert.match(f.body.textContent, /This official transcript is on hold/);
    assert.match(f.body.textContent, /Student hold LIB · Fictional Library/);
    assert.match(f.body.textContent, /Balance due/);
    const check = walk(f.body).find((e) => e.id === "transcript-release-reviewed");
    check.checked = true;
    check.events.change();
    assert.equal(f.find("Prepare transcript").disabled, true);
    const reason = walk(f.body).find((e) => e.id === "transcript-preparation-hold-release");
    assert.equal(reason.attributes["aria-describedby"], "transcript-preparation-hold-release-help");
    reason.value = "  Fictional approval from the registrar.  ";
    reason.events.input();
    assert.equal(f.find("Prepare transcript").disabled, false);
    await f.click("Prepare transcript");
    const command = f.sent.find((r) => r.path.endsWith("/prepare/"));
    assert.equal(command.data.hold_release_reason, "Fictional approval from the registrar.");
});
test("an unheld preparation sends no release reason", async () => {
    const f = await fixture({ reviewReply: { release_holds: [] } });
    await f.click("Review preparation");
    assert.equal(walk(f.body).some((e) => e.id === "transcript-preparation-hold-release"), false);
    const check = walk(f.body).find((e) => e.id === "transcript-release-reviewed");
    check.checked = true;
    check.events.change();
    await f.click("Prepare transcript");
    assert.equal(Object.hasOwn(f.sent.find((r) => r.path.endsWith("/prepare/")).data, "hold_release_reason"), false);
});
test("a hold found at delivery review asks for a reason and repeats it in the confirmed delivery", async () => {
    const f = await fixture({ saved: true, deliveryHolds: [
        { rule: "hold", hold_id: "01K00000000000000000000099", code: "LIB", office: null },
    ] });
    await f.click("Review transcript");
    await f.click("Record delivery");
    f.field("delivered_at").value = "2026-08-10T12:30";
    f.field("evidence").value = "Fictional pickup evidence";
    await f.submit();
    assert.match(f.body.textContent, /This official transcript is on hold/);
    assert.equal(f.field("evidence").value, "Fictional pickup evidence");
    assert.equal(f.find("Review delivery").disabled, true);
    const reason = walk(f.body).find((e) => e.id === "transcript-delivery-hold-release");
    reason.value = "Fictional approval for pickup.";
    reason.events.input();
    assert.equal(f.find("Review delivery").disabled, false);
    await f.submit();
    assert.match(f.body.textContent, /Released despite the hold/);
    assert.match(f.body.textContent, /Fictional approval for pickup\./);
    await f.click("Confirm delivery");
    const reviews = f.sent.filter((r) => r.path.endsWith("/delivery-review/"));
    assert.equal(Object.hasOwn(reviews[0].data, "hold_release_reason"), false);
    assert.equal(reviews[1].data.hold_release_reason, "Fictional approval for pickup.");
    const command = f.sent.find((r) => r.path.endsWith("/deliver/"));
    assert.equal(command.data.hold_release_reason, "Fictional approval for pickup.");
});
