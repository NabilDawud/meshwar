@extends('layouts.app')

@section('title', 'مركبات غزة - مشوار')

@section('content')
<div class="flex flex-col" x-data="riderHome()">
    @if(Auth::user()?->role === 'driver')
        <p class="part flex flex-wrap items-center justify-between gap-x-3">
            هكذا يرى الركاب المركبات.
            <a href="{{ route('driver.dashboard') }}" class="text-button">العودة إلى رحلتي</a>
        </p>
    @endif

    <section aria-label="ابحث عن رحلة" class="part pt-0.5 flex flex-col gap-3">
        @include('rides.trip-ends', ['from' => 'searchFrom', 'to' => 'searchTo', 'empty' => 'كل المحطات', 'changed' => 'fetchVehicles(1)'])
        @include('rides.day-choice', ['today' => 'todayDate', 'day' => 'selectedDate', 'choose' => 'selectDate', 'time' => 'searchTime', 'changed' => 'fetchVehicles(1)'])

        <div x-show="searchFrom || searchTo || searchTime" x-cloak class="-my-1 flex flex-wrap items-center justify-between gap-x-4">
            <label x-show="searchFrom && searchTo && selectedDate === todayDate" class="min-h-11 flex items-center gap-2 font-semibold">
                <input type="checkbox" x-model="sameDirectionOnly" @change="fetchVehicles(1)">
                المتجهة في اتجاهي فقط
            </label>
            <button type="button" @click="resetSearch()" class="text-button"><x-icon name="close" class="size-5" /> مسح البحث</button>
        </div>
    </section>

    <div class="px-4 pt-2 flex items-center justify-between gap-3">
        <h1 class="text-lg font-extrabold" x-text="foundText()">مركبات غزة</h1>
        <button type="button" @click="toggleMap()" :aria-expanded="isMapOpen" class="text-button shrink-0">
            <x-icon name="map" class="size-5" />
            <span x-text="isMapOpen ? 'إخفاء الخريطة' : 'الخريطة'">الخريطة</span>
        </button>
    </div>

    <section x-show="isMapOpen" x-cloak aria-label="خريطة المركبات" class="mb-3 border-y border-edge">
        <div class="relative h-80">
            <template x-ref="marker"><div class="car cursor-pointer before:absolute before:-inset-1"><x-icon name="van" class="size-5.5" /></div></template>
            <div id="rider-map" class="w-full h-full"></div>
            <p x-show="mapFailed" x-cloak role="status" class="absolute inset-0 p-6 flex items-center justify-center text-center font-bold bg-ground">لم نتمكن من تحميل الخريطة. باقي الصفحة يعمل بدونها.</p>
        </div>
        <p x-show="demoCars.length > 0" class="px-4 py-2 text-sm">على الخريطة سيارات تجريبية لا تتحرك.</p>
        <p x-show="demoCars.length === 0 && selectedDate !== todayDate" class="px-4 py-2 text-sm">تظهر مواقع المركبات يوم الرحلة.</p>
    </section>

    @include('layouts.load-problem', ['reload' => 'reload()'])

    <div id="vehicle-list-container" x-show="vehicles.length > 0" class="border-t border-edge scroll-mt-14">
        <template x-for="vehicle in vehicles" :key="vehicle.vehicle_id">
            <article class="px-4 pt-3 pb-4 border-b border-edge" :class="{ 'bg-sheet': isOnTheWay(vehicle), 'border-s-4 border-s-road': selectedVehicleId === vehicle.vehicle_id }">
                <h2 class="text-lg font-extrabold" x-text="vehicle.route_name"></h2>
                <p class="text-sm text-soft">
                    <span x-text="vehicle.vehicle_type_arabic + ' ' + vehicle.driver_name + (vehicle.ratings_count > 0 ? `، تقييمه ${vehicle.rating} من 5` : '، سائق جديد')"></span>
                    <span class="block" x-text="hoursText(vehicle)"></span>
                </p>
                <p x-show="vehicle.direction_match" class="text-sm font-bold" x-text="vehicle.direction_match_arabic"></p>

                <p x-show="!isOnTheWay(vehicle)" class="mt-1 font-bold" x-text="vehicle.is_future_date ? 'رحلة ' + dayText(vehicle.travel_date) : 'لم تبدأ رحلتها بعد'"></p>
                @include('rides.line', [
                    'line' => 'routeLine(vehicle, { from: searchFrom, to: searchTo }, countAgesAt ?? Date.now())',
                    'age' => 'positionAge(vehicle, countAgesAt)',
                ])

                <details class="mt-1">
                    <summary class="text-sm font-semibold text-road" x-text="counted(vehicle.stops.length, 'stops') + '، وصورة المركبة'"></summary>
                    <div class="pb-2 flex items-start justify-between gap-4">
                        <ol class="list-decimal ps-5 text-sm">
                            <template x-for="(stop, index) in vehicle.stops" :key="index">
                                <li x-text="stopLabel(stop)"></li>
                            </template>
                        </ol>
                        <div class="shrink-0 w-32 flex flex-col gap-1 text-sm">
                            <img :src="vehicle.photo" :alt="vehicle.vehicle_type_arabic" loading="lazy" class="w-32 h-24 rounded-lg object-cover bg-ground">
                            <span x-show="vehicle.license_plate">اللوحة: <span dir="ltr" x-text="vehicle.license_plate"></span></span>
                        </div>
                    </div>
                    <button type="button" x-show="isOnTheWay(vehicle) && !mapFailed" @click="showOnMap(vehicle)" class="text-button"><x-icon name="map" class="size-5" /> أظهرها على الخريطة</button>
                </details>

                <div class="mt-1 flex items-center justify-between gap-3">
                    <p class="leading-normal">
                        <b class="block" :class="vehicle.segment_fare_ils > 0 && 'text-xl font-extrabold'" x-text="fareText(vehicle.segment_fare_ils)"></b>
                        <span class="text-sm" x-text="(vehicle.segment_fare_ils > 0 && !searchFrom && !searchTo ? 'للخط كاملاً، ' : '') + (vehicle.free_seats > 0 ? counted(vehicle.free_seats, 'freeSeats') : 'لا مقاعد شاغرة')"></span>
                    </p>
                    @guest
                        @if($isSavedCopy)
                            <span class="text-sm font-semibold text-soft">الحجز بعد عودة الإنترنت</span>
                        @else
                            <a href="{{ route('login') }}" class="button shrink-0">ادخل لتحجز</a>
                        @endif
                    @elseif(Auth::user()->role !== 'driver')
                        <button type="button" @click="openBookingModal(vehicle)" :disabled="vehicle.free_seats <= 0" class="button shrink-0">احجز مقعداً</button>
                    @endguest
                </div>
            </article>
        </template>
    </div>

    <div x-show="pagination.last_page > 1" x-cloak class="part flex items-center justify-between gap-3">
        <button type="button" @click="changePage(pagination.current_page - 1)" :disabled="pagination.current_page <= 1" class="choice">السابق</button>
        <span x-text="`صفحة ${pagination.current_page} من ${pagination.last_page}`"></span>
        <button type="button" @click="changePage(pagination.current_page + 1)" :disabled="pagination.current_page >= pagination.last_page" class="choice">التالي</button>
    </div>

    <p x-show="loading && vehicles.length === 0 && demoCars.length === 0" role="status" class="p-4 text-soft">نبحث عن المركبات...</p>

    <p x-show="!loading && !loadProblem && vehicles.length === 0 && demoCars.length === 0" x-cloak class="part border-t">
        لا توجد مركبة تناسب بحثك. جرّب محطة قريبة أو يوماً آخر، أو انشر <a href="{{ route('rides.requests') }}" class="font-bold text-road underline">مشواراً خاصاً</a>.
    </p>

    @include('rider.demo-cars')

    <div class="px-4 pt-4">
        @include('rides.near-danger-note')
    </div>

    <div x-show="showBookingModal" x-cloak class="sheet" @keydown.escape.window="closeBookingModal()">
        <div role="dialog" aria-modal="true" aria-labelledby="booking-title" @click.outside="closeBookingModal()" class="flex flex-col gap-4">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 id="booking-title" class="text-xl font-extrabold">احجز مقعداً</h2>
                    <p x-text="modalVehicle?.route_name"></p>
                    <p class="font-bold text-road" x-text="dayText(modalTravelDate)"></p>
                </div>
                <button type="button" @click="closeBookingModal()" aria-label="إغلاق" class="icon-button"><x-icon name="close" /></button>
            </div>

            <div class="flex items-center gap-3">
                <img :src="modalVehicle?.photo" alt="" class="w-20 h-15 rounded-lg object-cover bg-ground">
                <p class="text-sm">
                    <span class="block text-base font-bold" x-text="modalVehicle?.vehicle_type_arabic + ' ' + modalVehicle?.driver_name"></span>
                    <span x-show="modalVehicle?.license_plate">اللوحة: <span dir="ltr" x-text="modalVehicle?.license_plate"></span></span>
                    <span x-show="modalVehicle?.direction_match" class="block" x-text="modalVehicle?.direction_match_arabic"></span>
                </p>
            </div>

            <div class="flex flex-col gap-1">
                <label for="book-pickup" class="font-semibold">أين تركب؟</label>
                <select id="book-pickup" x-model="modalPickup" @change="keepDropoffPossible()" class="field">
                    <template x-for="(stop, sIdx) in pickupStops()" :key="'p_' + sIdx">
                        <option :value="stop.name" :selected="stop.name === modalPickup" x-text="stopLabel(stop)"></option>
                    </template>
                </select>
            </div>

            <div class="flex flex-col gap-1">
                <label for="book-dropoff" class="font-semibold">أين تنزل؟</label>
                <select id="book-dropoff" x-model="modalDropoff" class="field">
                    <template x-for="(stop, sIdx) in dropoffStops()" :key="'d_' + sIdx">
                        <option :value="stop.name" :selected="stop.name === modalDropoff" x-text="stopLabel(stop)"></option>
                    </template>
                </select>
            </div>

            <div x-show="modalVehicle?.stops?.some(stop => stop.status === 'warning')">
                @include('rides.near-danger-note')
            </div>

            <div class="flex items-center justify-between gap-3">
                <p>
                    <span class="block font-semibold">كم مقعداً؟</span>
                    <span class="text-sm text-soft" x-text="counted(modalVehicle?.free_seats ?? 0, 'freeSeats')"></span>
                </p>
                <div class="flex items-center gap-2">
                    <button type="button" @click="modalSeats = Math.max(1, modalSeats - 1)" :disabled="modalSeats === 1" aria-label="مقعد أقل" class="choice"><x-icon name="minus" /></button>
                    <span class="w-10 text-center text-xl font-extrabold" aria-live="polite" x-text="modalSeats"></span>
                    <button type="button" @click="modalSeats = Math.min(modalVehicle?.free_seats || 1, modalSeats + 1)" :disabled="modalSeats >= (modalVehicle?.free_seats || 1)" aria-label="مقعد إضافي" class="choice"><x-icon name="plus" /></button>
                </div>
            </div>

            <p class="pt-3 border-t border-edge flex items-center justify-between gap-3">
                <span>
                    الأجرة
                    <span x-show="modalFare() > 0 && modalSeats > 1" class="block text-sm text-soft" x-text="fareText(modalFare()) + ' للمقعد الواحد'"></span>
                </span>
                <b :class="modalFare() > 0 && 'text-xl font-extrabold'" x-text="fareText(modalFare() * modalSeats)"></b>
            </p>

            <button type="button" @click="confirmModalBooking()" :disabled="isBookingSubmitting" class="button" x-text="isBookingSubmitting ? 'نرسل الحجز...' : 'أكّد الحجز'">أكّد الحجز</button>
        </div>
    </div>
