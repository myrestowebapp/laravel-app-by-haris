{{-- Include inside a script element, before building HTML from names, pages, or browser strings sent by visitors. --}}
// Escapes every string in a value (text, list or record) for use in HTML text and quoted attributes
function escapeFields(value) {
    if (typeof value === 'string') {
        return value.replace(/[&<>"'`]/g, c => '&#' + c.charCodeAt(0) + ';');
    }
    if (Array.isArray(value)) return value.map(escapeFields);
    if (value && typeof value === 'object') {
        return Object.fromEntries(Object.entries(value).map(([k, v]) => [k, escapeFields(v)]));
    }
    return value;
}
