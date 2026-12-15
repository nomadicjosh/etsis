// Read only the static translated source strings used by these English DOM fixtures.
const fs = require('node:fs');
const source = fs.readFileSync('resources/views/shared/admission-casework-labels.php', 'utf8');
const labels = {};
const literal = String.raw`"(?:[^"\\]|\\.)*"|'(?:[^'\\]|\\.)*'`;
const entry = new RegExp(String.raw`["']([a-z_]+)["']\s*=>\s*trans\(\s*((?:${literal})(?:\s*\.\s*(?:${literal}))*)\s*,?\s*\)`, 'g');
for (const match of source.matchAll(entry)) {
    labels[match[1]] = [...match[2].matchAll(new RegExp(literal, 'g'))].map(([token]) =>
        token.startsWith('"') ? JSON.parse(token) : token.slice(1, -1).replace(/\\(['\\])/g, '$1')).join('');
}
if (Object.keys(labels).length !== (source.match(/=> trans\(/g) || []).length) throw new Error('Casework fixture labels are incomplete.');
module.exports = labels;
