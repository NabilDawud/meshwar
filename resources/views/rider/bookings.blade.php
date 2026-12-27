@extends('layouts.app')

@section('title', 'حجوزاتي - مشوار')

@section('content')
<div class="flex flex-col" x-data="riderBookingsState({ initialBookings: @js($initialBookings ?? []) })">
    <div class="px-4 py-2 flex items-center justify-between gap-3">
        <h1 class="text-xl font-extrabold">حجوزاتي</h1>
        <button type="button" @click="fetchBookings()" class="text-button"><x-icon name="refresh" class="size-5" /> تحديث</button>
    </div>

    @include('layouts.load-problem', ['reload' => 'fetchBookings()'])

    <p x-show="syncNotification" x-cloak role="status" :class="syncNotification?.ok ? 'notice' : 'notice-warn'" class="flex items-center justify-between gap-3">
        <span class="font-semibold" x-text="syncNotification?.message"></span>
        <button type="button" @click="syncNotification = null" aria-label="إخفاء" class="icon-button"><x-icon name="close" /></button>
    </p>

    @if($demoBookings->isNotEmpty())
        @include('rider.demo-bookings')
    @endif

    <p x-show="loading && bookings.length === 0" role="status" class="p-4 text-soft">نحمّل حجوزاتك...</p>

    <section x-show="!loading && !loadProblem && bookings.length === 0" x-cloak class="part border-t flex flex-col gap-3">
        <p>لا حجوزات لديك. اختر مركبة على طريقك واحجز مقعداً فيها.</p>
        <a href="{{ route('home') }}" class="button">ابحث عن مركبة</a>
    </section>

    <div x-show="bookings.length > 0" class="border-t border-edge">
        <template x-for="b in bookings" :key="b.id">
            <article class="px-4 py-3.5 border-b border-edge flex flex-col gap-3" :class="isComing(b) && 'bg-sheet'">
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="text-lg font-extrabold" x-text="b.route ? b.route.name : 'مسار الرحلة'"></h2>
                        <b class="shrink-0 mt-0.5" :class="b.status.startsWith('cancelled') ? 'text-warn' : 'text-road'" x-text="b.status_arabic"></b>
                    </div>
                    <p class="text-sm text-soft">
                        <span x-text="dayText(b.travel_date)"></span>، <span x-text="counted(b.seats, 'seats')"></span>، <span x-text="fareText(b.fare_ils)"></span>
                    </p>
                </div>

                <p x-show="b.status === 'boarded'" class="font-semibold">أنت الآن في المركبة. رحلة آمنة!</p>

                <p x-show="b.status === 'cancelled_by_driver'" class="notice-warn">
                    <b>سبب الإلغاء:</b> <span x-text="b.cancellation_reason || 'لم تكن المركبة جاهزة عند بدء الرحلة.'"></span>
                </p>

                <p x-show="b.route?.drifting && b.status === 'confirmed'" class="notice-warn">
                    <b>المركبة خارج خط سيرها الآن.</b>
                    <span x-text="b.driver?.phone ? 'اتصل بالسائق قبل أن تخرج إلى المحطة.' : 'رقم السائق غير مسجل.'"></span>
                </p>

                <p x-show="b.closed_stop_reason" class="notice-warn">
                    <b x-text="b.closed_stop_reason"></b>
                    لا تذهب إليها، واتفق مع السائق على محطة أخرى.
                </p>

                <template x-if="isComing(b) && b.route?.stops?.length > 1">
                    <div>
                        <p x-show="!b.route.is_trip_active || b.travel_date > todayDate" class="font-bold" x-text="b.travel_date > todayDate ? 'رحلة ' + dayText(b.travel_date) : 'لم تبدأ الرحلة بعد'"></p>
                        @include('rides.line', [
                            'line' => 'routeLine({ ...b.route, is_future_date: b.travel_date > todayDate }, { from: b.pickup_stop, to: b.dropoff_stop }, countAgesAt ?? Date.now())',
                            'age' => 'positionAge(b.route, countAgesAt)',
                        ])
                    </div>
                </template>
                <p x-show="!isComing(b) || !(b.route?.stops?.length > 1)">
                    من <b x-text="b.pickup_stop || 'محطة غير محددة'"></b> إلى <b x-text="b.dropoff_stop || 'محطة تتفقان عليها'"></b>
                </p>

                <div class="flex items-center justify-between gap-3">
                    <p>
                        <b class="block" x-text="b.driver ? b.driver.name : 'السائق'"></b>
                        <span class="text-sm text-soft" x-text="b.vehicle ? b.vehicle.type_arabic : 'مركبة'"></span>
                    </p>
                    <template x-if="b.driver?.phone && b.status === 'confirmed'">
                        <a :href="dialLink(b.driver.phone)" class="button shrink-0"><x-icon name="phone" /> <span>اتصل <span dir="ltr" x-text="b.driver.phone"></span></span></a>
                    </template>
                    <template x-if="!b.driver?.phone && b.status === 'confirmed'">
                        <span class="text-sm text-soft">رقم الهاتف غير متوفر</span>
                    </template>
                </div>

                <template x-if="b.location_share?.status === 'requested'">
                    <div class="notice bg-ground flex flex-col gap-3">
                        <p><b>يسألك السائق أين أنت.</b> هل تشاركه موقعك؟ تنتهي المشاركة وحدها بعد 15 دقيقة، أو عندما تصعد.</p>
                        <div class="grid grid-cols-2 gap-2.5">
                            <button type="button" @click="respondLocationShare(b.location_share.id, 'accept')" class="button">نعم، شاركه</button>
                            <button type="button" @click="respondLocationShare(b.location_share.id, 'reject')" class="button-second">لا</button>
                        </div>
                    </div>
                </template>

                <template x-if="b.location_share?.is_active">
                    <div :class="locationProblem ? 'notice-warn' : 'notice bg-ground'" class="flex flex-col gap-3">
                        <p>
                            <b x-text="locationProblem ? 'موقعك لا يصل إلى السائق الآن.' : 'يرى السائق موقعك الآن.'"></b>
                            <span x-text="locationProblem ? 'فعّل إذن الموقع في هاتفك، أو اتصل بالسائق.' : 'تنتهي المشاركة وحدها بعد 15 دقيقة، أو عندما تصعد.'"></span>
                        </p>
                        <button type="button" @click="endLocationShare(b.location_share.id)" class="button-stop">أنهِ المشاركة</button>
                    </div>
                </template>

                <template x-if="b.can_cancel && !waitingCancels.includes(`booking-cancel-${b.id}`)">
                    <button type="button" @click="cancelBooking(b)" :disabled="cancellingId === b.id" class="button-stop" x-text="cancellingId === b.id ? 'نلغي الحجز...' : 'إلغاء الحجز'"></button>
                </template>
                <template x-if="b.can_cancel && waitingCancels.includes(`booking-cancel-${b.id}`)">
                    <p class="notice bg-ground">طلب الإلغاء محفوظ على هاتفك، ولم يصل إلى السائق بعد. سنرسله عند عودة الإنترنت.</p>
                </template>
            </article>
        </template>
    </div>
