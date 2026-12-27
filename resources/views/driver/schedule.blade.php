@extends('layouts.app')

@section('title', 'جدول الأسبوع - مشوار')

@section('content')
<div class="flex flex-col" x-data="driverSchedulePage({
    routes: @js($routes),
    schedules: @js($schedules),
    mainRouteId: @js($activeRoute?->id),
    today: @js(\App\Services\GazaTime::today()->dayOfWeek)
})">
    <div class="px-4 py-3">
        <h1 class="text-xl font-extrabold">جدول الأسبوع</h1>
        <p class="text-sm text-soft">اضغط على يوم لتغيّره. يراه الركاب عندما يبحثون عن رحلة.</p>
    </div>

    @if($routes->isEmpty())
        <section class="part border-t flex flex-col gap-3">
            <p>لم تسجّل خط سير بعد. اختر محطاتك أولاً، ثم حدد أيام عملك.</p>
            <a href="{{ route('driver.route') }}" class="button">بناء خط السير الآن</a>
        </section>
    @endif

    <ul class="border-t border-edge bg-sheet">
        <template x-for="s in schedules" :key="s.day_of_week">
            <li class="border-b border-edge">
                <button type="button" @click="openDay = openDay === s.day_of_week ? null : s.day_of_week" :aria-expanded="openDay === s.day_of_week" class="w-full px-4 py-2 flex items-center gap-3 text-start">
                    <span class="w-20 shrink-0 leading-snug">
                        <b x-text="s.day_name_arabic"></b>
                        <span x-show="s.day_of_week === today" class="block text-sm font-bold text-road">اليوم</span>
                    </span>
                    <span class="flex-1 min-w-0 leading-snug">
                        <span class="font-semibold" :class="s.is_day_off && 'text-soft'" x-text="hoursText(s)"></span>
                        <span x-show="!s.is_day_off && routes.length > 1" class="block truncate text-sm text-soft" x-text="getRouteName(s.route_id)"></span>
                    </span>
                    <x-icon name="down" class="size-5 transition-transform" ::class="openDay === s.day_of_week && 'rotate-180'" />
                </button>

                <template x-if="openDay === s.day_of_week">
                    <div class="px-4 pb-4 pt-1 flex flex-col gap-3">
                        <div role="group" :aria-label="'هل تعمل يوم ' + s.day_name_arabic + '؟'" class="grid grid-cols-2 gap-2">
                            <button type="button" @click="workOn(s)" :aria-pressed="!s.is_day_off" class="choice">أعمل</button>
                            <button type="button" @click="s.is_day_off = true" :aria-pressed="s.is_day_off" class="choice">إجازة</button>
                        </div>

                        <p x-show="s.is_day_off" class="text-sm">لا يرى الركاب مركبتك في هذا اليوم إلا إذا بدأت رحلة.</p>

                        <div x-show="!s.is_day_off" class="flex flex-col gap-3">
                            <label x-show="routes.length > 1" class="flex flex-col gap-1 font-semibold">
                                خط السير
                                <select @change="s.route_id = Number($event.target.value)" class="field">
                                    <template x-for="r in routes" :key="r.id">
                                        <option :value="r.id" :selected="r.id == s.route_id" x-text="r.name"></option>
                                    </template>
                                </select>
                            </label>

                            <div class="grid grid-cols-2 gap-3">
                                <label class="flex flex-col gap-1 font-semibold">
                                    أول رحلة
                                    <select @change="s.start_time = $event.target.value" class="field">
                                        <option x-show="!s.start_time" value="" disabled :selected="!s.start_time">اختر</option>
                                        <template x-for="time in timeChoices(15, s.start_time)" :key="time">
                                            <option :value="time" :selected="time === s.start_time" x-text="time"></option>
                                        </template>
                                    </select>
                                </label>
                                <label class="flex flex-col gap-1 font-semibold">
                                    آخر رحلة
                                    <select @change="s.end_time = $event.target.value || null" class="field">
                                        <option value="" :selected="!s.end_time">غير معروفة</option>
                                        <template x-for="time in timeChoices(15, s.end_time)" :key="time">
                                            <option :value="time" :selected="time === s.end_time" x-text="time"></option>
                                        </template>
                                    </select>
                                </label>
                            </div>
                            <p x-show="!s.end_time" class="text-sm">يقرأ الركاب أن موعد آخر رحلة غير معروف. إن حددته لا نعرض مركبتك بعده.</p>
                        </div>

                        <button type="button" x-show="s.day_of_week === 6" @click="copySaturdayToAllWorkdays()" class="button-second">تطبيق مواعيد السبت على باقي أيام العمل</button>
                    </div>
                </template>
            </li>
        </template>
    </ul>

    <a href="{{ route('driver.route', ['new' => 1]) }}" class="text-button mx-4 mt-2"><x-icon name="plus" class="size-5" /> أضف خط سير جديداً</a>

    <p x-show="toastMessage" x-cloak role="status" :class="toastType === 'error' ? 'notice-warn' : 'notice'" class="mt-3 flex items-center justify-between gap-3">
        <span x-text="toastMessage"></span>
        <button type="button" @click="toastMessage = null" aria-label="إخفاء" class="icon-button"><x-icon name="close" /></button>
    </p>

    {{-- Only there while something is not saved, so it covers no day --}}
    <div x-show="isChanged()" x-cloak class="sticky bottom-16 z-30 mt-4 px-4 py-2 border-t border-edge bg-sheet">
        <button type="button" @click="saveSchedules()" :disabled="saving" class="button w-full" x-text="saving ? 'نحفظ الجدول...' : 'احفظ الجدول'"></button>
    </div>
