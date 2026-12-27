@extends('layouts.app')

@section('title', 'رحلاتي ودخلي - مشوار')

@section('content')
<div class="flex flex-col" x-data="driverHistoryState()">
    <div class="px-4 py-2 flex items-center justify-between gap-3">
        <h1 class="text-xl font-extrabold">رحلاتي ودخلي</h1>
        <button type="button" @click="fetchHistory()" class="text-button"><x-icon name="refresh" class="size-5" /> تحديث</button>
    </div>

    @include('layouts.load-problem', ['reload' => 'fetchHistory(pagination.current_page)'])

    <section aria-label="المجموع" class="part border-t flex items-start justify-between gap-3">
        <div>
            <p class="text-soft">دخلك حتى الآن</p>
            <p class="text-4xl font-extrabold"><span x-text="stats.total_earned_ils ?? '-'"></span> ₪</p>
            <p x-show="stats.street_ils > 0" x-cloak class="text-sm text-soft">منها بدون حجز: <span x-text="stats.street_ils"></span> ₪</p>
        </div>
        <div class="text-end">
            <p class="font-bold" x-text="stats.total_completed_trips === null || stats.total_completed_trips === undefined ? '-' : counted(stats.total_completed_trips, 'trips')"></p>
            <p x-show="stats.ratings_count > 0" class="font-bold" x-text="`تقييمك ${stats.average_rating} من 5`"></p>
            <p class="text-sm text-soft" x-text="counted(stats.ratings_count || 0, 'ratings')"></p>
        </div>
    </section>

    <p x-show="loading && trips.length === 0" role="status" class="p-4 text-soft">نحمّل رحلاتك...</p>
    <p x-show="!loading && !loadProblem && trips.length === 0" class="p-4">لم تكتمل لك أي رحلة بعد. تظهر هنا كل رحلة بعد وصول الراكب.</p>

    <template x-for="trip in trips" :key="trip.trip_type + '_' + trip.id">
        <article class="part flex flex-col gap-2">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-extrabold" x-text="trip.destination ? `من ${trip.origin} إلى ${trip.destination}` : trip.origin"></h2>
                    <p class="text-sm text-soft"><span x-text="trip.date_arabic"></span>، <span x-text="trip.rider_name"></span><span x-show="trip.trip_type === 'special'" x-text="'، ' + trip.type_arabic"></span></p>
                </div>
                <b class="shrink-0 text-xl font-extrabold" x-text="trip.fare_ils + ' ₪'"></b>
            </div>
            <template x-if="trip.rating">
                <div>
                    @include('rides.stars', ['count' => 'trip.rating.rating'])
                    <p x-show="trip.rating.comment" class="text-soft" x-text="trip.rating.comment"></p>
                </div>
            </template>
            <p x-show="!trip.rating" class="text-sm text-soft">لم يقيّم الراكب هذه الرحلة بعد.</p>
        </article>
    </template>

    @include('layouts.page-buttons')
</div>

<script nonce="{{ Vite::cspNonce() }}">
function driverHistoryState() {
    return {
        trips: [],
        stats: {
            total_completed_trips: null,
            total_earned_ils: null,
            average_rating: '—',
            ratings_count: 0,
        },
        loading: true,
        loadProblem: null,
        savedAt: null,
        pagination: {
            current_page: 1,
            last_page: 1,
            total: 0,
            from: 1,
            to: 10
        },

        changePage(p) {
            if (p >= 1 && p <= this.pagination.last_page) {
                this.fetchHistory(p);
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        },

        init() {
            const saved = savedCopies.find('driver_history');
            if (saved) {
                this.show(saved.value, saved.at);
                this.loading = false;
            }

            this.fetchHistory(1);

            window.addEventListener('online', () => this.fetchHistory(this.pagination.current_page));
            window.addEventListener('offline', () => this.fetchHistory(this.pagination.current_page));
        },

        show(data, savedAt) {
            this.trips = data.trips || [];
            this.stats = data.stats || this.stats;
            this.savedAt = savedAt;
            this.pagination = {
                current_page: data.current_page || 1,
                last_page: data.last_page || 1,
                total: data.total ?? data.stats?.total_completed_trips,
                from: data.from || 1,
                to: data.to || (data.trips || []).length
            };
        },

        async fetchHistory(page = 1) {
            const { ok, data, problem } = await server.get(`{{ route('api.driver.history') }}?page=${page}`);
            this.loading = false;
            this.loadProblem = problem;
            if (!ok) return;

            this.show(data, Date.now());
            if (page === 1) {
                savedCopies.keep('driver_history', data);
            }
        }
    };
}
</script>
@endsection
