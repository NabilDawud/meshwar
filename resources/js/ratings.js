export const ratingId = ({ trip_type, id }) => `rating-${trip_type}-${id}`;

/**
 * What the rider has filled in for each trip. A trip that is new in the list starts empty, and the others stay as they are.
 */
export function withRatings(ratings, trips) {
    const empty = trips.map((trip) => [ratingId(trip), { stars: 0, comment: '', isSending: false }]);

    return { ...Object.fromEntries(empty), ...ratings };
}
