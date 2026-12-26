{{-- Passengers without a booking. It stands on this page, because the phone only sends the position while it is open. --}}
@php
    $button = 'min-h-12 px-4 rounded-2xl text-sm font-bold transition active:scale-95 touch-manipulation';
    $quiet = $button.' border border-slate-300 dark:border-slate-600 text-slate-800 dark:text-slate-100';
    $field = 'w-full min-h-12 px-3 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-base text-slate-800 dark:text-slate-100';
@endphp
<section
    x-data="streetPassengers(@js(['url' => route('api.driver.street_passengers.index'), 'today' => \App\Services\GazaTime::today()->toDateString(), 'seatCount' => $vehicle->seat_count, 'stops' => array_map(fn (array $stop): array => \Illuminate\Support\Arr::only($stop, ['name', 'fare_from_start']), $route->stops)]))"
    x-init="$watch('isTripActive', isActive => isActive ? tripStarted() : tripEnded())"
    x-show="isTripActive || entries.length > 0 || day().total > 0"
    x-cloak
    aria-labelledby="street-title"
    class="bg-white dark:bg-slate-800 rounded-3xl p-4 border border-slate-200 dark:border-slate-700 flex flex-col gap-4 text-sm leading-relaxed text-slate-700 dark:text-slate-200"