</div>

@push('scripts')
<script nonce="{{ Vite::cspNonce() }}">
function driverSchedulePage(config) {
    return {
        routes: config.routes || [],
        schedules: config.schedules || [],
        today: config.today,
        openDay: null,
        saving: false,
        savedPlan: '',
        toastMessage: null,
        toastType: 'success',

        init() {
            // What the driver chose last is still on its way to the server
            const waiting = outbox.find('weekly_schedule');
            waiting?.body.schedules.forEach(day => Object.assign(this.schedules.find(s => s.day_of_week === day.day_of_week) ?? {}, day));

            this.schedules.filter(s => !s.is_day_off).forEach(s => this.workOn(s));
            this.savedPlan = JSON.stringify(this.plan());
        },

        // What the server keeps of each day
        plan() {
            return this.schedules.map(s => ({
                day_of_week: s.day_of_week,
                route_id: s.route_id,
                start_time: s.start_time || null,
                end_time: s.end_time || null,
                is_day_off: Boolean(s.is_day_off)
            }));
        },

        isChanged() {
            return JSON.stringify(this.plan()) !== this.savedPlan;
        },

        hoursText(s) {
            if (s.is_day_off) return 'إجازة';

            if (!s.start_time) return 'لم تحدد المواعيد';

            return s.end_time ? `من ${s.start_time} إلى ${s.end_time}` : `من ${s.start_time}`;
        },

        workOn(day) {
            day.is_day_off = false;
            day.route_id ??= config.mainRouteId;
        },

        getRouteName(routeId) {
            const r = this.routes.find(item => item.id == routeId);
            return r ? r.name : null;
        },

        copySaturdayToAllWorkdays() {
            const sat = this.schedules.find(s => s.day_of_week === 6);
            if (!sat) return;

            this.schedules.forEach(s => {
                // Sunday through Thursday (0, 1, 2, 3, 4)
                if ([0, 1, 2, 3, 4].includes(s.day_of_week)) {
                    s.route_id = sat.route_id;
                    s.start_time = sat.start_time;
                    s.end_time = sat.end_time;
                    s.is_day_off = sat.is_day_off;
                }
            });

            this.showToast('صارت أيام الأحد إلى الخميس مثل السبت. احفظ الجدول ليراه الركاب.');
        },

        showToast(msg, type = 'success') {
            this.toastMessage = msg;
            this.toastType = type;
            setTimeout(() => {
                if (this.toastMessage === msg) {
                    this.toastMessage = null;
                }
            }, 5000);
        },

        async saveSchedules() {
            const plan = this.plan();
            this.saving = true;
            const { ok, isRefused, isDeclined, problem } = await outbox.addOrAsk({
                id: 'weekly_schedule',
                label: 'جدول مواعيد الأسبوع',
                url: '{{ route('api.driver.schedules.store') }}',
                body: {
                    schedules: plan
                },
                whenRefused: { text: 'عدّل الجدول', url: '{{ route('driver.schedule') }}' }
            });
            this.saving = false;
            if (!isRefused) {
                this.savedPlan = JSON.stringify(plan);
            }

            if (ok) {
                this.showToast('حُفظ الجدول، ويراه الركاب الآن.');
            } else if (isRefused) {
                this.showToast(isDeclined ? 'لم يُحفظ الجدول. عدّله ثم احفظه من جديد.' : problem, 'error');
            } else {
                this.showToast('الجدول محفوظ على هاتفك فقط، ولا يراه الركاب بعد. سنرسله عند عودة الإنترنت.', 'error');
            }
        }
    };
}
</script>
@endpush
@endsection
