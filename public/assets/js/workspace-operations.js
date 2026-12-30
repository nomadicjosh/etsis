/* Staff operations share the workspace transport, controls and permission checks.
 * The factory receives scoped helpers; private records are never exported or stored. */
window.createWorkspaceOperations = function (ui) {
    "use strict";
    const {
        node,
        request,
        task,
        can,
        table,
        badge,
        money,
        moneyInput,
        recordSummary,
        actionMenu,
        disposeActionMenus,
        buildForm,
        formData,
        openDrawer,
        notify,
        openRecord,
        createRecord,
    } = ui;
    const smsSettings = window.createWorkspaceSmsSettings?.(ui);
    let instructorPanel = null;
    const sectionInstructors = () => instructorPanel ??= window.createSectionInstructors({
        node, request, openDrawer, labels: ui.instructorLabels,
    });
    const button = (label, callback, style = "btn-outline-primary") =>
        node(
            "button",
            {
                type: "button",
                class: `btn ${style}`,
                onclick: (event) => task(callback, event.currentTarget),
            },
            label,
        );
    const fields = {
        institutions: [
            ["code", "Institution code"],
            ["name", "Institution name"],
        ],
        external: [
            ["institution_id", "Sending institution", "lookup", "institutions"],
            ["code", "External course code"],
            ["title", "External course title"],
        ],
        equivalencies: [
            ["institution_id", "Sending institution", "lookup", "institutions"],
            ["external_course_id", "External course", "lookup", "external"],
            ["course_id", "Equivalent course", "lookup", "courses"],
            ["starts_on", "Effective from", "date"],
            ["ends_on", "Effective through", "date", "", false],
            [
                "minimum_grade_rank",
                "Minimum accepted grade rank (0–10000)",
                "number",
            ],
            ["credits_milli", "Credits awarded", "credits"],
            ["awarded_grade", "Institutional grade code"],
        ],
        billing: [
            ["term_id", "Term", "lookup", "terms"],
            ["program_id", "Program (optional)", "lookup", "programs", false],
            ["name", "Rule name"],
            ["kind", "Type", "choice", ["fee"]],
            ["pricing_basis", "How to charge", "choice", [
                { value: "term", label: "Once per billing term" },
                { value: "registered_credit", label: "Per registered credit" },
            ]],
            ["amount_minor", "Amount", "money"],
            ["currency", "Currency", "currency"],
            ["reason", "Reason for billing rule", "textarea"],
        ],
        ledger: [
            ["code", "Ledger account code"],
            ["title", "Account title"],
            ["currency", "Currency", "currency"],
            ["kind", ui.gatewayLabels?.kind, "choice", ["asset", "liability", "equity", "income", "expense"].map((value) =>
                ({ value, label: ui.gatewayLabels?.[value] }))],
        ],
    };
    const definition = (
        title,
        permission,
        endpoint,
        action,
        columns,
        description,
    ) => ({
        title,
        permission,
        endpoint,
        action,
        columns,
        description,
        icon: "journal-check",
    });
    const datasets = {
        sharedreports: definition(
            "Shared reports",
            "sis:reporting:run",
            "",
            "",
            [["Report", "name"]],
            "Reports you own or that have been explicitly shared with your account.",
        ),
        grades: definition(
            "Grade definitions",
            "sis:catalog:manage",
            "",
            "Manage grading scale",
            [
                ["Grade", "code"],
                ["Grade points", "points_milli"],
            ],
            "Set up the global grade scale and use explicit program overrides where grading policies differ.",
        ),
        teaching: definition(
            "My teaching",
            "",
            "",
            "",
            [
                ["Section", "code"],
                ["Seats", "capacity"],
            ],
            "Your assigned sections, rosters, assignments, attendance and final grades.",
        ),
        billing: definition(
            "Term billing",
            "sis:finance:post",
            "/sis/billing-rules/",
            "Define a billing rule",
            [["Rule", "name"], ["Term", "term_code"], ["Program", "program_label"],
                ["Type", "kind"], ["Amount", "billing_amount"], ["Status", "status"]],
            "Find fees by name, term, program, currency or status. Open a rule to review or retire it; earlier charges remain unchanged.",
        ),
        ledger: definition(
            "Chart of accounts",
            "sis:finance:ledger",
            "/sis/ledger-accounts/",
            "Add a ledger account",
            [
                ["Account", "title"],
                ["Code", "code"],
                ["Currency", "currency"],
            ],
            "Accounts used by balanced general-ledger journals.",
        ),
        institutions: definition(
            "Transfer institutions",
            "sis:transfer:manage",
            "/sis/external-institutions/",
            "Add an institution",
            [
                ["Institution", "name"],
                ["Code", "code"],
            ],
            "Connect sending institutions, external courses and effective transfer equivalencies.",
        ),
        external: definition(
            "External courses",
            "sis:transfer:manage",
            "/sis/external-courses/",
            "Add an external course",
            [
                ["Course", "title"],
                ["Code", "code"],
            ],
            "Courses offered by your sending institutions.",
        ),
        equivalencies: definition(
            "Transfer equivalencies",
            "sis:transfer:manage",
            "/sis/transfer-equivalencies/",
            "Define an equivalency",
            [
                ["Equivalency", "short_id"],
                ["Effective", "starts_on"],
                ["Credits", "credits_milli"],
            ],
            "Award approved credit using the effective dates and grade rank defined here.",
        ),
    };
    for (const [key, value] of Object.entries(fields))
        datasets[key].fields = value;

    function section(title, ...children) {
        return node(
            "section",
            { class: "record-section", "aria-label": title },
            node("h3", {}, title),
            ...children,
        );
    }
    function scrollTable(headers, rows, caption) {
        return node(
            "div",
            {
                class: "table-responsive",
                tabindex: "0",
                role: "region",
                "aria-label": caption,
            },
            table(headers, rows, caption),
        );
    }
    async function flow(
        title,
        descriptors,
        path,
        transform,
        done,
        preset = {},
        explanation = "",
        formOptions = {},
    ) {
        const { backLabel = "Back to record", studentId, ...buildOptions } = formOptions;
        const body = openDrawer(title, "CAMPUS OPERATIONS", studentId ? { studentId } : {});
        const controls = studentId ? window.createPrivateDecisionControls({
            node, task, root: body, status: node("p", { role: "status", tabindex: "-1" }),
            onDenied: () => ui.invalidate(body, { retiredTitle: title }),
        }) : null;
        if (done) body.append(button(backLabel, done, "btn-link mb-3"));
        if (explanation)
            body.append(node("p", { class: "form-text" }, explanation));
        const form = await buildForm(descriptors, preset, buildOptions);
        if (!body.isConnected) return form;
        const save = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            title,
        );
        form.append(save);
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!form.isConnected || !form.reportValidity()) return;
                const data = transform
                    ? await transform(formData(form, descriptors))
                    : formData(form, descriptors);
                if (!form.isConnected) return;
                const send = () => request(path, "POST", data);
                const result = controls ? await controls.guard(send) : await send();
                if (!form.isConnected || (controls && !window.privateWorkflowActive(body))) return;
                await ui.refreshDirectory();
                if (!form.isConnected) return;
                form.reset();
                notify(
                    result?.status === "already_recorded"
                        ? "Already recorded. The original details and later changes are preserved."
                        : "Saved. The connected record has been updated.",
                );
                if (done) await done();
            }, save);
        });
        body.append(form);
        return form;
    }
    async function paged(
        container,
        context,
        id,
        render,
        empty = "There are no records here yet.",
        endpoint = null,
        studentView = null,
    ) {
        let after = "", busy = false;
        const items = [];
        const content = node("div");
        const more = button(studentView?.labels.enrollments_more || "Load more", load, "btn-outline-secondary mt-3");
        more.hidden = true;
        const status = node('p', { role: 'alert', class: 'form-text' });
        if (studentView) container.append(status);
        container.append(content, more);
        const current = () => !studentView || studentView.active() && container.isConnected;
        async function load() {
            if (busy || !current()) return;
            busy = true;
            let page;
            try {
                page = await request(endpoint || `/sis/ui/context/${context}/${id}/`, 'POST', { after });
            } catch (error) {
                if (!studentView) throw error;
                if (!current()) return;
                if ([401, 403, 404].includes(error.status)) return studentView.denied();
                status.textContent = studentView.labels.enrollments_failed;
                more.textContent = studentView.labels.enrollments_retry;
                more.hidden = false;
                return;
            } finally {
                busy = false;
            }
            if (!current()) return;
            if (studentView) {
                if (!Array.isArray(page?.items) || page.items.length > 50
                    || page.items.some(item => !item?.id || !item.section_id || item.student_id !== undefined && item.student_id !== id)
                    || page.next_after != null && (page.next_after !== page.items.at(-1)?.id || page.next_after === after)
                    || new Set([...items, ...page.items].map(item => item.id)).size !== items.length + page.items.length) {
                    return studentView.denied();
                }
                more.textContent = studentView.labels.enrollments_more;
                status.textContent = '';
            }
            items.push(...page.items);
            after = page.next_after;
            content.replaceChildren(
                items.length
                    ? render(items, page)
                    : node("p", { class: "muted-text" }, empty),
            );
            more.hidden = !after;
        }
        await load();
    }
    async function registration(body, row, studentView = null) {
        const back = () => openRecord("students", row);
        const actions = section("Registration");
        body.append(actions);
        const recordAction = (label, run) => {
            const control = button(label, () => {
                if (window.privateWorkflowActive(body) && actions.contains(control) && (!studentView || studentView.active())) {
                    return run();
                }
            });
            return control;
        };
        if (row.active !== false && row.active !== 0)
            actions.append(
                recordAction("Register for a section", () =>
                    ui.batchRegistration().single(row.id, back),
                ),
                recordAction("Plan registration", () => ui.batchRegistration().plan(row.id, back, row)),
            );
        if (can('sis:registration:waitlist') && can('sis:student:read') && can('sis:registration:manage'))
            actions.append(recordAction(ui.waitlistLabels.staff_find_change, () => ui.waitlists().recover(row.id, back, false)));
        if (ui.graduate && (can('sis:registration:graduate-advisor-approve') || can('sis:registration:graduate-override')))
            actions.append(recordAction(ui.graduateLabels.open_approvals, () => ui.graduate().choose(row.id, null, back)));
        const changeLabels = JSON.parse(document.getElementById('registration-change-labels')?.textContent || '{}');
        if (changeLabels.staff_change_find) actions.append(recordAction(changeLabels.staff_change_find, () => ui.batchRegistration().findSectionChange(row.id, back)));
        if (changeLabels.staff_registration_find) actions.append(recordAction(changeLabels.staff_registration_find,
            () => ui.batchRegistration().findSingle(row.id, back)));
        if (changeLabels.staff_schedule_find) actions.append(recordAction(changeLabels.staff_schedule_find,
            () => ui.batchRegistration().findSchedule(row.id, back)));
        if (changeLabels.staff_drop_find) actions.append(recordAction(changeLabels.staff_drop_find, () => ui.courseDrops().findReceipt(row.id, back)));
        actions.append(recordAction("Drop selected courses", () => ui.courseDrops().plan(row.id, back)));
        const dropPlanLabels = JSON.parse(document.getElementById('registration-drop-labels')?.textContent || '{}');
        if (dropPlanLabels.staff_saved_find) actions.append(recordAction(dropPlanLabels.staff_saved_find,
            () => ui.courseDrops().recoverPlan(row.id, back)));
        await paged(actions, "enrollments", row.id, (rows) =>
            scrollTable(
                ["Course / section", "Status", "Action"],
                rows.map((item) => [
                    `${item.course_code} · ${item.section_code}${item.basis === 'audit' ? ` · ${ui.auditingLabels.auditor}` : ''}`,
                    badge(item.status),
                    ["A", "N"].includes(item.status)
                        ? node("div", { class: "d-flex flex-wrap gap-2" },
                              item.basis === 'audit' ? null :
                                  recordAction("Change section", () => ui.batchRegistration().changeSection(row.id, item.section_id, item.id, back)),
                              recordAction("Drop / withdraw", () => ui.courseDrops().review(row.id, item.section_id, item.id, back)),
                              ...(item.basis !== 'audit' && can('sis:student:read') && (item.id || item.enrollment_id) ? [
                                  recordAction(ui.ceuLabels?.earned_title || 'Earned CEUs',
                                      () => window.createEarnedCeus({ node, request, task, openDrawer, invalidate: ui.invalidate, labels: ui.ceuLabels })
                                          .open(row.id, item.section_id, item.enrollment_id || item.id, back)),
                              ] : []),
                          )
                        : "—",
                ]),
                "Student registrations",
            ),
            undefined,
            null,
            studentView,
        );

    }

    async function roster(body, row, sectionName) {
        return ui.teaching().section(body, row, sectionName);
    }
    const accountViews = new WeakMap();
    function accountControls(root) {
        if (!accountViews.has(root)) accountViews.set(root, window.createPrivateDecisionControls({ node, task, root,
            status: node("p", { role: "status", tabindex: "-1", "aria-live": "polite" }),
            onDenied: () => { root.removeAttribute('data-private-confirmation-pending'); ui.invalidate?.(root, { retiredTitle: ui.billingLabels.account_denied }); },
        }));
        return accountViews.get(root);
    }
    async function openAccount(id, back, backLabel = "Back to finance task", observed = null, expected = {}) {
        const body = openDrawer("Student account", "FINANCE OFFICE");
        body.append(button(backLabel, back, "btn-link"));
        await account(body, { id, ...expected }, current => openAccount(id, back, backLabel, current, expected), observed);
    }
    async function account(body, row, reopen = null, observed = null) {
        const matchesAccount = value => value?.id === row.id
            && (!row.student_id || row.student_id === value.student_id)
            && (!row.term_id || row.term_id === value.term_id);
        const data = await accountControls(body).guard(async () => {
            const value = observed ?? await request(`/sis/accounts/${row.id}/`);
            if (!matchesAccount(value)) throw Object.assign(new Error(accountControls(body).labels.denied), { status: 403 });
            return value;
        });
        if (!window.privateWorkflowActive(body)) return;
        if (data.student_id && can("sis:student:read")) ui.setStudentPrivacy(body, data.student_id);
        const back = reopen || (current => openRecord("accounts", row, {}, current));
        body.append(
            section(
                "Account statement",
                node("p", { class: "fs-4" }, `Balance: ${money(data.balance_minor, data.currency)}`),
                node("p", {}, `Institutional ID: ${data.institutional_id}`),
            ),
        );
        if (can('sis:history:verify') && can('sis:audit:read') && can('sis:finance:read') && can('sis:student:read'))
            body.append(button('Check account history', () => ui.historyChecks().open('account', row.id, back, { studentId: data.student_id })));
        body.append(button(ui.paymentActivityLabels.title, () => ui.paymentActivity().open("account", row.id, back, data.student_id)));
        const aidScope = { account_id: row.id, student_id: data.student_id, term_id: data.term_id, currency: data.currency };
        if (can('sis:aid:costs:read') && can('sis:finance:read') && can('sis:student:read'))
            body.append(button(ui.costLabels.title, () => ui.attendanceBudgets().list(row.id, back, null, false, null, aidScope)));
        if (can('sis:aid:read') && can('sis:finance:read') && can('sis:student:read')) {
            body.append(button(ui.aidLabels.title, () => ui.institutionalAid().list(row.id, back, null, aidScope)));
        }
        const paymentMethods = [
            ["cash", "Cash"],
            ["check", "Check"],
            ["card", "Card"],
            ["bank_transfer", "Bank transfer"],
            ["wire_transfer", "Wire transfer"],
            ["money_order", "Money order"],
            ["paypal", "PayPal"],
            ["loan", "Loan"],
            ["grant", "Grant"],
            ["scholarship", "Scholarship"],
            ["other", "Other"],
        ].map(([value, label]) => ({ value, label }));
        function receiptText(details) {
            if (!details) return "Payment method and receipt reference were not recorded.";
            if (details.method === "balance_forward") return "Credit balance brought forward from another system. No money was received.";
            const label = paymentMethods.find((option) => option.value === details.method)?.label || "Not recorded";
            return `Payment method: ${label} · Receipt reference: ${details.reference || "Not recorded"}`;
        }
        async function reviewEntry(item = null, action = item ? "amount" : "posting") {
            const correcting = item !== null,
                receiptOnly = action === "receipt",
                reversing = action === "reversal",
                crediting = action === "credit",
                refunding = action === "refund";
            const copy = {
                posting: {
                    title: "Post transaction",
                    reason: "Reason for transaction",
                    review: "Review transaction",
                    region: "Reviewed transaction",
                    confirm: "Confirm transaction",
                    path: "",
                    introduction:
                        "A payment reduces the amount owed. Refunds require available credit. Review the amount and resulting balance before recording the transaction.",
                    explanation:
                        "This records institutional account activity only. It does not collect a payment or send a refund. Review expires in 20 minutes. Confirm only after checking the actual transaction.",
                },
                amount: {
                    title: "Correct a recorded amount",
                    reason: "Reason for amount correction",
                    review: "Review amount correction",
                    region: "Reviewed amount correction",
                    confirm: "Confirm amount correction",
                    path: `${item?.operation_id}/correction/`,
                    introduction:
                        "Correct a staff-recorded amount in its original billing account and currency. The transaction type stays the same.",
                    explanation:
                        "The original entry remains as reversed and links to its replacement. This corrects the account record only; no payment or refund is sent. Review expires in 20 minutes.",
                },
                receipt: {
                    title: "Correct receipt details",
                    reason: "Reason for receipt correction",
                    review: "Review receipt correction",
                    region: "Reviewed receipt correction",
                    confirm: "Confirm receipt correction",
                    path: `${item?.operation_id}/receipt/`,
                    introduction:
                        "Correct the optional payment method or receipt reference. The original receipt and any amount replacements share these details. Leave both blank to clear them with a recorded reason.",
                    explanation:
                        "This changes receipt information only. Earlier values remain in the restricted history. No money moves and the account balance stays the same. Review expires in 20 minutes.",
                },
                refund: {
                    title: "Refund a payment",
                    reason: "Reason for payment refund",
                    review: "Review payment refund",
                    region: "Reviewed payment refund",
                    confirm: "Confirm payment refund",
                    path: `${item?.operation_id}/refund/`,
                    introduction:
                        "Record one issued refund against this payment and any additional selected payments. Each share must fit its payment allowance, and the total must fit the account credit. Enter the outgoing refund method/reference if known.",
                    explanation:
                        "This records one issued refund and its reviewed payment allocations. It does not send money or verify bank settlement. Earlier unlinked refunds stay unallocated. Review expires in 20 minutes.",
                },
                credit: {
                    title: "Credit a charge",
                    reason: "Reason for charge credit",
                    review: "Review charge credit",
                    region: "Reviewed charge credit",
                    confirm: "Confirm charge credit",
                    path: `${item?.operation_id}/credit/`,
                    introduction:
                        "Reduce or waive this specific charge. Enter the amount to credit, up to its remaining amount. The original charge and enrollment stay in history.",
                    explanation:
                        "This creates a linked account credit. It does not send a refund. Reversing the charge later also reverses its remaining linked credits. Review expires in 20 minutes.",
                },
                reversal: {
                    title: "Reverse a recorded entry",
                    reason: "Reason for reversal",
                    review: "Review entry reversal",
                    region: "Reviewed entry reversal",
                    confirm: "Confirm entry reversal",
                    path: `${item?.operation_id}/reverse/`,
                    introduction:
                        "Reverse this posting in its original billing account. Review the amount, resulting balance and reason. The original entry stays in history.",
                    explanation:
                        "This reverses the account record only. No bank payment, gateway refund or academic registration is changed. Review expires in 20 minutes.",
                },
            }[action];
            if (action === "amount" && item?.type === "refund") {
                copy.title = "Correct a refund";
                copy.reason = "Reason for refund correction";
                copy.review = "Review refund correction";
                copy.region = "Reviewed refund correction";
                copy.confirm = "Confirm refund correction";
                copy.introduction =
                    "Correct the refund amount or its payment allocations together. The original decision remains in history. This does not send money.";
            }
            const entryBody = openDrawer(copy.title, "STUDENT ACCOUNT", { studentId: data.student_id });
            const recovery = accountControls(entryBody);
            const returnButton = button("Back to account statement", () => { if (!recovery.pending) return back(); }, "btn-link");
            const descriptors = [
                ...(!correcting ? [["type", "Transaction type", "choice", ["charge", "payment", "refund"]]] : []),
                ...(!receiptOnly && !reversing
                    ? [
                          [
                              "amount_minor",
                              `${refunding ? "Amount to refund" : crediting ? "Amount to credit" : correcting ? "Corrected amount" : "Amount"} (${data.currency})`,
                              "money",
                          ],
                      ]
                    : []),
                ...(!correcting || receiptOnly || refunding
                    ? [
                          [
                              "payment_method",
                              refunding ? "Refund method" : "Payment method",
                              "choice",
                              paymentMethods,
                              false,
                          ],
                          [
                              "payment_reference",
                              refunding ? "Refund receipt or check reference" : "Receipt or check reference",
                              "text",
                              "",
                              false,
                          ],
                      ]
                    : []),
                ["reason", copy.reason, "textarea"],
            ];
            const loading = node("p", { role: "status" }, "Opening transaction…");
            entryBody.append(returnButton, loading);
            const receipt = receiptOnly
                ? await recovery.guard(() => request(`/sis/accounts/${row.id}/entries/${item.operation_id}/receipt/`, "POST", {}))
                : null;
            if (!window.privateWorkflowActive(entryBody) || !loading.isConnected) return;
            // Opening another drawer while a private read is pending must never render these details there.
            if (receipt && receipt.position !== data.position) {
                entryBody.append(
                    node(
                        "p",
                        { role: "status" },
                        "This account changed. Return to the statement and reopen receipt details.",
                    ),
                );
                loading.remove();
                return;
            }
            const form = await buildForm(
                descriptors,
                receipt
                    ? {
                          payment_method: receipt.payment_details?.method || "",
                          payment_reference: receipt.payment_details?.reference || "",
                      }
                    : {},
            );
            if (!window.privateWorkflowActive(entryBody) || !loading.isConnected) return;
            loading.remove();
            const method = form.elements.namedItem("payment_method");
            if (method) method.options[0].textContent = "Not recorded";
            const reference = form.elements.namedItem("payment_reference");
            if (reference) reference.maxLength = 120;
            const receiptControls = ["payment_method", "payment_reference"]
                .map((key) => form.elements.namedItem(key))
                .filter(Boolean);
            const receiptHint = node(
                "p",
                { class: "form-text", id: `receipt-hint-${row.id}` },
                "Optional receipt information for finance staff only. Do not enter card numbers, bank account numbers or credentials.",
            );
            receiptControls.forEach((control) => control.setAttribute("aria-describedby", receiptHint.id));
            if (receiptControls.length) form.append(receiptHint);
            function toggleReceipt() {
                const available = receiptOnly || form.elements.namedItem("type")?.value !== "charge";
                receiptControls.forEach((control) => {
                    control.disabled = !available;
                    control.closest(".mb-4").hidden = !available;
                });
                receiptHint.hidden = !available;
            }
            form.addEventListener("change", toggleReceipt);
            toggleReceipt();
            const splitEligible = refunding || action === "posting" || (action === "amount" && item?.type === "refund");
            const digits = new Intl.NumberFormat(undefined, {
                style: "currency",
                currency: data.currency,
            }).resolvedOptions().maximumFractionDigits;
            const decimal = (minor) => (minor / 10 ** digits).toFixed(digits);
            const chosen = new Map(
                (item?.refund_allocations || []).map((p) => [p.payment_operation_id, decimal(p.amount_minor)]),
            );
            if (refunding) chosen.set(item.operation_id, "");
            const fixedPayment = refunding ? item.operation_id : null;
            const requiredAllocation = refunding || !!item?.refund_allocations?.length;
            let autoShare = chosen.size === 1,
                paymentPage = 0;
            const allocationToggle = node("input", {
                type: "checkbox",
                class: "form-check-input",
                id: "refund-allocation-toggle",
            });
            allocationToggle.checked = requiredAllocation;
            const allocationControls = node("div");
            const allocationStatus = node("p", { role: "status", class: "form-text", "aria-live": "polite" });
            const selectedPayments = node("div");
            const paymentSearch = node("input", {
                type: "search",
                class: "form-control mb-3",
                id: "refund-payment-search",
                placeholder: "Find a payment reference",
            });
            const paymentChoices = node("div");
            const allocationEditor = node(
                "fieldset",
                { class: "record-section", hidden: true },
                node("legend", { class: "h5" }, "Refund allocations"),
                node(
                    "div",
                    { class: "form-check mb-3" },
                    allocationToggle,
                    node(
                        "label",
                        { for: allocationToggle.id, class: "form-check-label" },
                        "Allocate refund to payments",
                    ),
                ),
                allocationControls,
            );
            allocationControls.append(
                node(
                    "p",
                    { class: "form-text" },
                    "Split one issued refund across up to ten payments. Allocations must equal its total. Earlier unallocated refunds remain unallocated.",
                ),
                selectedPayments,
                allocationStatus,
                node("label", { for: paymentSearch.id, class: "form-label" }, "Find payments"),
                paymentSearch,
                paymentChoices,
            );
            if (splitEligible) form.append(allocationEditor);
            function splitVisible() {
                return (
                    splitEligible &&
                    (refunding || item?.type === "refund" || form.elements.namedItem("type")?.value === "refund")
                );
            }
            function updateAllocationStatus() {
                try {
                    const total = [...chosen.values()].reduce(
                        (sum, value) => sum + moneyInput(value, data.currency),
                        0,
                    );
                    const refund = moneyInput(form.elements.namedItem("amount_minor").value, data.currency);
                    allocationStatus.textContent = `Allocated ${money(total, data.currency)} of ${money(refund, data.currency)}. ${total === refund ? "Ready to review." : "Adjust allocations to match the refund."}`;
                } catch {
                    allocationStatus.textContent = "Enter a positive amount for each selected payment.";
                }
            }
            function renderSelectedPayments() {
                selectedPayments.replaceChildren(
                    ...[...chosen].map(([payment, value]) => {
                        const input = node("input", {
                            type: "number",
                            class: "form-control",
                            id: `allocation-${payment}`,
                            min: String(10 ** -digits),
                            step: String(10 ** -digits),
                            required: true,
                        });
                        input.value = value;
                        input.disabled = !allocationToggle.checked || !splitVisible();
                        input.addEventListener("input", () => {
                            autoShare = false;
                            chosen.set(payment, input.value);
                            updateAllocationStatus();
                        });
                        const source = data.entries.find((e) => e.operation_id === payment);
                        return node(
                            "div",
                            { class: "mb-3" },
                            node(
                                "label",
                                { class: "form-label", for: input.id },
                                `Allocation for payment ${payment.slice(-8)} (${data.currency})`,
                            ),
                            input,
                            node(
                                "p",
                                { class: "form-text" },
                                source?.reversed
                                    ? "Earlier payment selection. Increases require a currently posted payment."
                                    : `Payment remaining: ${money(source?.remaining_refundable_minor || 0, data.currency)}`,
                            ),
                            button(
                                "Remove payment " + payment.slice(-8),
                                () => {
                                    chosen.delete(payment);
                                    autoShare = false;
                                    renderAllocation();
                                    paymentSearch.focus();
                                    form.dispatchEvent(new Event("change"));
                                },
                                "btn-link",
                            ),
                        );
                    }),
                );
                if (fixedPayment) selectedPayments.querySelector("button")?.setAttribute("disabled", "");
                updateAllocationStatus();
            }
            function renderPaymentChoices() {
                const search = paymentSearch.value.trim().toLowerCase();
                const matches = data.entries.filter(
                    (e) =>
                        e.type === "payment" &&
                        !e.reversed &&
                        e.remaining_refundable_minor > 0 &&
                        !chosen.has(e.operation_id) &&
                        e.operation_id.toLowerCase().includes(search),
                );
                if (paymentPage >= matches.length) paymentPage = 0;
                paymentChoices.replaceChildren(
                    ...matches.slice(paymentPage, paymentPage + 20).map((e) => {
                        const control = button(
                            `Add payment ${e.operation_id.slice(-8)} · ${money(e.remaining_refundable_minor, data.currency)} available`,
                            () => {
                                if (chosen.size >= 10) throw new Error("Use up to ten payments per refund.");
                                chosen.set(e.operation_id, "");
                                autoShare = false;
                                renderAllocation();
                                document.getElementById(`allocation-${e.operation_id}`)?.focus();
                                form.dispatchEvent(new Event("change"));
                            },
                            "btn-outline-primary text-start text-wrap mb-2",
                        );
                        return node("div", {}, control);
                    }),
                    node(
                        "p",
                        { class: "form-text" },
                        `${matches.length} available payments · Showing ${matches.length ? paymentPage + 1 : 0}–${Math.min(paymentPage + 20, matches.length)}`,
                    ),
                );
                if (paymentPage > 0)
                    paymentChoices.append(
                        button("Previous payments", () => {
                            paymentPage -= 20;
                            renderPaymentChoices();
                        }),
                    );
                if (paymentPage + 20 < matches.length)
                    paymentChoices.append(
                        button("More payments", () => {
                            paymentPage += 20;
                            renderPaymentChoices();
                        }),
                    );
            }
            function renderAllocation() {
                allocationEditor.hidden = !splitVisible();
                allocationToggle.disabled = requiredAllocation;
                allocationControls.hidden = !allocationToggle.checked;
                renderSelectedPayments();
                renderPaymentChoices();
            }
            paymentSearch.addEventListener("input", () => {
                paymentPage = 0;
                renderPaymentChoices();
            });
            allocationToggle.addEventListener("change", renderAllocation);
            form.elements.namedItem("type")?.addEventListener("change", renderAllocation);
            form.elements.namedItem("amount_minor")?.addEventListener("input", (event) => {
                if (autoShare && chosen.size === 1) {
                    const payment = chosen.keys().next().value;
                    chosen.set(payment, event.target.value);
                    renderSelectedPayments();
                } else updateAllocationStatus();
            });
            renderAllocation();
            function values() {
                const result = formData(form, descriptors);
                if (splitVisible() && allocationToggle.checked) {
                    if (!chosen.size) throw new Error("Select at least one payment for the refund allocation.");
                    result.refund_allocations = [...chosen]
                        .map(([payment, value]) => ({
                            payment_operation_id: payment,
                            amount_minor: moneyInput(value, data.currency),
                        }))
                        .sort((a, b) => a.payment_operation_id.localeCompare(b.payment_operation_id));
                    if (
                        result.refund_allocations.some((p) => p.amount_minor <= 0) ||
                        result.refund_allocations.reduce((sum, p) => sum + p.amount_minor, 0) !== result.amount_minor
                    )
                        throw new Error("Payment allocations must equal the full refund amount.");
                }
                if (result.type === "charge") {
                    delete result.payment_method;
                    delete result.payment_reference;
                }
                return result;
            }
            form.dataset.currency = data.currency;
            form.dispatchEvent(new Event("change"));
            const submit = node("button", { type: "submit", class: "btn btn-primary" }, copy.review);
            const preview = node("section", {
                class: "record-section",
                "aria-label": copy.region,
                hidden: true,
            });
            let reviewed = null,
                confirming = false,
                refreshing = false,
                confirmationButton = null,
                revision = 0;
            let frozen = null;
            function lock(locked) {
                if (locked && !frozen) frozen = [...form.querySelectorAll("input, textarea, select, button")].map(control => [control, control.disabled]);
                if (locked) frozen.forEach(([control]) => { control.disabled = true; });
                else if (frozen) {
                    frozen.forEach(([control, disabled]) => { control.disabled = disabled; }); frozen = null;
                    toggleReceipt(); renderAllocation();
                }
            }
            async function currentAccount() {
                const current = await request(`/sis/accounts/${row.id}/`);
                if (!matchesAccount(current) || current.student_id !== data.student_id
                    || current.term_id !== data.term_id || current.currency !== data.currency)
                    throw Object.assign(new Error(recovery.labels.denied), { status: 403 });
                return current;
            }
            const clear = () => {
                if (confirming) return;
                revision++;
                reviewed = null;
                preview.hidden = true;
                preview.replaceChildren();
            };
            form.addEventListener("input", clear);
            form.addEventListener("change", clear);
            const base = `/sis/accounts/${row.id}/entries/${copy.path}`;
            recovery.protect(undefined, { navigation: true });
            form.append(submit);
            form.addEventListener("submit", (event) => {
                event.preventDefault();
                task(async () => {
                    if (!window.privateWorkflowActive(entryBody) || confirming || refreshing || !form.reportValidity()) return;
                    clear();
                    const entered = values(),
                        signature = JSON.stringify(entered),
                        epoch = revision;
                    const result = await recovery.guard(() => request(`${base}review/`, "POST", {
                        ...entered,
                        currency: data.currency,
                        position: data.position,
                    }));
                    if (!window.privateWorkflowActive(entryBody) || !form.isConnected || epoch !== revision || signature !== JSON.stringify(values())) return;
                    const allocations = entered.refund_allocations ?? (refunding
                        ? [{ payment_operation_id: item.operation_id, amount_minor: entered.amount_minor }]
                        : null);
                    const reviewedAllocations = result?.refund_allocations;
                    const allocationMatches = allocations === null || (
                        Array.isArray(reviewedAllocations) && reviewedAllocations.length === allocations.length
                        && (action === "amount" ? result.corrected_minor : result.amount_minor) === entered.amount_minor
                        && allocations.every(allocation => reviewedAllocations.some(reviewed =>
                            reviewed?.payment_operation_id === allocation.payment_operation_id
                            && reviewed?.amount_minor === allocation.amount_minor))
                    );
                    if (!/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(result?.operation_id)
                        || typeof result.review_token !== "string" || !result.review_token
                        || result.currency !== data.currency || result.balance_minor !== data.balance_minor
                        || !Number.isSafeInteger(result.resulting_balance_minor) || !allocationMatches) {
                        throw new Error(ui.billingLabels.entry_unverified);
                    }
                    reviewed = result;
                    preview.hidden = false;
                    preview.replaceChildren(
                        ...[
                            node("h3", { class: "h5" }, "Review before confirming"),
                            node(
                                "p",
                                {},
                                receiptOnly
                                    ? `${result.type}: ${money(result.amount_minor, result.currency)} · Amount unchanged`
                                    : refunding
                                      ? `Refund: ${money(result.amount_minor, result.currency)}`
                                      : crediting
                                        ? `Charge credit: ${money(-result.amount_minor, result.currency)}`
                                        : reversing
                                          ? `Reverse ${result.type}: ${money(result.amount_minor, result.currency)}`
                                          : correcting
                                            ? `${result.type}: ${money(result.original_minor, result.currency)} → ${money(result.corrected_minor, result.currency)}`
                                            : `${result.type}: ${money(result.amount_minor, result.currency)}`,
                            ),
                            node(
                                "p",
                                {},
                                `Account balance: ${money(result.balance_minor, result.currency)} → ${money(result.resulting_balance_minor, result.currency)}`,
                            ),
                            result.refund_allocations?.length
                                ? node(
                                      "div",
                                      { "aria-label": "Reviewed refund allocations" },
                                      ...result.refund_allocations.map((p) =>
                                          node(
                                              "p",
                                              { class: "text-break" },
                                              `Payment ${p.payment_operation_id.slice(-8)}: ${money(p.amount_minor, result.currency)}`,
                                              ...(result.allocation_receipts || [])
                                                  .filter((r) => r.payment_operation_id === p.payment_operation_id)
                                                  .map((r) =>
                                                      node(
                                                          "span",
                                                          { class: "d-block form-text" },
                                                          receiptText(r.payment_details),
                                                      ),
                                                  ),
                                          ),
                                      ),
                                  )
                                : null,
                            refunding
                                ? node(
                                      "p",
                                      {},
                                      `Payment: ${money(result.payment_minor, result.currency)} · Linked refunds: ${money(result.linked_refund_minor, result.currency)} · Payment remaining: ${money(result.remaining_payment_minor, result.currency)}`,
                                  )
                                : null,
                            refunding && result.unlinked_refund_minor > 0
                                ? node(
                                      "p",
                                      { class: "alert alert-info" },
                                      `${money(result.unlinked_refund_minor, result.currency)} in recorded refunds has no payment link. Those sources are unknown; the account-credit limit still applies.`,
                                  )
                                : null,
                            reversing && result.type === "payment" && result.linked_refund_count > 0
                                ? node(
                                      "p",
                                      { class: "fw-semibold" },
                                      `${result.linked_refund_count} linked refunds totaling ${money(result.linked_refund_minor, result.currency)} remain recorded. This reversal changes the payment received.`,
                                  )
                                : null,
                            crediting
                                ? node(
                                      "p",
                                      {},
                                      `Original charge: ${money(result.charge_minor, result.currency)} · Previously credited: ${money(result.credited_minor, result.currency)} · Charge remaining: ${money(result.remaining_charge_minor, result.currency)}`,
                                  )
                                : null,
                            result.reversed_credit_count > 0
                                ? node(
                                      "p",
                                      { class: "fw-semibold" },
                                      `Also reverses ${result.reversed_credit_count} linked charge credits totaling ${money(result.reversed_credit_minor, result.currency)}.`,
                                  )
                                : null,
                            result.type === "refund"
                                ? node(
                                      "p",
                                      { class: "fw-semibold" },
                                      `Available credit: ${money(result.available_credit_minor, result.currency)} → ${money(result.remaining_credit_minor, result.currency)}`,
                                  )
                                : null,
                            receiptOnly
                                ? node(
                                      "p",
                                      { class: "text-break" },
                                      `Previous: ${receiptText(result.previous_payment_details)}`,
                                  )
                                : null,
                            ["charge", "charge_credit"].includes(result.type)
                                ? null
                                : node("p", { class: "text-break" }, receiptText(result.payment_details)),
                            node("p", { class: "text-break", style: "white-space: pre-wrap" }, result.reason),
                            node("p", { class: "form-text" }, copy.explanation),
                        ].filter(Boolean),
                    );
                    const accepted = reviewed;
                    const [purpose, status] = {
                        posting: ["finance.account-posting", "posted"],
                        refund: ["finance.payment-refund", "posted"],
                        amount: ["finance.account-correction", "corrected"],
                        receipt: ["finance.payment-details", "receipt_corrected"],
                        credit: ["finance.charge-credit", "credited"],
                        reversal: ["finance.account-reversal", "reversed"],
                    }[action];
                    let receipt = null;
                    const L = ui.billingLabels;
                    async function resolve(check) {
                        if (!receipt) {
                            const payload = { review_token: accepted.review_token };
                            const saved = check
                                ? await request(`/sis/accounts/${row.id}/entries/decision-receipt/`, "POST", {
                                    ...payload, purpose, ...(item ? { source_operation_id: item.operation_id } : {}),
                                })
                                : await request(`${base}commit/`, "POST", payload);
                            if (!window.privateWorkflowActive(entryBody)) return null;
                            if (saved?.status !== status || saved.operation_id !== accepted.operation_id
                                || saved.balance_minor !== accepted.resulting_balance_minor
                                || saved.position !== data.position + 1
                                || (crediting || action === "amount") && saved.source_operation_id !== item.operation_id
                                || receiptOnly && saved.entry_operation_id !== item.operation_id) {
                                throw new Error(L.entry_unverified);
                            }
                            receipt = saved;
                        }
                        try {
                            const latest = await currentAccount();
                            if (!Number.isSafeInteger(latest.position) || latest.position < receipt.position
                                || latest.position === receipt.position && latest.balance_minor !== receipt.balance_minor) {
                                throw new Error(L.entry_unverified);
                            }
                            return latest;
                        } catch (error) {
                            if (![401, 403, 404].includes(error.status)) error.status = 503;
                            throw error;
                        }
                    }
                    confirmationButton = recovery.mount(preview, {
                        readRecovery: () => receipt ? { label: L.entry_reload, message: L.entry_saved } : null,
                        checkSaved: {
                            label: L.entry_check, failed: L.entry_unverified,
                            available: () => !receipt, read: () => resolve(true),
                        },
                        label: copy.confirm, revise: [returnButton, refresh],
                        beforeConfirm: () => !refreshing,
                        commit: () => recovery.guard(async () => {
                            confirming = true; lock(true);
                            entryBody.setAttribute('data-private-confirmation-pending', '');
                            try {
                                return await resolve(false);
                            } catch (error) {
                                if ([400, 401, 403, 404, 409, 410, 422].includes(error.status)) {
                                    confirming = false; entryBody.removeAttribute('data-private-confirmation-pending');
                                    if (window.privateWorkflowActive(entryBody) && form.isConnected) lock(false);
                                }
                                throw error;
                            }
                        }),
                        saved: async current => {
                            confirming = false; entryBody.removeAttribute('data-private-confirmation-pending');
                            if (window.privateWorkflowActive(entryBody) && form.isConnected) await back(current);
                        },
                    });
                }, submit);
            });
            const refresh = button("Refresh account balance", async () => {
                if (confirming || refreshing) return;
                refreshing = true; revision++;
                const paused = [submit, confirmationButton].filter(Boolean).map(control => [control, control.disabled]);
                paused.forEach(([control]) => { control.disabled = true; });
                try {
                    const latest = await recovery.guard(currentAccount);
                    if (!window.privateWorkflowActive(entryBody) || !form.isConnected) return;
                    clear();
                    data.position = latest.position;
                    data.balance_minor = latest.balance_minor;
                    data.entries = latest.entries;
                    renderAllocation();
                    preview.hidden = false;
                    preview.replaceChildren(
                        node(
                            "p",
                            { role: "status" },
                            `Current balance: ${money(latest.balance_minor, latest.currency)}. Review ${correcting ? "the correction" : "the transaction"} again.`,
                        ),
                    );
                } finally {
                    refreshing = false;
                    if (window.privateWorkflowActive(entryBody)) paused.forEach(([control, disabled]) => { control.disabled = disabled; });
                }
            });
            entryBody.append(
                node(
                    "p",
                    {},
                    correcting
                        ? `${data.institutional_id} · ${item.type.replaceAll("_", " ")} · ${money(item.minor, item.currency)} · ${item.operation_id.slice(-8)}`
                        : `${data.institutional_id} · ${data.currency}`,
                ),
                node("p", { class: "form-text" }, copy.introduction),
                refresh,
                form,
                preview,
            );
        }
        const actions = section("Transactions");
        body.append(actions);
        async function entryHistory(operation, after = 0, through = null, stack = []) {
            const historyBody = openDrawer("Entry history", "PRIVATE FINANCE HISTORY", { studentId: data.student_id });
            const panel = node("div", {}, node("p", { role: "status" }, "Loading entry history…"));
            historyBody.append(
                button("Back to account statement", back, "btn-link"),
                button("Refresh entry history", () => entryHistory(operation)),
                panel,
            );
            const controls = accountControls(historyBody);
            const result = await controls.guard(async () => {
                const history = await request(`/sis/accounts/${row.id}/entries/${operation}/history/`, "POST", {
                    after,
                    ...(through === null ? {} : { through_position: through }),
                });
                if (history?.account_id !== row.id || history.operation_id !== operation || history.after !== after
                    || history.entry?.operation_id !== operation || !Number.isSafeInteger(history.through_position)
                    || history.through_position < 1 || (through !== null && history.through_position !== through)) {
                    throw Object.assign(new Error(controls.labels.denied), { status: 403 });
                }
                return history;
            });
            if (!window.privateWorkflowActive(historyBody) || !panel.isConnected) return;
            const current = result.entry;
            panel.replaceChildren(
                ...[
                    node(
                        "p",
                        { class: "fw-semibold" },
                        `${data.institutional_id} · ${current.type} · ${money(current.minor, current.currency)}`,
                    ),
                    node(
                        "p",
                        {},
                        `Selected entry: ${operation.slice(-8)} · ${current.reversed ? "Reversed" : "Posted"}`,
                    ),
                    node(
                        "p",
                        { class: "form-text" },
                        "This history reflects the activity captured when opened. Refresh to include later changes. Names use current account display names; earlier attribution is labeled separately. Times use your browser’s time zone.",
                    ),
                    result.earlier_details_unknown
                        ? node(
                              "p",
                              { class: "alert alert-info" },
                              "Some earlier details were not recorded. Missing reasons, action times and attribution remain unknown.",
                          )
                        : null,
                ].filter(Boolean),
            );
            const timeline = node("section", { "aria-label": "Entry activity" });
            const dates = new Intl.DateTimeFormat(undefined, { dateStyle: "medium", timeStyle: "long" });
            const timestamp = (value) => {
                const date = new Date(value);
                return node("time", { datetime: value }, Number.isFinite(date.getTime()) ? dates.format(date) : value);
            };
            result.items.forEach((item) =>
                timeline.append(
                    node(
                        "article",
                        { class: "record-section" },
                        node(
                            "h3",
                            { class: "h5" },
                            {
                                posted: "Entry posted",
                                corrected: "Amount corrected",
                                reversed: "Entry reversed",
                                receipt_corrected: "Receipt details corrected",
                                credited: "Charge credited",
                            }[item.action],
                        ),
                        node(
                            "p",
                            {},
                            item.action === "corrected"
                                ? `${item.type}: ${money(item.previous_minor, item.currency)} → ${money(item.amount_minor, item.currency)}`
                                : `${item.type.replaceAll("_", " ")}: ${money(item.type === "charge_credit" ? -item.amount_minor : item.amount_minor, item.currency)}`,
                        ),
                        node(
                            "p",
                            { class: "form-text" },
                            item.action === "credited"
                                ? `Credit for charge ${item.source_operation_id.slice(-8)} · Reference: ${item.operation_id.slice(-8)}`
                                : item.action === "corrected"
                                  ? `Reference: ${item.source_operation_id.slice(-8)} → ${item.operation_id.slice(-8)}`
                                  : `Reference: ${item.operation_id.slice(-8)}`,
                        ),
                        item.balance_forward
                            ? node("p", { class: "form-text" }, `Brought forward from ${item.balance_forward_source} · Row ${item.balance_forward_record} · Balance as of ${item.balance_forward_as_of}`)
                            : ['charge', 'charge_credit'].includes(item.type)
                              ? node("p", { class: "form-text" }, item.charge_source_label || "Detailed charge source not recorded")
                              : null,
                        item.registration_price
                            ? node("p", { class: "form-text" }, `${item.registration_price.name} · ${item.registration_price.credits_milli / 1000} credits × ${money(item.registration_price.rate_minor, item.currency)} per credit · Rounded once per registration`)
                            : null,
                        item.refund_allocations?.length
                            ? node(
                                  "div",
                                  {},
                                  ...item.refund_allocations.map((p) =>
                                      node(
                                          "p",
                                          { class: "form-text mb-0" },
                                          `Refund of payment ${p.payment_operation_id.slice(-8)} · ${money(p.amount_minor, item.currency)}`,
                                      ),
                                  ),
                              )
                            : null,
                        item.action === "receipt_corrected"
                            ? node(
                                  "p",
                                  { class: "text-break" },
                                  `Previous: ${receiptText(item.previous_payment_details)}`,
                              )
                            : null,
                        item.reversed_credit_ids?.length
                            ? node("p", {}, `Also reversed ${item.reversed_credit_ids.length} linked charge credits.`)
                            : null,
                        item.type !== "charge" && Object.hasOwn(item, "payment_details")
                            ? node("p", { class: "text-break" }, receiptText(item.payment_details))
                            : null,
                        node(
                            "p",
                            {},
                            `Recorded by: ${item.recorded_by}`,
                            item.actor_source === "earlier_event"
                                ? " · Earlier event attribution"
                                : item.actor_source === "unknown"
                                  ? " · Attribution unavailable"
                                  : "",
                        ),
                        node("p", {}, "Recorded: ", timestamp(item.recorded_at)),
                        item.effective_at
                            ? node("p", {}, "Action time: ", timestamp(item.effective_at))
                            : node("p", { class: "form-text" }, "Action time was not recorded."),
                        node(
                            "p",
                            { class: "text-break", style: "white-space: pre-wrap" },
                            item.reason || "No reason was recorded.",
                        ),
                    ),
                ),
            );
            panel.append(timeline);
            if (stack.length)
                panel.append(
                    button("Previous entry activity", () =>
                        entryHistory(operation, stack.at(-1), result.through_position, stack.slice(0, -1)),
                    ),
                );
            if (result.next_after !== null)
                panel.append(
                    button("More entry activity", () =>
                        entryHistory(operation, result.next_after, result.through_position, [...stack, after]),
                    ),
                );
        }
        if (can("sis:finance:post") && can("sis:finance:read"))
            actions.append(button("Post a transaction", () => reviewEntry(), "btn-primary"));
        function entryActions(item) {
            const canRead = can("sis:finance:read"), canPost = can("sis:finance:post");
            if (!canRead) return "—";
            const aid = item.aid_package_id && can('sis:aid:read') && can('sis:student:read')
                ? button(ui.aidLabels.view, () => ui.institutionalAid().show(item.aid_package_id, back, ui.aidLabels.back_account, null, aidScope)) : null;
            if (!canPost) return aid || "—";
            const history = button("History", () => entryHistory(item.operation_id));
            history.setAttribute("aria-label", `View ${item.operation_id.slice(-8)} entry history`);
            const secondary = [];
            let primary = aid || history;
            if (!item.reversed && item.can_refund_payment) primary = button("Refund payment", () => reviewEntry(item, "refund"));
            else if (!item.reversed && item.can_credit_charge) primary = button("Credit charge", () => reviewEntry(item, "credit"));
            if (primary !== history) secondary.push(history);
            if (item.can_correct_payment_details) secondary.push(button("Correct receipt details", () => reviewEntry(item, "receipt")));
            // Aid and fee credits are resolved through their originating record, not reversed here.
            if (!item.reversed && !item.aid_package_id && !item.service_fee_id) {
                if (item.can_correct_amount) secondary.push(button(item.type === "refund" ? "Correct refund" : "Correct amount", () => reviewEntry(item)));
                const reverse = button("Reverse entry", () => reviewEntry(item, "reversal"), "btn-outline-danger");
                secondary.push({ divider: true }, reverse);
            }
            const controls = node("div", { class: "entry-actions" }, primary);
            if (secondary.length) controls.append(actionMenu("More", secondary,
                { context: `More actions for entry ${item.operation_id.slice(-8)}`, compact: true }));
            return controls;
        }
        const entries = node("div");
        let offset = 0;
        function renderEntries() {
            disposeActionMenus(entries);
            entries.replaceChildren(
                scrollTable(
                    ["Entry", "Reference", "Amount", "Status", "Actions"],
                    data.entries
                        .slice(offset, offset + 25)
                        .map((item) => [
                            item.type.replaceAll("_", " "),
                            node(
                                "div",
                                {},
                                node("code", { title: item.operation_id }, item.operation_id.slice(-8)),
                                item.balance_forward
                                    ? node("p", { class: "form-text mb-0" }, `Brought forward from ${item.balance_forward_source}`)
                                    : ['charge', 'charge_credit'].includes(item.type)
                                      ? node("p", { class: "form-text mb-0" }, item.charge_source_label || "Detailed charge source not recorded")
                                      : null,
                                item.service_fee_id
                                    ? node("p", { class: "form-text mb-0" }, "Moved from an application or transcript fee")
                                    : null,
                                item.registration_price
                                    ? node("p", { class: "form-text mb-0" }, `${item.registration_price.name} · ${item.registration_price.credits_milli / 1000} credits × ${money(item.registration_price.rate_minor, item.currency)} per credit`)
                                    : null,
                                item.refund_allocations?.length
                                    ? node(
                                          "div",
                                          {},
                                          ...item.refund_allocations.map((p) =>
                                              node(
                                                  "p",
                                                  { class: "form-text mb-0" },
                                                  `Refund of payment ${p.payment_operation_id.slice(-8)} · ${money(p.amount_minor, item.currency)}`,
                                              ),
                                          ),
                                      )
                                    : null,
                                item.type === "payment" && !item.reversed && item.linked_refund_count > 0
                                    ? node(
                                          "p",
                                          { class: "form-text mb-0" },
                                          `Linked refunds ${money(item.linked_refund_minor, item.currency)} · Payment remaining ${money(item.remaining_refundable_minor, item.currency)}`,
                                      )
                                    : null,
                                item.type === "payment" && !item.reversed && item.linked_refund_minor > item.minor
                                    ? node(
                                          "p",
                                          { class: "text-danger mb-0" },
                                          "Linked refunds exceed this corrected payment. Review its history.",
                                      )
                                    : null,
                                item.source_operation_id
                                    ? node(
                                          "p",
                                          { class: "form-text mb-0" },
                                          `Credit for ${item.source_operation_id.slice(-8)}`,
                                      )
                                    : null,
                                item.linked_credit_count > 0
                                    ? node(
                                          "p",
                                          { class: "form-text mb-0" },
                                          `Credited ${money(item.credited_minor, item.currency)} · Remaining ${money(item.remaining_charge_minor, item.currency)}`,
                                      )
                                    : null,
                                item.corrects_operation_id
                                    ? node(
                                          "p",
                                          { class: "form-text mb-0" },
                                          `Corrects ${item.corrects_operation_id.slice(-8)}`,
                                      )
                                    : null,
                                item.corrected_by_operation_id
                                    ? node(
                                          "p",
                                          { class: "form-text mb-0" },
                                          `Corrected by ${item.corrected_by_operation_id.slice(-8)}`,
                                      )
                                    : null,
                            ),
                            money(item.type === "charge_credit" ? -item.minor : item.minor, item.currency),
                            item.reversed
                                ? item.reversed_with_operation_id
                                    ? "Reversed with charge"
                                    : "Reversed"
                                : "Posted",
                            entryActions(item),
                        ]),
                    "Account entries",
                ),
                node(
                    "p",
                    { role: "status" },
                    `${data.entries.length ? offset + 1 : 0}–${Math.min(offset + 25, data.entries.length)} of ${data.entries.length} entries`,
                ),
            );
            if (offset)
                entries.append(
                    button("Previous account entries", () => {
                        offset -= 25;
                        renderEntries();
                    }),
                );
            if (offset + 25 < data.entries.length)
                entries.append(
                    button("Next account entries", () => {
                        offset += 25;
                        renderEntries();
                    }),
                );
        }
        actions.append(entries);
        renderEntries();
    }
    async function journal(body, row, origin = {}) {
        const controls = window.createPrivateDecisionControls({ node, task, root: body,
            status: node("p", { role: "status" }),
            onDenied: () => ui.invalidate(body, { retiredTitle: ui.privacyLabels.record_unavailable }),
        });
        let data;
        try {
            data = await controls.guard(async () => {
                const journal = await request(`/sis/journals/${row.id}/`);
                const source = journal?.accounting?.source;
                if (journal?.id !== row.id || (source?.kind === "service_fee"
                    && (typeof source.fee_id !== "string" || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(source.fee_id)))) {
                    throw Object.assign(new Error(controls.labels.denied), { status: 403 });
                }
                return journal;
            });
        } catch (error) {
            if ([401, 403, 404].includes(error.status)) return;
            throw error;
        }
        if (!data || !body.isConnected) return;
        if (data.accounting?.source?.kind === "processor_settlement") {
            if (can("sis:payments:reconcile")) body.append(button(ui.settlementLabels.view,
                () => ui.settlements().record(data.accounting.source.settlement_id,
                    () => openRecord("journals", row, origin))));
        } else if (data.accounting?.source?.kind === "service_fee") {
            const source = section(ui.ledgerLabels.source, node("p", { class: "form-text" }, ui.ledgerLabels.fee_source_help));
            if (can("sis:fees:manage") && can("sis:person:manage")) source.append(button(ui.ledgerLabels.fee_source,
                () => ui.serviceFees().fromJournal(data,
                    () => openRecord("journals", row, origin), ui.ledgerLabels.back_journal)));
            body.append(source);
        } else if (data.accounting?.source) body.append(section(ui.ledgerLabels.source,
            node("p", { class: "form-text" }, ui.ledgerLabels.source_help),
            button(ui.ledgerLabels.source_account, () => openRecord("accounts", {
                id: data.accounting.source.account_id, currency: data.currency,
            }, { backLabel: ui.ledgerLabels.back_journal, back: () => openRecord("journals", row, origin) }))));
        body.append(
            section(
                "Journal lines",
                badge(data.reversed ? "Reversed" : "Posted"),
                scrollTable(
                    ["Account", "Amount"],
                    data.lines.map((item) => [
                        item.account_code ? `${item.account_code} · ${item.account_title}` : item.account_id,
                        money(item.amount_minor, data.currency),
                    ]),
                    "Journal lines",
                ),
            ),
        );
        if (data.lines.some((item) => item.account_code)) body.append(
            node("p", { class: "form-text" }, ui.ledgerLabels.current_labels));
        if (!data.reversed && !data.accounting?.source)
            body.append(
                button("Reverse journal", () =>
                    flow(
                        "Confirm journal reversal",
                        [["reason", "Reason for journal reversal", "textarea"]],
                        `/sis/journals/${row.id}/reverse/`,
                        (values) => ({ ...values, position: data.position }),
                        () => openRecord("journals", row),
                        {},
                        "Enter why this journal must be reversed. The original journal remains in the financial history.",
                    ),
                ),
            );
    }
    async function createJournal() {
        const body = openDrawer("Post a balanced journal", "GENERAL LEDGER");
        body.append(node("p", { class: "form-text" }, "Enter the journal details, add at least two ledger lines and check that debits and credits balance before posting."));
        const operation = await request("/sis/ui/operation-id/");
        if (!body.isConnected) return;
        const base = [
            ["reference", "Unique journal reference"],
            ["posted_on", "Posting date", "date"],
            ["currency", "Currency", "currency"],
            ["reason", "Reason for journal", "textarea"],
        ];
        const form = await buildForm(base, {}, { layout: "journal" });
        if (!body.isConnected) return;
        const lines = node("div");
        let lineNumber = 0;
        const total = node(
            "p",
            { role: "status", "aria-live": "polite", class: "form-text" },
            "Debits and credits must balance.",
        );
        async function addLine() {
            if (lines.children.length >= 100) return;
            const serial = ++lineNumber;
            const descriptors = [
                [`account_${serial}`, "Ledger account", "lookup", "ledger"],
                [
                    `amount_${serial}`,
                    "Amount (positive debit, negative credit)",
                    "signedmoney",
                ],
            ];
            const controls = await buildForm(descriptors);
            if (!body.isConnected) return;
            const fields = node("div", { class: "record-form-grid" });
            for (const field of [...controls.children]) { field.classList.add("record-form-field"); fields.append(field); }
            const wrapper = node("fieldset", { class: "record-form-section" }, node("legend", {}, `Line ${serial}`));
            wrapper.dataset.serial = serial;
            wrapper.append(
                fields,
                button(
                    `Remove line ${serial}`,
                    async () => {
                        wrapper.remove();
                        balance();
                    },
                    "btn-outline-secondary",
                ),
            );
            lines.append(wrapper);
            form.dispatchEvent(new Event('change'));
        }
        function balance() {
            try {
                const sum = [...lines.querySelectorAll('[name^="amount_"]')].reduce((result, field) =>
                    result + (field.value ? formData(form, [[field.name, "Amount", "signedmoney"]])[field.name] : 0), 0);
                total.textContent = `Journal difference: ${money(sum, form.elements.currency.value)}. ${sum === 0 ? "Balanced." : "Adjust the lines before posting."}`;
            } catch (error) {
                total.textContent = error.message;
            }
        }
        await addLine();
        if (!body.isConnected) return;
        await addLine();
        if (!body.isConnected) return;
        lines.addEventListener("input", balance);
        form.elements.currency.addEventListener("change", balance);
        form.append(lines, button("Add journal line", addLine), total);
        const submit = node(
            "button",
            { type: "submit", class: "btn btn-primary mt-4" },
            "Post balanced journal",
        );
        form.append(submit);
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!form.reportValidity()) return;
                const data = { ...formData(form, base), operation_id: operation.id };
                data.lines = [...lines.children].map((wrapper) => {
                    const serial = wrapper.dataset.serial;
                    return {
                        account_id: form.elements[`account_${serial}`].value,
                        amount_minor: formData(form, [
                            [`amount_${serial}`, "Amount", "signedmoney"],
                        ])[`amount_${serial}`],
                    };
                });
                if (
                    data.lines.length < 2 ||
                    data.lines.reduce(
                        (sum, line) => sum + line.amount_minor,
                        0,
                    ) !== 0
                )
                    throw new Error(
                        "Use at least two lines whose signed amounts total zero.",
                    );
                const saved = await request("/sis/journals/", "POST", data);
                if (!body.isConnected || !form.isConnected) return;
                notify("Balanced journal posted.");
                await ui.refreshDirectory();
                if (!body.isConnected || !form.isConnected) return;
                await openRecord("journals", {
                    id: saved.id,
                    reference: data.reference,
                });
            }, submit);
        });
        body.append(form);
    }
    function billingRuleForm(body, form, fields, id, rule = null) {
        window.mountBillingRuleForm(ui, body, form, fields, id, saved => {
            const result = openDrawer(saved.name, datasets.billing.title);
            showBillingRule(result, { id }, saved);
        }, rule);
    }
    async function billing(body, row) {
        const rule = await accountControls(body).guard(async () => {
            const value = await request(`/sis/billing-rules/${row.id}/`);
            if (value?.id !== row.id) throw Object.assign(new Error(ui.billingLabels.rule_unavailable), { status: 403 });
            return value;
        });
        if (window.privateWorkflowActive(body)) showBillingRule(body, row, rule);
    }
    function showBillingRule(body, row, rule) {
        body.append(
            section(
                rule.name,
                badge(rule.retired ? "Retired" : "Active"),
                node(
                    "p",
                    {},
                    `${rule.kind} · ${rule.amount_decimal === null ? `${rule.amount_minor} minor units` : rule.amount_decimal} ${rule.currency} ${rule.pricing_basis === "registered_credit" ? "per registered credit" : "per billing term"}`,
                ),
                node("p", { class: "form-text" }, rule.pricing_basis === "registered_credit"
                    ? "Each future registration retains its credits and this rate. Each charge rounds to the nearest currency minor unit, with halves rounded up. Existing registrations are unchanged; applicable rates and flat fees are additive."
                    : "Charged once per student billing account. Earlier postings and retired definitions remain in history."),
            ),
        );
        if (rule.retired || !can("sis:finance:post")) return;
        const L = ui.billingLabels;
        body.append(button(L.retire_action, async () => {
            if (!window.privateWorkflowActive(body)) return;
            const editor = openDrawer(L.retire, datasets.billing.title);
            const fields = [["reason", L.retire_reason, "textarea"]];
            const form = await buildForm(fields);
            if (!window.privateWorkflowActive(editor)) return;
            editor.append(button(L.back, () => openRecord("billing", row), "btn-link"),
                node("p", {}, rule.name), node("p", { class: "form-text" }, L.retire_help));
            billingRuleForm(editor, form, fields, row.id, rule);
        }));
    }
    async function billingBatch(presetStudents = [], back = null) {
        if (presetStudents.length > 25) throw new Error("Select no more than 25 students.");
        const chosen = new Map(presetStudents.map(student => [student.id,
            `${student.institutional_id || "ID not assigned"} · ${student.name}`]));
        const descriptors = [
            ["term_id", "Billing term", "lookup", "terms"],
            ["student_id", "Find a student", "lookup", "students", false],
            ["reason", "Reason for billing", "textarea"],
        ];
        const body = openDrawer("Review student bills", "TERM BILLING");
        body.append(node("p", { class: "form-text" },
            "Choose up to 25 students. Review current flat fees, earlier postings and resulting balances before confirming."));
        const recovery = window.createBillingBatchRecovery(ui, body, chosen, billingBatch);
        const privacy = window.createStudentPrivacyChecks(ui, body, recovery.editing);
        if (back) body.append(button("Back to report selection", () => {
            if (recovery.editing()) return back();
        }));
        const form = await buildForm(descriptors);
        if (!body.isConnected) return;
        form.elements.reason.maxLength = 2000;
        const editor = node("fieldset", { class: "record-form-section" }, node("legend", {}, "Billing selection"));
        editor.append(...form.children);
        const selected = node("section", { class: "record-section", "aria-live": "polite",
            "aria-label": "Selected billing students" });
        const reviewArea = node("div");
        let revision = 0;
        const reviewButton = node("button", { type: "submit", class: "btn btn-primary" }, "Review selected bills");
        function invalidate() {
            if (!recovery.editing()) return;
            privacy?.clear();
            recovery.clearStatus();
            revision++;
            reviewArea.replaceChildren();
        }
        function renderSelection() {
            selected.replaceChildren(node("h3", {}, `${chosen.size} selected students`),
                ...[...chosen].map(([id, label]) => node("p", {}, label, " ", privacy?.button(id, label),
                    button(`Remove ${label}`, () => {
                        if (!recovery.editing()) return;
                        chosen.delete(id);
                        invalidate();
                        renderSelection();
                        add.focus();
                    }, "btn-link"))));
        }
        const add = button("Add student to batch", () => {
            if (!recovery.editing()) return;
            const control = form.elements.student_id;
            if (!control.value) return;
            if (!chosen.has(control.value) && chosen.size >= 25) throw new Error("A review supports up to 25 students.");
            chosen.set(control.value, control.selectedOptions[0].textContent);
            invalidate();
            renderSelection();
        });
        editor.append(add, selected);
        form.append(editor, reviewButton);
        form.addEventListener("input", event => {
            if (event.target.name === "reason") invalidate();
        });
        form.elements.term_id.addEventListener("change", invalidate);
        form.addEventListener("submit", event => {
            event.preventDefault();
            task(async () => {
                if (!recovery.editing() || !form.reportValidity()) return;
                if (!chosen.size) throw new Error("Add at least one student before reviewing.");
                invalidate();
                const epoch = revision, term = form.elements.term_id.value;
                let response;
                try {
                    response = await request("/sis/billing-batches/review/", "POST", {
                        term_id: term, reason: form.elements.reason.value,
                        students: [...chosen.keys()].map(student_id => ({ student_id })),
                    });
                } catch (error) {
                    if (!recovery.editing()) return;
                    if ([401, 403].includes(error.status)) return recovery.retire();
                    if (epoch === revision) throw error;
                    return;
                }
                if (!recovery.editing() || epoch !== revision) return;
                if (!recovery.validReview(response, term)) return recovery.retire();
                showReview(response);
            }, reviewButton);
        });
        function showReview(review) {
            reviewArea.replaceChildren();
            const panel = section("Proposed charges",
                node("p", { class: "fw-semibold" }, `Billing term: ${review.term.code}`),
                node("p", {}, "Only new fees shown here will be posted. Earlier charges and reversals remain intact."));
            const status = node("p", { role: "status", class: review.blocked ? "alert alert-warning" : "alert alert-info" },
                review.blocked ? `${review.blocked} student records need attention before this group can be billed.`
                    : review.new_charges ? `${review.new_charges} new charge${review.new_charges === 1 ? " is" : "s are"} ready for review.`
                        : "There are no new charges to post. No confirmation is needed.");
            panel.append(status, ...review.totals.map(total => node("p", { class: "fw-semibold" },
                `New charges: ${money(total.minor, total.currency)}`)));
            const definitions = new Map(review.rules.map(rule => [rule.id, rule]));
            const page = node("div");
            let offset = 0;
            function renderPage() {
                const rows = review.students.slice(offset, offset + 10).map(row => {
                    const details = node("details", {}, node("summary", {},
                        `${row.new_charges} new · ${row.already_posted} posted · ${row.previously_reversed} reversed`));
                    details.append(node("ul", {}, ...row.items.map(item => {
                        const rule = definitions.get(item.rule_id);
                        const label = item.status === "registration" ? "Applies when a future registration is accepted; not charged by this review" : item.status === "new" ? "New charge" : item.status === "posted"
                            ? "Already posted" : "Previously reversed; not reapplied";
                        return node("li", {}, `${rule.name} · ${money(rule.minor, rule.currency)}${rule.basis === "registered_credit" ? " per credit" : ""} · ${label}`);
                    })));
                    if (row.problems.length) details.append(...row.problems.map(problem => node("p", { class: "text-danger" }, problem)));
                    return [node("div", {}, node("strong", {}, row.name), node("div", { class: "small" }, row.institutional_id)),
                        row.program_label, row.problems.length ? "Review required" : row.currency ? money(row.charge_minor, row.currency) : "No new fees",
                        row.account_id ? money(row.balance_before_minor, row.currency) : "No account yet",
                        row.balance_after_minor === null ? "Review required" : row.currency
                            ? money(row.balance_after_minor, row.currency) : "No applicable fees", details];
                });
                page.replaceChildren(scrollTable(["Student", "Program", "New charges", "Current balance", "After billing", "Fee details"], rows,
                    "Reviewed student charges"), node("p", { role: "status" },
                    `Showing ${offset + 1}–${Math.min(offset + 10, review.students.length)} of ${review.students.length} students.`));
                const previous = button("Previous students", () => { offset -= 10; renderPage(); });
                const next = button("Next students", () => { offset += 10; renderPage(); });
                previous.disabled = offset === 0;
                next.disabled = offset + 10 >= review.students.length;
                page.prepend(node("nav", { class: "inline-actions mb-3", "aria-label": "Reviewed billing students" }, previous, next));
            }
            renderPage();
            panel.append(page, node("p", { class: "form-text" },
                "This review is valid for 20 minutes. Changing the selection or reason clears it. Changed fees, programs or account activity require a fresh review."));
            if (!review.blocked && review.new_charges > 0) {
                recovery.mount(panel, review, editor, reviewButton, invalidate, privacy);
            }
            reviewArea.append(panel);
            status.tabIndex = -1;
            status.focus();
        }
        renderSelection();
        body.append(form, privacy?.panel, reviewArea);
    }
    async function campaignRecipients(row, draft, back, presetRecipients = [], origin = null) {
        if (presetRecipients.length > 500) throw new Error("Choose no more than 500 recipients.");
        const body = openDrawer("Choose recipients", "COMMUNICATIONS");
        if (origin?.back) body.append(button(origin.backLabel, origin.back, "btn-link mb-3"));
        const selected = new Map(presetRecipients.map(person => [person.user_id, person]));
        let generation = 0, after = null, query = "", selectedPage = 0, timer;
        const search = node("input", { type: "search", class: "form-control", id: "campaign-recipient-search",
            maxlength: 80, autocomplete: "off", placeholder: "Name or institutional ID" });
        const find = node("button", { type: "submit", class: "btn btn-outline-primary" }, "Find recipients");
        const searchForm = node("form", {}, node("label", { for: search.id, class: "form-label" },
            "Find people"), node("div", { class: "input-group" }, search, find));
        const status = node("p", { role: "status", class: "form-text" }, "Search to find people. No directory is loaded until you search.");
        const results = node("fieldset", {}, node("legend", { class: "h6" }, "Search results"));
        const choices = node("div");
        results.append(choices);
        const more = button("More matching people", () => load(true));
        more.hidden = true;
        const selection = node("section", { "aria-label": "Selected recipients" });
        const review = node("section", { hidden: true, "aria-label": "Message and recipient review" });
        const label = person => [person.given_name, person.family_name].filter(Boolean).join(" ")
            + (person.institutional_id ? ` · ${person.institutional_id}` : ` · Person …${person.id.slice(-6)}`);
        const picker = node("section", {}, button("Back to message", back, "btn-link mb-3"),
            node("p", { class: "form-text" }, draft.channel === 'sms' ? ui.notificationLabels.sms_audience_help
                : "Select up to 500 people with enabled linked accounts. Review the saved message and complete recipient list before queueing. Queueing does not send mail."),
            searchForm, status, results, more, selection);
        const reviewButton = button("Review message and recipients", async () => {
            const serial = ++generation;
            const reviewed = await request(`/sis/campaigns/${row.id}/recipient-review/`, "POST", {
                version: Number(draft.version), recipients: [...selected.keys()].map(user_id => ({ user_id })),
            });
            if (!body.isConnected || serial !== generation) return;
            let page = 0;
            const heading = node("h2", { class: "h4", tabindex: "-1" }, "Review before queueing");
            const people = node("div");
            const draw = () => {
                people.replaceChildren(node("p", { role: "status" },
                    `Recipients ${page * 20 + 1}–${Math.min((page + 1) * 20, reviewed.recipients.length)} of ${reviewed.recipients.length}`),
                    node("ul", {}, ...reviewed.recipients.slice(page * 20, (page + 1) * 20)
                        .map(person => node("li", { class: "private-text" }, label(person)))));
                if (page) people.append(button("Previous reviewed recipients", () => { page--; draw(); }));
                if ((page + 1) * 20 < reviewed.recipients.length)
                    people.append(button("Next reviewed recipients", () => { page++; draw(); }));
            };
            review.replaceChildren(heading, node("h3", { class: "h5 private-text" }, reviewed.subject),
                node("p", { class: "message-preview" }, reviewed.delivery_text || reviewed.body), people,
                node("p", { class: "form-text" }, "Confirming queues this exact draft revision. Current linked accounts and delivery addresses are checked again. Sending remains a separate action."),
                button("Back to recipient selection", () => {
                    generation++; review.hidden = true; picker.hidden = false; reviewButton.focus();
                }), button("Confirm recipient queue", async () => {
                    await request(`/sis/campaigns/${row.id}/queue/`, "POST", {
                        version: reviewed.version, recipients: reviewed.recipients.map(person => ({ user_id: person.user_id })),
                        ...(reviewed.sms_review ? { sms_review: reviewed.sms_review } : {}),
                    });
                    if (!body.isConnected) return;
                    notify(ui.notificationLabels?.recipients_queued || "Recipients queued. No messages have been sent.",
                        { tone: 'info' });
                    await ui.refreshDirectory();
                    await back();
                }, "btn-primary"));
            draw(); picker.hidden = true; review.hidden = false; heading.focus();
        }, "btn-primary");
        function renderSelection() {
            const people = [...selected.values()];
            selectedPage = Math.min(selectedPage, Math.max(0, Math.ceil(people.length / 20) - 1));
            selection.replaceChildren(node("h2", { class: "h5", "aria-live": "polite" }, `${people.length} selected recipients`),
                ...people.slice(selectedPage * 20, (selectedPage + 1) * 20).map(person =>
                    node("div", { class: "d-flex flex-wrap align-items-center gap-2 mb-2" },
                        node("span", { class: "private-text" }, label(person)),
                        button(`Remove ${label(person)}`, () => {
                            selected.delete(person.user_id); generation++;
                            const checkbox = choices.querySelector(`[value="${person.user_id}"]`);
                            if (checkbox) checkbox.checked = false;
                            renderSelection();
                        }, "btn-link btn-sm"))));
            if (selectedPage) selection.append(button("Previous selected recipients", () => { selectedPage--; renderSelection(); }));
            if ((selectedPage + 1) * 20 < people.length)
                selection.append(button("Next selected recipients", () => { selectedPage++; renderSelection(); }));
            reviewButton.disabled = !people.length;
        }
        async function load(append = false) {
            if (!append) { query = search.value.trim(); after = null; }
            const serial = ++generation;
            if (!query) { choices.replaceChildren(); more.hidden = true; status.textContent = "Enter a name or institutional ID."; return; }
            status.textContent = "Finding matching people…";
            const response = await request("/sis/campaigns/recipients/search/", "POST", { search: query, after });
            if (!body.isConnected || serial !== generation) return;
            if (!append) choices.replaceChildren();
            for (const person of response.items) {
                const checkbox = node("input", { class: "form-check-input", type: "checkbox",
                    id: `campaign-recipient-${person.id}`, value: person.user_id, checked: selected.has(person.user_id) });
                checkbox.addEventListener("change", () => task(async () => {
                    if (checkbox.checked) {
                        if (selected.size >= 500) { checkbox.checked = false; throw new Error("Choose no more than 500 recipients."); }
                        selected.set(person.user_id, person);
                    } else selected.delete(person.user_id);
                    generation++; renderSelection();
                }));
                choices.append(node("div", { class: "form-check mb-2" }, checkbox,
                    node("label", { class: "form-check-label private-text", for: checkbox.id }, label(person))));
            }
            after = response.next_after;
            more.hidden = !after;
            status.textContent = `${response.items.length} ${append ? "more " : ""}matching people.${after ? " More matches are available." : ""}`;
        }
        searchForm.addEventListener("submit", event => { event.preventDefault(); clearTimeout(timer); task(() => load(), find); });
        search.addEventListener("input", () => {
            generation++; clearTimeout(timer); more.hidden = true;
            timer = setTimeout(() => { if (body.isConnected && !picker.hidden) task(() => load()); }, 350);
        });
        picker.append(reviewButton);
        body.append(picker, review);
        renderSelection();
    }
    const messageFields = [["subject", "Subject"], ["body", "Message", "textarea"]];
    async function messageRecord(source, id, back, container, beforeLeave = null) {
        const duties = { person: 'sis:person:manage', application: 'sis:admissions:manage', student: 'sis:student:read' };
        if (!Object.hasOwn(duties, source) || !can('sis:communications:manage') || !can('sis:person:manage') || !can(duties[source])) return;
        if (beforeLeave && !beforeLeave()) return;
        const response = await request(`/sis/campaigns/recipients/${source}/${id}/`);
        if (!container.isConnected || (beforeLeave && !beforeLeave())) return;
        if (!Array.isArray(response.items) || response.items.length !== 1) throw new Error('Review the linked person account before starting a message.');
        return composeMessage(response.items, back, { backLabel: `Back to ${source}` });
    }
    async function composeMessage(recipients, back, { backLabel = 'Back to report selection' } = {}) {
        const origin = { back, backLabel };
        const recipientLabel = recipients.length === 1
            ? `To: ${[recipients[0].given_name, recipients[0].family_name].filter(Boolean).join(' ')}${recipients[0].institutional_id ? ' · ' + recipients[0].institutional_id : ''}.`
            : `${recipients.length} recipients selected.`;
        await createRecord("campaigns", {}, {
            back, backLabel,
            explanation: `${recipientLabel} Save your message, then review the complete audience before queueing. Sending requires a separate background-delivery confirmation.`,
            afterSave: saved => campaignRecipients({ id: saved.id }, saved,
                () => openRecord("campaigns", { id: saved.id }, origin), recipients, origin),
        });
    }
    async function campaignTemplates(scope = "mine", after = null, stack = []) {
        const retired = scope === "retired";
        const titles = { mine: "My message templates", submitted: "My submitted templates", retired: "My retired templates", institutional: "Institutional templates", review: "Template approvals" };
        const body = openDrawer(titles[scope], "COMMUNICATIONS");
        const result = await request("/sis/campaigns/templates/page/", "POST", { scope, after });
        if (!body.isConnected) return;
        body.append(node("p", { class: "form-text" },
            "Private wording becomes available to colleagues only after institutional approval. Each new message is an independent draft; existing drafts and deliveries keep their wording."),
            node("div", { class: "inline-actions my-3", role: "group", "aria-label": "Template libraries" },
                ...[["mine", "My private templates"], ["submitted", "My submissions"], ["institutional", "Institutional library"],
                    ...(can("sis:communications:admin") ? [["review", "Awaiting approval"]] : [])].map(([key, text]) => {
                    const choice = button(text, () => campaignTemplates(key));
                    choice.setAttribute("aria-pressed", String(scope === key)); return choice;
                })),
            button(retired ? "Show active templates" : "Show retired templates", () => campaignTemplates(retired ? "mine" : "retired")),
            button("Create reusable template", async () => {
                const form = await flow("Save reusable template", messageFields,
                    "/sis/campaigns/templates/create/", values => ({ ...values, channel: form.elements.channel.value }), () => campaignTemplates(), {},
                    "Save plain-text wording for future messages. This creates a private template, not a delivery queue.",
                    { layout: "campaigns" });
                form.elements.subject.maxLength = 191;
                form.elements.body.maxLength = 100000;
                window.configureCampaignSmsComposer(form, { node, request, labels: ui.notificationLabels, can });
            }, "btn-primary"));
        body.append(result.items.length ? scrollTable(["Template", "Action"], result.items.map(item => {
            const open = button("Open template", () => openRecord("campaigns", { id: item.id }));
            open.setAttribute("aria-label", `Open template ${item.subject}`);
            return [item.subject, open];
        }), titles[scope])
            : node("p", { class: "mt-3" }, retired ? "No retired templates." : scope === "mine" ? "No reusable templates yet." : "No templates in this library."));
        if (stack.length) body.append(button("Previous templates", () => {
            const previous = [...stack]; return campaignTemplates(scope, previous.pop(), previous);
        }));
        if (result.next_after) body.append(button("Next templates", () =>
            campaignTemplates(scope, result.next_after, [...stack, after])));
    }
    async function campaignDeliveryReview(row, back) {
        const body = openDrawer("Review background delivery", "COMMUNICATIONS");
        const setup = await request(`/sis/campaigns/${row.id}/delivery-setup/`);
        if (!body.isConnected) return;
        let page = 0, generation = 0, reviewed = null;
        const now = node("input", { type: "radio", name: "delivery_timing", value: "now", id: "campaign-send-now",
            class: "form-check-input", checked: true });
        const later = node("input", { type: "radio", name: "delivery_timing", value: "later", id: "campaign-send-later",
            class: "form-check-input" });
        const date = node("input", { type: "datetime-local", name: "send_at", id: "campaign-send-at", class: "form-control",
            value: setup.suggested_local, disabled: true, required: true, "aria-describedby": "campaign-send-time-help" });
        const schedule = node("div", { hidden: true, class: "mt-3" },
            node("label", { for: date.id, class: "form-label" }, `Send after · ${setup.timezone}`), date,
            node("p", { id: "campaign-send-time-help", class: "form-text" },
                "Use the institution's local date and time. Sending begins on the first worker run after this time; it may take several batches."));
        const timing = node("fieldset", {}, node("legend", { class: "h5" }, "Delivery timing"),
            node("div", { class: "delivery-timing-options" },
                node("div", { class: "form-check" }, now, node("label", { for: now.id, class: "form-check-label" }, "Send now")),
                node("div", { class: "form-check" }, later, node("label", { for: later.id, class: "form-check-label" }, "Schedule for later"))), schedule);
        const update = node("button", { type: "submit", class: "btn btn-outline-primary mt-2", hidden: true }, "Update delivery review");
        const hint = node("p", { role: "status", class: "form-text" });
        const form = node("form", {}, timing, hint, update);
        const preview = node("section", { "aria-label": "Message delivery review", hidden: true });
        const people = node("section", { "aria-label": "Reviewed delivery recipients" });
        const confirm = button("Confirm background delivery", async () => {
            if (!reviewed) throw new Error("Update the delivery review before confirming.");
            const token = reviewed.review_token;
            timing.disabled = true;
            try {
                await request(`/sis/campaigns/${row.id}/delivery-confirm/`, "POST", { review_token: token });
                if (!body.isConnected) return;
                notify(ui.notificationLabels?.delivery_queued || "Background delivery confirmed. You can leave this screen.",
                    { tone: 'info' });
                await back();
            } finally {
                timing.disabled = false;
            }
        }, "btn-primary");
        confirm.disabled = true;
        function changed() {
            generation++;
            reviewed = null;
            preview.hidden = true;
            confirm.disabled = true;
            update.hidden = false;
            schedule.hidden = !later.checked;
            date.disabled = !later.checked;
            hint.textContent = "Update the review to confirm the selected delivery time.";
        }
        now.addEventListener("change", changed);
        later.addEventListener("change", changed);
        date.addEventListener("input", changed);
        function draw() {
            people.replaceChildren(node("p", { role: "status" },
                `Recipients ${page * 25 + 1}–${Math.min((page + 1) * 25, reviewed.recipients.length)} of ${reviewed.recipients.length}`),
                node("ul", {}, ...reviewed.recipients.slice(page * 25, (page + 1) * 25).map(person =>
                    node("li", { class: "private-text" }, person.name + (person.institutional_id ? ` · ${person.institutional_id}` : "")))));
            if (page) people.append(button("Previous delivery recipients", () => { page--; draw(); }));
            if ((page + 1) * 25 < reviewed.recipients.length)
                people.append(button("Next delivery recipients", () => { page++; draw(); }));
        }
        async function review() {
            const serial = ++generation;
            date.removeAttribute("aria-invalid");
            date.classList.remove("is-invalid");
            const result = await request(`/sis/campaigns/${row.id}/delivery-review/`, "POST", {
                send_at: later.checked ? date.value : null, timezone: setup.timezone,
            });
            if (!body.isConnected || serial !== generation) return;
            reviewed = result;
            page = 0;
            preview.replaceChildren(node("h2", { class: "h4 private-text" }, reviewed.subject),
                node("p", { class: "message-preview" }, reviewed.delivery_text || reviewed.body),
                node("p", { class: "fw-semibold" }, reviewed.send_after
                    ? `Send after ${reviewed.send_after.display}` : "Send as soon as the background worker runs."), people);
            draw();
            preview.hidden = false;
            confirm.disabled = false;
            confirm.textContent = reviewed.send_after ? "Confirm scheduled delivery" : "Confirm background delivery";
            update.hidden = true;
            hint.textContent = "Message, recipients and delivery timing are ready for your confirmation.";
        }
        form.addEventListener("submit", event => {
            event.preventDefault();
            if (form.reportValidity()) task(review, update);
        });
        body.append(form, preview,
            node("p", { class: "alert alert-info" },
                "Confirm once to send these queued messages in the background. You can leave this screen immediately. Pausing or cancelling stops new sends; a message already being sent may finish. Uncertain sends are held for review."),
            button("Back to message", back), confirm);
        await review();
    }
    async function campaignDeliveryDecision(row, item, back) {
        const body = openDrawer("Review delivery", "COMMUNICATIONS");
        const base = `/sis/campaigns/${row.id}/deliveries/${item.id}`;
        const state = await request(`${base}/review/`);
        if (!body.isConnected) return;
        const label = [item.given_name, item.family_name].filter(Boolean).join(" ") || "Selected recipient";
        const transportLabels = { queued: "Queued", sending: "In progress or interrupted", needs_review: "Unconfirmed", sent: "Confirmed sent" };
        body.append(button("Back to campaign", back, "btn-link mb-3"), node("h2", { class: "h4 private-text" }, label),
            node("p", { class: "text-break" }, `Delivery reference: ${state.delivery_id}`),
            node("p", {}, ui.notificationLabels.delivery_service_result.replace('{status}', transportLabels[state.transport_status] || state.transport_status)));
        if (state.decision) {
            const saved = state.decision;
            body.append(node("h3", { class: "h5" }, saved.decision === "confirmed_sent" ? "Staff confirmed sending" : "Closed without resending"),
                node("p", { class: "private-text message-preview" }, saved.reason),
                node("p", { class: "private-text" }, saved.evidence ? `Evidence reference: ${saved.evidence}` : "No evidence reference recorded."),
                node("p", { class: "form-text" }, `Recorded ${saved.decided_at} by ${saved.actor_name || 'an unavailable account'}.`));
            return;
        }
        if (state.worker_active) {
            body.append(node("p", { class: "alert alert-info" },
                "Return to the campaign and cancel background delivery before recording a decision. A send already in progress may finish."));
            return;
        }
        if (!["sending", "needs_review"].includes(state.transport_status)) {
            body.append(node("p", { class: "alert alert-info" }, "This delivery has no uncertain result to review."));
            return;
        }
        const options = [{ value: "closed", label: "Close without resending" }];
        if (state.transport_status === "needs_review") options.push({ value: "confirmed_sent", label: "Confirm sent using evidence" });
        const decisionFields = [
            ["decision", "Decision", "choice", options], ["reason", "Reason for this decision", "textarea"],
            ["evidence", ui.notificationLabels.delivery_evidence_label, "text", "", false],
        ];
        const form = await buildForm(decisionFields, { decision: "closed" });
        if (!body.isConnected) return;
        form.elements.reason.maxLength = 1000;
        const evidence = form.elements.evidence;
        form.elements.decision.addEventListener("change", () => { evidence.required = form.elements.decision.value === "confirmed_sent"; });
        const preview = node("section", { hidden: true, "aria-label": "Delivery decision review" });
        const submit = node("button", { type: "submit", class: "btn btn-primary" }, "Review decision");
        form.append(submit);
        form.addEventListener("submit", event => {
            event.preventDefault();
            if (!form.reportValidity()) return;
            task(async () => {
                const values = formData(form, decisionFields);
                const reviewed = await request(`${base}/review/`, "POST", {
                    decision: values.decision, reason: values.reason, evidence: values.evidence?.trim() || null,
                });
                if (!body.isConnected) return;
                preview.replaceChildren(node("h3", { class: "h5", tabindex: "-1" }, "Confirm this delivery decision"),
                    node("p", {}, reviewed.decision === "confirmed_sent" ? "Confirm sent using the recorded evidence." : "Close this review without another send attempt."),
                    node("p", { class: "message-preview private-text" }, reviewed.reason),
                    node("p", { class: "private-text" }, reviewed.evidence ? `Evidence reference: ${reviewed.evidence}` : "No evidence reference recorded."),
                    button("Back to decision", () => { preview.hidden = true; form.hidden = false; form.elements.decision.focus(); }),
                    button("Confirm delivery decision", async () => {
                        await request(`${base}/confirm/`, "POST", { review_token: reviewed.review_token });
                        if (!body.isConnected) return;
                        notify("Delivery decision recorded. No message was resent.");
                        await back();
                    }, "btn-primary"));
                form.hidden = true;
                preview.hidden = false;
                preview.querySelector("h3").focus();
            }, submit);
        });
        body.append(node("p", { class: "form-text" },
            ui.notificationLabels.delivery_evidence_help), form, preview);
    }
    async function campaignProgress(body, row, data, back) {
        const progress = section("Sending progress");
        const label = node("p", { role: "status", class: "mb-2" });
        const bar = node("div", { class: "progress-bar", role: "progressbar", "aria-label": "Confirmed sends",
            "aria-valuemin": "0", "aria-valuemax": "100", "aria-valuenow": "0" });
        const summary = node("p", { class: "form-text mt-2" });
        const scheduled = node("p", { class: "form-text", hidden: true });
        const explanation = node("p", { class: "form-text" });
        let latest, signature = "";
        const review = button("Review background delivery", () => campaignDeliveryReview(row, back), "btn-primary");
        review.hidden = true;
        const cancel = button("Cancel background delivery", () => flow("Confirm delivery cancellation", [],
            `/sis/campaigns/${row.id}/delivery-cancel/`, () => ({ version: latest.version }), back, {},
            "Stop new sends under this authorization. A send already claimed may finish. Sent and uncertain delivery records are retained."));
        cancel.hidden = true;
        const refresh = button("Refresh progress", () => load(false));
        progress.append(label, node("div", { class: "progress" }, bar), summary, scheduled, explanation,
            node("div", { class: "d-flex flex-wrap gap-2" }, review, cancel, refresh));
        body.append(progress);
        const explanations = {
            unconfirmed: "Recipients are queued. Review and confirm background delivery to start sending.",
            active: "Sending in the background when the server worker runs. You can leave this screen and return later.",
            completed: "Background delivery has finished. Confirmed sends are retained below.",
            held: "Sending stopped because a delivery could not be confirmed. Held messages will not be retried automatically.",
            blocked: ui.notificationLabels.delivery_channel_blocked,
            cancelled: "Background delivery was cancelled. Remaining queued recipients require a new review and confirmation.",
        };
        async function load(automatic) {
            if (!body.isConnected) return;
            if (automatic && document.hidden) {
                window.setTimeout(() => poll(), latest?.waiting ? 60000 : 6000);
                return;
            }
            const state = await request(`/sis/campaigns/${row.id}/delivery-progress/`);
            if (!body.isConnected) return;
            if (latest?.status === 'active' && ['completed', 'held', 'blocked'].includes(state.status)) {
                const copy = {
                    completed: ['delivery_completed', 'Delivery processing finished. Review confirmed sends and closed outcomes.'],
                    held: ['delivery_held', 'Delivery needs review. Unconfirmed messages will not be retried automatically.'],
                    blocked: ['delivery_settings_blocked', ui.notificationLabels.delivery_settings_blocked],
                }[state.status];
                notify(ui.notificationLabels?.[copy[0]] || copy[1],
                    { tone: state.status === 'completed' ? 'success' : 'warning' });
            }
            latest = state;
            const next = JSON.stringify(state);
            if (next !== signature) {
                signature = next;
                const counts = state.counts;
                const percent = state.total ? Math.floor(counts.sent * 100 / state.total) : 0;
                label.textContent = `${counts.sent} of ${state.total} messages sent · ${percent}%`;
                bar.style.width = `${percent}%`;
                bar.setAttribute("aria-valuenow", String(percent));
                bar.setAttribute("aria-valuetext", `${counts.sent} of ${state.total} messages confirmed sent`);
                summary.textContent = `${counts.queued} queued · ${counts.sending} sending · ${counts.needs_review} need review`;
                if (counts.closed) summary.textContent += ` · ${counts.closed} closed without resending`;
                scheduled.hidden = !state.send_after;
                scheduled.textContent = state.send_after ? `Scheduled start: ${state.send_after.display}` : "";
                explanation.textContent = state.campaign_status === "paused" ? "Campaign paused. No new messages will be sent until it is resumed."
                    : state.status === "completed" && counts.closed ? "Delivery processing finished. Closed reviews are included in the audience total and excluded from sent totals."
                    : state.waiting ? "Scheduled and waiting. No messages will be sent before the reviewed time. You can leave this screen."
                        : explanations[state.status] || "Refresh to check delivery status.";
                cancel.hidden = state.status !== "active";
                review.hidden = state.status === "active" || state.campaign_status !== "queued" || !counts.queued
                    || !data.can_dispatch || !can("sis:person:manage");
            }
        }
        async function poll() {
            if (!body.isConnected) return;
            try {
                await load(true);
                if (body.isConnected && !document.hidden && latest?.status === "active")
                    window.setTimeout(() => poll(), latest.waiting ? 60000 : 6000);
            } catch (_) {
                if (body.isConnected) explanation.textContent = "Progress is temporarily unavailable. Refresh to check again; background delivery does not depend on this screen.";
            }
        }
        await load(false);
        if (body.isConnected && latest?.status === "active") window.setTimeout(() => poll(), latest.waiting ? 60000 : 6000);
    }
    async function campaign(body, row, origin = null) {
        const data = await request(`/sis/campaigns/${row.id}/`);
        if (!body.isConnected) return;
        const back = () => openRecord("campaigns", row, origin || {});
        const templateLabels = {
            template: "Private template",
            template_retired: "Retired template",
            template_review: "Awaiting institutional approval",
            template_shared: "Approved institutional template",
        };
        const template = Object.hasOwn(templateLabels, data.status);
        const canManageTemplate =
            data.status !== "template_shared" || data.is_owner || can("sis:communications:admin");
        const actions = node("div", {
            class: "inline-actions",
            role: "group",
            "aria-label": template ? "Template tasks" : "Message tasks",
        });
        const more = [];
        const content = section("Message", node("p", { class: "message-preview" }, data.delivery_text || data.body));
        if (data.channel === 'sms') content.prepend(
            node('p', { class: 'form-text' }, ui.notificationLabels.sms_maximum),
            node('p', { class: 'form-text' }, ui.notificationLabels.sms_queued_consent),
            ...(!template && data.status !== 'draft'
                ? [button(ui.notificationLabels.sms_refresh_receipts, back)] : []),
        );
        body.append(
            node("h3", { class: "message-subject private-text" }, data.subject),
            recordSummary([
                ["Status", badge(template ? templateLabels[data.status] : data.status)],
                ["Type", template ? "Reusable template" : "Message"],
                ...(data.channel === 'sms' ? [[ui.notificationLabels.sms_method, ui.notificationLabels.sms_channel]] : []),
            ]),
            actions,
        );
        if (["draft", "template"].includes(data.status))
            actions.append(
                button(template ? "Edit template" : "Edit draft", async () => {
                    const form = await flow(
                        template ? "Save message template" : "Save message draft",
                        messageFields,
                        template
                            ? `/sis/campaigns/${row.id}/template/edit/`
                            : `/sis/campaigns/${row.id}/draft/`,
                        (values) => ({
                            ...values,
                            version: Number(data.version),
                        }),
                        back,
                        data,
                        template
                            ? "Edits affect this template. Existing message copies keep their wording."
                            : "Save this wording before reviewing recipients or delivery.",
                        { layout: "campaigns" },
                    );
                    form.elements.subject.maxLength = 191;
                    form.elements.body.maxLength = 100000;
                    window.configureCampaignSmsComposer(form, { node, request, labels: ui.notificationLabels, can, channel: data.channel || 'email' });
                }),
            );
        if (can("sis:audit:read"))
            actions.append(button("History", () => audit("campaigns", row), "btn-outline-secondary"));
        if (template) {
            const decision = async (action, title, explanation) => {
                const form = await flow(
                    title,
                    [],
                    `/sis/campaigns/${row.id}/template/review/`,
                    () => ({ version: data.version, action }),
                    back,
                    {},
                    explanation,
                );
                form.prepend(
                    node("h3", { class: "h5 private-text" }, data.subject),
                    node("p", { class: "message-preview" }, data.body),
                );
            };
            body.prepend(
                button(
                    "Back to my templates",
                    () =>
                        campaignTemplates(
                            data.status === "template_retired"
                                ? "retired"
                                : data.status === "template_shared"
                                  ? "institutional"
                                  : data.status === "template_review"
                                    ? "submitted"
                                    : "mine",
                        ),
                    "btn-link mb-3",
                ),
            );
            body.append(
                node(
                    "p",
                    { class: "form-text" },
                    "Templates have no recipients and cannot send mail. Each new message keeps its own editable copy.",
                ),
            );
            if (["template", "template_shared"].includes(data.status))
                actions.prepend(
                    button(
                        "Start a new message",
                        async () => {
                            const draft = await request(`/sis/campaigns/${row.id}/template/draft/`, "POST", {
                                version: data.version,
                            });
                            if (!body.isConnected) return;
                            notify(
                                "Independent message draft created. Review it before choosing recipients.",
                            );
                            await openRecord("campaigns", { id: draft.id });
                        },
                        "btn-primary",
                    ),
                );
            if (data.status === "template")
                more.push(
                    button("Submit for institutional approval", () =>
                        decision(
                            "submit",
                            "Confirm template submission",
                            "A Communications administrator will review this exact wording. Editing pauses until it is returned or withdrawn.",
                        ),
                    ),
                );
            if (["template_review", "template_shared"].includes(data.status) && canManageTemplate)
                more.push(
                    button("Return to private editing", () =>
                        decision(
                            "withdraw",
                            "Confirm withdrawal to private editing",
                            "This removes institutional availability or the pending submission. Approval will be required again after edits. Existing message copies stay intact.",
                        ),
                    ),
                );
            if (data.status === "template_review" && can("sis:communications:admin")) {
                actions.append(
                    button(
                        "Approve institutional template",
                        () =>
                            decision(
                                "approve",
                                "Confirm institutional approval",
                                "Approve this exact wording for all staff with Communications access to read and copy. This does not send a message.",
                            ),
                        "btn-primary",
                    ),
                    button("Return to author", () =>
                        decision(
                            "return",
                            "Confirm return to author",
                            "Return this wording to its owner's private editing library.",
                        ),
                    ),
                );
            }
            if (canManageTemplate)
                more.push(
                    button(
                        data.status === "template_retired" ? "Restore template" : "Retire template",
                        () =>
                            flow(
                                data.status === "template_retired"
                                    ? "Confirm template restoration"
                                    : "Confirm template retirement",
                                [],
                                `/sis/campaigns/${row.id}/template/status/`,
                                () => ({
                                    version: data.version,
                                    retired: data.status !== "template_retired",
                                }),
                                back,
                                {},
                                "Retirement stops new messages from using this template. Restoration returns it to private editing, requiring new institutional approval. Existing messages keep their content.",
                            ),
                        data.status === "template_retired" ? "btn-outline-primary" : "btn-outline-danger",
                    ),
                );
            if (more.length > 1)
                actions.append(actionMenu("More", more, { context: "More template actions" }));
            else if (more.length) actions.append(more[0]);
            body.append(content);
            return;
        }
        if (data.status === "draft" && can("sis:person:manage"))
            actions.prepend(
                button("Choose recipients", () => campaignRecipients(row, data, back, [], origin), "btn-primary"),
            );
        if (["queued", "paused"].includes(data.status))
            actions.prepend(
                button(data.status === "paused" ? "Resume campaign" : "Pause campaign", async () => {
                    await request(`/sis/campaigns/${row.id}/pause/`, "POST", {
                        pause: data.status !== "paused",
                    });
                    await back();
                }),
            );
        if (!data.can_dispatch)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    "Mail delivery is disabled or its sender configuration needs attention. Drafts and the queue remain available. Ask an administrator to configure delivery before sending.",
                ),
            );
        const deliveries = section("Delivery queue");
        if (data.status !== "draft") await campaignProgress(body, row, data, back);
        if (!body.isConnected) return;
        body.append(content);
        if (data.status === "draft") return;
        body.append(deliveries);
        deliveries.append(
            node(
                "p",
                { class: "form-text" },
                "Only queued deliveries can be sent. An uncertain delivery stays held for reconciliation and cannot be automatically retried.",
            ),
        );
        await paged(deliveries, "deliveries", row.id, (rows) =>
            scrollTable(
                ["Recipient account", "Status", "Review"],
                rows.map((item) => [
                    [item.given_name, item.family_name].filter(Boolean).join(" ") ||
                        `Account …${item.recipient_user_id.slice(-8)}`,
                    node('div', {}, badge(
                        item.status === "sent"
                            ? "sent"
                            : item.disposition === "confirmed_sent"
                              ? "Staff confirmed sending"
                              : item.disposition === "closed"
                                ? "Closed without resending"
                                : item.status,
                    ), ...(data.channel === 'sms' && data.sms_receipts?.[item.id]
                        ? [node('div', { class: 'form-text' }, ui.notificationLabels[`sms_receipt_${data.sms_receipts[item.id]}`])]
                        : [])),
                    can("sis:communications:admin") &&
                    can("sis:person:manage") &&
                    (item.resolution_id || ["sending", "needs_review"].includes(item.status))
                        ? button(item.resolution_id ? "View delivery decision" : "Review delivery", () =>
                              campaignDeliveryDecision(row, item, back),
                          )
                        : "—",
                ]),
                "Campaign deliveries",
            ),
        );
    }
    async function editCatalog(kind, row, origin = {}) {
        if (kind === "terms") return ui.calendar().editTerm(row.id, async () => {
            const fresh = await request(`/sis/ui/catalog/terms/${row.id}/`);
            await openRecord(kind, fresh, origin);
        });
        const saved = await request(`/sis/ui/catalog/${kind}/${row.id}/`);
        let descriptors = ui.datasets[kind].fields.map((field) => [...field]);
        if (kind === "sections")
            descriptors = descriptors.filter(
                ([key]) => !["course_id", "term_id"].includes(key),
            );
        if (["courses", "sections"].includes(kind))
            descriptors.push(["active", "Active", "checkbox"]);
        const preset = { ...saved };
        if ("credits_milli" in preset)
            preset.credits_milli = Number(preset.credits_milli) / 1000;
        if ("fee_minor" in preset)
            preset.fee_minor = Number(preset.fee_minor) / 100;
        await flow(
            "Save catalog changes",
            descriptors,
            `/sis/ui/catalog/${kind}/${row.id}/`,
            (data) => ({
                ...data,
                revision: saved.revision,
                faculty_user_id: data.faculty_user_id || null,
            }),
            async () => {
                const fresh = await request(
                    `/sis/ui/catalog/${kind}/${row.id}/`,
                );
                await openRecord(kind, fresh, origin);
            },
            preset,
            "Existing academic credits and posted charges keep their recorded values. Term dates affect future registration decisions. A concurrent edit requires you to reload before saving.",
        );
    }
    async function audit(sectionName, row, subjectId = row.id) {
        const surface = openDrawer("Record audit history", "AUDIT METADATA");
        surface.append(
            button(
                "Back to record",
                () => openRecord(sectionName, row),
                "btn-link",
            ),
        );
        await paged(surface, "audit", subjectId, (rows) =>
            scrollTable(
                ["Action", "Recorded at (UTC)", "Recorded by"],
                rows.map((item) => [
                    item.action,
                    item.recorded_at,
                    item.actor_name || "Unavailable account",
                ]),
                "Audit events",
            ),
        );
    }
    async function enhance(sectionName, row, body, origin = null, observed = null) {
        const tasks = node("div", { class: "record-task-grid" });
        const actions = node("div", {
            class: "inline-actions",
            role: "group",
            "aria-label": "Record actions",
        });
        const taskGroup = (title, description, icon, controls) =>
            node(
                "section",
                { class: "record-task-card", "aria-label": title },
                node(
                    "div",
                    { class: "record-task-heading" },
                    node(
                        "span",
                        { class: "icon-soft", "aria-hidden": "true" },
                        node("i", { class: `bi bi-${icon}` }),
                    ),
                    node("h3", {}, title),
                ),
                node("p", { class: "form-text" }, description),
                node("div", { class: "record-task-actions" }, ...controls),
            );
        if (sectionName === "courses" && can("sis:catalog:manage")) {
            tasks.append(
                taskGroup(
                    "Course content",
                    "Edit the working titles, description and academic classifications.",
                    "journal-text",
                    [
                        button("Titles & description", () => ui.catalog().courseText(row.id), "btn-primary"),
                        button(ui.ceuLabels?.course_title || "Course CEUs", () => ui.catalog().ceus("courses", row, () => openRecord(sectionName, row))),
                        button(ui.creditLabels?.course_title || "Course credit policy", () => ui.catalog().credits("courses", row, () => openRecord(sectionName, row))),
                        button("Course subject", () => ui.catalog().courseSubject(row.id)),
                        button("Departments & levels", () => ui.classifications().course(row.id)),
                    ],
                ),
                taskGroup(
                    "Publication & reuse",
                    "Review retained definitions or start a separate course draft.",
                    "journal-check",
                    [
                        button("Published definitions", () => ui.catalog().publications(row.id)),
                        button(
                            "Clone as a course draft",
                            () => ui.catalog().clone(row.id),
                            "btn-outline-secondary",
                        ),
                    ],
                ),
            );
        }
        if (sectionName === "programs" && can("sis:catalog:manage")) {
            tasks.append(
                taskGroup(
                    "Program catalog",
                    "Edit the program and review its publications for an academic year.",
                    "signpost-split",
                    [
                        button(
                            "Program details & publications",
                            () => ui.programs().open(row.id),
                            "btn-primary",
                        ),
                        ...(can('sis:portal:manage') && can('sis:portal:publish') ? [button(
                            ui.discoveryLabels?.title || 'Website catalog',
                            () => ui.programs().website(row.id), 'btn-outline-secondary',
                        )] : []),
                        button("Academic years", () => ui.calendar().years(), "btn-outline-secondary"),
                    ],
                ),
                taskGroup(
                    "Requirements & grading",
                    "Set up degree requirements and any program-specific grading scale.",
                    "mortarboard",
                    [
                        button("Degree audit requirements", () => ui.degreeAudit().launch(row.id)),
                        button("Program grading scale", () => ui.degreeAudit().gradingScale(row.id)),
                    ],
                ),
            );
        }
        if (sectionName === "sections" && can("sis:catalog:manage")) {
            tasks.append(
                taskGroup(
                    "Offering publications",
                    "Review the course definition and the details retained for this offering.",
                    "collection",
                    [
                        ...(ui.instructorLabels && window.createSectionInstructors ? [button(ui.instructorLabels.title,
                            () => sectionInstructors().open(row.id, () => openRecord(sectionName, row)))] : []),
                        button("Course definition", () => ui.catalog().sectionDefinition(row.id)),
                        button(ui.reportingLabels?.section_setup || "Section classifications", () => ui.classifications().section(row.id)),
                        button(ui.ceuLabels?.section_title || "Offered CEUs", () => ui.catalog().ceus("sections", row, () => openRecord(sectionName, row))),
                        button(ui.creditLabels?.section_title || "Offering credits", () => ui.catalog().credits("sections", row, () => openRecord(sectionName, row))),
                        ...(ui.programEligibilityLabels ? [button(ui.programEligibilityLabels.title,
                            () => ui.catalog().eligiblePrograms(row.id, () => openRecord(sectionName, row)))] : []),
                        ...(ui.auditingLabels ? [button(ui.auditingLabels.title,
                            () => ui.catalog().auditing(row.id, () => openRecord(sectionName, row)))] : []),
                        button("Contact hours", () => ui.catalog().contactHours(row, () => openRecord(sectionName, row))),
                        button("Published section details", () => ui.catalog().sectionPublications(row.id, null, [], null,
                            () => openRecord(sectionName, row, origin))),
                        button("Drop policy", () => ui.courseDrops().policy({ id: row.term_id },
                            () => openRecord(sectionName, row), row)),
                    ],
                ),
            );
        }
        if (["sections", "teaching"].includes(sectionName) && can("sis:registration:manage")) {
            if (can("sis:registration:policy")) actions.append(button("Waitlist policy", () => ui.waitlists().policy(row, () => openRecord(sectionName, row))));
            if (can("sis:registration:waitlist")) actions.append(button("Section waitlist", () => ui.waitlists().staff(row, () => openRecord(sectionName, row))));
        }
        if (tasks.childElementCount) body.append(tasks);
        if (["sections", "teaching"].includes(sectionName) && can("sis:registration:manage"))
            actions.append(button("Register a group into this section", () => ui.batchRegistration().start(row.id)));
        if (
            ["courses", "sections", "programs", "terms"].includes(
                sectionName,
            ) &&
            can("sis:catalog:manage")
        )
            actions.append(
                button("Edit catalog record", () =>
                    editCatalog(sectionName, row, origin),
                ),
            );
        if (can("sis:audit:read") && sectionName !== "campaigns")
            actions.append(
                button("View audit history", () => audit(sectionName, row)),
            );
        if (actions.childElementCount) body.append(actions);
        if (sectionName === "students" && can("sis:registration:manage"))
            await registration(body, row);
        if (sectionName === "students" && can("sis:restrictions:manage"))
            await ui.restrictions().list(body, row);
        if (["sections", "teaching"].includes(sectionName))
            await roster(body, row, sectionName);
        if (
            sectionName === "reports" &&
            can("sis:reporting:manage") &&
            can("sis:person:manage")
        )
            body.append(
                button("Share report", async () => {
                    await flow(
                        "Share report with account",
                        [
                            [
                                "person_id",
                                "Person with sign-in access",
                                "lookup",
                                "people",
                            ],
                        ],
                        `/sis/reports/${row.id}/shares/`,
                        async (data) => {
                            const person = (
                                await request(
                                    `/sis/ui/people/${data.person_id}/`,
                                )
                            ).person;
                            if (!person.ownerUserId)
                                throw new Error(
                                    "This person needs sign-in access before a report can be shared.",
                                );
                            return { user_id: person.ownerUserId.value };
                        },
                        () => openRecord(sectionName, row),
                        {},
                        "The recipient must also hold permission to run reports. Sharing gives access to this report’s student results.",
                    );
                }),
            );
        if (sectionName === "reports" && can("sis:reporting:manage"))
            body.append(
                button("Manage report sharing", async () => {
                    const surface = openDrawer(
                        "Report sharing",
                        "CONTROL ACCESS TO THIS REPORT",
                    );
                    surface.append(
                        button(
                            "Back to report",
                            () => openRecord(sectionName, row),
                            "btn-link",
                        ),
                    );
                    surface.append(
                        node(
                            "p",
                            { class: "form-text" },
                            "Revoke a share to remove that account’s shared access immediately. The report owner and explicitly authorized report administrators retain their own access.",
                        ),
                    );
                    await paged(
                        surface,
                        "",
                        row.id,
                        (rows) =>
                            scrollTable(
                                ["Account", "Action"],
                                rows.map((item) => [
                                    [item.given_name, item.family_name]
                                        .filter(Boolean)
                                        .join(" ") ||
                                        `Account …${item.user_id.slice(-8)}`,
                                    button("Revoke share", () =>
                                        flow(
                                            "Confirm share revocation",
                                            [],
                                            `/sis/reports/${row.id}/shares/${item.user_id}/revoke/`,
                                            null,
                                            () => openRecord(sectionName, row),
                                            {},
                                            "This removes this report share. It does not change the account’s roles or grants for other reports.",
                                        ),
                                    ),
                                ]),
                                "Report shares",
                            ),
                        "This report has no explicit shares.",
                        `/sis/reports/${row.id}/shares/list/`,
                    );
                }),
            );
        if (sectionName === "accounts") await account(body, row, null, observed);
        if (["accounts", "journals", "ledger"].includes(sectionName) && can("sis:finance:ledger")) {
            body.append(button(ui.ledgerLabels.title, () => ui.ledger().open(row.currency || "USD")));
        }
        if (["accounts", "journals", "ledger"].includes(sectionName) && can("sis:finance:ledger") && can("sis:payments:configure")) {
            body.append(button(ui.gatewayLabels.title, () => ui.paymentGateways().open("connections", row.currency || "USD", null,
                () => openRecord(sectionName, row, origin || {}))));
        }
        if (["accounts", "journals", "ledger"].includes(sectionName) && can("sis:finance:ledger") && can("sis:finance:read") && can("sis:payments:reconcile")) {
            body.append(button(ui.settlementLabels.title, () => ui.settlements().open(null,
                () => openRecord(sectionName, row, origin || {}))));
        }
        if (sectionName === "journals") await journal(body, row, origin || {});
        if (sectionName === "billing") await billing(body, row);
        if (sectionName === "campaigns") await campaign(body, row, origin);
        if (sectionName === "terms" && can("sis:catalog:manage")) {
            body.append(button(ui.reportingLabels?.term_default || "Reporting-group default",
                () => ui.classifications().termDefault(row.id, () => openRecord(sectionName, row))));
            body.append(button("Drop / withdrawal policy", () => ui.courseDrops().policy(row, () => openRecord(sectionName, row))));
            const panel = section("Registration window");
            body.append(panel);
            await paged(panel, "window", row.id, (rows) =>
                scrollTable(
                    ["Opens", "Closes", "Course limit"],
                    rows.map((item) => [
                        item.opens_at,
                        item.closes_at,
                        item.course_limit,
                    ]),
                    "Registration window",
                ),
            );
            panel.append(button("Registration policy", () => ui.batchRegistration().windowPolicy(row.id,
                () => openRecord(sectionName, row))));
            panel.append(button(JSON.parse(document.getElementById("workspace-config")?.textContent || "{}").waitlist_staff_labels?.term_windows_title
                || "Waitlist seat offers",
                () => ui.batchRegistration().offerWindows(row.id, () => openRecord(sectionName, row))));
        }
        if (sectionName === "courses" && can("sis:catalog:manage")) {
            const panel = section("Prerequisites");
            panel.append(node("p", { class: "form-text" }, "Set required courses and alternatives together, then publish the reviewed choices."),
                button("Edit prerequisites", () => ui.prerequisites().open(row.id)));
            body.append(panel);
        }
    }
    return {
        datasets,
        enhance,
        createJournal,
        billingBatch,
        billingRuleForm,
        openAccount,
        campaignTemplates,
        textMessagingSettings: () => smsSettings?.open(),
        composeMessage,
        messageRecord,
        flow,
        audit,
        registration,
    };
};
