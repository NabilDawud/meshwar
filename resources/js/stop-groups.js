/**
 * The stops in groups for a list on a phone: one for every town, and one for every area of a town that has many stops.
 *
 * @returns {Array<{name: string, stops: Array<object>}>}
 */
export function stopGroups(stops) {
    const groups = new Map();

    for (const stop of stops) {
        // A list the phone saved earlier has no areas yet
        const name = stop.area ? `${stop.municipality} - ${stop.area}` : stop.municipality;
        groups.set(name, [...(groups.get(name) ?? []), stop]);
    }

    return [...groups].map(([name, inGroup]) => ({ name, stops: inGroup }));
}
