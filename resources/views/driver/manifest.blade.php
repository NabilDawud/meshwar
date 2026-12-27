@extends('layouts.app')

@section('title', 'ركاب الرحلة - مشوار')

@section('content')
<div class="flex flex-col" x-data="driverManifestState()">
    <h1 class="px-4 pt-3 pb-2 text-xl font-extrabold">ركاب الرحلة</h1>

    <div role="group" aria-label="اليوم" class="px-4 pb-3 grid grid-cols-2 gap-2">
        <button type="button" @click="selectTab('today')" :aria-pressed="activeTab === 'today'" class="choice">اليوم <span x-text="todayCount ?? ''"></span></button>
        <button type="button" @click="selectTab('tomorrow')" :aria-pressed="activeTab === 'tomorrow'" class="choice">غداً <span x-text="tomorrowCount ?? ''"></span></button>
    </div>

    @include('layouts.load-problem', ['reload' => 'fetchManifest()'])

    <section aria-label="المقاعد" class="part border-t flex items-start justify-between gap-3">
        <div>
            <p class="font-extrabold" x-text="routeName || 'خط السير'"></p>
            <p class="text-sm text-soft" x-text="isTripActive ? 'رحلتك جارية الآن' : (activeTab === 'tomorrow' ? 'رحلة الغد' : 'لم تبدأ رحلتك بعد')"></p>
            <p class="text-sm text-soft">محجوز: <span x-text="bookedSeats === null ? 'غير معروف' : counted(bookedSeats, 'seats')"></span></p>
            <p x-show="streetSeats > 0" x-cloak class="text-sm text-soft">ومعك بدون حجز: <span x-text="streetSeats"></span></p>
        </div>
        <p class="shrink-0 text-center">
            <b class="block text-4xl font-extrabold" x-text="freeSeats ?? '-'"></b>
            <span class="text-sm text-soft">مقاعد شاغرة</span>
        </p>
    </section>

    {{-- Stays in view, because the buttons are further down the page --}}
    <div x-show="toastMessage" x-cloak role="status" class="sticky top-14 z-30 border-b border-b-edge font-semibold flex items-center justify-between gap-3" :class="toastIsProblem ? 'notice-warn' : 'notice'">
        <span x-text="toastMessage"></span>
        <button type="button" @click="toastMessage = null" class="icon-button" aria-label="إخفاء"><x-icon name="close" /></button>
    </div>

    <p x-show="loading && riders.length === 0" role="status" class="p-4 text-soft">نحمّل قائمة الركاب...</p>

    <p x-show="!loading && !loadProblem && riders.length === 0" class="p-4" x-text="activeTab === 'tomorrow' ? 'لا حجوزات لرحلة الغد حتى الآن. تظهر هنا عندما يحجز الركاب.' : 'لا حجوزات لرحلة اليوم حتى الآن. تظهر هنا عندما يحجز الركاب.'"></p>

    <template x-for="(r, index) in riders" :key="r.id">
        <div>
            <h2 x-show="startsRoute(index)" class="px-4 pt-4 pb-2 text-lg font-extrabold" x-text="r.route_name"></h2>
            <article class="part border-t -mt-px flex flex-col gap-3" :class="!['confirmed', 'boarded'].includes(r.status) && 'bg-ground'">
                <div class="flex items-start justify-between gap-3">
                    <h3 class="text-lg font-extrabold" x-text="r.rider_name"></h3>
                    <b class="shrink-0 mt-0.5" :class="r.status.startsWith('cancelled') ? 'text-warn' : 'text-road'" x-text="r.status_arabic"></b>
                </div>
                <div class="-mt-2">
                    <p>من <b x-text="r.pickup_stop"></b> <span x-show="r.dropoff_stop">إلى <b x-text="r.dropoff_stop"></b></span></p>
                    <p class="text-sm text-soft"><span x-text="counted(r.seats, 'seats')"></span>، <span x-text="Number(r.fare_ils) > 0 ? fareText(r.fare_ils) : 'بلا أجرة محددة'"></span></p>
                </div>

                <template x-if="r.closed_stop_reason">
                    <p class="notice-warn"><b x-text="r.closed_stop_reason"></b> اتصل بالراكب للاتفاق على محطة أخرى.</p>
                </template>

                <template x-if="r.status === 'confirmed'">
                    <div class="flex flex-col gap-2.5">
                        <button type="button" x-show="selectedDate === todayDate" @click="confirmRider(r.id)" class="button"><x-icon name="check" /> صعد الراكب</button>
                        <div class="grid grid-cols-2 gap-2.5">
                            <a x-show="r.can_call && r.rider_phone" :href="dialLink(r.rider_phone)" :aria-label="'اتصل بالراكب ' + r.rider_name" class="button-second px-2"><x-icon name="phone" class="size-5" /> <span dir="ltr" x-text="r.rider_phone"></span></a>
                            <button type="button" @click="cancelRider(r.id)" class="button-stop px-2" :class="!(r.can_call && r.rider_phone) && 'col-span-2'">لم يكن جاهزاً</button>
                        </div>
                    </div>
                </template>

                <template x-if="r.status === 'boarded'">
                    <div class="flex flex-col gap-2.5">
                        <button type="button" x-show="arrivingId !== r.id" @click="startArrival(r)" class="button">وصل الراكب</button>
                        <a x-show="r.can_call && r.rider_phone && arrivingId !== r.id" :href="dialLink(r.rider_phone)" :aria-label="'اتصل بالراكب ' + r.rider_name" class="button-second"><x-icon name="phone" class="size-5" /> <span dir="ltr" x-text="r.rider_phone"></span></a>

                        <form x-show="arrivingId === r.id" @submit.prevent="completeBooking(r)" class="flex flex-col gap-2">
                            <label :for="'fare-' + r.id" class="font-bold">كم دفع الراكب؟ (₪)</label>
                            <input type="text" inputmode="decimal" autocomplete="off" :id="'fare-' + r.id" x-model="paid" :aria-describedby="'fare-note-' + r.id" class="field text-lg font-bold">
                            <p :id="'fare-note-' + r.id" role="status" :class="readAmount(paid) === null && 'text-warn'" x-text="readAmount(paid) === null ? 'اكتب المبلغ بالأرقام، مثل 12 أو 12.5. إن لم يدفع شيئاً فاكتب 0.' : 'سنسجّل ' + readAmount(paid) + ' ₪ في سجل رحلاتك وسجل الراكب.'"></p>
                            <div class="flex gap-2.5">
                                <button type="submit" :disabled="isActing || readAmount(paid) === null" class="button flex-1">تأكيد الوصول</button>
                                <button type="button" @click="arrivingId = null" class="px-4 font-bold">رجوع</button>
                            </div>
                        </form>
                    </div>
                </template>

                <template x-if="r.status === 'confirmed'">
                    <div class="pt-3 border-t border-edge flex items-center justify-between gap-3">
                        <template x-if="!r.location_share || r.location_share.status === 'ended' || r.location_share.status === 'rejected'">
                            <p>أين الراكب؟ <span class="text-sm text-soft" x-text="r.location_share?.status_arabic"></span></p>
                        </template>
                        <template x-if="!r.location_share || r.location_share.status === 'ended' || r.location_share.status === 'rejected'">
                            <button type="button" @click="requestLocation(r.id)" class="button-second shrink-0">اسأله عن موقعه</button>
                        </template>
                        <template x-if="r.location_share?.status === 'requested'">
                            <p>سألته عن موقعه، ولم يوافق بعد.</p>
                        </template>
                        <template x-if="r.location_share?.is_active">
                            <p>
                                <span x-show="r.location_share.last_latitude === null">وافق الراكب، ولم يصل موقعه بعد.</span>
                                <span x-show="r.location_share.last_latitude !== null">
                                    أقرب محطة إليه: <b x-text="r.location_share.nearest_stop"></b>
                                    <span class="block text-sm text-soft" x-text="'آخر موقع: ' + ageText(Date.parse(r.location_share.last_shared_at), Date.now())"></span>
                                </span>
                            </p>
                        </template>
                        <template x-if="r.location_share?.is_active && r.location_share.last_latitude !== null">
                            <button type="button" @click="openMap(r)" class="button-second shrink-0">على الخريطة</button>
                        </template>
                    </div>
                </template>
            </article>
        </div>
    </template>

    {{-- Where one rider is. It follows the rider and closes when the sharing ends. --}}
    <div x-show="mappedId !== null" x-cloak @keydown.escape.window="mappedId = null" class="sheet">
        <div role="dialog" aria-modal="true" aria-labelledby="rider-place-title" @click.outside="mappedId = null" class="flex flex-col gap-3">
            <div class="flex items-center justify-between gap-3">
                <h2 id="rider-place-title" class="text-xl font-extrabold" x-text="'موقع ' + (mapped()?.rider_name ?? 'الراكب')"></h2>
                <button type="button" @click="mappedId = null" aria-label="إغلاق" class="icon-button"><x-icon name="close" /></button>
            </div>
            <div id="rider-place-map" x-show="!mapFailed" class="w-full h-80 rounded-xl overflow-hidden bg-ground"></div>
            <p x-show="mapFailed" role="status">لم نتمكن من تحميل الخريطة.</p>
        </div>
    </div>
