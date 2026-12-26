{{-- A list that could not be loaded must not look like an empty one. The page sets loadProblem and savedAt, and names its reload. --}}
<div x-show="loadProblem" x-cloak x-data="{ now: Date.now() }" x-init="setInterval(() => now = Date.now(), 20000)" role="alert" class="notice flex items-center justify-between gap-3">
    <p>
        <b>{{ $title ?? 'لم نتمكن من التحديث.' }}</b>
        <span x-text="loadProblem"></span>
        <span x-show="savedAt" class="block text-sm text-soft">آخر تحديث: <span x-text="ageText(savedAt, now)"></span></span>
    </p>
    <button type="button" @click="{{ $reload }}" class="button-second shrink-0 px-3">حاول مرة أخرى</button>
</div>
