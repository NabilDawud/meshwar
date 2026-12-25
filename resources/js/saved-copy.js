/**
 * What a page shows when it can't load, and what people typed in a form that could not be saved.
 */
export class SavedCopies {
    constructor(storage) {
        this.storage = storage;
    }

    keep(name, value) {
        try {
            this.storage.setItem(`mishwar_saved_${name}`, JSON.stringify({ at: Date.now(), value }));
        } catch {
            // No room or no storage: the page works without its copy
        }
    }

    /**
     * @returns {?{at: number, value: object}}
     */
    find(name) {
        try {
            return JSON.parse(this.storage.getItem(`mishwar_saved_${name}`));
        } catch {
            return null;
        }
    }

    drop(name) {
        try {
            this.storage.removeItem(`mishwar_saved_${name}`);
        } catch {
            // Nothing was saved
        }
    }
}

const relativeTime = new Intl.RelativeTimeFormat('ar-u-nu-latn', { numeric: 'auto' });

/**
 * "قبل 5 دقائق" for a moment in the past
 */
export function ageText(time, now) {
    const minutes = Math.floor((now - time) / 60000);

    if (minutes < 1) return 'الآن';
    if (minutes < 60) return relativeTime.format(-minutes, 'minute');
    if (minutes < 1440) return relativeTime.format(-Math.floor(minutes / 60), 'hour');

    return relativeTime.format(-Math.floor(minutes / 1440), 'day');
}

/**
 * How old the position of a vehicle is. The server's words are only right while they are new, so for an older list the
 * phone counts again. `now` is null while the list is new.
 */
export function positionAge({ last_position_at, position_age_arabic }, now) {
    return now === null ? position_age_arabic : ageText(Date.parse(last_position_at), now);
}