</div>

@push('scripts')
<script nonce="{{ Vite::cspNonce() }}">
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
            this.toastMessage = ok ? (doneMessage ?? data.message) : (isRefused ? '' : 'لم يتأكد حفظ ذلك. ') + problem;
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
            return this.act(`/api/driver/bookings/${bookingId}/confirm`, {}, 'تم تأكيد صعود الراكب للمركبة بنجاح!');
        },

        startArrival(rider) {
            this.arrivingId = rider.id;
            this.paid = Number(rider.fare_ils) > 0 ? String(Number(rider.fare_ils)) : '';
        },

        async completeBooking(rider) {
            const fare = readAmount(this.paid);
            if (fare === null) return;

            await this.act(`/api/bookings/${rider.id}/complete`, { fare_ils: fare }, `تم تأكيد الوصول وتسجيل الأجرة (${fare} ₪) بنجاح!`);
        },

        async cancelRider(bookingId) {
            if (!confirm('هل أنت متأكد من إلغاء حجز هذا الراكب لعدم الجاهزية؟')) return;

            await this.act(`/api/driver/bookings/${bookingId}/cancel`, {
                reason: 'تم إلغاء حجزك من قِبل السائق لعدم الجاهزية عند بدء الرحلة'
            });
        },

        requestLocation(bookingId) {
            return this.act('{{ route('api.location.request') }}', { booking_id: bookingId }, 'تم إرسال طلب مشاركة الموقع للراكب بنجاح');
        }
    };
}
</script>
@endpush
@endsection
