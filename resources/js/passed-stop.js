import { gazaDay } from './gaza-time.js';
import { ageText } from './saved-copy.js';

/** After this long the vehicle may have turned round, so its place says nothing about where it goes. */
const OLD_POSITION = 15 * 60000;

/**
 * What to ask a rider who books from a stop the vehicle has already passed, or null when there is nothing to ask. The
 * nearest stop may be just behind or just ahead of the vehicle, so only the stops before it count as passed.
 *
 * @returns {?string}
 */
export function passedStopQuestion(vehicle, { pickup, dropoff, day }, now = Date.now()) {
    const age = now - Date.parse(vehicle.last_position_at);

    if (!vehicle.is_trip_active || day !== gazaDay(0, now) || !(age < OLD_POSITION)) {
        return null;
    }

    const goesBack = vehicle.is_two_way && vehicle.active_direction === 'return';
    const names = vehicle.stops.map((stop) => stop.name);
    const ahead = goesBack ? names.reverse() : names;
    const [from, to, nearest] = [pickup, dropoff, vehicle.last_landmark].map((name) => ahead.indexOf(name));
    const hasPassed = from !== -1 && from < to && from < nearest;

    return hasPassed
        ? `المركبة قرب «${vehicle.last_landmark}» (${ageText(now - age, now)})، أي أنها مرّت عن «${pickup}». قد لا ترجع إليها اليوم.\nهل تريد الحجز رغم ذلك؟`
        : null;
}
