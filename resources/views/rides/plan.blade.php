@extends('layouts.app')

@section('title', 'مخطط الرحلات - مشوار')

@push('scripts')
<script src="/js/offline-planner.js"></script>
@endpush

@section('content')
<div class="flex flex-col" x-data="tripPlannerView()">
    <div class="px-4 py-3">
        <h1 class="text-xl font-extrabold">مخطط الرحلات</h1>
        <p class="text-sm text-soft">نجد لك مركبة واحدة أو مركبتين توصلانك. يعمل بدون إنترنت أيضاً.</p>
    </div>

    {{-- An answer to another question disappears as soon as the question changes --}}
    <section aria-label="رحلتك" class="part border-t pt-0.5 flex flex-col gap-3">
        @include('rides.trip-ends', ['from' => 'from', 'to' => 'to', 'empty' => 'اختر محطة', 'changed' => 'planResult = null'])
        @include('rides.day-choice', ['today' => 'today', 'day' => 'day', 'choose' => 'chooseDay', 'time' => 'time', 'changed' => 'planResult = null'])
        <button type="button" @click="planTrip()" :disabled="!from || !to || !day || isPlanning" class="button" x-text="isPlanning ? 'نبحث في الخطوط...' : 'ابحث عن طريق'">ابحث عن طريق</button>
    </section>

    @include('layouts.load-problem', ['title' => 'لم نتمكن من البحث.', 'reload' => 'retry()'])

    <div x-show="planResult" x-cloak>
        <p x-show="planResult?.offline" class="notice" x-text="'بدون إنترنت: هذه النتيجة من خطوط حفظها هاتفك يوم ' + planResult?.saved_on + '. قد تكون تغيرت بعده.'"></p>
        <p x-show="planResult?.ai_advice?.tip" class="notice"><b>نصيحة:</b> <span x-text="planResult?.ai_advice?.tip"></span></p>

        <section x-show="planResult?.found && planResult.itineraries.length > 0" aria-labelledby="ways-title">
            <h2 id="ways-title" class="px-4 pt-3 pb-1 text-lg font-extrabold">طرق توصلك</h2>
            <template x-for="(itin, idx) in planResult?.itineraries" :key="itin.id || idx">
                <article class="part border-t -mt-px flex flex-col gap-4">
                    <p class="flex items-baseline justify-between gap-3">
                        <b x-text="itin.transfers === 0 ? 'مركبة واحدة' : 'مركبتان، تبدّل في ' + itin.transfer_junction"></b>
                        <b class="shrink-0" :class="itin.total_fare_ils > 0 && 'text-xl font-extrabold'" x-text="fareText(itin.total_fare_ils)"></b>
                    </p>
                    <template x-if="dangerOnTheWay(itin)">
                        <p class="notice-warn flex items-start gap-2 font-bold"><x-icon name="warn" /> <span x-text="dangerOnTheWay(itin)"></span></p>
                    </template>
                    <template x-if="itin.transfers === 0">
                        <div class="flex flex-col gap-1">
                                <p class="font-bold" x-text="itin.route_name"></p>
                                <p class="text-sm text-soft">
                                    <span x-text="[itin?.vehicle?.type_arabic, itin?.vehicle?.driver_name].filter(Boolean).join(' ')"></span>
                                    <span class="block" x-text="hoursText(itin)"></span>
                                </p>
                                @include('rides.line', ['line' => 'routeLine({ stops: itin?.stops ?? [] })'])
                            </div>
                    </template>
                    <template x-if="itin.transfers === 1">
                        <div class="flex flex-col gap-4">
                            <div class="flex flex-col gap-1">
                                    <p class="font-bold" x-text="'1. ' + itin.leg_1?.route_name + '، ' + fareText(itin.leg_1?.fare_ils)"></p>
                                    <p class="text-sm text-soft">
                                        <span x-text="[itin.leg_1?.vehicle?.type_arabic, itin.leg_1?.vehicle?.driver_name].filter(Boolean).join(' ')"></span>
                                        <span class="block" x-text="hoursText(itin.leg_1)"></span>
                                    </p>
                                    @include('rides.line', ['line' => 'routeLine({ stops: itin.leg_1?.stops ?? [] })'])
                                </div>
                            <p class="notice bg-ground"><b x-text="'بدّل المركبة في ' + itin.transfer_junction"></b> <span x-text="itin.transfer_wait_arabic"></span></p>
                            <div class="flex flex-col gap-1">
                                    <p class="font-bold" x-text="'2. ' + itin.leg_2?.route_name + '، ' + fareText(itin.leg_2?.fare_ils)"></p>
                                    <p class="text-sm text-soft">
                                        <span x-text="[itin.leg_2?.vehicle?.type_arabic, itin.leg_2?.vehicle?.driver_name].filter(Boolean).join(' ')"></span>
                                        <span class="block" x-text="hoursText(itin.leg_2)"></span>
                                    </p>
                                    @include('rides.line', ['line' => 'routeLine({ stops: itin.leg_2?.stops ?? [] })'])
                                </div>
                        </div>
                    </template>
                </article>
            </template>
        </section>

        <p x-show="planResult && !planResult.found" class="part"><b class="block">لا يوجد مسار متاح</b> <span x-text="planResult?.message"></span></p>

        <section x-show="planResult?.demo_trips?.length > 0" aria-labelledby="demo-trips-title" class="mt-4 flex flex-col gap-3">
            <div class="px-4 py-3 bg-soft text-ground">
                <h2 id="demo-trips-title" class="font-extrabold">سيارات تجريبية على هذا الخط</h2>
                <p>هذه السيارات للتجربة فقط. ليس لها سائق، ولن تأتي أي سيارة منها.</p>
            </div>
            <template x-for="trip in planResult?.demo_trips ?? []" :key="trip.id">
                <article class="demo mx-4 flex flex-col gap-2">
                    <p class="flex items-center gap-2"><span class="demo-label" x-text="trip.label"></span> <b x-text="trip.vehicle_type_arabic"></b></p>
                    <p class="font-semibold" x-text="'من ' + trip.from_stop + ' إلى ' + trip.to_stop"></p>
                    <p>أجرة للتجربة: <b x-text="trip.fare_ils + ' ₪'"></b></p>
                </article>
            </template>
        </section>
    </div>

    <div class="px-4 pt-3">
        @include('rides.near-danger-note')
    </div>
