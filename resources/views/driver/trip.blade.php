{{-- The trip of today: the road with who gets on and off, what the driver presses on the way, and the day's money. It stands on this page, because the phone only sends the position while it is open. --}}
<div
    x-data="streetPassengers(@js(['url' => route('api.driver.street_passengers.index'), 'today' => \App\Services\GazaTime::today()->toDateString(), 'seatCount' => $vehicle->seat_count, 'stops' => array_map(fn (array $stop): array => \Illuminate\Support\Arr::only($stop, ['name', 'fare_from_start', 'status']), $route->stops)]))"
    x-init="$watch('isTripActive', isActive => isActive ? tripStarted() : tripEnded())"
>
    <section aria-label="رحلة اليوم" class="part pt-3 pb-1.5 flex flex-col gap-1.5">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h1 class="text-lg font-extrabold">{{ $route->name }}</h1>
                <p x-show="isTwoWay" class="font-bold text-road" x-text="(isTripActive ? 'الآن إلى ' : 'الرحلة القادمة إلى ') + way().at(-1)?.name"></p>
                <p class="text-base text-soft" x-text="tripText()">{{ $today }}</p>
            </div>
            <p class="shrink-0 text-center text-base text-soft">
                <b class="block text-4xl font-extrabold text-ink" x-text="freeSeats ?? '—'">—</b>
                من {{ $vehicle->seat_count }} شاغرة
            </p>
        </div>

        <ol class="way" :class="stops.length > 5 && 'is-long'">
            <template x-for="(stop, index) in way()" :key="index">
                <li :class="stop.isPassed && 'text-soft'" :aria-current="stop.isHere ? 'location' : null">
                    <span class="way-stop">
                        <span x-show="!stop.isHere" class="stop is-in-ride"></span>
                        <span x-show="stop.isHere" class="car"><x-icon name="van" class="size-5.5" /></span>
                    </span>
                    <span class="flex-1 min-w-0 font-semibold leading-snug">
                        <span x-text="stop.name"></span>
                        <span x-show="stop.status === 'warning'" class="flex items-center gap-1 text-base text-warn"><x-icon name="warn" class="size-4.5" /> قرب منطقة خطرة</span>
                        <span x-show="stop.isHere" class="block text-base font-normal text-soft" x-text="lastSentText()"></span>
                    </span>
                    <span class="shrink-0 text-end font-bold leading-snug">
                        <template x-for="words in stop.people" :key="words">
                            <span class="block" x-text="words"></span>
                        </template>
                    </span>
                </li>
            </template>
        </ol>
    </section>

    <div class="px-4 py-3.5 flex flex-col gap-2.5">
        <p x-show="notice" x-cloak role="status" :class="isProblem ? 'notice-warn' : 'notice'" class="flex items-center justify-between gap-3 font-semibold">
            <span x-text="notice"></span>
            <button type="button" @click="notice = null" aria-label="إخفاء" class="icon-button"><x-icon name="close" /></button>
        </p>

        <div x-show="!isTripActive" class="flex flex-col gap-2.5">
            <button type="button" @click="toggleTrip()" class="button min-h-16 text-xl font-extrabold">ابدأ الرحلة</button>
            <button type="button" x-show="isTwoWay" @click="updateDirection(activeDirection === 'return' ? 'outbound' : 'return')" class="button-second"><x-icon name="refresh" /> تغيير الاتجاه</button>
            <p class="text-center text-base text-soft">يرى الركاب موقعك من بداية الرحلة حتى نهايتها فقط. أبقِ هذه الصفحة مفتوحة.</p>
        </div>

        <div x-show="isTripActive" x-cloak class="flex flex-col gap-2.5">
            <button type="button" @click="add()" class="button min-h-16 text-xl font-extrabold">
                <x-icon name="plus" /> راكب بدون حجز<span x-show="count > 1" x-text="' (' + peopleText(count) + ')'"></span>
            </button>
            <div class="flex items-center justify-between gap-3">
                <span class="text-base">صعدوا معاً؟ اختر العدد أولاً</span>
                <div class="flex items-center gap-1">
                    <button type="button" @click="count = Math.max(1, count - 1)" :disabled="count === 1" aria-label="أقل" class="choice"><x-icon name="minus" /></button>
                    <span class="min-w-9 text-center text-lg font-extrabold" aria-live="polite" x-text="count"></span>
                    <button type="button" @click="count = Math.min(seatCount, count + 1)" :disabled="count === seatCount" aria-label="أكثر" class="choice"><x-icon name="plus" /></button>
                </div>
            </div>
            <div class="flex gap-2.5">
                <button type="button" x-show="isTwoWay" @click="updateDirection(activeDirection === 'return' ? 'outbound' : 'return')" class="button-second flex-1 px-2"><x-icon name="refresh" /> تغيير الاتجاه</button>
                <button type="button" @click="toggleTrip()" class="button-stop flex-1 px-2">إنهاء الرحلة</button>
            </div>
        </div>

        <div role="group" aria-label="حالة التشغيل" class="grid grid-cols-3 gap-2">
            @foreach(['skip_work' => 'لا أعمل اليوم', 'temporary_route' => 'مسار مؤقت', 'off_route' => 'خارج الخط'] as $status => $text)
                <button type="button" @click="updateStatus('{{ $status }}')" :aria-pressed="status === '{{ $status }}'" class="choice px-1">{{ $text }}</button>
            @endforeach
        </div>
        <p x-show="syncState !== 'idle'" x-cloak role="status" class="text-base font-semibold" x-text="{ syncing: 'نرسل التغيير...', synced: 'وصل التغيير للركاب.', offline_saved: 'لم يصل التغيير للركاب بعد.' }[syncState]"></p>
    </div>

    <section x-show="isTripActive || entries.length > 0 || day().total > 0" x-cloak aria-label="ركاب بدون حجز وحساب اليوم" class="part border-t py-1">
        <p x-show="isTripActive && entries.length === 0" class="py-2 text-base">لم تسجّل أحداً اليوم. اضغط الزر عندما يصعد راكب من الشارع.</p>

        <template x-for="(group, index) in [onBoard(), gotOff()]" :key="index">
            <details x-show="group.length > 0" :open="index === 0" class="flex flex-col">
                <summary class="min-h-11 py-2 font-extrabold text-ink cursor-pointer" x-text="(index === 0 ? 'معك الآن' : 'نزلوا اليوم') + ': ' + group.reduce((sum, entry) => sum + (index === 0 ? seatsOnBoard(entry) : entry.seats), 0)"></summary>
                <ul class="flex flex-col gap-2">
                    <template x-for="entry in group" :key="entry.key">
                        <li class="p-3 rounded-xl bg-ground border border-edge flex flex-col gap-3">
                            <div class="flex items-start justify-between gap-3">
                                <p class="min-w-0">
                                    <span class="block font-bold break-words text-ink" x-text="[entry.name, peopleText(index === 0 ? seatsOnBoard(entry) : entry.seats)].filter(Boolean).join(' · ')"></span>
                                    <a x-show="entry.phone" :href="dialLink(entry.phone)" class="text-button" dir="ltr" x-text="entry.phone"></a>
                                </p>
                                <p class="shrink-0 text-end">
                                    <span class="block font-extrabold" x-text="entry.paid_ils === undefined || entry.paid_ils === null ? 'بلا مبلغ' : entry.paid_ils + ' ₪'"></span>
                                    <span x-show="entry.paid_by" class="block" x-text="entry.paid_by === 'bank' ? 'بنك' : 'نقداً'"></span>
                                </p>
                            </div>

                            <div x-show="openKey !== entry.key" class="flex flex-wrap gap-2">
                                <button type="button" x-show="index === 0" @click="getOff(entry, seatsOnBoard(entry))" class="button-second flex-1 px-2" x-text="seatsOnBoard(entry) > 1 ? 'نزلوا كلهم' : 'نزل'"></button>
                                <button type="button" x-show="index === 0 && seatsOnBoard(entry) > 1" @click="getOff(entry, 1)" class="button-second flex-1">نزل واحد</button>
                                <button type="button" @click="open(entry)" class="button-second flex-1">المبلغ والتفاصيل</button>
                            </div>

                            <template x-if="openKey === entry.key">
                                <form @submit.prevent="saveDetails()" class="flex flex-col gap-3">
                                    <p>كل هذا اختياري. اترك ما لا تعرفه فارغاً.</p>

                                    <label class="flex flex-col gap-1 font-bold">
                                        المبلغ (₪)
                                        <input type="text" inputmode="decimal" autocomplete="off" x-model="form.paid" :aria-invalid="hasUnreadableAmount()" class="field">
                                    </label>
                                    <p x-show="hasUnreadableAmount()" role="status" class="text-warn">اكتب المبلغ بالأرقام، مثل 12 أو 12.5. إن لم يدفع شيئاً فاكتب 0.</p>

                                    <div class="p-3 rounded-xl bg-sheet border border-edge flex flex-col gap-2">
                                        <div class="grid grid-cols-2 gap-2">
                                            <label class="flex flex-col gap-1">من
                                                <select x-model="form.from" class="field">
                                                    @foreach ($route->stops as $stop)
                                                        <option>{{ $stop['name'] }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                            <label class="flex flex-col gap-1">إلى
                                                <select x-model="form.to" class="field">
                                                    @foreach ($route->stops as $stop)
                                                        <option>{{ $stop['name'] }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                        </div>
                                        <p x-show="suggestion() === 0">لا توجد أجرة محفوظة بين هاتين المحطتين.</p>
                                        <button type="button" x-show="suggestion() > 0" @click="form.paid = String(suggestion())" class="button-second">اكتب أجرة الخط: <span x-text="suggestion()"></span> ₪</button>
                                    </div>

                                    <fieldset class="grid grid-cols-2 gap-2">
                                        <legend class="mb-1 font-bold">كيف دفع؟</legend>
                                        @foreach (['cash' => 'نقداً', 'bank' => 'بنك'] as $way => $label)
                                            <button type="button" @click="form.paid_by = form.paid_by === '{{ $way }}' ? null : '{{ $way }}'; if (form.paid_by === 'bank') form.hasContact = true" :aria-pressed="form.paid_by === '{{ $way }}'" class="choice">{{ $label }}</button>
                                        @endforeach
                                    </fieldset>

                                    <button type="button" x-show="!form.hasContact" @click="form.hasContact = true" class="button-second">أضف اسماً أو رقماً</button>
                                    <div x-show="form.hasContact" class="flex flex-col gap-3">
                                        <label class="flex flex-col gap-1 font-bold">الاسم
                                            <input type="text" maxlength="60" autocomplete="off" x-model="form.name" class="field">
                                        </label>
                                        <label class="flex flex-col gap-1 font-bold">رقم الهاتف
                                            <input type="tel" dir="ltr" maxlength="20" autocomplete="off" x-model="form.phone" class="field text-end">
                                        </label>
                                        <p>تراهما أنت فقط. نحذف الاسم والرقم تلقائياً بعد {{ \App\Models\StreetPassenger::CONTACT_DAYS }} يوماً، ويبقى المبلغ.</p>
                                    </div>

                                    <div class="flex items-center justify-between gap-3">
                                        <span class="font-bold">عدد الركاب</span>
                                        <div class="flex items-center gap-1">
                                            <button type="button" @click="form.seats = Math.max(1, form.seats - 1)" :disabled="form.seats === 1" aria-label="أقل" class="button-second">−</button>
                                            <span class="min-w-8 text-center text-lg font-extrabold" x-text="form.seats"></span>
                                            <button type="button" @click="form.seats = Math.min(seatCount, form.seats + 1)" :disabled="form.seats >= seatCount" aria-label="أكثر" class="button-second">+</button>
                                        </div>
                                    </div>

                                    <div class="flex gap-2">
                                        <button type="submit" :disabled="hasUnreadableAmount()" class="button-second flex-1 px-2">حفظ</button>
                                        <button type="button" @click="openKey = null" class="button-second">رجوع</button>
                                    </div>
                                    <button type="button" @click="remove(entry)" class="button-stop">حذف هذا الراكب من السجل</button>
                                </form>
                            </template>
                        </li>
                    </template>
                </ul>
            </details>
        </template>

        <details>
            <summary class="text-lg font-bold">حساب اليوم: <span x-text="day().total === null ? '—' : day().total + ' ₪'"></span></summary>
            <div class="pb-3 flex flex-col gap-2">
                <dl class="flex flex-col gap-1">
                    <div class="flex justify-between gap-3"><dt>ركاب بدون حجز (<span x-text="day().street.passengers"></span>)</dt><dd class="font-bold" x-text="day().street.ils + ' ₪'"></dd></div>
                    <div class="flex justify-between gap-3"><dt>ركاب التطبيق الذين وصلوا (<span x-text="app?.passengers ?? '—'"></span>)</dt><dd class="font-bold" x-text="app ? app.ils + ' ₪' : '—'"></dd></div>
                    <div x-show="private?.trips > 0" class="flex justify-between gap-3"><dt>مشاوير خاصة (<span x-text="private?.trips"></span>)</dt><dd class="font-bold" x-text="private?.ils + ' ₪'"></dd></div>
                </dl>
                <p x-show="day().withoutAmount > 0">بلا مبلغ، وغير محسوب في المجموع: <b x-text="day().withoutAmount"></b></p>
                <p x-show="loadProblem">لم نتمكن من التحديث. <span x-text="loadProblem"></span></p>
                <p class="text-base text-soft">هذا سجل لك فقط. مشوار لا يستلم أي مبلغ.</p>
            </div>
        </details>
    </section>

    <section aria-label="المزيد عن الرحلة" class="part py-1 divide-y divide-edge">
        @if($route->hasTrip())
            <details>
                <summary class="font-bold">أجرة المحطات</summary>
                <div class="pb-3 flex flex-col gap-3">
                    <ol class="flex flex-col gap-1.5">
                        @foreach($route->stops as $stop)
                            <li class="flex justify-between gap-3">
                                <span>{{ $stop['name'] }}</span>
                                <b class="shrink-0">@if($loop->first) البداية @elseif($stop['fare_ils'] > 0) {{ $stop['fare_ils'] }} ₪ @else بلا أجرة @endif</b>
                            </li>
                        @endforeach
                    </ol>
                    <p class="flex justify-between gap-3 font-bold"><span>الخط كاملاً</span> <span>{{ $route->calculateSegmentFare(null, null) }} ₪</span></p>
                    <p class="text-base text-soft">أجرة كل محطة هي أجرة الطريق إليها من المحطة التي قبلها.</p>
                    <a href="{{ route('driver.route', ['route_id' => $route->id]) }}" class="button-second">عدّل المحطات والأجرة</a>
                </div>
            </details>
        @endif
        <details>
            <summary class="font-bold">خيارات أخرى</summary>
            <div class="pb-3 flex flex-col gap-3">
                <p x-text="isTwoWay ? 'خطك ذهاب وإياب: يحجز الركاب في الاتجاهين.' : 'خطك في اتجاه واحد: يحجز الركاب الذهاب فقط.'"></p>
                <button type="button" @click="toggleTwoWay()" class="button-second" x-text="isTwoWay ? 'اجعله اتجاهاً واحداً' : 'اجعله ذهاباً وإياباً'"></button>
                <button type="button" x-show="isTripActive" @click="updatePositionNow()" :disabled="isBroadcasting" class="button-second" x-text="isBroadcasting ? 'نرسل موقعك...' : 'أرسل موقعي الآن'"></button>
            </div>
        </details>
        @includeWhen(in_array('warning', array_column($route->stops, 'status')), 'rides.near-danger-note')
    </section>
</div>
