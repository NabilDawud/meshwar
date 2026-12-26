import assert from 'node:assert/strict';
import { test } from 'node:test';
import { ratingId, withRatings } from '../../resources/js/ratings.js';

const trip = { trip_type: 'special', id: 3 };

test('a rating starts without stars', () => {
    assert.deepEqual(withRatings({}, [trip]), { 'rating-special-3': { stars: 0, comment: '', isSending: false } });
});

test('chosen stars and a typed comment stay when the list loads again', () => {
    const ratings = withRatings({}, [trip]);
    ratings[ratingId(trip)].stars = 4;
    ratings[ratingId(trip)].comment = 'سائق محترم';

    const later = withRatings(ratings, [{ trip_type: 'booking', id: 3 }, trip]);

    assert.deepEqual(later[ratingId(trip)], { stars: 4, comment: 'سائق محترم', isSending: false });
    assert.equal(later['rating-booking-3'].stars, 0);
});
