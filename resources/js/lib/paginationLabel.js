export function formatPaginationLabel(label) {
    if (!label) return '';
    const text = String(label);
    const lower = text.toLowerCase();

    if (lower.includes('previous') || lower.includes('prev') || lower.includes('laquo')) {
        return '«';
    }
    if (lower.includes('next') || lower.includes('raquo')) {
        return '»';
    }

    return text.replace(/&hellip;/gi, '…');
}
