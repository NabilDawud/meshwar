@extends('layouts.app')

@section('title', ($route ? 'خط السير والمحطات' : 'خط سير جديد').' - مشوار')

@section('content')
<div class="p-4 flex flex-col gap-4" x-data="routeBuilder({
    existingRoute: @js($route),
    existingStops: @js($route->stops ?? [])
})">
    @include('layouts.unsaved-draft')

    <!-- Header -->
    <div class="flex items-center justify-between pb-2 border-b border-slate-200 dark:border-slate-700">
        <a href="{{ route('driver.dashboard') }}" class="text-xs font-bold text-teal-600 dark:text-teal-400 flex items-center gap-1">
            <span>→</span>
            <span>العودة للوحة القيادة</span>
        </a>
        <div class="flex items-center gap-2">
            @if($route)
                <a href="{{ route('driver.route', ['new' => 1]) }}" class="px-3 py-1 bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-200 border border-amber-200 dark:border-amber-800 rounded-xl text-xs font-bold transition hover:bg-amber-100">
                    + مسار جديد
                </a>
            @endif
            <h1 class="text-base font-black text-slate-800 dark:text-slate-100" x-text="isNewRoute ? 'رسم مسار خط جديد' : 'تعديل مسار الخط والمحطات'"></h1>
        </div>
    </div>

    <!-- Route Switcher (Select which route to view and edit) -->
    @if(isset($allRoutes) && $allRoutes->isNotEmpty())
        @php
            $primaryRoute = $allRoutes->firstWhere('is_active', true) ?? $allRoutes->first();
        @endphp
        <div class="flex flex-col gap-2">
            <div class="flex items-center justify-between">
                <h2 class="text-[11px] font-bold text-slate-500 dark:text-slate-400">مساراتك المسجلة (اضغط لاختيار المسار وتعديله):</h2>
                <span class="text-[10px] text-teal-600 dark:text-teal-400 font-bold" x-text="counted({{ $allRoutes->count() }}, 'routes')"></span>
            </div>

            <!-- Responsive Wrap Grid (Never overflows screen) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                @foreach($allRoutes as $r)
                    @php
                        $isSelected = ($route && $route->id === $r->id && !request()->has('new'));
                        $isPrimary = ($primaryRoute && $primaryRoute->id === $r->id);
                    @endphp
                    <a 
                        href="{{ route('driver.route', ['route_id' => $r->id]) }}"
                        class="p-3 rounded-2xl text-xs font-bold transition flex items-center justify-between border {{ $isSelected ? 'bg-teal-600 text-white border-teal-600 shadow-sm ring-2 ring-teal-500/20' : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-teal-500' }}"
                    >
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="text-base shrink-0">📍</span>
                            <span class="truncate">{{ $r->name }}</span>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            @if($isPrimary)
                                <span class="text-[10px] px-2 py-0.5 rounded-full {{ $isSelected ? 'bg-white/20 text-white font-black' : 'bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-300' }}">الرئيسي</span>
                            @endif
                            @if($isSelected)
                                <span class="text-[11px] font-black">✓ قيد التعديل</span>
                            @endif
                        </div>
                    </a>
                @endforeach

                <a 
                    href="{{ route('driver.route', ['new' => 1]) }}"
                    class="p-3 rounded-2xl text-xs font-bold transition flex items-center justify-center gap-2 border-2 border-dashed {{ request()->has('new') ? 'bg-amber-600 text-white border-amber-600 shadow-sm' : 'border-amber-400 bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-200 hover:bg-amber-100' }}"
                >
                    <span class="text-base">➕</span>
                    <span>رسم مسار خط جديد</span>
                </a>
            </div>
        </div>
    @endif

    @include('driver.closed-stops-notice')

    <!-- Gaza Gazetteer Info Banner -->
    <div class="p-3.5 rounded-2xl bg-teal-50 dark:bg-teal-950/60 border border-teal-200 dark:border-teal-800 text-xs text-teal-800 dark:text-teal-200 flex items-start gap-2.5">
        <span class="text-xl">📍</span>
        <div class="flex-1 leading-relaxed">
            اختر محطات خطك من القائمة بالترتيب الذي تمر به، من أول محطة إلى آخر محطة. لا تكررها لطريق العودة.
        </div>
    </div>

    <!-- Interactive Gaza Map -->
    <div class="flex flex-col gap-2">
        <div class="flex items-center justify-between">
            <h2 class="font-bold text-xs text-slate-700 dark:text-slate-200">
                محطات خطك على الخريطة
            </h2>
            <span class="text-[11px] text-teal-600 dark:text-teal-400 font-bold" x-text="counted(stops.length, 'stops')"></span>
        </div>
        
        <div class="relative w-full h-64 sm:h-80 rounded-2xl overflow-hidden border-2 border-slate-200 dark:border-slate-700 shadow-inner bg-slate-100 dark:bg-slate-800">
            <div id="gaza-map" class="w-full h-full"></div>
            <p x-show="mapFailed" x-cloak role="status" class="absolute inset-0 flex items-center justify-center p-6 text-center text-sm font-bold text-slate-600 dark:text-slate-300">لم نتمكن من تحميل الخريطة. باقي الصفحة يعمل بدونها.</p>
        </div>
    </div>

    <!-- Gazetteer Quick Selector -->
    <div class="flex flex-col gap-1.5">
        <label for="new-stop" class="font-bold text-xs text-slate-700 dark:text-slate-200 flex items-center gap-1">
            <span aria-hidden="true">➕</span>
            <span>إضافة محطة:</span>
        </label>
        <div class="flex gap-2">
            <select 
                id="new-stop"
                x-model="selectedLandmarkId" 
                @change="stopProblem = null" 
                class="flex-1 min-w-0 h-12 px-3 rounded-2xl border-2 border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 text-xs focus:border-teal-500 focus:outline-none"
            >
                <option value="">-- اختر محطة --</option>
                @include('rides.stop-options', ['value' => 'id'])
            </select>
            <button 
                type="button" 
                @click="addSelectedLandmark"
                :disabled="!selectedLandmarkId"
                class="px-4 h-12 bg-teal-600 hover:bg-teal-700 disabled:opacity-40 text-white text-xs font-bold rounded-2xl transition active:scale-95"
            >
                إضافة
            </button>
        </div>
        <p x-show="stopProblem" x-cloak x-text="stopProblem" role="alert" class="text-sm font-bold leading-relaxed text-rose-700 dark:text-rose-300"></p>
    </div>

    @include('rides.near-danger-note')

    <!-- Ordered Stops List with Leg Fares -->
    <div class="flex flex-col gap-2">
        <h2 class="font-bold text-xs text-slate-700 dark:text-slate-200">
            ترتيب محطات الخط وأجرة كل مقطع (₪)
        </h2>
        <p class="text-xs leading-relaxed text-slate-600 dark:text-slate-300">اكتب عند كل محطة أجرة المقطع من المحطة السابقة إليها فقط. يدفع الراكب مجموع المقاطع التي يركبها.</p>

        <div class="flex flex-col gap-2" x-show="stops.length > 0">
            <template x-for="(stop, index) in stops" :key="index">
                <div class="p-3 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex flex-col gap-2 shadow-sm">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-full bg-teal-100 dark:bg-teal-900/60 text-teal-700 dark:text-teal-300 flex items-center justify-center font-bold text-xs" x-text="index + 1"></span>
                            <span class="font-bold text-xs sm:text-sm text-slate-800 dark:text-slate-100" x-text="stopLabel(stop)"></span>
                        </div>
                        <div class="flex items-center gap-1">
                            <!-- Move Up -->
                            <button 
                                type="button" 
                                @click="moveStop(index, -1)" 
                                :disabled="index === 0"
                                :aria-label="'قدّم ' + stop.name"
                                class="w-7 h-7 rounded-xl bg-slate-100 dark:bg-slate-700 text-xs disabled:opacity-30 hover:bg-slate-200"
                            >
                                ▲
                            </button>
                            <!-- Move Down -->
                            <button 
                                type="button" 
                                @click="moveStop(index, 1)" 
                                :disabled="index === stops.length - 1"
                                :aria-label="'أخّر ' + stop.name"
                                class="w-7 h-7 rounded-xl bg-slate-100 dark:bg-slate-700 text-xs disabled:opacity-30 hover:bg-slate-200"
                            >
                                ▼
                            </button>
                            <!-- Delete -->
                            <button 
                                type="button" 
                                @click="removeStop(index)" 
                                :aria-label="'احذف ' + stop.name"
                                class="w-7 h-7 rounded-xl bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400 text-xs hover:bg-rose-100"
                            >
                                ✕
                            </button>
                        </div>
                    </div>

                    <!-- Leg Fare Input -->
                    <div class="flex items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-700/60 text-xs">
                        <span class="text-slate-500 dark:text-slate-400">
                            <span x-show="index === 0">نقطة الانطلاق الأولى</span>
                            <span x-show="index > 0">أجرة المقطع من المحطة السابقة:</span>
                        </span>
                        <div class="flex items-center gap-1.5" x-show="index > 0">
                            <input 
                                type="text" 
                                inputmode="decimal" 
                                x-model="stop.fare_ils" 
                                :aria-label="'أجرة المقطع من المحطة السابقة إلى ' + stop.name" 
                                placeholder="0" 
                                class="w-20 h-11 px-2 text-center rounded-xl border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-900 font-bold text-teal-700 dark:text-teal-300 text-base focus:border-teal-500 focus:outline-none"
                            >
                            <span class="font-bold text-slate-500">₪</span>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <p x-show="stops.length > 1" class="p-3 rounded-2xl bg-teal-50 dark:bg-teal-950/40 border border-teal-200 dark:border-teal-800 flex items-center justify-between gap-3 text-sm font-bold text-teal-900 dark:text-teal-100">
            <span>أجرة الخط كاملاً، من أول محطة إلى آخرها:</span>
            <span class="shrink-0" x-text="wholeFare() === null ? 'اكتب الأجرة بالأرقام' : wholeFare() + ' ₪'"></span>
        </p>

        <div x-show="stops.length === 0" class="p-6 rounded-2xl border-2 border-dashed border-slate-200 dark:border-slate-700 text-center text-xs text-slate-400">
            لم تختر أي محطات بعد. اختر نقطتين على الأقل من القائمة أعلاه لبناء المسار.
        </div>
    </div>

    <!-- Route Details Form -->
    <div class="flex flex-col gap-3.5 bg-white dark:bg-slate-800 p-4 rounded-3xl border border-slate-200 dark:border-slate-700">
        <!-- Route Name -->
        <div class="flex flex-col gap-1.5">
            <label for="routeName" class="font-bold text-xs text-slate-700 dark:text-slate-200">
                اسم خط السير
            </label>
            <input 
                type="text" 
                id="routeName" 
                x-model="routeName" 
                placeholder="مثال: خان يونس ⇄ غزة (شارع الرشيد)"
                aria-describedby="route-name-note"
                class="w-full h-12 px-4 rounded-2xl border-2 border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 text-xs focus:border-teal-500 focus:outline-none"
            >
            <p id="route-name-note" class="text-xs leading-relaxed text-slate-600 dark:text-slate-300">إن تركته فارغاً نكتب أول محطة وآخر محطة.</p>
        </div>

        <!-- First Trip Time -->
        <div class="flex flex-col gap-1.5">
            <label for="tripTime" class="font-bold text-xs text-slate-700 dark:text-slate-200">
                توقيت أول رحلة صباحية
            </label>
            <input 
                type="time" 
                id="tripTime" 
                x-model="firstTripTime" 
                class="w-full h-12 px-4 rounded-2xl border-2 border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 text-sm font-mono focus:border-teal-500 focus:outline-none"
            >
        </div>

        <!-- Route Direction Type (Two-way vs One-way) -->
        <div class="flex flex-col gap-1.5">
            <h2 class="font-bold text-xs text-slate-700 dark:text-slate-200">
                هل تعود من الطريق نفسها؟
            </h2>
            <div class="grid grid-cols-2 gap-2">
                <button 
                    type="button" 
                    @click="isTwoWay = true"
                    :class="isTwoWay ? 'bg-teal-600 text-white font-bold border-teal-600 shadow-sm' : 'bg-slate-50 dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700'"
                    class="py-3 px-3 rounded-2xl border text-xs flex flex-col items-center gap-1 transition active:scale-95"
                >
                    <span class="text-base">⇄</span>
                    <span class="font-bold">ذهاب وإياب</span>
                    <span class="text-[10px] opacity-80">يخدم كلا الاتجاهين</span>
                </button>
                <button 
                    type="button" 
                    @click="isTwoWay = false"
                    :class="!isTwoWay ? 'bg-teal-600 text-white font-bold border-teal-600 shadow-sm' : 'bg-slate-50 dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700'"
                    class="py-3 px-3 rounded-2xl border text-xs flex flex-col items-center gap-1 transition active:scale-95"
                >
                    <span class="text-base">←</span>
                    <span class="font-bold">اتجاه واحد فقط</span>
                    <span class="text-[10px] opacity-80">اتجاه الانطلاق فقط</span>
                </button>
            </div>
        </div>

        <!-- Submit, Set Primary, and Delete Actions -->
        <div class="flex items-center gap-2">
            <button 
                type="button" 
                @click="saveRoute" 
                :disabled="stops.length < 2 || isSubmitting"
                class="flex-1 min-h-[48px] bg-teal-600 hover:bg-teal-700 active:scale-[0.98] text-white font-bold rounded-2xl text-sm transition shadow-sm flex items-center justify-center gap-2 disabled:opacity-40"
            >
                <span x-show="!isSubmitting">حفظ مسار الخط والمحطات 💾</span>
                <span x-show="isSubmitting">جاري الحفظ...</span>
            </button>

            @if(isset($allRoutes) && $allRoutes->count() > 1 && $route && $route->id !== ($primaryRoute?->id ?? null))
                <button 
                    type="button" 
                    @click="makePrimary" 
                    :disabled="isSubmitting"
                    class="px-3.5 min-h-[48px] bg-amber-50 hover:bg-amber-100 dark:bg-amber-950/40 text-amber-800 dark:text-amber-200 border border-amber-200 dark:border-amber-800 rounded-2xl text-xs font-bold transition active:scale-95 flex items-center gap-1.5 shrink-0"
                    aria-label="اجعله المسار الرئيسي"
                >
                    <span>⭐️</span>
                    <span class="hidden sm:inline">تعيين كرئيسي</span>
                </button>
            @endif

            @if(isset($allRoutes) && $allRoutes->count() > 1 && $route)
                <button 
                    type="button" 
                    @click="deleteRoute" 
                    :disabled="isSubmitting"
                    class="px-4 min-h-[48px] bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 rounded-2xl text-xs font-bold transition active:scale-95 flex items-center gap-1.5 shrink-0"
                    aria-label="حذف هذا المسار"
                >
                    <span>🗑️</span>
                    <span class="hidden sm:inline">حذف المسار</span>
                </button>
            @endif
        </div>
    </div>
