{{-- The day and, if people want, the time of a trip. Our own lists, because phones draw date and time fields in their own digits. $today, $day and $time are what the page calls them. --}}
<div x-data="{ isOpen: false, days: [] }" x-effect="days = daysFrom({{ $today }}, {{ \App\Models\Booking::MAX_DAYS_AHEAD }})" class="flex flex-col gap-3">
    <div role="group" aria-label="يوم السفر" class="grid grid-cols-4 gap-2">
        @foreach(['اليوم', 'غداً', 'بعد غد'] as $ahead => $name)
            <button type="button" @click="isOpen = false; {{ $choose }}(days[{{ $ahead }}])" :aria-pressed="{{ $day }} === days[{{ $ahead }}]" class="choice px-1">{{ $name }}</button>
        @endforeach
        <button type="button" @click="isOpen = !isOpen" :aria-expanded="isOpen" :aria-pressed="Boolean(days.indexOf({{ $day }}) > 2 || {{ $time }})" x-text="{{ $time }} || 'يوم آخر'" class="choice px-1">يوم آخر</button>
    </div>
    <div x-show="isOpen" x-cloak class="grid grid-cols-2 gap-3">
        <label class="flex flex-col gap-1 text-sm font-semibold">
            اليوم
            <select @change="{{ $choose }}($event.target.value)" class="field">
                <template x-for="(date, ahead) in days" :key="date">
                    <option :value="date" :selected="date === {{ $day }}" x-text="['اليوم', 'غداً', 'بعد غد'][ahead] ?? dayText(date)"></option>
                </template>
            </select>
        </label>
        <label class="flex flex-col gap-1 text-sm font-semibold">
            الوقت
            <select x-model="{{ $time }}" @change="{{ $changed }}" class="field">
                <option value="">أي وقت</option>
                <template x-for="time in timeChoices(30)" :key="time">
                    <option :value="time" x-text="time"></option>
                </template>
            </select>
        </label>
    </div>
</div>
