@extends('layouts.app')

@section('title', 'حجوزاتي - مشوار')

@section('content')
<div class="p-4 flex flex-col gap-4 max-w-lg mx-auto" x-data="riderBookingsState({ initialBookings: @js($initialBookings ?? []) })">
    <!-- Header -->
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-black text-slate-800 dark:text-slate-100">حجوزاتي ومتابعة الرحلة</h1>
            <p class="text-xs text-slate-500">حجوزات المقاعد المؤكدة والتواصل مع السائقين</p>
        </div>
        <button @click="fetchBookings()" class="p-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold hover:bg-slate-200 transition">
            🔄 تحديث
        </button>
    </div>

    @include('layouts.load-problem', ['reload' => 'fetchBookings()'])

    <!-- Sync Toast Alert -->
    <div x-show="syncNotification" x-cloak class="p-4 rounded-2xl border transition-all"
        :class="syncNotification && syncNotification.ok ? 'bg-teal-50 dark:bg-teal-950/40 border-teal-300 dark:border-teal-700 text-teal-800 dark:text-teal-200' : 'bg-rose-50 dark:bg-rose-950/40 border-rose-300 dark:border-rose-700 text-rose-800 dark:text-rose-200'">
        <div class="flex items-center justify-between">
            <span class="font-bold text-sm" x-text="syncNotification ? syncNotification.message : ''"></span>
            <button @click="syncNotification = null" aria-label="إخفاء" class="text-xs font-bold px-2 py-1">✕</button>
        </div>
    </div>

    @if($demoBookings->isNotEmpty())
        @include('rider.demo-bookings')
    @endif

    <!-- Loading State -->
    <div x-show="loading && bookings.length === 0" class="p-8 text-center text-slate-400 text-xs">
        <span class="text-2xl block mb-2 animate-bounce">⏳</span>
        جاري تحميل الحجوزات...
    </div>

    <!-- Empty State -->
    <div x-show="!loading && !loadProblem && bookings.length === 0" class="p-8 text-center bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 flex flex-col items-center gap-3">
        <span class="text-4xl">🎟️</span>
        <h3 class="font-bold text-sm text-slate-700 dark:text-slate-200">لا توجد حجوزات نشطة حالياً</h3>
        <p class="text-xs text-slate-400 max-w-xs">يمكنك البحث عن مركبة على الخط وحجز مقعدك من الخريطة أو المخطط</p>
        <a href="{{ route('home') }}" class="px-5 py-2.5 bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs rounded-xl shadow-sm transition">
            استعراض المركبات المتاحة
        </a>
    </div>

    <!-- Bookings List -->
    <div class="flex flex-col gap-4">
        <template x-for="b in bookings" :key="b.id">
            <div class="p-5 rounded-3xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex flex-col gap-4 shadow-sm">
                <!-- Header with Status Badge -->
                <div class="flex items-center justify-between">
                    <div>
                        <span class="text-xs text-slate-400 font-mono">حجز #<span x-text="b.id"></span></span>
                        <h3 class="font-black text-base text-slate-800 dark:text-slate-100" x-text="b.route ? b.route.name : 'مسار الرحلة'"></h3>
                    </div>
                    <span class="text-xs px-2.5 py-1 rounded-full font-bold"
                        :class="{
                            'bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-300': b.status === 'confirmed',
                            'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300': b.status === 'boarded',
                            'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300': b.status === 'cancelled_by_driver' || b.status === 'cancelled_by_rider',
                            'bg-slate-100 text-slate-800 dark:bg-slate-700 dark:text-slate-200': b.status === 'completed'
                        }"
                        x-text="b.status_arabic">
                    </span>
                </div>

                <!-- Boarded Notice -->
                <template x-if="b.status === 'boarded'">
                    <div class="p-3.5 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-300 dark:border-emerald-700 text-emerald-800 dark:text-emerald-200 flex items-center justify-between text-xs">
                        <div class="flex items-center gap-2 font-bold">
                            <span class="text-base">🚐</span>
                            <span>أنت الآن على متن المركبة — رحلة آمنة ومريحة!</span>
                        </div>
                        <span class="text-[11px] text-emerald-700 dark:text-emerald-300">الوجهة: <b x-text="b.dropoff_stop"></b></span>
                    </div>
                </template>

                <!-- Driver Cancellation Notice -->
                <template x-if="b.status === 'cancelled_by_driver'">
                    <div class="p-3.5 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 flex flex-col gap-1 text-xs">
                        <div class="font-bold flex items-center gap-1.5">
                            <span>⚠️</span>
                            <span>سبب إلغاء الحجز:</span>
                        </div>
                        <p x-text="b.cancellation_reason || 'تم إلغاء حجزك من قِبل السائق لعدم الجاهزية عند بدء الرحلة'"></p>
                    </div>
                </template>

                <!-- Route Drift Alert Banner -->
                <template x-if="b.route && b.route.drifting && b.status === 'confirmed'">
                    <div class="p-3.5 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-100 flex items-center justify-between gap-2 text-xs">
                        <div class="flex items-center gap-2">
                            <span class="text-lg animate-pulse">⚠️</span>
                            <div>
                                <span class="font-bold block">المركبة غيرت مسارها حالياً</span>
                                <span class="text-[11px] text-amber-700 dark:text-amber-300" x-text="b.driver && b.driver.phone ? 'السائق خارج خط السير المعتاد، اضغط للاتصال' : 'السائق خارج خط السير المعتاد حالياً'"></span>
                            </div>
                        </div>
                        <template x-if="b.driver && b.driver.phone">
                            <a :href="'tel:' + b.driver.phone" class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-xl flex items-center gap-1.5 text-xs whitespace-nowrap shadow-sm">
                                <span>📞</span>
                                <span>اتصال: <span class="font-mono" x-text="b.driver.phone"></span></span>
                            </a>
                        </template>
                        <template x-if="!b.driver || !b.driver.phone">
                            <span class="text-[10px] font-bold px-2 py-1 rounded-lg bg-amber-100 dark:bg-amber-900/40 text-amber-800 dark:text-amber-200 shrink-0">
                                رقم السائق غير مسجل
                            </span>
                        </template>
                    </div>
                </template>

                <!-- A stop that closed after it was booked -->
                <template x-if="b.closed_stop_reason">
                    <p class="p-3.5 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-300 dark:border-rose-800 text-xs leading-relaxed text-rose-900 dark:text-rose-100">
                        <span class="font-bold" x-text="b.closed_stop_reason"></span>
                        لا تذهب إليها، واتفق مع السائق على محطة أخرى.
                    </p>
                </template>

                <!-- Ride Stops & Details -->
                <div class="grid grid-cols-2 gap-2 text-xs p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700">
                    <div class="col-span-2 flex items-center justify-between pb-2 border-b border-slate-200/60 dark:border-slate-700/60">
                        <span class="text-slate-500 dark:text-slate-400 font-bold text-[11px] flex items-center gap-1.5">
                            <span>📅</span>
                            <span>موعد الرحلة:</span>
                        </span>
                        <div class="flex items-center gap-1.5">
                            <span class="font-bold text-teal-700 dark:text-teal-300 font-mono text-xs" x-text="b.travel_date || b.created_at?.slice(0, 10)"></span>
                            <template x-if="b.travel_date && b.travel_date > todayDate">
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300">
                                    حجز مسبق
                                </span>
                            </template>
                        </div>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">محطة الركوب:</span>
                        <span class="font-bold text-slate-800 dark:text-slate-200" x-text="b.pickup_stop || 'غير محدد'"></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">محطة النزول:</span>
                        <span class="font-bold text-slate-800 dark:text-slate-200" x-text="b.dropoff_stop || 'حسب الاتفاق'"></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">المقاعد المحجوزة:</span>
                        <span class="font-bold text-slate-800 dark:text-slate-200" x-text="counted(b.seats, 'seats')"></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">نوع المركبة:</span>
                        <span class="font-bold text-slate-800 dark:text-slate-200" x-text="b.vehicle ? b.vehicle.type_arabic : 'مركبة'"></span>
                    </div>
                    <div class="col-span-2 pt-1 border-t border-slate-200/60 dark:border-slate-700/60 flex items-center justify-between">
                        <span class="text-slate-400 text-[11px]">الأجرة المحسوبة للمسار:</span>
                        <span class="font-black text-teal-600 dark:text-teal-400 font-mono text-xs" x-text="fareText(b.fare_ils)"></span>
                    </div>
                </div>

                <!-- Driver Contact Card (Privacy Enforced: Phone unlocked only when confirmed) -->
                <div class="flex items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-700/60">
                    <div class="flex items-center gap-2.5">
                        <span class="text-2xl">🚗</span>
                        <div>
                            <span class="text-xs font-bold text-slate-800 dark:text-slate-100 block" x-text="b.driver ? b.driver.name : 'السائق'"></span>
                            <span class="text-[11px] text-slate-400" x-text="b.route && b.route.last_landmark ? 'أقرب محطة: ' + b.route.last_landmark + '، ' + positionAge(b.route, countAgesAt) : ''"></span>
                        </div>
                    </div>

                    <!-- Direct Tap-to-Call Link (Enforced by Backend) -->
                    <template x-if="b.driver && b.driver.phone && b.status === 'confirmed'">
                        <a :href="'tel:' + b.driver.phone" class="px-3.5 py-2 bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs rounded-xl flex items-center gap-1.5 shadow-sm transition active:scale-95">
                            <span>📞</span>
                            <span>اتصال:</span>
                            <span class="font-mono tracking-wider font-bold" x-text="b.driver.phone"></span>
                        </a>
                    </template>
                    <template x-if="(!b.driver || !b.driver.phone) && b.status === 'confirmed'">
                        <span class="text-[11px] text-slate-400 bg-slate-100 dark:bg-slate-700/60 px-3 py-1.5 rounded-xl font-bold">
                            رقم الهاتف غير متوفر
                        </span>
                    </template>
                </div>

                <template x-if="b.can_cancel && !waitingCancels.includes(`booking-cancel-${b.id}`)">
                    <button type="button" @click="cancelBooking(b)" :disabled="cancellingId === b.id" class="min-h-[44px] w-full rounded-2xl border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-sm font-bold disabled:opacity-50"
                        x-text="cancellingId === b.id ? 'جارٍ إلغاء الحجز...' : 'إلغاء الحجز'"></button>
                </template>
                <template x-if="b.can_cancel && waitingCancels.includes(`booking-cancel-${b.id}`)">
                    <p class="p-3.5 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700 text-xs leading-relaxed text-amber-900 dark:text-amber-100">
                        طلب الإلغاء محفوظ على هاتفك، ولم يصل إلى السائق بعد. سنرسله عند عودة الإنترنت.
                    </p>
                </template>

                <!-- Live Location Sharing Section -->
                <!-- 1. Driver Requested Location Prompt -->
                <template x-if="b.location_share && b.location_share.status === 'requested'">
                    <div class="p-4 rounded-2xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 flex flex-col gap-2.5">
                        <div class="flex items-center gap-2 text-indigo-900 dark:text-indigo-200 text-xs font-bold">
                            <span class="text-base">📍</span>
                            <span>طلب موقع من السائق لتسهيل اللقاء:</span>
                        </div>
                        <p class="text-xs text-indigo-800/80 dark:text-indigo-300/80 leading-relaxed">
                            هل توافق على مشاركة موقعك المباشر مع السائق حتى موعد انطلاق الرحلة (صلاحية 15 دقيقة فقط)؟
                        </p>
                        <div class="flex items-center gap-2 pt-1">
                            <button @click="respondLocationShare(b.location_share.id, 'accept')" class="flex-1 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-xl shadow-sm transition">
                                موافق (نعم)
                            </button>
                            <button @click="respondLocationShare(b.location_share.id, 'reject')" class="px-4 py-2 bg-slate-200 dark:bg-slate-700 hover:bg-slate-300 text-slate-700 dark:text-slate-200 font-bold text-xs rounded-xl transition">
                                رفض (لا)
                            </button>
                        </div>
                    </div>
                </template>

                <!-- 2. Visible "You Are Sharing" Active State Banner -->
                <template x-if="b.location_share && b.location_share.is_active">
                    <div class="p-4 rounded-2xl bg-teal-50 dark:bg-teal-950/40 border border-teal-300 dark:border-teal-700 flex flex-col gap-2">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2 text-teal-800 dark:text-teal-200 text-xs font-black">
                                <span class="w-2.5 h-2.5 rounded-full bg-teal-500 animate-ping"></span>
                                <span x-text="locationProblem ? 'موقعك لا يصل إلى السائق الآن' : 'أنت تشارك موقعك المباشر الآن مع السائق'"></span>
                            </div>
                            <button @click="endLocationShare(b.location_share.id)" class="px-3 py-1 bg-rose-600 hover:bg-rose-700 text-white font-bold text-[11px] rounded-lg transition">
                                إنهاء المشاركة
                            </button>
                        </div>
                        <p x-show="!locationProblem" class="text-[11px] text-teal-700 dark:text-teal-300">
                            يتم إرسال موقعك مباشرة لمساعدة السائق في الوصول إليك. تنتهي المشاركة تلقائياً بعد 15 دقيقة أو فور صعودك للمركبة.
                        </p>
                        <p x-show="locationProblem" class="text-[11px] text-teal-700 dark:text-teal-300">
                            لم نتمكن من قراءة موقعك من الهاتف. فعّل إذن الموقع في هاتفك، أو اتصل بالسائق.
                        </p>
                    </div>
                </template>
            </div>
        </template>
    </div>
</div>

@push('scripts')
<script src="/js/gaza-geo-sync.js"></script>
<script>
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
