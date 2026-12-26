{{-- Demo bookings of today. Real bookings are never in this list. --}}
<section aria-labelledby="demo-bookings-title" class="mb-4 flex flex-col gap-3">
    <div class="px-4 py-3 bg-soft text-ground flex flex-col gap-1">
        <h2 id="demo-bookings-title" class="font-extrabold">حجوزات للتجربة فقط</h2>
        <p>لن تأتي أي سيارة، ولم يصل الحجز إلى أي سائق. نحذف هذه الحجوزات بعد منتصف الليل.</p>
    </div>

    @foreach($demoBookings as $booking)
        <article class="demo mx-4 flex flex-col gap-2">
            <div class="flex items-center justify-between gap-2">
                <span class="demo-label">{{ \App\Services\DemoCars::LABEL }}</span>
                <time datetime="{{ $booking->travel_date->toDateString() }}" dir="ltr" class="text-sm font-bold tabular-nums">{{ $booking->travel_date->toDateString() }}</time>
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
