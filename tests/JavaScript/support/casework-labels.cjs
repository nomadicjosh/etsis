// Read only the static translated source strings used by these English DOM fixtures.
const fs = require('node:fs');
const source = fs.readFileSync('resources/views/shared/admission-casework-labels.php', 'utf8');
const labels = {};
for (const match of source.matchAll(/"([a-z_]+)"\s*=>\s*trans\(\s*((?:"(?:[^"\\]|\\.)*"\s*(?:\.\s*)?)+),?\s*\)/g)) {
    labels[match[1]] = [...match[2].matchAll(/"(?:[^"\\]|\\.)*"/g)].map(token => JSON.parse(token[0])).join('');
}
if (Object.keys(labels).length !== (source.match(/=> trans\(/g) || []).length) throw new Error('Casework fixture labels are incomplete.');
module.exports = labels;
