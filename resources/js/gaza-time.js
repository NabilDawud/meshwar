/**
 * Days and times as they are in Gaza, whatever the clock of the phone says. Swedish writes a day as 2027-01-03.
 */
const day = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Gaza', dateStyle: 'short' });
const longDay = new Intl.DateTimeFormat('ar-EG-u-nu-latn', { timeZone: 'UTC', weekday: 'long', day: 'numeric', month: 'long' });
const clock = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Gaza', timeStyle: 'short' });

/**
 * The day in Gaza at a moment, or some days after it.
 */
export function gazaDay(daysAhead = 0, moment = Date.now()) {
    if (!moment) return '';

    const [year, month, date] = day.format(new Date(moment)).split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, date + daysAhead)).toISOString().slice(0, 10);
}

export function gazaClock(moment) {
    return moment ? clock.format(new Date(moment)) : '';
}

/**
 * "اليوم", "غداً", "بعد غد", or a day like "الثلاثاء، 5 يناير"
 */
export function dayText(date, now = Date.now()) {
    if (!date) return '';

    const ahead = [0, 1, 2].findIndex((days) => gazaDay(days, now) === date);

    return ['اليوم', 'غداً', 'بعد غد'][ahead] ?? longDay.format(new Date(`${date}T00:00:00Z`));
}

/**
 * A day and the ones after it, for a list to choose from.
 */
export function daysFrom(first, count) {
    return Array.from({ length: count + 1 }, (_, days) => new Date(Date.parse(`${first}T00:00:00Z`) + days * 86400000).toISOString().slice(0, 10));
}

/**
 * The times of a day for a list to choose from. It starts at four in the morning, before the first trips. A time that was
 * saved before stays in the list, whatever it is.
 */
export function timeChoices(step, saved = '') {
    const pad = (number) => String(number).padStart(2, '0');
    const times = Array.from({ length: 1440 / step }, (_, index) => (240 + index * step) % 1440)
        .map((minutes) => `${pad(Math.floor(minutes / 60))}:${pad(minutes % 60)}`);

    return !saved || times.includes(saved) ? times : [saved, ...times];
}
