@extends('layouts.app')

@section('title', 'رحلاتي - مشوار')

@section('content')
<div class="flex flex-col" x-data="riderHistoryState()">
    <div class="px-4 py-2 flex items-center justify-between gap-3">
        <h1 class="text-xl font-extrabold">رحلاتي</h1>
        <button type="button" @click="fetchHistory()" class="text-button"><x-icon name="refresh" class="size-5" /> تحديث</button>
    </div>

    @include('layouts.load-problem', ['reload' => 'fetchHistory(pagination.current_page)'])

    <div x-show="successMessage" x-cloak role="status" class="notice border-b border-b-edge flex items-center justify-between gap-3">
        <span class="font-semibold" x-text="successMessage"></span>
        <button type="button" @click="successMessage = null" aria-label="إخفاء" class="icon-button"><x-icon name="close" /></button>
    </div>

    <p x-show="trips.length > 0" class="px-4 pb-3 text-soft">اكتملت <b class="text-ink" x-text="totalTrips === null ? '-' : counted(totalTrips, 'trips')"></b>، ودفعت فيها <b class="text-ink" x-text="(totalSpent ?? '-') + ' ₪'"></b>.</p>
    <p x-show="loading && trips.length === 0" role="status" class="p-4 text-soft">نحمّل رحلاتك...</p>

    <section x-show="!loading && !loadProblem && trips.length === 0" class="part border-t flex flex-col gap-3">
        <p>لم تكتمل لك أي رحلة بعد. تظهر رحلاتك هنا بعد وصولك، وتستطيع عندها أن تقيّم السائق.</p>
        <a href="{{ route('home') }}" class="button">ابحث عن مركبة</a>
    </section>

    <div x-show="trips.length > 0" class="border-t border-edge">
        <template x-for="trip in trips" :key="trip.trip_type + '_' + trip.id">
            <article class="part flex flex-col gap-3">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-extrabold" x-text="trip.destination ? `من ${trip.origin} إلى ${trip.destination}` : trip.origin"></h2>
                        <p class="text-sm text-soft"><span x-text="trip.date_arabic"></span>، <span x-text="counted(trip.seats, 'seats')"></span><span x-show="trip.trip_type === 'special'" x-text="'، ' + trip.type_arabic"></span></p>
                        <p class="text-sm text-soft">
                            <span x-text="trip.driver ? trip.driver.name : 'السائق'"></span><span x-show="trip.vehicle" x-text="'، ' + trip.vehicle?.type_arabic + '، اللوحة ' + trip.vehicle?.license_plate"></span>
                        </p>
                    </div>
                    <b class="shrink-0 text-xl font-extrabold" x-text="trip.fare_ils + ' ₪'"></b>
                </div>

                <template x-if="trip.rating">
                    <div>
                        <p class="flex items-center gap-2">تقييمك: @include('rides.stars', ['count' => 'trip.rating.rating'])</p>
                        <p x-show="trip.rating.comment" class="text-soft" x-text="trip.rating.comment"></p>
                    </div>
                </template>

                <template x-if="waitingRatings.includes(ratingId(trip))">
                    <p class="font-bold">تقييمك ينتظر الإرسال.</p>
                </template>
                <template x-if="trip.can_rate && !waitingRatings.includes(ratingId(trip))">
                    <div class="flex flex-col gap-2.5">
                        <p class="flex items-center justify-between gap-3"><b>كيف كان السائق؟</b> <span x-text="getRatingLabel(ratingOf(trip).stars)"></span></p>
                        <div class="flex justify-between">
                            <template x-for="star in 5" :key="star">
                                <button type="button" @click="ratingOf(trip).stars = star" :aria-label="`${star} من 5: ${getRatingLabel(star)}`" :aria-pressed="star === ratingOf(trip).stars" class="icon-button" :class="star <= ratingOf(trip).stars ? 'text-road' : 'text-soft'">
                                    <x-icon name="star" class="size-8" ::class="star <= ratingOf(trip).stars && 'fill-current'" />
                                </button>
                            </template>
                        </div>
                        <input type="text" x-model="ratingOf(trip).comment" placeholder="كلمة عن السائق (اختياري)" aria-label="كلمة عن السائق (اختياري)" class="field" maxlength="500">
                        <button type="button" @click="submitRating(trip)" :disabled="ratingOf(trip).stars === 0 || ratingOf(trip).isSending" class="button" x-text="ratingOf(trip).isSending ? 'نرسل تقييمك...' : 'أرسل التقييم'"></button>
                    </div>
                </template>
            </article>
        </template>
    </div>

    @include('layouts.page-buttons')
