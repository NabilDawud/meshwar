/**
 * The link that calls a number. Many people in Gaza have a foreign SIM card, which needs the country before the number.
 */
export function dialLink(phone) {
    if (!phone) return null;

    return 'tel:' + phone.replaceAll(' ', '').replace(/^0(5[69]\d{7})$/, '+970$1');
}
