{{-- The demo cars, shown only while no real car is available. Grey and labelled, so nobody waits for one. --}}
<section x-show="demoCars.length > 0" x-cloak x-data="demoBooking()" aria-labelledby="demo-title" class="flex flex-col gap-3">
    <div class="p-4 rounded-2xl bg-slate-600 text-white text-sm leading-relaxed flex flex-col gap-1">
        <h3 id="demo-title" class="font-black">لا توجد سيارات حقيقية متاحة في هذا اليوم</h3>
        <p>السيارات الرمادية هنا للتجربة فقط. ليس لها سائق، ولن تأتي أي سيارة منها.</p>
    </div>

    <template x-for="car in demoCars" :key="car.id">
        <article class="p-4 rounded-2xl bg-slate-100 dark:bg-slate-800 border-2 border-dashed border-slate-400 dark:border-slate-500 flex flex-col gap-3 text-sm leading-relaxed text-slate-700 dark:text-slate-200">
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full bg-slate-600 text-white text-xs font-bold" x-text="car.label"></span>
                <span class="font-black" x-text="car.vehicle_type_arabic"></span>
            </div>
            <p class="font-bold" x-text="car.route_name"></p>
            <p class="text-xs" x-text="'المحطات: ' + car.stops.map(stop => stop.name).join('، ')"></p>

            @guest
                <a href="{{ route('login') }}" class="min-h-[44px] px-4 flex items-center justify-center rounded-xl border-2 border-slate-500 dark:border-slate-400 font-bold">سجّل الدخول لتجربة الحجز</a>
            @elseif(Auth::user()->role === 'rider')
                <button type="button" @click="open(car)" class="min-h-[44px] px-4 rounded-xl border-2 border-slate-500 dark:border-slate-400 font-bold active:scale-[0.98] transition">جرّب الحجز</button>
            @endguest
        </article>
    </template>

    @if(Auth::user()?->role === 'rider')
        <div x-show="chosen" x-cloak @keydown.escape.window="close()" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-3 bg-slate-900/60">
            <div role="dialog" aria-modal="true" aria-labelledby="demo-booking-title" @click.outside="close()" class="w-full max-w-md max-h-[90dvh] overflow-y-auto p-5 rounded-3xl bg-white dark:bg-slate-800 flex flex-col gap-4 text-sm leading-relaxed text-slate-700 dark:text-slate-200">
                <h3 id="demo-booking-title" class="flex items-center gap-2 text-lg font-black text-slate-800 dark:text-slate-100">
                    <span class="px-2.5 py-0.5 rounded-full bg-slate-600 text-white text-xs font-bold" x-text="chosen?.label"></span>
                    تجربة الحجز
                </h3>

                <p class="p-4 rounded-2xl bg-slate-600 text-white font-bold">
                    لن تأتي أي سيارة، ولن يصل حجزك إلى أي سائق، فلا تنتظر في المحطة. نحذف الحجز التجريبي بعد منتصف الليل.
                </p>

                <label class="flex flex-col gap-1.5 font-bold">
                    محطة الركوب
                    <select x-model="pickup" @change="keepDirection()" class="min-h-[48px] px-3 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-base font-normal">
                        <template x-for="stop in chosen?.stops.slice(0, -1) ?? []" :key="stop.id">
                            <option :value="stop.name" :selected="stop.name === pickup" x-text="stop.name"></option>
                        </template>
                    </select>
                </label>

                <label class="flex flex-col gap-1.5 font-bold">
                    محطة النزول
                    <select x-model="dropoff" class="min-h-[48px] px-3 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-base font-normal">
                        <template x-for="stop in stopsAfterPickup()" :key="stop.id">
                            <option :value="stop.name" :selected="stop.name === dropoff" x-text="stop.name"></option>
                        </template>
                    </select>
                </label>

                <div class="flex items-center justify-between">
                    <span class="font-bold">عدد المقاعد</span>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="seats = Math.max(1, seats - 1)" aria-label="مقعد أقل" class="w-11 h-11 rounded-xl border border-slate-300 dark:border-slate-600 text-lg font-black">-</button>
                        <output class="w-8 text-center text-base font-black" x-text="seats"></output>
                        <button type="button" @click="seats = Math.min(chosen?.seat_count ?? 1, seats + 1)" aria-label="مقعد أكثر" class="w-11 h-11 rounded-xl border border-slate-300 dark:border-slate-600 text-lg font-black">+</button>
                    </div>
                </div>

                <p class="flex items-center justify-between">
                    <span>أجرة للتجربة، لا تدفعها لأحد</span>
                    <span class="font-black" x-text="fare() + ' ₪'"></span>
                </p>

                <p x-show="problem" x-text="problem" role="alert" class="font-bold text-rose-700 dark:text-rose-300"></p>

                <button type="button" @click="book()" :disabled="sending" class="min-h-[52px] px-4 rounded-2xl bg-slate-600 text-white text-base font-bold active:scale-[0.98] transition disabled:opacity-50">حجز تجريبي - لن تأتي سيارة</button>
                <button type="button" @click="close()" class="min-h-[44px] font-bold">إلغاء</button>
            </div>
        </div>
    @endif
</section>

@push('scripts')
<script>
function demoBooking() {
    return {
        chosen: null,
        pickup: '',
        dropoff: '',
        seats: 1,
        sending: false,
        problem: '',

        open(car) {
            this.pickup = this.searchFrom || car.stops[0].name;
            this.dropoff = this.searchTo || car.stops.at(-1).name;
            this.seats = 1;
            this.problem = '';
            this.chosen = car;
        },

        close() {
            this.chosen = null;
        },

        stopsAfterPickup() {
            const stops = this.chosen?.stops ?? [];
            return stops.slice(stops.findIndex(stop => stop.name === this.pickup) + 1);
        },

        // The car goes one way, so the last stop has to come after the first
        keepDirection() {
            if (!this.stopsAfterPickup().some(stop => stop.name === this.dropoff)) {
                this.dropoff = this.chosen.stops.at(-1).name;
            }
        },

        fare() {
            const fareAt = name => this.chosen?.stops.find(stop => stop.name === name)?.fare_ils ?? 0;
            return (fareAt(this.dropoff) - fareAt(this.pickup)) * this.seats;
        },

        // Unlike a real booking, this one never waits on the phone to be sent later
        async book() {
            this.sending = true;
            this.problem = '';
            try {
                const res = await fetch('{{ route('api.demo_bookings.store') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        car: this.chosen.id,
                        travel_date: this.selectedDate || this.todayDate,
                        seats: this.seats,
                        pickup_stop: this.pickup,
                        dropoff_stop: this.dropoff
                    })
                });
                const data = await res.json();
                if (data.ok) {
                    window.location.href = '{{ route('rider.bookings') }}';
                    return;
                }
                this.problem = data.error || data.message;
            } catch (e) {
                this.problem = 'الحجز التجريبي يحتاج إلى إنترنت. حاول مرة أخرى عند عودة الاتصال.';
            }
            this.sending = false;
        }
    };
}
</script>
@endpush
