{{-- Demo bookings of today. Real bookings are never in this list. --}}
<section aria-labelledby="demo-bookings-title" class="flex flex-col gap-3 text-sm leading-relaxed text-slate-700 dark:text-slate-200">
    <div class="p-4 rounded-2xl bg-slate-600 text-white flex flex-col gap-1">
        <h2 id="demo-bookings-title" class="font-black">حجوزات للتجربة فقط</h2>
        <p>لن تأتي أي سيارة، ولم يصل الحجز إلى أي سائق. نحذف هذه الحجوزات بعد منتصف الليل.</p>
    </div>

    @foreach($demoBookings as $booking)
        <article class="p-4 rounded-2xl bg-slate-100 dark:bg-slate-800 border-2 border-dashed border-slate-400 dark:border-slate-500 flex flex-col gap-2">
            <div class="flex items-center justify-between gap-2">
                <span class="px-2.5 py-0.5 rounded-full bg-slate-600 text-white text-xs font-bold">{{ \App\Services\DemoCars::LABEL }}</span>
                <time datetime="{{ $booking->travel_date->toDateString() }}" dir="ltr" class="text-xs font-bold tabular-nums">{{ $booking->travel_date->toDateString() }}</time>
            </div>
            <dl class="flex flex-col gap-1">
                @foreach(['الركوب' => $booking->pickup_stop, 'النزول' => $booking->dropoff_stop, 'عدد المقاعد' => $booking->seats, 'أجرة للتجربة' => "{$booking->fare_ils} ₪"] as $label => $value)
                    <div class="flex justify-between gap-3">
                        <dt>{{ $label }}</dt>
                        <dd class="font-bold text-end">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </article>
    @endforeach
</section>
