// Preview only: the server re-evaluates the expression exactly (decimal math).
// Supports digits, one decimal separator (. or ,), + and -.
export function evaluateAmountExpression(input) {
    if (typeof input !== 'string') return null;
    // Same rules as the server parser (Dec::parseUserAmount).
    let s = input.replace(/[\s\u00A0\u202F\u2009'$€£]/g, '').replace(/[\u2212\u2013]/g, '-');
    const lastComma = s.lastIndexOf(',');
    const lastDot = s.lastIndexOf('.');
    s = lastComma > lastDot ? s.replace(/\./g, '').replace(/,/g, '.') : s.replace(/,/g, '');
    if (!/^-?\d+(\.\d{1,2})?([+\-]\d+(\.\d{1,2})?)*$/.test(s)) return null;
    // Work in integer cents to avoid floating point drift in the preview.
    const parts = s.match(/[+\-]?\d+(\.\d{1,2})?/g) || [];
    let cents = 0;
    for (const p of parts) {
        const sign = p.startsWith('-') ? -1 : 1;
        const [i, d = ''] = p.replace(/^[+\-]/, '').split('.');
        cents += sign * (parseInt(i, 10) * 100 + parseInt((d + '00').slice(0, 2), 10));
    }
    const neg = cents < 0;
    const abs = Math.abs(cents);
    return (neg ? '-' : '') + Math.floor(abs / 100) + '.' + String(abs % 100).padStart(2, '0');
}
