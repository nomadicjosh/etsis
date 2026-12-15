'use strict';

const fs = require('node:fs');
const vm = require('node:vm');

const labels = new Map();
function messages(id) {
    if (!/^[a-z-]+-labels$/.test(id)) throw new Error('Invalid label file');
    if (!labels.has(id)) {
        const file = ['shared', 'backend/workspace'].map(folder => `resources/views/${folder}/${id}.php`)
            .find(path => fs.existsSync(path));
        if (!file) throw new Error(`Missing labels for ${id}`);
        // Read the static English source strings without booting the framework.
        const source = fs.readFileSync(file, 'utf8');
        const literal = token => token.startsWith('"') ? JSON.parse(token)
            : token.slice(1, -1).replace(/\\(['\\])/g, '$1');
        const entries = {};
        const pattern = /('(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*")\s*=>\s*trans(?:_html|_attr)?\(\s*((?:(?:'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*")\s*(?:\.\s*)?)+),?\s*\)/g;
        for (const [, key, value] of source.matchAll(pattern)) {
            entries[literal(key)] = value.match(/'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*"/g).map(literal).join('');
        }
        if (!Object.keys(entries).length) throw new Error('No labels found in ' + file);
        labels.set(id, entries);
    }
    return labels.get(id);
}

function workflows(window, extras = []) {
    const document = {
        addEventListener() {}, removeEventListener() {},
        getElementById: id => id.endsWith('-labels') ? { textContent: JSON.stringify(messages(id)) } : null,
        querySelector: () => null,
    };
    window.addEventListener ??= () => {};
    window.removeEventListener ??= () => {};
    const context = {
        window, document, structuredClone, URLSearchParams, requestAnimationFrame: callback => queueMicrotask(callback),
        MutationObserver: class { observe() {} disconnect() {} },
    };
    for (const name of ['private-workflow-actions', 'academic-decision-controls', 'private-decision-controls', 'registration-change-recovery', ...extras]) {
        vm.runInNewContext(fs.readFileSync(`public/assets/js/${name}.js`, 'utf8'), context, { timeout: 500 });
    }
    return context;
}

module.exports = { messages, workflows };
