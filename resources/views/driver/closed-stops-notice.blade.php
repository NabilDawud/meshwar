{{-- Tells the driver why stops of this route have disappeared. --}}
@if($closedStops = $route?->closedStopNames())
    <div class="notice-warn flex flex-col gap-1">
        <p class="flex items-start gap-2 font-bold"><x-icon name="warn" /> محطات أوقفناها في مسارك: {{ implode('، ', $closedStops) }}</p>
        <p>هي داخل منطقة عسكرية خطرة أو قريبة منها، لذلك لا يراها الركاب ولا يمكنهم الحجز منها أو إليها.</p>
        @unless($route->hasTrip())
            <p class="font-bold">مسارك مخفي عن الركاب لأنه يحتاج محطتين مفتوحتين على الأقل. أضف محطة أخرى ليظهر من جديد.</p>
        @endunless
    </div>
@endif