>
    <div class="flex items-center justify-between gap-3">
        <h2 id="street-title" class="text-base font-black text-slate-800 dark:text-slate-100" x-text="isTripActive ? 'ركاب بدون حجز' : 'حساب اليوم'"></h2>
        <p x-show="isTripActive && freeSeats !== null">المقاعد الفارغة: <span class="font-black" x-text="freeSeats"></span></p>
    </div>

    <div x-show="isTripActive" class="flex flex-col gap-2">
        <button type="button" @click="add()" class="min-h-16 px-4 rounded-2xl bg-teal-700 text-white text-lg font-black transition active:scale-95 touch-manipulation">
            <span aria-hidden="true">➕</span> راكب بدون حجز<span x-show="count > 1" x-text="' (' + peopleText(count) + ')'"></span>
        </button>
        <div class="flex items-center justify-between gap-3">
            <span>صعدوا معاً؟ اختر العدد أولاً:</span>
            <div class="flex items-center gap-1">
                <button type="button" @click="count = Math.max(1, count - 1)" :disabled="count === 1" aria-label="أقل" class="min-w-12 min-h-12 rounded-xl border border-slate-300 dark:border-slate-600 text-xl font-bold disabled:opacity-40 touch-manipulation">−</button>
                <span class="min-w-8 text-center text-lg font-black" aria-live="polite" x-text="count"></span>
                <button type="button" @click="count = Math.min(seatCount, count + 1)" :disabled="count === seatCount" aria-label="أكثر" class="min-w-12 min-h-12 rounded-xl border border-slate-300 dark:border-slate-600 text-xl font-bold disabled:opacity-40 touch-manipulation">+</button>
            </div>
        </div>
    </div>

    <div x-show="notice" role="status" class="p-3 rounded-2xl border font-bold flex items-center justify-between gap-3"
        :class="isProblem ? 'bg-rose-50 dark:bg-rose-950 border-rose-300 dark:border-rose-700 text-rose-800 dark:text-rose-200' : 'bg-amber-50 dark:bg-amber-950 border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-100'">
        <span x-text="notice"></span>
        <button type="button" @click="notice = null" class="shrink-0 min-w-11 min-h-11" aria-label="إخفاء">✕</button>
    </div>

    <p x-show="isTripActive && entries.length === 0">لم تسجّل أحداً اليوم. اضغط الزر عندما يصعد راكب من الشارع.</p>

    <template x-for="(group, index) in [onBoard(), gotOff()]" :key="index">
        <details x-show="group.length > 0" :open="index === 0" class="flex flex-col">
            <summary class="min-h-11 py-2 font-black text-slate-800 dark:text-slate-100 cursor-pointer" x-text="(index === 0 ? 'معك الآن' : 'نزلوا اليوم') + ': ' + group.reduce((sum, entry) => sum + (index === 0 ? seatsOnBoard(entry) : entry.seats), 0)"></summary>
            <ul class="flex flex-col gap-2">
                <template x-for="entry in group" :key="entry.key">
                    <li class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 flex flex-col gap-3">
                        <div class="flex items-start justify-between gap-3">
                            <p class="min-w-0">
                                <span class="block font-bold break-words text-slate-800 dark:text-slate-100" x-text="[entry.name, peopleText(index === 0 ? seatsOnBoard(entry) : entry.seats)].filter(Boolean).join(' · ')"></span>
                                <a x-show="entry.phone" :href="'tel:' + entry.phone" class="inline-flex items-center min-h-11 font-bold underline text-teal-800 dark:text-teal-200" dir="ltr" x-text="entry.phone"></a>
                            </p>
                            <p class="shrink-0 text-end">
                                <span class="block font-black" x-text="entry.paid_ils === undefined || entry.paid_ils === null ? 'بلا مبلغ' : entry.paid_ils + ' ₪'"></span>
                                <span x-show="entry.paid_by" class="block" x-text="entry.paid_by === 'bank' ? 'بنك' : 'نقداً'"></span>
                            </p>
                        </div>

                        <div x-show="openKey !== entry.key" class="flex flex-wrap gap-2">
                            <button type="button" x-show="index === 0" @click="getOff(entry, seatsOnBoard(entry))" class="{{ $button }} flex-1 bg-slate-800 dark:bg-slate-200 text-white dark:text-slate-900" x-text="seatsOnBoard(entry) > 1 ? 'نزلوا كلهم' : 'نزل'"></button>
                            <button type="button" x-show="index === 0 && seatsOnBoard(entry) > 1" @click="getOff(entry, 1)" class="{{ $quiet }} flex-1">نزل واحد</button>
                            <button type="button" @click="open(entry)" class="{{ $quiet }} flex-1">المبلغ والتفاصيل</button>
                        </div>

                        <template x-if="openKey === entry.key">
                            <form @submit.prevent="saveDetails()" class="flex flex-col gap-3">
                                <p>كل هذا اختياري. اترك ما لا تعرفه فارغاً.</p>

                                <label class="flex flex-col gap-1 font-bold">
                                    المبلغ (₪)
                                    <input type="text" inputmode="decimal" autocomplete="off" x-model="form.paid" :aria-invalid="hasUnreadableAmount()" class="{{ $field }}">
                                </label>
                                <p x-show="hasUnreadableAmount()" role="status" class="text-rose-700 dark:text-rose-300">اكتب المبلغ بالأرقام، مثل 12 أو 12.5. إن لم يدفع شيئاً فاكتب 0.</p>

                                <div class="p-3 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex flex-col gap-2">
                                    <div class="grid grid-cols-2 gap-2">
                                        <label class="flex flex-col gap-1">من
                                            <select x-model="form.from" class="{{ $field }}">
                                                @foreach ($route->stops as $stop)
                                                    <option>{{ $stop['name'] }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label class="flex flex-col gap-1">إلى
                                            <select x-model="form.to" class="{{ $field }}">
                                                @foreach ($route->stops as $stop)
                                                    <option>{{ $stop['name'] }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                    </div>
                                    <p x-show="suggestion() === 0">لا توجد أجرة محفوظة بين هاتين المحطتين.</p>
                                    <button type="button" x-show="suggestion() > 0" @click="form.paid = String(suggestion())" class="{{ $quiet }}">اكتب أجرة الخط: <span x-text="suggestion()"></span> ₪</button>
                                </div>

                                <fieldset class="grid grid-cols-2 gap-2">
                                    <legend class="mb-1 font-bold">كيف دفع؟</legend>
                                    @foreach (['cash' => 'نقداً', 'bank' => 'بنك'] as $way => $label)
                                        <button type="button" @click="form.paid_by = form.paid_by === '{{ $way }}' ? null : '{{ $way }}'; if (form.paid_by === 'bank') form.hasContact = true" :aria-pressed="form.paid_by === '{{ $way }}'" :class="form.paid_by === '{{ $way }}' ? 'bg-teal-700 border-teal-700 text-white' : 'border-slate-300 dark:border-slate-600'" class="{{ $button }} border">{{ $label }}</button>
                                    @endforeach
                                </fieldset>

                                <button type="button" x-show="!form.hasContact" @click="form.hasContact = true" class="{{ $quiet }}">أضف اسماً أو رقماً</button>
                                <div x-show="form.hasContact" class="flex flex-col gap-3">
                                    <label class="flex flex-col gap-1 font-bold">الاسم
                                        <input type="text" maxlength="60" autocomplete="off" x-model="form.name" class="{{ $field }}">
                                    </label>
                                    <label class="flex flex-col gap-1 font-bold">رقم الهاتف
                                        <input type="tel" dir="ltr" maxlength="20" autocomplete="off" x-model="form.phone" class="{{ $field }} text-end">
                                    </label>
                                    <p>تراهما أنت فقط. نحذف الاسم والرقم تلقائياً بعد {{ \App\Models\StreetPassenger::CONTACT_DAYS }} يوماً، ويبقى المبلغ.</p>
                                </div>

                                <div class="flex items-center justify-between gap-3">
                                    <span class="font-bold">عدد الركاب</span>
                                    <div class="flex items-center gap-1">
                                        <button type="button" @click="form.seats = Math.max(1, form.seats - 1)" :disabled="form.seats === 1" aria-label="أقل" class="min-w-12 min-h-12 rounded-xl border border-slate-300 dark:border-slate-600 text-xl font-bold disabled:opacity-40">−</button>
                                        <span class="min-w-8 text-center text-lg font-black" x-text="form.seats"></span>
                                        <button type="button" @click="form.seats = Math.min(seatCount, form.seats + 1)" :disabled="form.seats >= seatCount" aria-label="أكثر" class="min-w-12 min-h-12 rounded-xl border border-slate-300 dark:border-slate-600 text-xl font-bold disabled:opacity-40">+</button>
                                    </div>
                                </div>

                                <div class="flex gap-2">
                                    <button type="submit" :disabled="hasUnreadableAmount()" class="{{ $button }} flex-1 bg-teal-700 text-white disabled:opacity-50">حفظ</button>
                                    <button type="button" @click="openKey = null" class="{{ $quiet }}">رجوع</button>
                                </div>
                                <button type="button" @click="remove(entry)" class="min-h-11 font-bold text-rose-700 dark:text-rose-300">حذف هذا الراكب من السجل</button>
                            </form>
                        </template>
                    </li>
                </template>
            </ul>
        </details>
    </template>

    <div class="pt-3 border-t border-slate-200 dark:border-slate-700 flex flex-col gap-2">
        <h3 x-show="isTripActive" class="font-black text-slate-800 dark:text-slate-100">حساب اليوم</h3>
        <dl class="flex flex-col gap-1">
            <div class="flex justify-between gap-3"><dt>ركاب بدون حجز (<span x-text="day().street.passengers"></span>)</dt><dd class="font-bold" x-text="day().street.ils + ' ₪'"></dd></div>
            <div class="flex justify-between gap-3"><dt>ركاب التطبيق الذين وصلوا (<span x-text="app?.passengers ?? '—'"></span>)</dt><dd class="font-bold" x-text="app ? app.ils + ' ₪' : '—'"></dd></div>
            <div x-show="private?.trips > 0" class="flex justify-between gap-3"><dt>مشاوير خاصة (<span x-text="private?.trips"></span>)</dt><dd class="font-bold" x-text="private?.ils + ' ₪'"></dd></div>
            <div class="flex justify-between gap-3 pt-1 text-base font-black text-slate-800 dark:text-slate-100"><dt>المجموع</dt><dd x-text="day().total === null ? '—' : day().total + ' ₪'"></dd></div>
        </dl>
        <p x-show="day().withoutAmount > 0">بلا مبلغ، وغير محسوب في المجموع: <span class="font-bold" x-text="day().withoutAmount"></span></p>
        <p x-show="loadProblem">لم نتمكن من التحديث. <span x-text="loadProblem"></span></p>
        <p>هذا سجل لك فقط. مشوار لا يستلم أي مبلغ.</p>
    </div>
</section>
