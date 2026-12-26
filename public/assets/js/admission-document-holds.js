(() => {
  "use strict";
  let sequence = 0;
  /* Staff-only document preservation controls. Reasons and review proofs stay in memory. */
  window.createAdmissionDocumentHolds = function ({
    node,
    request,
    task,
    notify,
    labels = {},
  }) {
    const fallbackLabels = {
        scope_help: "Holds do not share files, extend applicant access, or restore removed files.",
        unavailable_account: "Unavailable account",
        preservation: "Document preservation",
        holds_help: "Holds protect existing and future admissions files from removal.",
        finish_change: "Finish or cancel the document hold change first.",
        scope_application: "This application",
        scope_person: "All applications for this person",
        review_heading: "Document hold review",
        review_change: "Review hold change",
        cancel_change: "Cancel hold change",
        hold_reason: "Reason for hold",
        release_reason: "Reason for release",
        reviewing: "Reviewing document hold…",
        place_confirmation: "Confirm this hold. File holds and decision evidence remain separate.",
        release_confirmation: "Release this scope’s hold. Other holds, deadlines and decision evidence still apply.",
        confirm_hold: "Confirm hold",
        confirm_release: "Confirm release",
        saving: "Saving document hold…",
        saved: "Document hold change saved.",
        revise_change: "Revise hold change",
        review_ready: "Review ready. Confirm or revise this change.",
        active: "Hold active",
        inactive: "No active hold",
        release_application: "Release application hold",
        place_application: "Place application hold",
        release_person: "Release person hold",
        place_person: "Place person hold",
        history: "Hold history",
        released: "Hold released",
        history_empty: "No document hold decisions recorded.",
        loading_history: "Loading hold history…",
        history_loaded: "Hold history loaded.",
        newer_history: "Newer holds",
        earlier_history: "Earlier holds",
        retry_confirmation: "Retry original hold confirmation",
        retry_documents: "Retry reading current documents",
        confirmation_unknown: "Confirmation is uncertain. Retry the original hold confirmation.",
        confirmation_recorded: "The hold decision was recorded. Retry reading current documents without resubmitting.",
        refresh_context: "Refresh hold context",
        refresh_required: "The hold could not be confirmed. Refresh its context before reviewing again.",
        refresh_failed: "The hold context could not be read. Your reason is still here.",
        scope_changed: "This hold changed. Cancel this draft and refresh documents before starting another decision.",
        context_ready: "Hold context refreshed. Review your reason again.",
        retry_history: "Retry hold history read",
        history_failed: "This hold history page could not be read. Retry the same page.",
        history_bound: "Fifty pages reached. Close and reopen hold history to start again.",
    };
    const text = key => labels[key] || fallbackLabels[key];
    return function mount(
      container,
      application,
      data,
      { alive, write, reload, beforeChange, beforeRequest = () => true, status },
    ) {
      const isId = (value) => typeof value === "string" && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
      const denied = (error) => [401, 403, 404].includes(error.status);
      const refused = (error) => [400, 409, 410, 422].includes(error.status);
      const announce = (key, focus = false) => {
        status.textContent = text(key);
        if (focus) {
          status.tabIndex = -1;
          status.focus();
        }
      };
      const base = `/sis/applications/${application}/document-holds/`;
      const section = node("section", {
        class: "record-section document-preservation",
        "aria-label": text("preservation"),
      });
      section.append(
        node(
          "h3",
          { class: "h6" },
          node("i", { class: "bi bi-shield-lock me-2", "aria-hidden": "true" }),
          text("preservation"),
        ),
        node(
          "p",
          { class: "form-text" },
          text(
            "holds_help",
          ),
        ),
        node(
          "p",
          { class: "form-text" },
          text(
            "scope_help",
          ),
        ),
      );
      const editor = node("div"),
        history = node("div");
      let editing = false,
        epoch = 0,
        reasonInput = null,
        pendingFeedback = null;
      const guard = () => {
        if (!editing) return true;
        if (pendingFeedback) {
          announce(pendingFeedback, true);
          return false;
        }
        status.textContent = text(
          "finish_change",
        );
        reasonInput?.focus();
        return false;
      };
      // Recorded moments in the institution's named zone, plus the viewer's own time when their device differs.
      const stamp = (value) =>
        window.campusTime
          ? window.campusTime.recordText(value)
          : new Date(value).toLocaleString(undefined, { timeZoneName: "short" });
      const recorder = (name) => name || text("unavailable_account");
      const button = (key, run, style = "btn-outline-secondary") =>
        node(
          "button",
          {
            type: "button",
            class: `btn ${style}`,
            onclick: (event) => {
              const control = event.currentTarget;
              if (alive() && section.contains(control) && !control.disabled) return task(run, control);
            },
          },
          text(key),
        );
      const scopeLabel = (scope) =>
        text(
          scope === "case"
            ? "scope_application"
            : "scope_person",
        );
      function edit(scope) {
        if (!beforeChange()) return;
        editing = true;
        const ticket = ++epoch;
        const target = data.scopes[scope];
        const action = target.active ? "release" : "place";
        let revision = data.revision;
        let unresolved = false;
        let needsRefresh = false;
        let receipt = false;
        let inFlight = false;
        const form = node("form", {
          class: "document-hold-form border-top pt-3 mt-3",
        });
        const fieldId = `document-scope-hold-${++sequence}`;
        const reason = node("textarea", {
          id: fieldId,
          class: "form-control",
          rows: 2,
          maxlength: 1000,
          required: true,
        });
        reasonInput = reason;
        const preview = node("section", {
          class: "mt-3",
          "aria-label": text("review_heading"),
        });
        const review = node(
          "button",
          { type: "submit", class: "btn btn-primary" },
          text("review_change"),
        );
        const cancel = button("cancel_change", async () => {
          if (!fresh() || unresolved || inFlight) return;
          epoch++;
          editing = false;
          editor.replaceChildren();
          scopeButtons[scope].focus();
        });
        const actions = node(
          "div",
          { class: "record-form-actions mt-3" },
          review,
          cancel,
        );
        form.append(
          node("h4", { class: "h6" }, scopeLabel(scope)),
          node(
            "label",
            { for: fieldId, class: "form-label" },
            text(action === "place" ? "hold_reason" : "release_reason"),
          ),
          reason,
          actions,
          preview,
        );
        let proof = null;
        const fresh = () => alive() && ticket === epoch && editor.isConnected;
        const refreshContext = button("refresh_context", async () => {
          if (!fresh() || !needsRefresh || inFlight || !beforeRequest()) return;
          await write(async () => {
            inFlight = true;
            try {
              const current = await request(base);
              if (!fresh()) return;
              const selected = current?.scopes?.[scope];
              if (!selected || !/^[a-f0-9]{64}$/.test(current.revision)) {
                announce("refresh_failed", true);
                return;
              }
              if (selected.id !== target.id || selected.sequence !== target.sequence || selected.active !== target.active) {
                announce("scope_changed", true);
                return;
              }
              revision = current.revision;
              needsRefresh = false;
              revise();
              announce("context_ready");
            } catch (error) {
              if (!fresh()) return;
              if (denied(error)) throw error;
              announce("refresh_failed", true);
            } finally { inFlight = false; }
          });
        });
        function revise() {
          proof = null;
          preview.replaceChildren();
          reason.readOnly = false;
          review.hidden = false;
          reason.focus();
        }
        function requireRefresh() {
          proof = null;
          needsRefresh = true;
          reason.readOnly = false;
          review.hidden = true;
          preview.replaceChildren(refreshContext);
          announce("refresh_required", true);
        }
        form.addEventListener("submit", (event) => {
          event.preventDefault();
          if (!fresh() || needsRefresh || unresolved || inFlight || proof || !beforeRequest() || !form.reportValidity()) return;
          task(async () => {
            await write(async () => {
              inFlight = true;
              try {
                announce("reviewing");
                const accepted = await request(`${base}review/`, "POST", {
                  scope, action, revision, reason: reason.value,
                });
                if (!fresh()) return;
                if (accepted?.scope !== scope || accepted.action !== action || accepted.revision !== revision
                  || !isId(accepted.operation_id) || typeof accepted.review_token !== "string"
                  || typeof accepted.reason !== "string") {
                  requireRefresh();
                  return;
                }
                proof = accepted;
                reason.readOnly = true;
                review.hidden = true;
                const reviseButton = button("revise_change", async () => {
                  if (fresh() && !unresolved && !inFlight) revise();
                });
                const confirm = button(action === "place" ? "confirm_hold" : "confirm_release", async () => {
                  if (!fresh() || proof !== accepted || inFlight || !beforeRequest()) return;
                  await write(async () => {
                    inFlight = unresolved = true;
                    editor.setAttribute("data-private-confirmation-pending", "");
                    cancel.disabled = reviseButton.disabled = true;
                    pendingFeedback = "saving";
                    announce(pendingFeedback);
                    const unlock = () => {
                      unresolved = false;
                      pendingFeedback = null;
                      editor.removeAttribute("data-private-confirmation-pending");
                      cancel.disabled = reviseButton.disabled = false;
                    };
                    try {
                      if (!receipt) {
                        const result = await request(`${base}confirm/`, "POST", accepted);
                        if (!fresh()) return;
                        const expectedId = action === "place" ? accepted.operation_id : target.id;
                        if (result?.id !== expectedId || result.active !== (action === "place")) {
                          throw new Error(text("confirmation_unknown"));
                        }
                        receipt = true;
                      }
                      const loaded = await reload();
                      unlock();
                      editing = false;
                      if (loaded) notify(text("saved"));
                    } catch (error) {
                      if (!fresh()) return;
                      if (denied(error)) { unlock(); throw error; }
                      if (!receipt && refused(error)) {
                        unlock();
                        requireRefresh();
                        return;
                      }
                      confirm.textContent = text(receipt ? "retry_documents" : "retry_confirmation");
                      pendingFeedback = receipt ? "confirmation_recorded" : "confirmation_unknown";
                      announce(pendingFeedback, true);
                    } finally { inFlight = false; }
                  });
                }, "btn-primary");
                preview.replaceChildren(
                  node("p", { class: "alert alert-warning" }, text(action === "place" ? "place_confirmation" : "release_confirmation")),
                  node("p", { class: "text-break" }, text("decision_reference") + " · " + accepted.operation_id),
                  node("p", { class: "private-text text-break" }, accepted.reason),
                  node("div", { class: "record-form-actions" }, confirm, reviseButton),
                );
                announce("review_ready");
              } catch (error) {
                if (!fresh()) return;
                if (error.status === 409 || error.status === 410) requireRefresh();
                else throw error;
              } finally { inFlight = false; }
            });
            if (fresh() && proof) preview.querySelector("button")?.focus();
          }, review);
        });
        editor.replaceChildren(form);
        reason.focus();
      }
      const scopeButtons = {};
      const scopes = node("div", { class: "row g-3" });
      for (const scope of ["case", "person"]) {
        const state = data.scopes[scope];
        const card = node(
          "div",
          { class: "col-12 col-lg-6" },
          node(
            "div",
            { class: "border rounded p-3 h-100" },
            node("h4", { class: "h6" }, scopeLabel(scope)),
            node(
              "p",
              {},
              text(state.active ? "active" : "inactive"),
            ),
          ),
        );
        const content = card.firstElementChild;
        if (state.active)
          content.append(
            node("p", { class: "private-text text-break" }, state.reason),
            node(
              "p",
              { class: "form-text text-break" },
              recorder(state.placed_by_name),
            ),
            node("p", { class: "form-text" }, stamp(state.created_at)),
          );
        const labelKey =
          scope === "case"
            ? state.active
              ? "release_application"
              : "place_application"
            : state.active
              ? "release_person"
              : "place_person";
        scopeButtons[scope] = button(labelKey, async () => edit(scope));
        content.append(scopeButtons[scope]);
        scopes.append(card);
      }
      const reference = node("input", { id: `hold-receipt-${++sequence}`, type: "text", required: true,
        autocomplete: "off", spellcheck: "false", class: "form-control" });
      const result = node("div", { tabindex: "-1", "aria-live": "polite", class: "text-break mt-2" });
      const lookup = node("form", { class: "mt-3" },
        node("label", { for: reference.id, class: "form-label" }, text("decision_reference")), reference,
        node("button", { type: "submit", class: "btn btn-outline-primary mt-2" }, text("find_receipt")), result);
      const report = key => {
        result.replaceChildren(node("p", {}, text(key)));
        result.focus();
      };
      reference.addEventListener("input", () => result.replaceChildren());
      lookup.addEventListener("submit", event => {
        event.preventDefault();
        if (!alive() || !section.contains(lookup) || !beforeChange()) return;
        const id = reference.value.trim().toUpperCase();
        if (!isId(id)) {
          report("invalid_reference");
          reference.focus();
          return;
        }
        task(() => write(async () => {
          report("checking_receipt");
          let response;
          try {
            response = await request(base + "receipt/", "POST", { operation_id: id });
          } catch (error) {
            if (!alive()) return;
            if (denied(error)) throw error;
            report("receipt_failed");
            return;
          }
          if (!alive()) return;
          const saved = response?.receipt;
          if (response?.application_id !== application || response.operation_id !== id || (saved !== null && (
            !isId(saved?.hold_id) || !["person", "case"].includes(saved.scope)
            || !["place", "release"].includes(saved.action) || (saved.action === "place") !== (id === saved.hold_id)
            || typeof saved.recorded_at !== "string" || !Number.isFinite(Date.parse(saved.recorded_at))
          ))) throw Object.assign(new Error(), { status: 403 });
          if (saved === null) return report("missing_receipt");
          const heading = node("h4", { class: "h6", tabindex: "-1" },
            text(saved.action === "place" ? "placed_receipt" : "released_receipt"));
          const comparison = node("div");
          const compare = button("compare_receipt", () => {
            if (!beforeChange()) return;
            return write(async () => {
              const notice = node("p", { role: "status", tabindex: "-1" }, text("checking_receipt"));
              comparison.replaceChildren(notice);
              try {
                const details = await request(base + "receipt/", "POST", { operation_id: id, compare: true });
                if (!alive() || !result.contains(comparison)) return;
                const current = details?.current;
                if (details?.application_id !== application || details.operation_id !== id
                  || !Object.entries(saved).every(([key, value]) => details.receipt?.[key] === value)
                  || current?.hold_id !== saved.hold_id || current.scope !== saved.scope
                  || typeof current.original_active !== "boolean"
                  || (current.active_hold_id !== null && !isId(current.active_hold_id))
                  || current.original_active !== (current.active_hold_id === saved.hold_id)
                  || (saved.action === "release" && current.original_active)) {
                  throw Object.assign(new Error(), { status: 403 });
                }
                notice.textContent = text(current.original_active ? "receipt_hold_active" : "receipt_hold_released");
                if (!current.original_active) comparison.append(node("p", {},
                  current.active_hold_id ? text("receipt_other_hold") + " · " + current.active_hold_id
                    : text("receipt_no_hold")));
                notice.focus();
              } catch (error) {
                if (!alive() || !result.contains(comparison)) return;
                if (denied(error)) throw error;
                notice.textContent = text("receipt_comparison_failed");
                notice.setAttribute("role", "alert");
                notice.focus();
              }
            });
          });
          result.replaceChildren(heading, node("p", {}, scopeLabel(saved.scope) + " · " + stamp(saved.recorded_at)),
            node("p", {}, text("original_hold") + " · " + saved.hold_id),
            node("p", { class: "form-text" }, text("receipt_help")), compare, comparison,
            button("clear_receipt", () => {
              reference.value = "";
              result.replaceChildren();
              reference.focus();
            }));
          heading.focus();
        }));
      });
      section.append(scopes, editor, lookup);
      let opened = false,
        pageTicket = 0,
        cursor = null,
        trail = [];
      const historyToggle = button("history", async () => {
        if (!beforeChange()) return;
        opened = !opened;
        historyToggle.setAttribute("aria-expanded", String(opened));
        history.hidden = !opened;
        if (opened) await loadHistory(null, []);
        else { pageTicket++; history.replaceChildren(); }
      });
      history.id = `document-hold-history-${++sequence}`;
      history.hidden = true;
      historyToggle.setAttribute("aria-expanded", "false");
      historyToggle.setAttribute("aria-controls", history.id);
      function renderHistory(page, next, previous) {
        cursor = next;
        trail = previous;
        const list = node("div");
        for (const item of page.history) {
          const record = node(
            "article",
            { class: "border-top pt-3 mt-3" },
            node("h4", { class: "h6" }, scopeLabel(item.scope)),
            node("p", {}, text(item.active ? "active" : "released")),
            node(
              "p",
              { class: "form-text text-break" },
              recorder(item.placed_by_name),
            ),
            node("p", { class: "form-text" }, stamp(item.created_at)),
            node("p", { class: "private-text text-break" }, item.reason),
          );
          if (item.released_at)
            record.append(
              node("p", { class: "form-text" }, stamp(item.released_at)),
              node(
                "p",
                { class: "form-text text-break" },
                recorder(item.released_by_name),
              ),
              node(
                "p",
                { class: "private-text text-break" },
                item.release_reason,
              ),
            );
          list.append(record);
        }
        if (!page.history.length)
          list.append(
            node("p", {}, text("history_empty")),
          );
        const actions = node("div", { class: "record-form-actions mt-3" });
        if (trail.length)
          actions.append(
            button("newer_history", () => loadHistory(trail.at(-1), trail.slice(0, -1), true)),
          );
        if (page.next_cursor && trail.length < 49)
          actions.append(
            button("earlier_history", () => loadHistory(page.next_cursor, [...trail, cursor], true)),
          );
        else if (page.next_cursor) actions.append(node("p", {}, text("history_bound")));
        history.replaceChildren(list, actions);
      }
      async function loadHistory(nextCursor, previousTrail, focus = false) {
        if (!beforeChange() || !opened) return;
        const ticket = ++pageTicket;
        await write(async () => {
          announce("loading_history");
          try {
            const result = await request(`${base}${nextCursor ? `?before=${encodeURIComponent(nextCursor)}` : ""}`);
            if (!alive() || !opened || ticket !== pageTicket) return;
            if (!Array.isArray(result?.history) || result.history.length > 20
              || !result.history.every(item => ["case", "person"].includes(item?.scope) && typeof item.active === "boolean")
              || (result.next_cursor !== null && (!isId(result.next_cursor) || result.next_cursor === nextCursor))) {
              throw new Error(text("history_failed"));
            }
            renderHistory(result, nextCursor, previousTrail);
            announce("history_loaded", focus);
          } catch (error) {
            if (!alive() || !opened || ticket !== pageTicket) return;
            if (denied(error)) throw error;
            history.querySelector("[data-hold-history-retry]")?.remove();
            const retry = button("retry_history", () => loadHistory(nextCursor, previousTrail, true));
            retry.setAttribute("data-hold-history-retry", "");
            history.append(retry);
            announce("history_failed", true);
          }
        });
      }
      section.append(
        node("div", { class: "record-form-actions mt-3" }, historyToggle),
        history,
      );
      container.append(section);
      return guard;
    };
  };
})();
