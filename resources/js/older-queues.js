const NEVER_USED_AGAIN = [
    'cached_driver_route',
    'cached_vehicle_photos',
    'driver_weekly_schedules_backup',
    'meshwar_driver_history_cache',
    'meshwar_driver_status',
    'meshwar_rider_history_cache',
    'mishwar_cached_bookings',
];

/**
 * Until December 2026 every page had a waiting list of its own, and most of them were rarely sent. Whatever still waits
 * in one moves to the shared list, so nothing people wrote is lost with the update. Can be deleted in spring 2027.
 */
export function moveOlderQueues(storage, outbox) {
    NEVER_USED_AGAIN.forEach((key) => storage.removeItem(key));

    const move = (key, toItem) => {
        const waiting = JSON.parse(storage.getItem(key) ?? '[]');
        storage.removeItem(key);
        [waiting].flat().filter(Boolean).forEach((old) => outbox.keep(toItem(old)));
    };

    move('mishwar_booking_outbox', ({ status, ...body }) => ({
        label: 'حجز مقعد',
        details: `من ${body.pickup_stop} إلى ${body.dropoff_stop}`,
        url: '/api/bookings',
        body,
    }));
    move('mishwar_request_outbox', (body) => ({
        label: 'طلب مشوار خاص',
        details: `من ${body.origin_name} إلى ${body.destination_name}`,
        url: '/api/requests',
        body,
    }));
    move('meshwar_driver_offers_outbox', ({ requestId, payload }) => ({
        id: `offer-${requestId}`,
        label: 'عرض سعر',
        details: `${payload.price_ils} ₪`,
        url: `/api/requests/${requestId}/offers`,
        body: payload,
    }));
    move('meshwar_ratings_outbox', (body) => ({
        id: `rating-${body.trip_type}-${body.trip_id}`,
        label: 'تقييم رحلة',
        details: `${body.rating} من 5`,
        url: '/api/trips/rate',
        body,
    }));
    move('meshwar_trip_end_outbox', () => ({
        id: 'trip_end',
        label: 'إنهاء الرحلة',
        url: '/api/driver/position',
        body: { is_trip_active: false },
    }));

    Object.keys(storage)
        .filter((key) => key.startsWith('meshwar_chat_outbox_'))
        .forEach((key) => move(key, ({ message, client_mutation_id }) => ({
            label: 'رسالة',
            details: message,
            url: `/api/chat/${key.split('_').pop()}`,
            body: { message, client_mutation_id },
        })));
}
