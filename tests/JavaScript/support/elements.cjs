// Minimal element fixture for controller behavior; no layout engine, network or browser process.
class Element {
    constructor(tag, attributes = {}) {
        this.tag = tag; this.attributes = attributes; this.children = []; this.events = {};
        this.value = attributes.value ?? ''; this.checked = !!attributes.checked;
        this.hidden = !!attributes.hidden; this.id = attributes.id ?? ''; this.disabled = !!attributes.disabled;
        if (!this.classList) this.classList = {
            add: (...classes) => {
                this.attributes.class = [...new Set([...(this.attributes.class || '').split(/\s+/), ...classes])].join(' ').trim();
            },
            remove: name => {
                this.attributes.class = (this.attributes.class || '').split(/\s+/).filter(token => token !== name).join(' ');
            },
            contains: name => (this.attributes.class || '').split(/\s+/).includes(name),
        };
        this.parent = null; this.files = []; this.name = attributes.name ?? ''; this.dataset = {}; this.text = ''; this.isConnected = true;
    }
    append(...children) {
        for (const child of children.flat(Infinity)) {
            if (child === null || child === undefined) continue;
            const element = child instanceof Element ? child : Object.assign(new Element('text'), { text: String(child) });
            element.parent = this; this.children.push(element);
        }
    }
    prepend(...children) { const previous = this.children; this.children = []; this.append(...children); this.children.push(...previous); }
    after(...children) {
        if (!this.parent) return;
        const holder = new Element('fragment');holder.append(...children);
        const index = this.parent.children.indexOf(this);
        for (const child of holder.children) child.parent = this.parent;
        this.parent.children.splice(index + 1, 0, ...holder.children);
    }
    replaceChildren(...children) { this.children = []; this.text = ''; this.append(...children); }
    get parentNode() { return this.parent; }
    toggleAttribute(name, force = !Object.hasOwn(this.attributes, name)) {
        if (force) this.setAttribute(name, '');
        else this.removeAttribute(name);
        return force;
    }
    get lastChild() { return this.children.at(-1) ?? null; }
    get textContent() { return this.text + this.children.map(child => child.textContent).join(''); }
    set textContent(text) { this.children = []; this.text = String(text); }
    getAttribute(name) { return this.attributes[name] ?? null; }
    reportValidity() { return true; }
    setAttribute(name, value) { this.attributes[name] = value; }
    removeAttribute(name) { delete this.attributes[name]; }
    contains(element) { return walk(this).includes(element); }
    closest(selector) {
        for (let current = this; current; current = current.parent) {
            if (selector.split(',').some(part => {
                const choice = part.trim();
                if (choice === '[hidden]') return current.hidden;
                if (choice === '[inert]') return !!current.attributes.inert;
                if (choice.startsWith('.')) return (current.attributes.class || '').split(/\s+/).includes(choice.slice(1));
                if (choice.startsWith('#')) return current.id === choice.slice(1);
                return current.tag === choice;
            })) return current;
        }
        return null;
    }
    addEventListener(name, callback) { this.events[name] = callback; }
    remove() { if (this.parent) this.parent.children = this.parent.children.filter(child => child !== this); }
    focus() { this.focused = true; }
    setCustomValidity() {}
    querySelectorAll(selector) { return walk(this).filter(element => selector.split(',').some(tag => tag.trim() === element.tag)); }
    querySelector(selector) {
        const attribute = selector.match(/^\[([a-z-]+)="([^"]*)"\]$/);
        if (attribute) return walk(this).find(element => element.attributes[attribute[1]] === attribute[2]) || null;
        const match = selector.match(/^\[data-entry="([^"]+)"\] \[data-field="([^"]+)"\]$/);
        if (!match) return /^[a-z][a-z0-9-]*$/i.test(selector) ? walk(this).find(element => element !== this && element.tag === selector) || null : null;
        const card = walk(this).find(element => element.attributes['data-entry'] === match[1]);
        return card ? walk(card).find(element => element.attributes['data-field'] === match[2]) : null;
    }
}
const node = (tag, attributes = {}, ...children) => {
    const element = new Element(tag, attributes); element.append(...children); return element;
};
const walk = element => [element, ...element.children.flatMap(walk)];
module.exports = { Element, node, walk };