</div>

@push('scripts')
<script src="/js/gaza-geo-sync.js"></script>
<script nonce="{{ Vite::cspNonce() }}">
function riderBookingsState(config) {
    const serverBookings = (config && config.initialBookings) || [];
@if($isSavedCopy)
    // Shown without asking who opens the page, so never longer than the person would still be signed in
    const isSignedIn = (savedCopies.find('bookings')?.at ?? 0) > Date.now() - {{ config('session.lifetime') }} * 60000;
    if (!isSignedIn) savedCopies.drop('bookings');
@endif
    const saved = savedCopies.find('bookings');
    const startingBookings = serverBookings.length > 0 ? serverBookings : saved?.value ?? [];

    return {
        bookings: startingBookings,
        todayDate: @js($isSavedCopy ? null : \App\Services\GazaTime::today()->toDateString()) ?? gazaDay(),
        loading: startingBookings.length === 0,
        loadProblem: null,
        countAgesAt: serverBookings.length > 0 ? null : Date.now(),
        savedAt: serverBookings.length > 0 ? Date.now() : saved?.at ?? null,
        syncNotification: null,
        locationInterval: null,
        locationProblem: false,
        cancellingId: null,
        waitingCancels: [],

        init() {
            const readWaiting = () => {
                this.waitingCancels = outbox.items.filter(item => item.isRefused === false).map(item => item.id);
            };
            outbox.addEventListener('change', readWaiting);
            readWaiting();

            if (this.bookings.length === 0) {
                this.fetchBookings(true);
            } else {
                // Background sync silently without blocking UI
                setTimeout(() => this.fetchBookings(), 1500);
            }

            outbox.addEventListener('sent', () => this.fetchBookings());
            window.addEventListener('online', () => this.fetchBookings());
            repeatEvery(15000, () => this.fetchBookings());
        },

        // Still ahead or on the way, so the rider wants to know where the vehicle is
        isComing(booking) {
            return ['confirmed', 'boarded'].includes(booking.status) && booking.travel_date >= this.todayDate;
        },

        async fetchBookings(showLoader = false) {
            if (showLoader && this.bookings.length === 0) {
                this.loading = true;
            }

            const { ok, data, problem } = await server.get('{{ route('api.rider.bookings') }}');
            this.loading = false;
            this.loadProblem = problem;
            this.countAgesAt = ok ? null : Date.now();
            if (!ok) return;

            this.bookings = data.bookings;
            this.savedAt = Date.now();
            savedCopies.keep('bookings', data.bookings);
            this.manageLocationSharingLoop();
        },

        async respondLocationShare(shareId, action) {
            const { ok, problem } = await server.post(`/api/location-shares/${shareId}/respond`, { action });
            this.syncNotification = ok ? null : { ok: false, message: 'لم يُحفظ ردك. ' + problem };
            this.fetchBookings();
        },

        async cancelBooking(booking) {
            if (!confirm(`هل تريد إلغاء حجزك ليوم ${booking.travel_date}؟ سيعود المقعد متاحاً لغيرك، وسنخبر السائق.`)) return;

            this.cancellingId = booking.id;
            const { ok, isRefused, problem, data } = await outbox.add({
                id: `booking-cancel-${booking.id}`,
                label: 'إلغاء حجز',
                details: `${booking.route?.name ?? ''}، ${booking.travel_date}`,
                url: `/api/bookings/${booking.id}/cancel`,
                body: {},
                whenRefused: { text: 'افتح حجوزاتي', url: '{{ route('rider.bookings') }}' }
            });
            this.cancellingId = null;

            if (ok) {
                this.syncNotification = { ok: true, message: data.message };
            } else if (isRefused) {
                this.syncNotification = { ok: false, message: 'لم يُلغَ الحجز. ' + problem };
            }
            if (ok || isRefused) {
                this.fetchBookings();
            }
        },

        // The phone stops sending at once, even when the server can only be told later
        async endLocationShare(shareId) {
            const isEnded = outbox.add({
                id: `share-end-${shareId}`,
                label: 'إيقاف مشاركة الموقع',
                url: `/api/location-shares/${shareId}/end`,
                body: {}
            });
            this.manageLocationSharingLoop();

            const { ok, isRefused, problem } = await isEnded;
            if (ok) {
                this.fetchBookings();
            } else {
                this.syncNotification = {
                    ok: false,
                    message: isRefused ? problem : 'توقف هاتفك عن إرسال موقعك. سنخبر السائق عند عودة الإنترنت.'
                };
            }
        },

        manageLocationSharingLoop() {
            const activeShare = this.bookings.find(b => b.location_share?.is_active && !outbox.find(`share-end-${b.location_share.id}`));

            if (activeShare && !this.locationInterval) {
                let lastSent = null;
                const sendPosition = () => {
                    if (!navigator.onLine) return;

                    const sendUpdate = async (lat, lng) => {
                        const qLat = window.GazaGeoSync ? window.GazaGeoSync.quantize(lat) : lat;
                        const qLng = window.GazaGeoSync ? window.GazaGeoSync.quantize(lng) : lng;

                        if (window.GazaGeoSync && !window.GazaGeoSync.worthSending(lastSent, { lat: qLat, lng: qLng })) {
                            return;
                        }

                        const { ok } = await server.post(`/api/location-shares/${activeShare.location_share.id}/update`, { lat: qLat, lng: qLng });
                        if (ok) {
                            lastSent = { lat: qLat, lng: qLng, sentAt: Date.now() };
                        }
                    };

                    if (navigator.geolocation) {
                        navigator.geolocation.getCurrentPosition(
                            pos => {
                                this.locationProblem = false;
                                sendUpdate(pos.coords.latitude, pos.coords.longitude);
                            },
                            err => {
                                this.locationProblem = true;
                                console.warn('GPS location unavailable, sharing paused:', err.message);
                            },
                            { timeout: 10000, enableHighAccuracy: true, maximumAge: 10000 }
                        );
                    } else {
                        this.locationProblem = true;
                    }
                };

                // Only a real position from the phone is ever sent, starting now
                sendPosition();
                this.locationInterval = setInterval(sendPosition, 10000);
            } else if (!activeShare && this.locationInterval) {
                clearInterval(this.locationInterval);
                this.locationInterval = null;
            }
        }
    };
}
</script>
@endpush
@endsection
