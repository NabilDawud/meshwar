{{-- Tells the driver why stops of this route have disappeared. --}}
@if($closedStops = $route?->closedStopNames())
    <div class="p-3.5 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 text-xs leading-relaxed text-amber-900 dark:text-amber-100 flex flex-col gap-1">
        <p class="font-bold">⚠️ محطات أوقفناها في مسارك: {{ implode('، ', $closedStops) }}</p>
        <p>الخريطة تضعها داخل منطقة عسكرية خطرة، لذلك لا يراها الركاب ولا يمكنهم الحجز منها أو إليها.</p>
        @unless($route->hasTrip())
            <p class="font-bold">مسارك مخفي عن الركاب لأنه يحتاج محطتين مفتوحتين على الأقل. أضف محطة أخرى ليظهر من جديد.</p>
        @endunless
    </div>
@endif