</div>

<script nonce="{{ Vite::cspNonce() }}">
function riderHistoryState() {
    return {
        trips: [],
        totalTrips: null,
        totalSpent: null,
        loading: true,
        loadProblem: null,
        savedAt: null,
        successMessage: null,
        waitingRatings: [],
        filledIn: {},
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
            const saved = savedCopies.find('rider_history');
            if (saved) {
                this.show(saved.value, saved.at);
                this.loading = false;
            }

            this.fetchHistory();

            this.refreshWaiting();
            outbox.addEventListener('change', () => this.refreshWaiting());
            outbox.addEventListener('sent', () => this.fetchHistory(this.pagination.current_page));
            window.addEventListener('online', () => this.fetchHistory(this.pagination.current_page));
            window.addEventListener('offline', () => this.fetchHistory(this.pagination.current_page));
        },

        ratingId: ratings.ratingId,

        // The stars and the comment the rider has filled in for a trip
        ratingOf(trip) {
            return this.filledIn[this.ratingId(trip)];
        },

        refreshWaiting() {
            this.waitingRatings = outbox.items.filter(item => !item.isRefused).map(item => item.id);
        },

        getRatingLabel(star) {
            switch(star) {
                case 1: return 'سيء جداً';
                case 2: return 'سيء';
                case 3: return 'مقبول';
                case 4: return 'جيد جداً';
                case 5: return 'ممتاز ومريح';
                default: return 'اختر التقييم';
            }
        },

        show(data, savedAt) {
            this.filledIn = ratings.withRatings(this.filledIn, data.trips || []);
            this.trips = data.trips || [];
            this.totalTrips = data.total_trips;
            this.totalSpent = data.total_spent_ils;
            this.savedAt = savedAt;
            this.pagination = {
                current_page: data.current_page || 1,
                last_page: data.last_page || 1,
                total: data.total ?? data.total_trips,
                from: data.from || 1,
                to: data.to || (data.trips || []).length
            };
        },

        async fetchHistory(page = 1) {
            const { ok, data, problem } = await server.get(`{{ route('api.rider.history') }}?page=${page}`);
            this.loading = false;
            this.loadProblem = problem;
            if (!ok) return;

            this.show(data, Date.now());
            if (page === 1) {
                savedCopies.keep('rider_history', data);
            }
        },

        async submitRating(trip) {
            const filledIn = this.ratingOf(trip);
            filledIn.isSending = true;
            const { ok, isRefused, problem } = await outbox.add({
                id: this.ratingId(trip),
                label: 'تقييم رحلة',
                details: `من ${trip.origin} إلى ${trip.destination}`,
                url: '{{ route('api.trips.rate') }}',
                body: {
                    trip_type: trip.trip_type,
                    trip_id: trip.id,
                    rating: filledIn.stars,
                    comment: filledIn.comment || null
                }
            });
            filledIn.isSending = false;

            if (isRefused) {
                alert(problem);
            } else {
                this.successMessage = ok
                    ? 'شكراً لك! تم تسجيل تقييمك للسائق بنجاح.'
                    : 'حفظنا تقييمك على هاتفك، وسنرسله عند عودة الإنترنت.';
            }
        }
    };
}
</script>
@endsection
