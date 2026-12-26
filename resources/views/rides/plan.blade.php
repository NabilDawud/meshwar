@extends('layouts.app')

@push('scripts')
<script src="/js/offline-planner.js"></script>
@endpush

@section('content')
<div class="flex-1 flex flex-col gap-4 p-4" x-data="tripPlannerView()">
    <!-- Header -->
    <div class="flex items-center justify-between pb-2 border-b border-slate-200 dark:border-slate-700">
        <div>
            <h1 class="text-base font-black text-slate-800 dark:text-slate-100 flex items-center gap-1.5">
                <span>🧭</span>
                <span>مخطط الرحلات والتبديل (غزة)</span>
            </h1>
            <p class="text-[11px] text-slate-400">مسار مباشر أو بتبديل واحد، مع الأجرة وساعات عمل المركبة. يعمل بدون إنترنت.</p>
        </div>
        <a href="{{ route('home') }}" class="text-xs font-bold text-teal-600 dark:text-teal-400">
            الخريطة الحية ←
        </a>
    </div>

    <!-- Search / Plan Form. An answer to another question disappears as soon as the question changes. -->
    <div @change="planResult = null" class="p-4 rounded-3xl bg-white dark:bg-slate-800 border-2 border-slate-200 dark:border-slate-700 shadow-sm flex flex-col gap-3">
        <!-- Origin -->
        <div class="flex flex-col gap-1">
            <label class="text-xs font-bold text-slate-700 dark:text-slate-200 flex items-center gap-1">
                <span>🟢</span>
                <span>نقطة الانطلاق (من):</span>
            </label>
            <select 
                x-model="from" 
                class="h-11 px-3 rounded-2xl border-2 border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:border-teal-500"
            >
                <option value="">-- اختر نقطة البداية --</option>
                <template x-for="item in landmarks" :key="item.id">
                    <option :value="item.name_ar" x-text="stopLabel(item) + ' (' + item.municipality + ')'"></option>
                </template>
            </select>
        </div>

        <!-- Destination -->
        <div class="flex flex-col gap-1">
            <label class="text-xs font-bold text-slate-700 dark:text-slate-200 flex items-center gap-1">
                <span>🏁</span>
                <span>وجهة الوصول (إلى):</span>
            </label>
            <select 
                x-model="to" 
                class="h-11 px-3 rounded-2xl border-2 border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:border-teal-500"
            >
                <option value="">-- اختر وجهة الوصول --</option>
                <template x-for="item in landmarks" :key="item.id">
                    <option :value="item.name_ar" x-text="stopLabel(item) + ' (' + item.municipality + ')'"></option>
                </template>
            </select>
        </div>

        <!-- Day and time -->
        <div class="grid grid-cols-2 gap-3">
            <div class="flex flex-col gap-1 min-w-0">
                <label for="plan-day" class="text-xs font-bold text-slate-700 dark:text-slate-200">يوم السفر:</label>
                <input 
                    id="plan-day" 
                    type="date" 
                    x-model="day" 
                    :min="today" 
                    :max="lastDay" 
                    class="h-11 w-full min-w-0 px-3 rounded-2xl border-2 border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-base text-slate-800 dark:text-slate-100 focus:outline-none focus:border-teal-500"
                >
            </div>
            <div class="flex flex-col gap-1 min-w-0">
                <label for="plan-time" class="text-xs font-bold text-slate-700 dark:text-slate-200">الوقت (اختياري):</label>
                <input 
                    id="plan-time" 
                    type="time" 
                    x-model="time" 
                    class="h-11 w-full min-w-0 px-3 rounded-2xl border-2 border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-base text-slate-800 dark:text-slate-100 focus:outline-none focus:border-teal-500"
                >
            </div>
        </div>

        @include('rides.near-danger-note')

        <!-- Plan Button -->
        <button 
            type="button" 
            @click="planTrip" 
            :disabled="!from || !to || !day || isPlanning"
            class="mt-1 h-12 bg-teal-600 hover:bg-teal-700 active:scale-[0.98] disabled:opacity-40 text-white font-bold rounded-2xl text-xs sm:text-sm transition shadow-sm flex items-center justify-center gap-2"
        >
            <span x-show="!isPlanning">تخطيط المسار وعرض الخيارات</span>
            <span x-show="isPlanning">جاري البحث في شبكة الخطوط...</span>
        </button>
    </div>

    @include('layouts.load-problem', ['title' => 'لم نتمكن من البحث.', 'reload' => 'retry()'])

    <!-- AI Advice Box (When available) -->
    <div x-show="planResult && planResult.ai_advice && planResult.ai_advice.tip" class="p-3.5 rounded-2xl bg-teal-50 dark:bg-teal-950/60 border border-teal-200 dark:border-teal-800 text-xs text-teal-800 dark:text-teal-200 flex items-start gap-2.5">
        <span class="text-lg">💡</span>
        <div class="flex-1 leading-relaxed">
            <span class="font-bold">نصيحة مسار مشوار:</span>
            <span x-text="planResult?.ai_advice?.tip"></span>
        </div>
    </div>

    <!-- Results Container -->
    <div x-show="planResult">
        <p 
            x-show="planResult?.offline" 
            x-text="'بدون إنترنت: هذه النتيجة من خطوط حفظها هاتفك يوم ' + planResult?.saved_on + '. قد تكون تغيرت بعده.'"
            class="mb-3 text-xs leading-relaxed text-slate-600 dark:text-slate-300"
        ></p>

        <!-- Found Itineraries -->
        <div x-show="planResult && planResult.found && planResult.itineraries.length > 0" class="flex flex-col gap-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-slate-700 dark:text-slate-300">
                    الخيارات المتاحة للرحلة (<span x-text="planResult?.itineraries?.length"></span>):
                </span>
            </div>

            <template x-for="(itin, idx) in planResult?.itineraries" :key="itin.id || idx">
                <div class="p-4 rounded-3xl bg-white dark:bg-slate-800 border-2 border-slate-200 dark:border-slate-700 shadow-sm flex flex-col gap-3">
                    <!-- Itinerary Header -->
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <!-- Direct vs Transfer Badge -->
                        <span 
                            class="text-xs font-bold px-2.5 py-1 rounded-full flex items-center gap-1"
                            :class="itin.transfers === 0 ? 'bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'"
                        >
                            <span x-text="itin.transfers === 0 ? '🟢 رحلة مباشرة' : '🔄 رحلة بمركبتين (تبديل واحد)'"></span>
                        </span>

                        <!-- Total Fare -->
                        <div class="flex items-center gap-1 whitespace-nowrap font-black text-sm text-teal-600 dark:text-teal-400">
                            <span>إجمالي الأجرة:</span>
                            <span class="text-base" x-text="fareText(itin.total_fare_ils)"></span>
                        </div>
                    </div>

                    <!-- Stops near a danger area on the way -->
                    <p 
                        x-show="stopsNearDanger(itin).length > 0" 
                        x-text="'⚠️ يمر هذا المسار قرب منطقة خطرة عند: ' + stopsNearDanger(itin).join('، ')"
                        class="text-xs leading-relaxed text-amber-800 dark:text-amber-200"
                    ></p>

                    <!-- Direct Trip Details -->
                    <div x-show="itin.transfers === 0" class="flex flex-col gap-2 p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs">
                        <p class="font-bold text-slate-800 dark:text-slate-100" x-text="itin.route_name"></p>
                        <p class="text-slate-600 dark:text-slate-300 leading-relaxed" x-text="hoursText(itin)"></p>
                        <div class="flex items-center gap-2 text-slate-600 dark:text-slate-400">
                            <span>🚗 المركبة: <span class="font-bold" x-text="itin.vehicle?.type_arabic"></span></span>
                            <span>•</span>
                            <span>السائق: <span class="font-bold" x-text="itin.vehicle?.driver_name"></span></span>
                        </div>
                    </div>

                    <!-- Transfer Trip Details (2 Vehicles) -->
                    <div x-show="itin.transfers === 1" class="flex flex-col gap-2.5">
                        <!-- Transfer Junction Banner -->
                        <div class="p-2.5 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-xs flex items-center justify-between">
                            <div class="flex items-center gap-1.5 text-amber-900 dark:text-amber-200">
                                <span>🔄</span>
                                <span>محطة التبديل: <strong x-text="itin.transfer_junction"></strong></span>
                            </div>
                            <span class="font-bold text-[11px] text-amber-700 dark:text-amber-300" x-text="itin.transfer_wait_arabic"></span>
                        </div>

                        <!-- Leg 1 -->
                        <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs flex flex-col gap-1">
                            <div class="flex items-center justify-between font-bold text-slate-800 dark:text-slate-100">
                                <span>1️⃣ المرحلة الأولى: <span x-text="itin.leg_1?.from + ' ← ' + itin.leg_1?.to"></span></span>
                                <span class="shrink-0 whitespace-nowrap text-teal-600 dark:text-teal-400 font-bold" x-text="fareText(itin.leg_1?.fare_ils)"></span>
                            </div>
                            <span class="text-slate-500 text-[11px]" x-text="'عبر: ' + itin.leg_1?.route_name + ' (' + itin.leg_1?.vehicle?.type_arabic + ')'"></span>
                            <p class="text-slate-600 dark:text-slate-300 leading-relaxed" x-text="hoursText(itin.leg_1)"></p>
                        </div>

                        <!-- Leg 2 -->
                        <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs flex flex-col gap-1">
                            <div class="flex items-center justify-between font-bold text-slate-800 dark:text-slate-100">
                                <span>2️⃣ المرحلة الثانية: <span x-text="itin.leg_2?.from + ' ← ' + itin.leg_2?.to"></span></span>
                                <span class="shrink-0 whitespace-nowrap text-teal-600 dark:text-teal-400 font-bold" x-text="fareText(itin.leg_2?.fare_ils)"></span>
                            </div>
                            <span class="text-slate-500 text-[11px]" x-text="'عبر: ' + itin.leg_2?.route_name + ' (' + itin.leg_2?.vehicle?.type_arabic + ')'"></span>
                            <p class="text-slate-600 dark:text-slate-300 leading-relaxed" x-text="hoursText(itin.leg_2)"></p>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <!-- No Route Found State -->
        <div x-show="planResult && !planResult.found" class="p-8 rounded-3xl border-2 border-dashed border-rose-200 dark:border-rose-900 bg-rose-50/50 dark:bg-rose-950/20 text-center flex flex-col items-center gap-2 text-xs">
            <span class="text-3xl">🚫</span>
            <span class="font-bold text-rose-800 dark:text-rose-300">لا يوجد مسار متاح</span>
            <p class="text-rose-600 dark:text-rose-400 text-[11px] leading-relaxed max-w-xs" x-text="planResult?.message"></p>
        </div>

        <!-- Demo cars, apart from the answer above -->
        <section x-show="planResult?.demo_trips?.length > 0" aria-labelledby="demo-trips-title" class="mt-4 flex flex-col gap-3 text-sm leading-relaxed text-slate-700 dark:text-slate-200">
            <div class="p-4 rounded-2xl bg-slate-600 text-white flex flex-col gap-1">
                <h2 id="demo-trips-title" class="font-black">سيارات تجريبية على هذا الخط</h2>
                <p>هذه السيارات للتجربة فقط. ليس لها سائق، ولن تأتي أي سيارة منها.</p>
            </div>
            <template x-for="trip in planResult?.demo_trips ?? []" :key="trip.id">
                <article class="p-4 rounded-2xl bg-slate-100 dark:bg-slate-800 border-2 border-dashed border-slate-400 dark:border-slate-500 flex flex-col gap-2">
                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-0.5 rounded-full bg-slate-600 text-white text-xs font-bold" x-text="trip.label"></span>
                        <span class="font-black" x-text="trip.vehicle_type_arabic"></span>
                    </div>
                    <p class="font-bold" x-text="'من ' + trip.from_stop + ' إلى ' + trip.to_stop"></p>
                    <p>أجرة للتجربة: <span class="font-bold" x-text="trip.fare_ils + ' ₪'"></span></p>
                </article>
            </template>
        </section>
    </div>
</div>

@push('scripts')
<script>
function tripPlannerView() {
    // A saved copy can be older than today, so it asks the phone. Both count days in the same time zone.
    const [today, lastDay] = @js($isSavedCopy ? null : array_map(fn (int $days): string => \App\Services\GazaTime::today()->addDays($days)->toDateString(), [0, \App\Models\Booking::MAX_DAYS_AHEAD]))
        ?? [0, @js(\App\Models\Booking::MAX_DAYS_AHEAD)].map(days => gazaDay(days));

    return {
        today,
        lastDay,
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

            return `أول رحلة: ${trip.departure_time}، آخر رحلة: ${trip.last_trip_time ?? 'غير معروفة'}`;
        },

        stopsNearDanger(trip) {
            const stops = [...(trip.stops ?? []), ...(trip.leg_1?.stops ?? []), ...(trip.leg_2?.stops ?? [])];
            return [...new Set(stops.filter(stop => stop.status === 'warning').map(stop => stop.name))];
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