</div>

@push('scripts')
<script>
function routeBuilder(init) {
    // Kept out of the data that Alpine watches, because the map changes itself all the time
    let mapTools = null;
    let map = null;
    let markers = [];

    const isNew = new URLSearchParams(window.location.search).get('new') === '1';
    const existing = isNew ? null : init.existingRoute;
    const initialStops = isNew ? [] : (init.existingStops && init.existingStops.length > 0 ? init.existingStops : []);

    return {
        isNewRoute: isNew,
        routeId: existing?.id || null,
        landmarks: [],
        selectedLandmarkId: '',
        stopProblem: null,
        stops: initialStops,
        routeName: existing?.name ?? '',
        firstTripTime: existing?.first_trip_time || '07:00',
        isTwoWay: existing ? Boolean(existing.is_two_way ?? true) : true,
        isSubmitting: false,
        draftAt: null,
        mapFailed: false,

        async init() {
            const draft = savedCopies.find(this.draftName());
            if (draft) {
                this.draftAt = draft.at;
                this.routeName = draft.value.name;
                this.firstTripTime = draft.value.first_trip_time;
                this.isTwoWay = draft.value.is_two_way;
                this.stops = draft.value.stops;
            }

            // 1. Fetch Verified Gaza OSM Gazetteer
            await phoneStorage.olderStopsGone;
            const { ok, data, problem } = await server.get('{{ route('api.gazetteer') }}');
            if (ok) {
                this.landmarks = data.landmarks;
            } else {
                alert('لم نتمكن من تحميل قائمة المحطات. ' + problem);
            }

            // 2. Initialize MapLibre GL map restricted to Gaza Strip
            this.initMap();
        },

        draftName() {
            return 'route_draft_' + (this.routeId ?? 'new');
        },

        dropDraft() {
            savedCopies.drop(this.draftName());
            location.reload();
        },

        async initMap() {
            try {
                mapTools = await loadGazaMap();
            } catch (e) {
                this.mapFailed = true;
                return;
            }

            map = mapTools.gazaMap('gaza-map', [34.38, 31.42]);
            mapTools.showAll(map, this.stops);
            this.renderMarkers();
        },

        renderMarkers() {
            if (!map) return;

            // Clear existing markers
            markers.forEach(m => m.remove());
            markers = [];

            // Add marker for each selected stop
            this.stops.forEach((stop, idx) => {
                const el = document.createElement('div');
                el.setAttribute('aria-label', `${idx + 1}. ${stop.name}`);
                el.className = 'w-7 h-7 rounded-full bg-teal-600 text-white font-bold text-xs flex items-center justify-center border-2 border-white shadow-md';
                el.innerText = idx + 1;

                const marker = new mapTools.Marker({ element: el })
                    .setLngLat([stop.lng, stop.lat])
                    .setPopup(new mapTools.Popup().setText(stop.name))
                    .addTo(map);

                markers.push(marker);
            });
        },

        addSelectedLandmark() {
            const landmark = this.landmarks.find(l => l.id === this.selectedLandmarkId);
            if (!landmark) return;

            if (this.stops.at(-1)?.name === landmark.name_ar) {
                this.stopProblem = `«${landmark.name_ar}» هي آخر محطة في خطك. اختر المحطة التي بعدها.`;
                return;
            }

            this.stops.push({
                order: this.stops.length + 1,
                id: landmark.id,
                name: landmark.name_ar,
                status: landmark.status,
                lat: landmark.lat,
                lng: landmark.lng,
                fare_ils: this.stops.length === 0 ? 0 : 5
            });

            this.selectedLandmarkId = '';
            this.renderMarkers();
            if (map) mapTools.showAll(map, this.stops);
        },

        moveStop(index, direction) {
            const newIndex = index + direction;
            if (newIndex < 0 || newIndex >= this.stops.length) return;
            const item = this.stops.splice(index, 1)[0];
            this.stops.splice(newIndex, 0, item);
            this.stops.forEach((s, i) => s.order = i + 1);
            this.renderMarkers();
        },

        // What a rider pays for the whole route, or null while a fare can't be read. An empty fare counts as none.
        wholeFare() {
            return addAmounts(this.stops.slice(1).map(stop => stop.fare_ils));
        },

        removeStop(index) {
            const [removed] = this.stops.splice(index, 1);

            // The way past the removed stop still costs both of its segments. A fare that can't be read stays, to be corrected.
            const next = this.stops[index];
            if (index > 0 && next) {
                next.fare_ils = addAmounts([removed.fare_ils, next.fare_ils]) ?? `${removed.fare_ils} + ${next.fare_ils}`;
            }
            this.stops.forEach((s, i) => s.order = i + 1);
            this.renderMarkers();
        },

        async saveRoute() {
            if (this.stops.length < 2) {
                alert('يجب تحديد نقطتين على الأقل (نقطة بداية ونقطة وصول).');
                return;
            }

            // Moving or deleting a stop can bring two of the same together
            const repeated = this.stops.find((stop, index) => stop.name === this.stops[index - 1]?.name);
            if (repeated) {
                alert(`المحطة «${repeated.name}» مكررة مرتين متتاليتين. احذف واحدة منهما.`);
                return;
            }

            if (this.wholeFare() === null) {
                alert('اكتب أجرة كل مقطع بالأرقام، مثل 5 أو 2.5.');
                return;
            }

            this.isSubmitting = true;
            const payload = {
                id: this.isNewRoute ? null : this.routeId,
                new_route: this.isNewRoute,
                name: this.routeName.trim() || [this.stops[0].name, this.stops.at(-1).name].join(this.isTwoWay ? ' ⇄ ' : ' ← '),
                start_point: this.stops[0].name,
                first_trip_time: this.firstTripTime,
                is_two_way: this.isTwoWay,
                stops: this.stops
            };

            const { ok, problem } = await server.post('{{ route('api.driver.route.store') }}', payload);
            this.isSubmitting = false;

            if (ok) {
                savedCopies.drop(this.draftName());
                window.location.href = '{{ route('driver.dashboard') }}';
            } else {
                savedCopies.keep(this.draftName(), payload);
                alert('لم يُحفظ خط السير، ولا يراه الركاب بعد. ' + problem + ' تجد تغييراتك هنا عندما تعود.');
            }
        },

        async deleteRoute() {
            if (!this.routeId) return;
            if (!confirm('هل أنت متأكد من رغبتك في حذف هذا المسار؟')) return;

            this.isSubmitting = true;
            const address = `/api/driver/routes/${this.routeId}`;
            let answer = await server.delete(address);
            if (answer.data?.needs_confirmation) {
                answer = confirm(answer.problem) ? await server.delete(`${address}?confirmed=1`) : null;
            }
            this.isSubmitting = false;
            if (!answer) return;

            const { ok, problem } = answer;

            if (ok) {
                savedCopies.drop(this.draftName());
                alert('تم حذف المسار بنجاح.');
                window.location.href = '{{ route('driver.route') }}';
            } else {
                alert('لم يُحذف المسار. ' + problem);
            }
        },

        async makePrimary() {
            if (!this.routeId) return;

            this.isSubmitting = true;
            const { ok, problem } = await server.post(`/api/driver/routes/${this.routeId}/primary`);
            this.isSubmitting = false;

            if (ok) {
                alert('تم تعيين هذا المسار كمسار رئيسي بنجاح.');
                window.location.reload();
            } else {
                alert('لم يتغير المسار الرئيسي. ' + problem);
            }
        }
    };
}
</script>
@endpush
@endsection
