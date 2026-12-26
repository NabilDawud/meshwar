/**
 * Days and times as they are in Gaza, whatever the clock of the phone says. Swedish writes a day as 2027-01-03.
 */
const day = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Gaza', dateStyle: 'short' });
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
