/**
 * Bangun node DOM secara aman untuk SweetAlert2 (`html: HTMLElement`) tanpa interpolasi string HTML.
 */
export function buildSwalNode(parts = [], subtext = '', subtextClass = 'text-gray-400 font-bold uppercase tracking-widest text-[9px]') {
    const container = document.createElement('div');
    const mainLine = document.createElement('span');

    parts.forEach((part) => {
        if (typeof part === 'string') {
            mainLine.appendChild(document.createTextNode(part));
        } else if (part && typeof part === 'object') {
            const el = document.createElement(part.tag || 'b');
            if (part.className) {
                el.className = part.className;
            }
            el.textContent = part.text ?? '';
            mainLine.appendChild(el);
        }
    });

    container.appendChild(mainLine);

    if (subtext) {
        container.appendChild(document.createElement('br'));
        const small = document.createElement('small');
        small.className = subtextClass;
        small.textContent = subtext;
        container.appendChild(small);
    }

    return container;
}

export function buildSwalDeleteNode(prefix, name, suffix = '?', subtext = 'Tindakan ini tidak dapat dibatalkan', highlightClass = 'text-red-600') {
    const parts = [];
    if (prefix) parts.push(prefix);
    parts.push({ tag: 'b', className: highlightClass, text: name ?? '' });
    if (suffix) parts.push(suffix);
    return buildSwalNode(parts, subtext);
}

export function buildSwalErrorList(errors) {
    const ul = document.createElement('ul');
    ul.className = 'text-left text-sm text-red-600';
    Object.values(errors || {}).forEach((message) => {
        const li = document.createElement('li');
        li.textContent = Array.isArray(message) ? message.join(', ') : String(message ?? '');
        ul.appendChild(li);
    });
    return ul;
}
