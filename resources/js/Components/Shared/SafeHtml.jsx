import React from 'react';
import DOMPurify from 'dompurify';

const ALLOWED_TAGS = [
    'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's',
    'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'blockquote',
    'a', 'img', 'figure', 'figcaption',
];

const ALLOWED_ATTR = ['href', 'rel', 'target', 'src', 'alt', 'title'];

let hookRegistered = false;

function ensureHooks() {
    if (hookRegistered || typeof window === 'undefined' || !DOMPurify?.addHook) {
        return;
    }

    DOMPurify.addHook('afterSanitizeAttributes', (node) => {
        if (node.tagName === 'A') {
            const href = (node.getAttribute('href') || '').trim();
            if (!/^(https?:\/\/|mailto:|\/|#)/i.test(href)) {
                node.removeAttribute('href');
            }
            node.setAttribute('rel', 'noopener noreferrer');
        }

        if (node.tagName === 'IMG') {
            const src = (node.getAttribute('src') || '').trim();
            if (!/^(https?:\/\/|\/)/i.test(src)) {
                node.remove();
            }
        }
    });

    hookRegistered = true;
}

export function sanitizeHtml(html) {
    if (!html) return '';
    if (typeof window === 'undefined') return '';

    ensureHooks();

    return DOMPurify.sanitize(String(html), {
        ALLOWED_TAGS,
        ALLOWED_ATTR,
        ALLOW_DATA_ATTR: false,
        FORBID_TAGS: ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'form', 'input', 'textarea', 'select', 'button'],
        FORBID_ATTR: ['style', 'onerror', 'onload', 'onclick', 'onmouseover', 'onfocus'],
    });
}

export default function SafeHtml({ html, as: Component = 'div', className = '' }) {
    const clean = React.useMemo(() => sanitizeHtml(html), [html]);

    return (
        <Component
            className={className}
            dangerouslySetInnerHTML={{ __html: clean }}
        />
    );
}
