@extends('layouts.app')

@section('title', 'لوحة السائق - مشوار')

@section('content')
@php
    $isDayOff = (bool) ($todaySchedule['is_day_off'] ?? false);
    [$first, $last] = [$todaySchedule['start_time'] ?? null ?: $route?->first_trip_time, $todaySchedule['end_time'] ?? null];
    $hours = "أول رحلة {$currentDayName} الساعة {$first}، ".($last ? "وآخر رحلة الساعة {$last}" : 'ولم تكتب موعد آخر رحلة');
    $today = $isDayOff ? "{$currentDayName} إجازة في جدولك. لا يراك الركاب إلا إذا بدأت رحلة." : $hours;
@endphp
<div class="flex flex-col" x-data="driverDashboard({
    status: @js($route->status ?? 'on_route'),
    statusArabic: @js($route->status_arabic ?? 'عامل على الخط المعتاد'),
    routeId: @js($route?->id),
    today: @js($today)
})">
    @include('driver.closed-stops-notice')

    <div role="status" class="flex flex-col">
        <p x-show="dashboardToast" x-cloak class="notice flex items-center justify-between gap-3">
            <span x-text="dashboardToast"></span>
            <button type="button" @click="dashboardToast = null" aria-label="إخفاء" class="icon-button"><x-icon name="close" /></button>
        </p>
        <p x-show="gpsWarning" x-cloak class="notice-warn flex items-center justify-between gap-3">
            <span x-text="gpsWarning"></span>
            <button type="button" @click="gpsWarning = null" aria-label="إخفاء" class="icon-button"><x-icon name="close" /></button>
        </p>
        <p x-show="isEndWaiting" x-cloak class="notice">
            توقف هاتفك عن إرسال الموقع، لكن آخر موقع لك ما زال ظاهراً للركاب. سننهي الرحلة تلقائياً عند عودة الإنترنت.
        </p>
    </div>

    @if($route && $vehicle)
        @if($vehicle->status !== 'active')
            <p class="notice-warn">
                مركبتك تحت الصيانة، فلا يراها الركاب.
                <a href="{{ route('driver.vehicle') }}" class="text-button">غيّر حالتها</a>
            </p>
        @endif

        @include('driver.trip')
    @else
        <section class="part flex flex-col gap-4">
            <h1 class="text-xl font-extrabold">أهلاً بك، {{ Auth::user()->name }}</h1>
            <p>بقيت خطوة قبل أن يراك الركاب ويحجزوا معك:</p>
            @unless($vehicle)
                <a href="{{ route('driver.vehicle') }}" class="button"><x-icon name="van" /> سجّل مركبتك</a>
            @endunless
            @unless($route)
                <a href="{{ route('driver.route') }}" class="{{ $vehicle ? 'button' : 'button-second' }}"><x-icon name="route" /> اختر خط سيرك ومحطاتك</a>
            @endunless
        </section>
    @endif
</div>

@push('scripts')
<script src="/js/gaza-geo-sync.js"></script>
<script nonce="{{ Vite::cspNonce() }}">
const STATUS_MAP = {
    on_route: 'عامل على الخط المعتاد',
    temporary_route: 'مسار مؤقت',
    off_route: 'خارج الخط مؤقتاً',
    skip_work: 'إجازة اليوم'
};

const DIRECTION_MAP = {
    outbound: 'رحلة الذهاب',
    return: 'رحلة العودة'
};

