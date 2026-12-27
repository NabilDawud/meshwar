@extends('layouts.app')

@section('title', ($route ? 'خط السير والمحطات' : 'خط سير جديد').' - مشوار')

@php
    $allRoutes ??= collect();
    $primaryRoute = $allRoutes->firstWhere('is_active', true) ?? $allRoutes->first();
    $isNew = request()->has('new') || ! $route;
@endphp

@section('content')
<div class="flex flex-col" x-data="routeBuilder({
    existingRoute: @js($route),
    existingStops: @js($route->stops ?? [])
})">
    @include('layouts.unsaved-draft')

    <h1 class="px-4 pt-3 pb-2 text-xl font-extrabold">{{ $isNew ? 'خط سير جديد' : 'خط السير والمحطات' }}</h1>

    @if($allRoutes->isNotEmpty())
        <nav aria-label="خطوطك" class="px-4 pb-3 flex flex-col gap-2">
            @foreach($allRoutes as $r)
                <a href="{{ route('driver.route', ['route_id' => $r->id]) }}" @if(! $isNew && $route->id === $r->id) aria-current="page" @endif class="choice justify-between text-start aria-[current=page]:border-ink aria-[current=page]:bg-ink aria-[current=page]:text-ground">
                    <span>{{ $r->name }}</span>
                    @if($primaryRoute->id === $r->id)
                        <span class="shrink-0 text-sm">الرئيسي</span>
                    @endif
                </a>
            @endforeach
            <a href="{{ route('driver.route', ['new' => 1]) }}" @if($isNew) aria-current="page" @endif class="choice aria-[current=page]:border-ink aria-[current=page]:bg-ink aria-[current=page]:text-ground"><x-icon name="plus" class="size-5" /> خط جديد</a>
        </nav>
    @endif

    @include('driver.closed-stops-notice')

    <section aria-labelledby="stops-title" class="part border-t flex flex-col gap-3">
        <div>
            <h2 id="stops-title" class="text-lg font-extrabold">المحطات والأجرة</h2>
            <p class="text-sm text-soft">رتّب المحطات كما تمر بها، من أول محطة إلى آخر محطة، ولا تكررها لطريق العودة. اكتب عند كل محطة أجرة المقطع من المحطة السابقة إليها فقط.</p>
        </div>

        <p x-show="stops.length === 0" class="font-semibold">لم تختر أي محطة بعد. تحتاج إلى محطتين على الأقل.</p>

        <ol x-show="stops.length > 0" class="border-t border-edge">
            <template x-for="(stop, index) in stops" :key="index">
                <li class="py-2 border-b border-edge flex flex-col gap-1">
                    <p class="flex items-center gap-2 font-bold"><span class="w-6 shrink-0 text-soft" x-text="index + 1"></span> <span x-text="stopLabel(stop)"></span></p>
                    <div class="flex items-center justify-between gap-2">
                        <p x-show="index === 0" class="text-sm text-soft">أول محطة</p>
                        <label x-show="index > 0" class="flex items-center gap-2 text-sm text-soft">
                            الأجرة إليها
                            <input type="text" inputmode="decimal" autocomplete="off" x-model="stop.fare_ils" :aria-label="'أجرة المقطع من المحطة السابقة إلى ' + stop.name" placeholder="0" class="field w-16 px-1 text-center font-bold">
                            ₪
                        </label>
                        <div class="flex">
                            <button type="button" @click="moveStop(index, -1)" :disabled="index === 0" :aria-label="'قدّم ' + stop.name" class="icon-button"><x-icon name="down" class="rotate-180" /></button>
                            <button type="button" @click="moveStop(index, 1)" :disabled="index === stops.length - 1" :aria-label="'أخّر ' + stop.name" class="icon-button"><x-icon name="down" /></button>
                            <button type="button" @click="removeStop(index)" :aria-label="'احذف ' + stop.name" class="icon-button text-warn"><x-icon name="close" /></button>
                        </div>
                    </div>
                </li>
            </template>
        </ol>

        <div class="flex flex-col gap-1">
            <label for="new-stop" class="font-bold">أضف محطة</label>
            <div class="flex gap-2">
                <select id="new-stop" x-model="selectedLandmarkId" @change="stopProblem = null" class="field flex-1">
                    <option value="">اختر محطة</option>
                    @include('rides.stop-options', ['value' => 'id'])
                </select>
                <button type="button" @click="addSelectedLandmark" :disabled="!selectedLandmarkId" class="button-second shrink-0">أضفها</button>
            </div>
            <p x-show="stopProblem" x-cloak x-text="stopProblem" role="alert" class="font-bold text-warn"></p>
        </div>

        <p x-show="stops.length > 1" class="flex items-center justify-between gap-3 font-bold">
            <span>أجرة الخط كاملاً، من أول محطة إلى آخرها:</span>
            <span class="shrink-0 text-lg" x-text="wholeFare() === null ? 'اكتب الأجرة بالأرقام' : wholeFare() + ' ₪'"></span>
        </p>

        @include('rides.near-danger-note')
    </section>

    <section aria-label="خطك على الخريطة" class="relative h-64 border-b border-edge">
        <div id="gaza-map" class="w-full h-full"></div>
        <p x-show="mapFailed" x-cloak role="status" class="absolute inset-0 flex items-center justify-center p-6 text-center">لم نتمكن من تحميل الخريطة. باقي الصفحة يعمل بدونها.</p>
    </section>

    <section aria-label="تفاصيل الخط" class="part flex flex-col gap-4">
        <div class="flex flex-col gap-1">
            <label for="routeName" class="font-bold">اسم خط السير</label>
            <input type="text" id="routeName" x-model="routeName" placeholder="مثال: خان يونس ⇄ غزة (شارع الرشيد)" aria-describedby="route-name-note" class="field">
            <p id="route-name-note" class="text-sm text-soft">إن تركته فارغاً نكتب أول محطة وآخر محطة.</p>
        </div>

        <label class="flex flex-col gap-1 font-bold">
            أول رحلة في اليوم
            <select @change="firstTripTime = $event.target.value" class="field">
                <template x-for="time in timeChoices(15, firstTripTime)" :key="time">
                    <option :value="time" :selected="time === firstTripTime" x-text="time"></option>
                </template>
            </select>
        </label>

        <div role="group" aria-labelledby="way-back-title" class="flex flex-col gap-1">
            <h2 id="way-back-title" class="font-bold">هل تعود من الطريق نفسها؟</h2>
            <div class="grid grid-cols-2 gap-2">
                <button type="button" @click="isTwoWay = true" :aria-pressed="isTwoWay" class="choice">نعم، ذهاب وإياب</button>
                <button type="button" @click="isTwoWay = false" :aria-pressed="!isTwoWay" class="choice">لا، اتجاه واحد فقط</button>
            </div>
        </div>
    </section>

    <div class="p-4 flex flex-col gap-2.5">
        <button type="button" @click="saveRoute" :disabled="stops.length < 2 || isSubmitting" class="button" x-text="isSubmitting ? 'نحفظ الخط...' : 'احفظ خط السير'">احفظ خط السير</button>

        @if($allRoutes->count() > 1 && ! $isNew)
            @if($route->id !== $primaryRoute->id)
                <button type="button" @click="makePrimary" :disabled="isSubmitting" class="button-second">اجعله الخط الرئيسي</button>
            @endif
            <button type="button" @click="deleteRoute" :disabled="isSubmitting" class="button-stop">احذف هذا الخط</button>
        @endif
    </div>
</div>

@push('scripts')
<script nonce="{{ Vite::cspNonce() }}">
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
                el.className = 'before:absolute before:-inset-2 w-7 h-7 rounded-full bg-road text-on-road font-bold text-sm flex items-center justify-center border border-white';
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
