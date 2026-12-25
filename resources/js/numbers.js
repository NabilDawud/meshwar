/**
 * Numbers people type, and fares people read.
 */
const NUMBER_FIELDS = 'input[inputmode="numeric"], input[inputmode="decimal"], input[type="tel"], input[type="search"]';
const FARE_UNKNOWN = 'اسأل السائق عن الأجرة';

/**
 * Many phones in Gaza type ١٥ and not 15.
 */
export function latinDigits(text) {
    return text
        .replace(/[٠-٩]/g, (digit) => digit.charCodeAt(0) - 0x660)
        .replace(/[۰-۹]/g, (digit) => digit.charCodeAt(0) - 0x6f0)
        .replaceAll('٫', '.');
}

/**
 * Change Arabic digits while they are typed. It listens before the page's own fields do, so they only see the result.
 */
export function acceptArabicDigits(document) {
    document.addEventListener('input', ({ target }) => {
        if (!target.matches?.(NUMBER_FIELDS)) return;

        const latin = latinDigits(target.value);
        if (latin !== target.value) {
            const caret = target.selectionStart;
            target.value = latin;
            target.setSelectionRange(caret, caret);
        }
    }, { capture: true });
}

/**
 * The amount of money that was typed, or null when it can't be read. Nothing is ever guessed in its place.
 *
 * @returns {?number}
 */
export function readAmount(typed) {
    const text = latinDigits(String(typed ?? '')).trim();

    return /^\d+(\.\d{1,2})?$/.test(text) ? Number(text) : null;
}

/**
 * The sum of typed amounts, or null when one of them can't be read. An empty one counts as none.
 *
 * @returns {?number}
 */
export function addAmounts(typed) {
    const amounts = typed.map((text) => readAmount(text || 0));

    return amounts.includes(null) ? null : Math.round(amounts.reduce((sum, amount) => sum + amount, 0) * 100) / 100;
}

/**
 * What one seat costs between two stops of a route, the same in both directions. The server has already added up the
 * segments of every stop. 0 means that nobody knows the fare.
 */
export function fareBetween(stops, from, to) {
    const fareAt = (name) => stops.find((stop) => stop.name === name)?.fare_from_start;
    const fare = Math.abs(fareAt(to) - fareAt(from));

    return Number.isNaN(fare) ? 0 : Math.round(fare * 100) / 100;
}

export function fareText(fare) {
    return Number(fare) > 0 ? `${Number(fare)} ₪` : FARE_UNKNOWN;
}
