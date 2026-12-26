@extends('layouts.app')

@section('title', 'بيان ركاب الرحلة - مشوار')

@section('content')
<div class="p-4 flex flex-col gap-4 max-w-lg mx-auto" x-data="driverManifestState()">
    <!-- Header -->
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-black text-slate-800 dark:text-slate-100">بيان ركاب الرحلة</h1>
            <p class="text-xs text-slate-500">تأكيد الركاب قبل الانطلاق والاتصال الهاتفي المباشر</p>
        </div>
        <a href="{{ route('driver.dashboard') }}" class="px-3 py-1.5 bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold rounded-xl hover:bg-slate-200 transition">
            → لوحة السائق
        </a>
    </div>

    <!-- Manifest Date Segment Tabs (Today vs Tomorrow) -->
    <div class="grid grid-cols-2 gap-2 p-1.5 rounded-2xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-bold select-none">
        <button 
            type="button" 
            @click="selectTab('today')"
            class="py-2.5 px-3 rounded-xl transition flex items-center justify-center gap-2"
            :class="activeTab === 'today' ? 'bg-teal-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'"
        >
            <span>🚐 ركاب اليوم</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-mono" :class="activeTab === 'today' ? 'bg-white/20 text-white' : 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-300'" x-text="todayCount ?? '—'"></span>
        </button>

        <button 
            type="button" 
            @click="selectTab('tomorrow')"
            class="py-2.5 px-3 rounded-xl transition flex items-center justify-center gap-2"
            :class="activeTab === 'tomorrow' ? 'bg-teal-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'"
        >
            <span>📅 حجوزات الغد المسبقة</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-mono" :class="activeTab === 'tomorrow' ? 'bg-white/20 text-white' : 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-300'" x-text="tomorrowCount ?? '—'"></span>
        </button>
    </div>

    <!-- Route & Capacity Overview Card -->
    <div class="p-4 rounded-3xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex flex-col gap-2 shadow-sm">
        <div class="flex items-center justify-between">
            <span class="text-sm font-black text-slate-800 dark:text-slate-100" x-text="routeName || 'خط السير'"></span>
            <span class="text-xs px-2.5 py-1 rounded-full font-bold"
                :class="isTripActive ? 'bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-300' : 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300'"
                x-text="isTripActive ? 'الرحلة جارية حالياً' : (activeTab === 'tomorrow' ? 'رحلة مجدولة للغد' : 'قبل الانطلاق')">
            </span>
        </div>
        <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-100 dark:border-slate-700/60 text-xs">
            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-900/60">
                <span class="text-slate-400 block text-[11px]">المقاعد المحجوزة:</span>
                <span class="font-bold text-slate-800 dark:text-slate-200 text-sm" x-text="bookedSeats === null ? '—' : counted(bookedSeats, 'seats')"></span>
                <span x-show="streetSeats > 0" x-cloak class="block mt-1 text-xs leading-relaxed text-slate-600 dark:text-slate-300">ومعك بدون حجز: <span x-text="streetSeats"></span></span>
            </div>
            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-900/60">
                <span class="text-slate-400 block text-[11px]">المقاعد الشاغرة:</span>
                <span class="font-bold text-teal-600 dark:text-teal-400 text-sm" x-text="freeSeats === null ? '—' : counted(freeSeats, 'seats')"></span>
            </div>
        </div>
    </div>

    @include('layouts.load-problem', ['reload' => 'fetchManifest()'])

    <!-- Alert / Toast Messages. Stays in view, because the buttons are further down the page. -->
    <div x-show="toastMessage" x-cloak role="status" class="sticky top-16 z-30 p-4 rounded-2xl border text-sm font-bold leading-relaxed flex items-center justify-between gap-3 shadow-sm"
        :class="toastIsProblem ? 'bg-rose-50 dark:bg-rose-950 border-rose-300 dark:border-rose-700 text-rose-800 dark:text-rose-200' : 'bg-teal-50 dark:bg-teal-950 border-teal-300 dark:border-teal-700 text-teal-800 dark:text-teal-200'">
        <span x-text="toastMessage"></span>
        <button type="button" @click="toastMessage = null" class="min-w-11 min-h-11" aria-label="إخفاء">✕</button>
    </div>

    <!-- Loading State -->
    <div x-show="loading && riders.length === 0" class="p-8 text-center text-slate-400 text-xs">
        <span class="text-2xl block mb-2 animate-bounce">⏳</span>
        جاري تحميل بيان الركاب...
    </div>

    <!-- Empty State -->
    <div x-show="!loading && !loadProblem && riders.length === 0" class="p-8 text-center bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 flex flex-col items-center gap-2">
        <span class="text-3xl">👥</span>
        <h3 class="font-bold text-sm text-slate-700 dark:text-slate-200" x-text="activeTab === 'tomorrow' ? 'لا توجد حجوزات مسبقة ليوم غد حتى الآن' : 'لا يوجد ركاب مسجلين على رحلة اليوم بعد'"></h3>
        <p class="text-xs text-slate-400" x-text="activeTab === 'tomorrow' ? 'ستظهر حجوزات ركاب الغد هنا فور قيامهم بالحجز المسبق' : 'ستظهر حجوزات الركاب هنا فور حجزهم للمقاعد على خط السير'"></p>
    </div>

    <!-- Riders Manifest List -->
    <div class="flex flex-col gap-3">
        <template x-for="(r, index) in riders" :key="r.id">
            <div class="flex flex-col gap-3">
                <h2 x-show="startsRoute(index)" class="pt-2 text-sm font-black leading-relaxed text-slate-800 dark:text-slate-100" x-text="r.route_name"></h2>
                <div class="p-4 rounded-3xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex flex-col gap-3 shadow-sm transition">
                    <!-- Rider Header & Status -->
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <span class="w-9 h-9 rounded-full bg-slate-100 dark:bg-slate-700 flex items-center justify-center text-base">
                                👤
                            </span>
                            <div>
                                <span class="font-bold text-sm text-slate-800 dark:text-slate-100 block" x-text="r.rider_name"></span>
                                <span class="block text-xs leading-relaxed text-slate-600 dark:text-slate-300">من <span class="font-bold text-slate-800 dark:text-slate-100" x-text="r.pickup_stop"></span></span>
                                <span x-show="r.dropoff_stop" class="block text-xs leading-relaxed text-slate-600 dark:text-slate-300">إلى <span class="font-bold text-slate-800 dark:text-slate-100" x-text="r.dropoff_stop"></span></span>
                                <span class="block text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                    <span x-text="counted(r.seats, 'seats')"></span> · الأجرة: <span class="font-bold text-teal-600 dark:text-teal-400 font-mono" x-text="Number(r.fare_ils) > 0 ? fareText(r.fare_ils) : 'بلا أجرة محددة'"></span>
                                </span>
                            </div>
                        </div>
                        <span class="text-xs px-2.5 py-1 rounded-full font-bold"
                            :class="{
                                'bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-300': r.status === 'confirmed',
                                'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300': r.status === 'boarded',
                                'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300': r.status === 'cancelled_by_driver' || r.status === 'cancelled_by_rider',
                                'bg-slate-100 text-slate-800 dark:bg-slate-700 dark:text-slate-200': r.status === 'completed'
                            }"
                            x-text="r.status_arabic">
                        </span>
                    </div>

                    <!-- A stop that closed after it was booked -->
                    <template x-if="r.closed_stop_reason">
                        <p class="p-3 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-300 dark:border-rose-800 text-xs leading-relaxed text-rose-900 dark:text-rose-100">
                            <span class="font-bold" x-text="r.closed_stop_reason"></span>
                            اتصل بالراكب للاتفاق على محطة أخرى.
                        </p>
                    </template>

                    <!-- Privacy Gated Direct Tap-to-Call Link -->
                    <div class="flex items-center gap-2 pt-1">
                        <template x-if="r.can_call && r.rider_phone">
                            <a :href="'tel:' + r.rider_phone" class="flex-1 py-2.5 px-3 bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs rounded-xl flex items-center justify-center gap-2 shadow-sm transition active:scale-95">
                                <span>📞</span>
                                <span>اتصال بالراكب (<span x-text="r.rider_phone"></span>)</span>
                            </a>
                        </template>
                        <template x-if="!r.can_call">
                            <span class="text-xs text-slate-400 py-2 block italic">
                                رقم الهاتف غير متاح (الحجز ملغي أو غير مؤكد)
                            </span>
                        </template>
                    </div>

                    <!-- Pre-Trip Confirmation Controls (Confirm Boarding / Cancel Unready) -->
                    <template x-if="r.status === 'confirmed'">
                        <div class="flex items-center gap-2 pt-2 border-t border-slate-100 dark:border-slate-700/60">
                            <button x-show="selectedDate === todayDate" @click="confirmRider(r.id)" class="flex-1 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl shadow-sm transition active:scale-95 flex items-center justify-center gap-1.5">
                                <span>✓</span>
                                <span>تأكيد الصعود للمركبة</span>
                            </button>
                            <button @click="cancelRider(r.id)" class="py-2.5 px-3 bg-rose-50 dark:bg-rose-950/40 hover:bg-rose-100 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 font-bold text-xs rounded-xl transition">
                                ✕ إلغاء لعدم الجاهزية
                            </button>
                        </div>
                    </template>

                    <!-- Boarded State Controls (Complete Trip) -->
                    <template x-if="r.status === 'boarded'">
                        <div class="p-3 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-300 dark:border-emerald-700 text-sm flex flex-col gap-3">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-emerald-800 dark:text-emerald-200 font-bold">✓ الراكب على متن المركبة</span>
                                <button type="button" x-show="arrivingId !== r.id" @click="startArrival(r)" class="min-h-[44px] px-4 bg-teal-700 text-white font-bold text-sm rounded-xl transition active:scale-95">وصل الراكب</button>
                            </div>

                            <form x-show="arrivingId === r.id" @submit.prevent="completeBooking(r)" class="flex flex-col gap-2 leading-relaxed">
                                <label :for="'fare-' + r.id" class="font-bold text-slate-800 dark:text-slate-100">كم دفع الراكب؟ (₪)</label>
                                <input type="text" inputmode="decimal" autocomplete="off" :id="'fare-' + r.id" x-model="paid" :aria-describedby="'fare-note-' + r.id" class="min-h-[48px] px-4 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-base font-bold text-slate-800 dark:text-slate-100">
                                <p :id="'fare-note-' + r.id" role="status" :class="readAmount(paid) === null ? 'text-rose-700 dark:text-rose-300' : 'text-slate-700 dark:text-slate-200'" x-text="readAmount(paid) === null ? 'اكتب المبلغ بالأرقام، مثل 12 أو 12.5. إن لم يدفع شيئاً فاكتب 0.' : 'سنسجّل ' + readAmount(paid) + ' ₪ في سجل رحلاتك وسجل الراكب.'"></p>
                                <div class="flex gap-2">
                                    <button type="submit" :disabled="isActing || readAmount(paid) === null" class="flex-1 min-h-[48px] px-4 bg-teal-700 text-white font-bold rounded-xl transition active:scale-95 disabled:opacity-50">تأكيد الوصول</button>
                                    <button type="button" @click="arrivingId = null" class="min-h-[48px] px-4 font-bold text-slate-700 dark:text-slate-200">رجوع</button>
                                </div>
                            </form>
                        </div>
                    </template>

                    <!-- Completed State -->
                    <template x-if="r.status === 'completed'">
                        <div class="p-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500 text-xs font-bold text-center">
                            ✓ اكتملت الرحلة وتم تأكيد الوصول بنجاح
                        </div>
                    </template>

                    <!-- Live Location Share Status & Actions (Only when confirmed and before boarding) -->
                    <template x-if="r.status === 'confirmed'">
                        <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-100 dark:border-slate-700 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div class="flex items-center gap-1.5">
                                <span>📍</span>
                                <span class="font-bold">الموقع المباشر:</span>
                                <span class="text-slate-500" x-text="r.location_share ? r.location_share.status_arabic : 'غير مطلوب'"></span>
                            </div>

                            <!-- Request Location Button -->
                            <template x-if="!r.location_share || r.location_share.status === 'ended' || r.location_share.status === 'rejected'">
                                <button @click="requestLocation(r.id)" class="px-2.5 py-1 bg-indigo-50 dark:bg-indigo-950/40 hover:bg-indigo-100 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 font-bold text-[11px] rounded-lg transition">
                                    طلب موقع الراكب
                                </button>
                            </template>

                            <!-- Waiting for Approval -->
                            <template x-if="r.location_share && r.location_share.status === 'requested'">
                                <span class="text-amber-600 dark:text-amber-400 font-bold flex items-center gap-1 text-[11px]">
                                    <span class="animate-pulse">⏳</span>
                                    <span>بانتظار موافقة الراكب</span>
                                </span>
                            </template>

                            <!-- Active Location View -->
                            <template x-if="r.location_share && r.location_share.is_active">
                                <div class="w-full flex items-center justify-between gap-2 leading-relaxed text-slate-700 dark:text-slate-200">
                                    <p x-show="r.location_share.last_latitude === null">وافق الراكب، ولم يصل موقعه بعد.</p>
                                    <p x-show="r.location_share.last_latitude !== null">
                                        أقرب محطة: <span class="font-bold" x-text="r.location_share.nearest_stop"></span>
                                        <span class="block" x-text="'آخر موقع: ' + ageText(Date.parse(r.location_share.last_shared_at), Date.now())"></span>
                                    </p>
                                    <button type="button" x-show="r.location_share.last_latitude !== null" @click="openMap(r)" class="min-h-11 px-3 shrink-0 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-sm font-bold">على الخريطة</button>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </div>
        </template>
    </div>

    <!-- Where one rider is. It follows the rider and closes when the sharing ends. -->
    <div x-show="mappedId !== null" x-cloak @keydown.escape.window="mappedId = null" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-3 bg-slate-900/60">
        <div role="dialog" aria-modal="true" aria-labelledby="rider-place-title" @click.outside="mappedId = null" class="w-full max-w-md p-4 rounded-3xl bg-white dark:bg-slate-800 flex flex-col gap-3">
            <div class="flex items-center justify-between gap-3">
                <h2 id="rider-place-title" class="font-black text-slate-800 dark:text-slate-100" x-text="'موقع ' + (mapped()?.rider_name ?? 'الراكب')"></h2>
                <button type="button" @click="mappedId = null" aria-label="إغلاق" class="shrink-0 min-w-11 min-h-11 rounded-xl bg-slate-100 dark:bg-slate-700">✕</button>
            </div>
            <div id="rider-place-map" x-show="!mapFailed" class="w-full h-80 rounded-2xl overflow-hidden bg-slate-100 dark:bg-slate-900"></div>
            <p x-show="mapFailed" role="status" class="p-6 text-center text-sm font-bold text-slate-600 dark:text-slate-300">لم نتمكن من تحميل الخريطة.</p>
        </div>
    </div>