function driverDashboard(initialData) {
    // What the driver chose last may still be on its way to the server, so this page can be behind
    const waiting = (id) => {
        const item = outbox.find(id);

        return item && !item.isRefused ? item.body : null;
    };
    const waitingStatus = waiting('route_status')?.status;
    const waitingDirection = waiting('route_direction')?.direction;
    const isChangeWaiting = () => ['route_status', 'route_direction', 'route_two_way'].some(waiting);

    return {
        status: waitingStatus ?? initialData.status,
        statusArabic: STATUS_MAP[waitingStatus] ?? initialData.statusArabic,
        syncState: isChangeWaiting() ? 'offline_saved' : 'idle', // 'idle' | 'syncing' | 'synced' | 'offline_saved'
        dashboardToast: null,
        activeDirection: waitingDirection ?? '{{ $route->active_direction ?? 'outbound' }}',
        activeDirectionArabic: DIRECTION_MAP[waitingDirection] ?? '{{ $route->active_direction_arabic ?? 'رحلة الذهاب' }}',
        isTwoWay: waiting('route_two_way')?.is_two_way ?? {{ ($route->is_two_way ?? true) ? 'true' : 'false' }},
        isTripActive: @js((bool) $route?->hasLivePosition()) && !waiting('trip_end'),
        isEndWaiting: Boolean(waiting('trip_end')),
        sending: 'waiting', // 'waiting' | 'sent' | 'failed'
        lastLandmark: @js($route?->last_landmark),
        lastSentAt: @js($route?->last_position_at?->toISOString()),
        isBroadcasting: false,
        gpsWarning: null,
        lastSentPoint: null,

        // Alpine calls this once when the page opens, so a live trip goes on after a reload
        init() {
            this.keepSending();
            setInterval(() => this.keepSending(), 15000);

            outbox.addEventListener('sent', ({ detail: { item } }) => {
                if (this.syncState === 'offline_saved' && !isChangeWaiting()) {
                    this.showSynced();
                }
                if (item.id !== 'trip_end') return;

                this.isEndWaiting = false;
                if (this.isTripActive) {
                    this.updatePositionNow();
                } else {
                    this.lastLandmark = null;
                    this.lastSentAt = null;
                }
            });

            // The driver can also delete the waiting end of the trip
            outbox.addEventListener('change', () => {
                this.isEndWaiting = this.isEndWaiting && Boolean(waiting('trip_end'));
            });

            // Listen to browser network changes for low-bandwidth / offline environments (Gaza)
            window.addEventListener('online', () => this.keepSending());
        },

        showToast(msg) {
            this.dashboardToast = msg;
            setTimeout(() => {
                if (this.dashboardToast === msg) {
                    this.dashboardToast = null;
                }
            }, 4500);
        },

        showSynced() {
            this.syncState = 'synced';
            setTimeout(() => {
                if (this.syncState === 'synced') this.syncState = 'idle';
            }, 2500);
        },

        // The page shows the change at once. It waits on the phone until the server has it, and is undone when the server says no.
        async saveChange(change, undo) {
            this.syncState = 'syncing';
            const { ok, isRefused, isDeclined, data, problem } = await outbox.addOrAsk(change);

            if (ok) {
                this.showSynced();
            } else if (isRefused) {
                undo();
                this.syncState = 'idle';
                this.showToast(isDeclined ? 'لم يتغير شيء، وحجوزات الركاب كما هي.' : 'لم يُحفظ التغيير. ' + problem);
            } else {
                this.syncState = 'offline_saved';
                this.showToast('لم يصل هذا التغيير للركاب بعد. سنرسله تلقائياً عند عودة الإنترنت.');
            }

            return ok ? data : null;
        },

        // Pressing the chosen one again means that the driver is back on the usual route
        async updateStatus(pressed) {
            const newStatus = this.status === pressed ? 'on_route' : pressed;

            const [status, statusArabic] = [this.status, this.statusArabic];
            this.status = newStatus;
            this.statusArabic = STATUS_MAP[newStatus] || newStatus;

            await this.saveChange({
                id: 'route_status',
                label: 'حالة التشغيل',
                details: this.statusArabic,
                url: '{{ route('api.driver.route.status') }}',
                body: { status: newStatus },
                whenRefused: { text: 'اختر الحالة من جديد', url: '{{ route('driver.dashboard') }}' }
            }, () => Object.assign(this, { status, statusArabic }));
        },

        async updateDirection(newDirection) {
            if (this.activeDirection === newDirection) return;

            const [activeDirection, activeDirectionArabic] = [this.activeDirection, this.activeDirectionArabic];
            this.activeDirection = newDirection;
            this.activeDirectionArabic = DIRECTION_MAP[newDirection] || newDirection;

            await this.saveChange({
                id: 'route_direction',
                label: 'اتجاه الرحلة',
                details: this.activeDirectionArabic,
                url: '{{ route('api.driver.route.direction') }}',
                body: { direction: newDirection }
            }, () => Object.assign(this, { activeDirection, activeDirectionArabic }));
        },

        async toggleTwoWay() {
            const isTwoWay = this.isTwoWay;
            this.isTwoWay = !isTwoWay;

            await this.saveChange({
                id: 'route_two_way',
                label: 'نوع الخط',
                details: this.isTwoWay ? 'ذهاب وإياب' : 'اتجاه واحد فقط',
                url: '{{ route('api.driver.route.two_way') }}',
                body: { is_two_way: this.isTwoWay }
            }, () => Object.assign(this, { isTwoWay }));
        },

        toggleTrip() {
            if (this.isTripActive) {
                this.isTripActive = false;
                this.gpsWarning = null;
                this.endTrip();
            } else {
                outbox.remove('trip_end');
                this.isEndWaiting = false;
                this.isTripActive = true;
                this.sending = 'waiting';
                this.updatePositionNow();
            }
        },

        async endTrip() {
            const { ok, isRefused, problem } = await outbox.add({
                id: 'trip_end',
                label: 'إنهاء الرحلة',
                url: '{{ route('api.driver.position') }}',
                body: { is_trip_active: false }
            });
            this.isEndWaiting = !ok && !isRefused && !this.isTripActive;

            if (isRefused) {
                this.showToast('لم تنتهِ الرحلة عند الركاب. ' + problem);
            }
        },

        // Sends even if the vehicle has not moved since the last time
        updatePositionNow() {
            this.lastSentPoint = null;
            this.broadcastCurrentPosition();
        },

        keepSending() {
            if (this.isTripActive) {
                this.broadcastCurrentPosition();
            }
        },

        tripText() {
            if (this.isEndWaiting) return 'انتهت رحلتك، ولم يصل ذلك إلى الركاب بعد.';
            if (!this.isTripActive) return this.status === 'on_route' ? initialData.today : this.statusArabic;

            return {
                waiting: 'رحلتك جارية. نحدد موقعك الآن.',
                sent: 'رحلتك جارية، والركاب يرون موقعك.',
                failed: 'رحلتك جارية، لكن موقعك لا يصل للركاب.'
            }[this.sending];
        },

        lastSentText() {
            return this.lastSentAt ? 'وصل موقعك للركاب الساعة ' + gazaClock(this.lastSentAt) : '';
        },

        notSent(reason) {
            this.isBroadcasting = false;
            if (this.isTripActive) {
                this.sending = 'failed';
                this.gpsWarning = reason;
            }
        },

        broadcastCurrentPosition() {
            if (!navigator.onLine) {
                return this.notSent('لا يوجد إنترنت الآن. سنرسل موقعك تلقائياً عند عودة الاتصال.');
            }

            if (!('geolocation' in navigator)) {
                return this.notSent('هذا المتصفح لا يستطيع تحديد موقعك. افتح مشوار في متصفح آخر.');
            }

            this.isBroadcasting = true;
            navigator.geolocation.getCurrentPosition(
                pos => this.sendPosition(pos.coords.latitude, pos.coords.longitude),
                err => this.notSent({
                    1: 'تم رفض الإذن بالوصول للموقع، يرجى تفعيل إذن الموقع في إعدادات المتصفح',
                    2: 'لم يجد هاتفك موقعك. تأكد أن الموقع مفعّل في الهاتف.'
                }[err.code] ?? 'تأخر هاتفك في تحديد موقعك. حاول في مكان مفتوح.'),
                { timeout: 10000, enableHighAccuracy: true, maximumAge: 10000 }
            );
        },

        async sendPosition(rawLat, rawLng) {
            const point = { lat: GazaGeoSync.quantize(rawLat), lng: GazaGeoSync.quantize(rawLng) };

            // The phone can answer after the driver has already ended the trip
            if (!this.isTripActive) {
                this.isBroadcasting = false;
                return;
            }

            // Standing still: the position sent less than a minute ago is still right
            if (!GazaGeoSync.worthSending(this.lastSentPoint, point)) {
                this.isBroadcasting = false;
                this.sending = 'sent';
                this.gpsWarning = null;
                return;
            }

            const { ok, data, problem } = await server.post('{{ route('api.driver.position') }}', { ...point, is_trip_active: true });
            if (!ok) {
                return this.notSent('لم يصل موقعك للركاب. ' + problem);
            }

            // Ended while this position was on its way. It may have arrived last, so end the trip again.
            if (!this.isTripActive) {
                this.isBroadcasting = false;
                this.endTrip();
                return;
            }

            // The page was left open since yesterday and shows another route
            if (data.route_id !== initialData.routeId) {
                location.reload();
                return;
            }

            this.lastLandmark = data.position.landmark;
            this.lastSentAt = data.position.last_position_at;
            this.lastSentPoint = { ...point, sentAt: Date.now() };
            this.sending = 'sent';
            this.gpsWarning = null;
            this.isBroadcasting = false;
        }
    };
}
</script>
@endpush
@endsection
