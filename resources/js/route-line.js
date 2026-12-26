/** After this long the vehicle may have turned round, so its place says nothing about where it is now or goes next. */
export const OLD_POSITION = 15 * 60000;

/** Whether nobody has heard from the vehicle for too long. The line and the map then show it pale and dashed. */
export function isOldPosition({ last_position_at }, now = Date.now()) {
    return !(now - Date.parse(last_position_at) < OLD_POSITION);
}

/**
 * What the line of a route shows: its stops in the order of the trip, the part the rider takes, and the vehicle at the
 * stop where it was last seen. Places on the line are percentages from its beginning.
 */
export function routeLine(vehicle, { from, to } = {}, now = Date.now()) {
    const isOnTheWay = Boolean(vehicle.is_trip_active && !vehicle.is_future_date);
    const names = vehicle.stops.map((stop) => stop.name);
    const [first, last] = [names.indexOf(from), names.indexOf(to)];
    const goesBack = first !== -1 && last !== -1
        ? first > last
        : vehicle.is_two_way && (first === names.length - 1 || last === 0 || (isOnTheWay && vehicle.active_direction === 'return'));

    const stops = goesBack ? vehicle.stops.slice().reverse() : vehicle.stops;
    const find = (name) => stops.findIndex((stop) => stop.name === name);
    const place = (index) => (index / Math.max(stops.length - 1, 1)) * 100;
    const start = Math.max(find(from), 0);
    const end = find(to) === -1 ? stops.length - 1 : find(to);
    const seenAt = isOnTheWay ? find(vehicle.last_landmark) : -1;
    const isInRide = (index) => index >= start && index <= end;

    return {
        stops: stops.map((stop, index) => ({ ...stop, at: place(index), isInRide: isInRide(index), isNearDanger: stop.status === 'warning' })),
        from: stops[start]?.name,
        to: stops[end]?.name,
        ride: { start: place(start), end: place(end) },
        car: seenAt === -1 ? null : {
            name: vehicle.last_landmark,
            at: place(seenAt),
            isOld: isOldPosition(vehicle, now),
        },
        nearDanger: stops.filter((stop, index) => isInRide(index) && stop.status === 'warning').map((stop) => stop.name),
    };
}

/**
 * The warning about closed stops that a planned trip passes, on one vehicle or on both, or nothing when it passes none.
 */
export function dangerOnTheWay({ stops = [], leg_1: first, leg_2: second }) {
    const passed = [...stops, ...(first?.stops ?? []), ...(second?.stops ?? [])].flatMap((stop) => stop.closed_on_the_way ?? []);

    return passed.length === 0
        ? ''
        : `قد تمر هذه الرحلة قرب منطقة عسكرية خطرة، عند: ${[...new Set(passed)].join('، ')}. غالباً يسلك السائق طريقاً فرعياً، فاسأله عن الطريق قبل أن تتحرك.`;
}

/**
 * How many people get on and off at each stop. The names are in the order of the trip, so who goes the other way is left out.
 */
export function peopleAtStops(names, rides) {
    const thisWay = rides.filter(({ from, to }) => names.indexOf(from) !== -1 && names.indexOf(from) < names.indexOf(to));
    const seats = (isCounted) => thisWay.filter(isCounted).reduce((sum, ride) => sum + ride.seats, 0);

    return names.map((name) => ({
        name,
        willGetOn: seats(({ from, status }) => from === name && status === 'confirmed'),
        gotOn: seats(({ from, status }) => from === name && status !== 'confirmed'),
        willGetOff: seats(({ to, status }) => to === name && status !== 'completed'),
        gotOff: seats(({ to, status }) => to === name && status === 'completed'),
    }));
}
