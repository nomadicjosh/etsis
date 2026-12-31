// Opt-in reference-institution web measurement driver. No dependencies beyond Node's built-in fetch.
// Usage: node tests/Load/drive.mjs <plan.json>; prints one JSON result line. The plan names the loopback base URL,
// the number of concurrent simulated people, how long to run, a per-run CSRF token and the routes to request.
// A route is a read (GET, or POST with a form body) or the student registration flow: review, then confirm.
import { readFileSync } from 'node:fs';
import http from 'node:http';

const plan = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const routes = plan.routes;
const debug = process.env.ETSIS_REFERENCE_DEBUG === '1';
const registered = new Set();
const attempted = new Map();
const samples = Object.fromEntries(routes.map((route) => [route.name, { times: [], errors: 0, statuses: {} }]));

function fill(text, person) {
    return text.replaceAll('{student}', person.student).replaceAll('{section}', person.section)
        .replaceAll('{term}', plan.term);
}

function send(route, person, path, body) {
    const headers = {
        'X-Fictional-Person': route.staff ? 'staff' : String(person.index),
        Accept: route.accept ?? 'application/json',
    };
    let payload = '';
    if (body !== undefined) {
        payload = new URLSearchParams(body).toString();
        headers['Content-Type'] = 'application/x-www-form-urlencoded';
        headers['Content-Length'] = Buffer.byteLength(payload);
        headers['X-CSRF-Token'] = plan.csrf;
    }
    // One connection per request (agent: false), with a hard 30-second ceiling that destroys the socket.
    return new Promise((resolve, reject) => {
        const request = http.request(plan.base_url + path, {
            method: body === undefined ? 'GET' : 'POST',
            headers,
            agent: false,
        }, (response) => {
            const chunks = [];
            response.on('data', (chunk) => chunks.push(chunk));
            response.on('end', () => {
                const text = Buffer.concat(chunks).toString('utf8');
                if (debug && response.statusCode >= 400) {
                    process.stderr.write(route.name + ' ' + response.statusCode + ' ' + text.slice(0, 300) + '\n');
                }
                resolve({ status: response.statusCode, text });
            });
            response.on('error', reject);
        });
        request.setTimeout(30000, () => request.destroy(new Error('timeout')));
        request.on('error', reject);
        request.end(payload);
    });
}

async function hit(route, person) {
    const started = performance.now();
    let status = 0;
    try {
        if (route.flow === 'register') {
            // Each simulated student tries a section at most once, as a person would after seeing the outcome.
            const tried = attempted.get(person.index) ?? new Set();
            attempted.set(person.index, tried);
            const open = person.targets.filter((section) => !tried.has(section));
            const choices = open.length > 0 ? open : person.targets;
            const target = choices[Math.floor(Math.random() * choices.length)];
            tried.add(target);
            const form = { student_id: person.student, section_id: target };
            const review = await send(route, person, '/portal/api/registration/review/', form);
            status = review.status;
            if (status === 200) {
                const proof = JSON.parse(review.text);
                const done = await send(route, person, '/portal/api/register/', {
                    ...form,
                    operation_id: proof.operation_id,
                    revision: proof.revision,
                    review_token: proof.review_token,
                });
                status = done.status;
                if (status === 200) {
                    // A repeat for a seat already held returns that registration; count each seat once.
                    registered.add(person.index + ':' + target);
                }
            }
        } else {
            const body = route.body === undefined ? undefined
                : Object.fromEntries(Object.entries(route.body).map(([key, value]) => [key, fill(value, person)]));
            status = (await send(route, person, fill(route.path, person), body)).status;
        }
    } catch {
        status = 0;
    }
    const sample = samples[route.name];
    sample.times.push(performance.now() - started);
    sample.statuses[status] = (sample.statuses[status] ?? 0) + 1;
    // A 409 or 422 is a clean refusal (for example, already registered); only failures count as errors.
    if (status === 0 || status >= 500 || (status >= 400 && status !== 409 && status !== 422)) sample.errors++;
}

async function user(slot, until) {
    let turn = slot;
    while (performance.now() < until) {
        const person = plan.people[(turn * 7919 + slot * 104729) % plan.people.length];
        await hit(routes[turn % routes.length], person);
        turn++;
    }
}

// Warm every read route once before timing; the registration flow is not warmed so every confirm is counted.
for (const route of routes) {
    if (route.flow === undefined) await hit(route, plan.people[0]);
}
for (const sample of Object.values(samples)) {
    sample.times = [];
    sample.errors = 0;
    sample.statuses = {};
}
const until = performance.now() + plan.seconds * 1000;
await Promise.all(Array.from({ length: plan.concurrency }, (_, slot) => user(slot, until)));
const pick = (sorted, share) => (sorted.length === 0 ? 0
    : sorted[Math.min(sorted.length - 1, Math.floor(share * sorted.length))]);
const result = {};
for (const [name, sample] of Object.entries(samples)) {
    const sorted = [...sample.times].sort((a, b) => a - b);
    result[name] = {
        requests: sorted.length,
        p50_ms: Math.round(pick(sorted, 0.5)),
        p95_ms: Math.round(pick(sorted, 0.95)),
        max_ms: Math.round(sorted.at(-1) ?? 0),
        errors: sample.errors,
        statuses: sample.statuses,
    };
}
process.stdout.write(JSON.stringify({
    concurrency: plan.concurrency, seconds: plan.seconds, routes: result, distinct_registrations: registered.size,
}) + '\n');