</div>

@push('scripts')
<script nonce="{{ Vite::cspNonce() }}">
function tripPlannerView() {
    // A saved copy can be older than today, so it asks the phone. Both count days in the same time zone.
    const today = @js($isSavedCopy ? null : \App\Services\GazaTime::today()->toDateString()) ?? gazaDay();

    return {
        today,
        day: today,
        time: '',
        landmarks: [],
        from: '',
        to: '',
        isPlanning: false,
        planResult: null,
        loadProblem: null,
        savedAt: null,

        async init() {
            await phoneStorage.olderStopsGone;
            const { ok, data, problem } = await server.get('{{ route('api.gazetteer') }}');
            this.loadProblem = problem;
            if (ok) {
                this.landmarks = data.landmarks;
            }
        },

        retry() {
            return this.landmarks.length === 0 ? this.init() : this.planTrip();
        },

        hoursText(trip) {
            if (!trip) return '';

            return `أول رحلة ${trip.departure_time}، وآخر رحلة ${trip.last_trip_time ?? 'غير معروفة'}`;
        },

        chooseDay(date) {
            this.day = date;
            this.planResult = null;
        },

        async planTrip() {
            if (!this.from || !this.to || !this.day) return;
            this.isPlanning = true;
            this.planResult = null;
            this.loadProblem = null;

            const url = `{{ route('api.rides.plan') }}?${new URLSearchParams({ from: this.from, to: this.to, date: this.day, time: this.time })}`;
            const { ok, isRefused, data, problem } = await server.get(url);

            // The phone can search in the routes it saved last time
            this.planResult = ok ? data : (isRefused ? null : window.offlinePlanner?.plan(this.from, this.to, this.day, this.time) ?? null);
            this.loadProblem = this.planResult ? null : problem;
            this.isPlanning = false;
        }
    };
}
</script>
@endpush
@endsection