</div>

@push('scripts')
<script nonce="{{ Vite::cspNonce() }}">
function riderHome() {
    // Kept out of the data that Alpine watches, because the map changes itself all the time
    let mapTools = null;
    let map = null;
    const markers = new Map();
    let hasChosenView = false;

    // A saved copy can be older than today, so it asks the phone. Both count days in the same time zone.
    const [today, tomorrow, dayAfter] = @js($isSavedCopy ? null : array_map(fn (int $days): string => \App\Services\GazaTime::today()->addDays($days)->toDateString(), [0, 1, 2]))
        ?? [0, 1, 2].map(days => gazaDay(days));

    return {
        landmarks: [],
        vehicles: [],
        demoCars: [],
        mapPins: [],
        todayDate: today,
        tomorrowDate: tomorrow,
        dayAfterDate: dayAfter,
        selectedDate: today,
        modalTravelDate: today,
        searchFrom: '',
        searchTo: '',
        searchTime: '',
        sameDirectionOnly: false,
        selectedVehicleId: null,
        loading: true,
        loadProblem: null,
        savedAt: null,
        countAgesAt: Date.now(),
        shownSearch: null,
        lastAsked: null,
        listVersion: null,
        showBookingModal: false,
        modalVehicle: null,
        modalPickup: '',
        modalDropoff: '',
        modalSeats: 1,
        isBookingSubmitting: false,
        mapFailed: false,
        isMapOpen: false,
        pagination: {
            current_page: 1,
            last_page: 1,
            total: 0,
            from: 1,
            to: 10
        },

        async init() {
            // 1. Instant Cache Hydration: Load cached first page immediately for 0ms visual delay!
            try {
                const cached = localStorage.getItem('meshwar_active_vehicles_cache');
                if (cached) {
                    const data = JSON.parse(cached);
                    this.demoCars = data.demo_vehicles ?? [];
                    this.listVersion = data.version ?? null;
                    this.savedAt = data.saved_at ?? null;
                    this.shownSearch = this.searchParams(1);
                    if (data.vehicles && data.vehicles.length > 0) {
                        this.vehicles = data.vehicles;
                        this.loading = false;
                        this.pagination = {
                            current_page: data.current_page || 1,
                            last_page: data.last_page || 1,
                            total: data.total ?? data.count,
                            from: data.from || 1,
                            to: data.to || data.count
                        };
                    }
                }
            } catch (e) {}

            // 2. Fetch fresh vehicles in parallel immediately (no blocking)
            this.refreshVehicles();

            // 3. Fetch Map Pins and Gazetteer in parallel
            this.fetchMapPins();
            this.fetchGazetteer();

            repeatEvery(30000, () => this.reload());
        },

        reload() {
            if (this.landmarks.length === 0) {
                this.fetchGazetteer();
            }

            return Promise.all([this.fetchMapPins(), this.refreshVehicles()]);
        },

        async fetchGazetteer() {
            await phoneStorage.olderStopsGone;
            const { ok, data } = await server.get('{{ route('api.gazetteer') }}');
            if (ok) {
                this.landmarks = data.landmarks;
            }
        },

        isOnTheWay(vehicle) {
            return vehicle.is_trip_active && !vehicle.is_future_date;
        },

        foundText() {
            if ((this.loading || this.loadProblem) && this.vehicles.length === 0) return 'مركبات غزة';

            const number = this.pagination.total;
            const day = { [this.todayDate]: 'اليوم', [this.tomorrowDate]: 'غداً', [this.dayAfterDate]: 'بعد غد' }[this.selectedDate] ?? 'يوم ' + dayText(this.selectedDate);
            const where = this.searchFrom || this.searchTo ? 'على طريقك ' : '';

            return (number > 0 ? counted(number, 'vehicles') : 'لا مركبات') + ' ' + where + day;
        },

        hoursText(vehicle) {
            const { start_time: first, end_time: last } = vehicle.operating_window ?? { start_time: vehicle.first_trip_time };

            return `أول رحلة ${first}، ${last ? 'وآخر رحلة ' + last : 'وآخر رحلة غير معروفة'}`;
        },

        // The map loads only when somebody wants it, because it is larger than the rest of the page
        async toggleMap() {
            this.isMapOpen = !this.isMapOpen;
            if (!this.isMapOpen || map) return;

            await this.$nextTick();
            await this.initMap();
        },

        async initMap() {
            this.mapFailed = false;
            try {
                mapTools = await loadGazaMap();
            } catch (e) {
                this.mapFailed = true;
                return;
            }

            map = mapTools.gazaMap('rider-map', [34.36, 31.39]);
            this.renderVehicleMarkers();
        },

        // Vehicles have a position only today, so the map of another day stays empty
        async fetchMapPins() {
            if (this.selectedDate !== this.todayDate) return;

            const { ok, data } = await server.get('{{ route('api.rides.map_pins') }}');
            if (this.selectedDate !== this.todayDate) return;

            // Drawn again without an answer too, because the positions on the map grow old meanwhile
            if (ok) this.mapPins = data.pins;
            this.renderVehicleMarkers();
        },

        selectDate(d) {
            if (d !== this.selectedDate) {
                // While the cars of the new day are on their way, nobody may book one of the old day by mistake
                this.vehicles = [];
                this.demoCars = [];
                this.shownSearch = null;
            }
            this.selectedDate = d;
            this.fetchVehicles(1);
            if (this.selectedDate === this.todayDate) {
                this.fetchMapPins();
            } else {
                this.mapPins = [];
                this.renderVehicleMarkers();
            }
        },

        searchParams(page) {
            const params = new URLSearchParams({ page });
            if (this.selectedDate) params.append('date', this.selectedDate);
            if (this.searchFrom) params.append('from', this.searchFrom);
            if (this.searchTo) params.append('to', this.searchTo);
            if (this.searchTime) params.append('time', this.searchTime);
            if (this.sameDirectionOnly) params.append('same_direction_only', '1');

            return params.toString();
        },

        // Asks only for positions, status and free seats. The answer names another version when anything else changed.
        async refreshVehicles() {
            const page = this.pagination.current_page;
            const search = this.searchParams(page);
            if (!this.listVersion || search !== this.shownSearch) {
                return this.fetchVehicles(page);
            }

            const { ok, data, problem } = await server.get(`{{ route('api.rides.active') }}?${search}&live_only=1`);
            if (search !== this.shownSearch) return;

            if (ok && data.version !== this.listVersion) {
                return this.fetchVehicles(page);
            }

            this.loading = false;
            this.loadProblem = problem;
            this.countAgesAt = ok ? null : Date.now();
            if (ok) {
                data.vehicles.forEach((live, index) => Object.assign(this.vehicles[index], live));
                this.savedAt = Date.now();
                this.saveForNextTime();
            }
        },

        async fetchVehicles(page = 1) {
            const search = this.searchParams(page);
            this.loading = true;
            this.lastAsked = search;
            const { ok, data, problem } = await server.get(`{{ route('api.rides.active') }}?${search}`);
            // On weak internet an older question can be answered after a newer one
            if (search !== this.lastAsked) return;
            this.loading = false;
            this.loadProblem = problem;
            this.countAgesAt = ok ? null : Date.now();

            if (!ok) {
                // Vehicles of another day or search must not look like the answer to this one
                if (search !== this.shownSearch) {
                    this.vehicles = [];
                    this.demoCars = [];
                    this.savedAt = null;
                    this.shownSearch = search;
                    this.renderVehicleMarkers();
                }

                return;
            }

            this.vehicles = data.vehicles;
            this.demoCars = data.demo_vehicles;
            this.listVersion = data.version;
            this.savedAt = Date.now();
            this.shownSearch = search;
            this.renderVehicleMarkers();
            this.pagination = {
                current_page: data.current_page || page,
                last_page: data.last_page || 1,
                total: data.total ?? data.count,
                from: data.from || 1,
                to: data.to || data.count
            };

            this.saveForNextTime();
        },

        // Today's first page, because the page always opens on it: at once, and also without internet
        saveForNextTime() {
            const isFirstPage = this.pagination.current_page === 1 && this.selectedDate === this.todayDate;
            if (!isFirstPage || this.searchFrom || this.searchTo || this.searchTime || this.sameDirectionOnly) return;

            try {
                localStorage.setItem('meshwar_active_vehicles_cache', JSON.stringify({
                    ...this.pagination,
                    vehicles: this.vehicles,
                    demo_vehicles: this.demoCars,
                    version: this.listVersion,
                    saved_at: this.savedAt
                }));
            } catch (e) {}
        },

        changePage(newPage) {
            if (newPage >= 1 && newPage <= this.pagination.last_page) {
                this.fetchVehicles(newPage);
                const el = document.getElementById('vehicle-list-container');
                if (el) {
                    el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
        },

        // The marker stays while its vehicle does, so that an open window stays open when the positions refresh
        showMarker(key, { lng, lat }, texts, offset, draw) {
            if (!markers.has(key)) {
                const box = document.createElement('div');
                box.className = 'p-1 text-sm';
                const lines = texts.map(() => document.createElement('div'));
                lines.forEach(line => box.appendChild(line));
                const popup = new mapTools.Popup({ offset }).setDOMContent(box);
                popup.on('open', () => mapTools.showWindow(map, popup));

                const el = draw();
                const marker = new mapTools.Marker({ element: el })
                    .setLngLat([lng, lat])
                    .setPopup(popup)
                    .addTo(map);
                markers.set(key, { marker, el, lines });
            }

            const { marker, el, lines } = markers.get(key);
            marker.setLngLat([lng, lat]);
            // Drivers type these names, so each line is added as text and never as HTML
            texts.forEach((text, index) => {
                lines[index].textContent = text;
            });

            return el;
        },

        renderVehicleMarkers() {
            if (!map) return;

            // A demo car stands at its first stop, and only on a map without real cars
            const demoCars = this.mapPins.length === 0 ? this.demoCars : [];
            const keys = [...this.mapPins.map(pin => `vehicle ${pin.vehicle_id}`), ...demoCars.map((car, index) => `demo ${index}`)];
            markers.forEach(({ marker }, key) => {
                if (keys.includes(key)) return;
                marker.remove();
                markers.delete(key);
            });

            this.mapPins.forEach(pin => {
                const el = this.showMarker(`vehicle ${pin.vehicle_id}`, pin, [
                    `${pin.vehicle_type_arabic}، ${counted(pin.free_seats, 'freeSeats')}`,
                    pin.route_name,
                    `أقرب محطة: ${pin.last_landmark}، ${positionAge(pin, this.countAgesAt)}`
                ], 15, () => {
                    const el = this.$refs.marker.content.firstElementChild.cloneNode(true);
                    el.addEventListener('click', () => {
                        this.selectedVehicleId = pin.vehicle_id;
                    });

                    return el;
                });

                el.setAttribute('aria-label', `${pin.vehicle_type_arabic}، ${pin.route_name}`);
                el.classList.toggle('is-old', isOldPosition(pin, this.countAgesAt ?? Date.now()));
            });

            demoCars.forEach((car, index) => {
                this.showMarker(`demo ${index}`, car.stops[0], [
                    `${car.vehicle_type_arabic} للتجربة فقط`,
                    car.route_name,
                    'لا توجد سيارة هنا، ولن تأتي.'
                ], 22, () => {
                    const el = document.createElement('div');
                    el.className = 'demo-label min-w-11 h-11 flex items-center justify-center cursor-pointer';
                    el.innerText = car.label;

                    return el;
                });
            });

            // Only the first time, so that the map never moves away from what somebody is looking at
            if (!hasChosenView && markers.size > 0) {
                hasChosenView = true;
                mapTools.showAll(map, [...markers.values()].map(({ marker }) => marker.getLngLat()));
            }
        },

        async showOnMap(vehicle) {
            this.selectedVehicleId = vehicle.vehicle_id;
            hasChosenView = true;
            if (!this.isMapOpen) {
                await this.toggleMap();
            }
            document.getElementById('rider-map').scrollIntoView({ behavior: 'smooth', block: 'center' });
            map?.flyTo({ center: [vehicle.last_longitude, vehicle.last_latitude], zoom: 13 });
        },

        resetSearch() {
            this.searchFrom = '';
            this.searchTo = '';
            this.searchTime = '';
            this.sameDirectionOnly = false;
            this.selectDate(this.todayDate);
        },

        openBookingModal(vehicle) {
            this.modalVehicle = vehicle;
            this.modalTravelDate = vehicle.travel_date || this.selectedDate || this.todayDate;
            this.modalSeats = 1;
            const names = vehicle.stops.map(stop => stop.name);
            this.modalPickup = names.includes(this.searchFrom) ? this.searchFrom : names[0];
            this.modalDropoff = names.includes(this.searchTo) ? this.searchTo : names.at(-1);

            // From the last stop, or to the first one, the rider goes the way back
            if (this.modalPickup === this.modalDropoff && vehicle.is_two_way) {
                if (this.searchTo) {
                    this.modalPickup = names.at(-1);
                } else {
                    this.modalDropoff = names[0];
                }
            }

            this.keepDropoffPossible();
            this.showBookingModal = true;
        },

        pickupStops() {
            const stops = this.modalVehicle?.stops ?? [];
            return this.modalVehicle?.is_two_way ? stops : stops.slice(0, -1);
        },

        dropoffStops() {
            const stops = this.modalVehicle?.stops ?? [];
            const pickup = stops.findIndex(stop => stop.name === this.modalPickup);
            return stops.filter((stop, index) => this.modalVehicle.is_two_way ? index !== pickup : index > pickup);
        },

        keepDropoffPossible() {
            if (!this.pickupStops().some(stop => stop.name === this.modalPickup)) {
                this.modalPickup = this.pickupStops()[0].name;
            }
            if (!this.dropoffStops().some(stop => stop.name === this.modalDropoff)) {
                this.modalDropoff = this.dropoffStops().at(-1).name;
            }
        },

        modalFare() {
            return fareBetween(this.modalVehicle?.stops ?? [], this.modalPickup, this.modalDropoff);
        },

        closeBookingModal() {
            this.showBookingModal = false;
            this.modalVehicle = null;
        },

        // The list goes on refreshing behind the form, so the vehicle may have moved since the form opened
        isStopStillAhead() {
            const vehicle = this.vehicles.find(({ vehicle_id }) => vehicle_id === this.modalVehicle.vehicle_id) ?? this.modalVehicle;
            const question = passedStopQuestion(vehicle, { pickup: this.modalPickup, dropoff: this.modalDropoff, day: this.modalTravelDate });

            return question === null || confirm(question);
        },

        async confirmModalBooking(bookAgain = false) {
            if (!this.modalVehicle || this.isBookingSubmitting) return;
            if (!bookAgain && !this.isStopStillAhead()) return;
            this.isBookingSubmitting = true;

            const { ok, isRefused, problem, data } = await outbox.add({
                label: 'حجز مقعد',
                details: `من ${this.modalPickup} إلى ${this.modalDropoff}، ${this.modalTravelDate}، المقاعد: ${this.modalSeats}`,
                url: '{{ route('api.bookings.store') }}',
                body: {
                    route_id: this.modalVehicle.route_id,
                    travel_date: this.modalTravelDate,
                    seats: this.modalSeats,
                    pickup_stop: this.modalPickup,
                    dropoff_stop: this.modalDropoff,
                    book_again: bookAgain
                },
                whenRefused: { text: 'اختر مركبة أخرى', url: '{{ route('home') }}' }
            });
            this.isBookingSubmitting = false;

            if (data?.already_booked) {
                if (confirm(problem + '\nهل تريد حجزاً آخر على الرحلة نفسها؟')) {
                    return this.confirmModalBooking(true);
                }

                return this.closeBookingModal();
            }

            if (isRefused) {
                alert(problem);
                this.fetchVehicles(this.pagination.current_page);
                return;
            }

            this.closeBookingModal();
            if (ok) {
                window.location.href = '{{ route('rider.bookings') }}';
            } else {
                // The waiting booking is shown at the top of the page
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }
    };
}
</script>
@endpush
@endsection