</div>

@push('scripts')
<script>
function driverManifestState() {
    // Kept out of the data that Alpine watches, because the map changes itself all the time
    let mapTools = null;
    let map = null;
    let marker = null;

    return {
        mappedId: null,
        mapFailed: false,
        routeName: '',
        isTripActive: false,
        bookedSeats: null,
        freeSeats: null,
        streetSeats: 0,
        riders: [],
        loading: false,
        loadProblem: null,
        savedAt: null,
        toastMessage: null,
        toastIsProblem: false,
        isActing: false,
        arrivingId: null,
        paid: '',
        todayDate: '{{ \App\Services\GazaTime::today()->toDateString() }}',
        tomorrowDate: '{{ \App\Services\GazaTime::today()->addDay()->toDateString() }}',
        activeTab: '{{ request()->query('date') === \App\Services\GazaTime::today()->addDay()->toDateString() ? 'tomorrow' : 'today' }}',
        selectedDate: @js(request()->query('date', \App\Services\GazaTime::today()->toDateString())),
        todayCount: null,
        tomorrowCount: null,

        init() {
            this.fetchManifest();

            // Poll every 5 seconds so rider responses and location updates reflect live
            repeatEvery(5000, async () => {
                if (!this.loading) {
                    await this.fetchManifest(false);
                }
            });
        },

        selectTab(tab) {
            this.activeTab = tab;
            this.selectedDate = (tab === 'tomorrow') ? this.tomorrowDate : this.todayDate;
            this.show(null, null);
            this.fetchManifest(true);
        },

        show(data, savedAt) {
            this.riders = data?.manifest ?? [];
            this.bookedSeats = data?.booked_seats ?? null;
            this.freeSeats = data?.free_seats ?? null;
            this.streetSeats = data?.street_seats ?? 0;
            this.savedAt = savedAt;
            if (data) {
                this.routeName = data.route_name;
                this.isTripActive = data.is_trip_active;
                this.todayCount = data.today_count;
                this.tomorrowCount = data.tomorrow_count;
            }
            this.moveMarker();
        },

        // The rider whose place is on the map, as long as they share it
        mapped() {
            return this.riders.find(rider => rider.id === this.mappedId && (rider.location_share?.last_latitude ?? null) !== null);
        },

        async openMap(rider) {
            this.mappedId = rider.id;
            this.mapFailed = false;
            const place = [rider.location_share.last_longitude, rider.location_share.last_latitude];

            try {
                mapTools ??= await loadGazaMap();
            } catch (e) {
                this.mapFailed = true;
                return;
            }

            map ??= mapTools.gazaMap('rider-place-map', place);
            marker ??= new mapTools.Marker({ color: '#0f766e' }).setLngLat(place).addTo(map);
            map.resize();
            map.jumpTo({ center: place, zoom: 14 });
            this.moveMarker();
        },

        moveMarker() {
            const share = this.mapped()?.location_share;
            if (!share) {
                this.mappedId = null;
                return;
            }

            marker?.setLngLat([share.last_longitude, share.last_latitude]);
        },

        async fetchManifest(showLoader = true) {
            const date = this.selectedDate;
            const copy = 'manifest_' + this.activeTab;
            if (showLoader) this.loading = true;

            const { ok, data, problem } = await server.get(`{{ route('api.driver.manifest') }}?date=${date}`);

            // The driver has opened the other day meanwhile
            if (date !== this.selectedDate) return;

            this.loading = false;
            this.loadProblem = problem;

            if (ok) {
                this.show(data, Date.now());
                // Where riders are is never saved on the phone
                savedCopies.keep(copy, { ...data, manifest: data.manifest.map(rider => ({ ...rider, location_share: null })) });
            } else if (this.savedAt === null) {
                const saved = savedCopies.find(copy);
                if (saved?.value.target_date === date) {
                    this.show(saved.value, saved.at);
                }
            }
        },

        async act(url, body, doneMessage) {
            if (this.isActing) return;
            this.isActing = true;
            const { ok, isRefused, data, problem } = await server.post(url, body);
            this.isActing = false;

            this.toastIsProblem = !ok;
            this.toastMessage = ok ? (doneMessage ?? data.message) : (isRefused ? '⚠️ ' : '⚠️ لم يتأكد حفظ ذلك. ') + problem;
            if (ok || isRefused) {
                this.fetchManifest(false);
            }
        },

        // The name of a route stands above its first rider, but only when not everyone rides the route at the top of the page
        startsRoute(index) {
            const names = this.riders.map(rider => rider.route_name);
            return names[index] !== undefined && names[index] !== names[index - 1] && names.some(name => name !== this.routeName);
        },

        confirmRider(bookingId) {
            return this.act(`/api/driver/bookings/${bookingId}/confirm`, {}, '✓ تم تأكيد صعود الراكب للمركبة بنجاح!');
        },

        startArrival(rider) {
            this.arrivingId = rider.id;
            this.paid = Number(rider.fare_ils) > 0 ? String(Number(rider.fare_ils)) : '';
        },

        async completeBooking(rider) {
            const fare = readAmount(this.paid);
            if (fare === null) return;

            await this.act(`/api/bookings/${rider.id}/complete`, { fare_ils: fare }, `🏁 تم تأكيد الوصول وتسجيل الأجرة (${fare} ₪) بنجاح!`);
        },

        async cancelRider(bookingId) {
            if (!confirm('هل أنت متأكد من إلغاء حجز هذا الراكب لعدم الجاهزية؟')) return;

            await this.act(`/api/driver/bookings/${bookingId}/cancel`, {
                reason: 'تم إلغاء حجزك من قِبل السائق لعدم الجاهزية عند بدء الرحلة'
            });
        },

        requestLocation(bookingId) {
            return this.act('{{ route('api.location.request') }}', { booking_id: bookingId }, '📍 تم إرسال طلب مشاركة الموقع للراكب بنجاح');
        }
    };
}
</script>
@endpush
@endsection
