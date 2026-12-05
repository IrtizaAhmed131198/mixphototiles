const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('resources/views/livewire/collection-detail.blade.php', 'utf8');
const start = source.indexOf('        function filterCollectionColors()');
const end = source.indexOf('        function updateSelectedConfig()', start);
assert(start >= 0 && end > start);

function classList(initial = []) {
    const values = new Set(initial);
    return {
        contains: value => values.has(value),
        remove: value => values.delete(value),
        add: value => values.add(value),
        toggle: (value, enabled) => enabled ? values.add(value) : values.delete(value),
    };
}
let type = 'indian';
const colors = ['White', ' Black ', 'Oak'].map((name, index) => ({
    style: {}, classList: classList(index === 0 ? ['active'] : []),
    getAttribute: key => key === 'data-color' ? name : `${name.trim().toLowerCase()}-frame`,
}));
const cluster = { classList: classList(['white-frame']) };
const count = {};
const context = {
    isTileCollection: false,
    document: {
        querySelector: () => type ? { getAttribute: () => type } : null,
        querySelectorAll: selector => selector === '.clusterFrameWrp' ? [cluster] : colors,
        getElementById: () => count,
    },
};
vm.createContext(context);
vm.runInContext(source.slice(start, end), context);
const displays = () => colors.map(color => color.style.display);
for (let repeat = 0; repeat < 2; repeat++) {
    context.filterCollectionColors();
    assert.deepEqual(displays(), ['none', 'flex', 'none']);
    assert(colors[1].classList.contains('active'));
    assert(cluster.classList.contains('black-frame'));
    assert(!cluster.classList.contains('white-frame'));
    assert.equal(count.textContent, '(1)');
}
type = 'european';
context.filterCollectionColors();
assert.deepEqual(displays(), ['flex', 'flex', 'flex']);
assert.equal(count.textContent, '(3)');
colors.forEach((color, index) => color.classList.toggle('active', index === 2));
context.filterCollectionColors();
assert(cluster.classList.contains('oak-frame'));
type = 'indian';
context.filterCollectionColors();
assert(colors[1].classList.contains('active'));
assert(!cluster.classList.contains('oak-frame'));
context.isTileCollection = true;
type = null;
context.filterCollectionColors();
assert.deepEqual(displays(), ['flex', 'none', 'none']);
assert(colors[0].classList.contains('active'));
assert.equal(count.textContent, '(1)');
console.log('PASS: collection Indian black-only, European colors, switching, preview and tile behavior');
