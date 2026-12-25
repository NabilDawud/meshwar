{{-- A list that could not be loaded must not look like an empty one. The page sets loadProblem and savedAt, and names its reload. --}}
<div x-show="loadProblem" x-cloak x-data="{ now: Date.now() }" x-init="setInterval(() => now = Date.now(), 20000)" role="alert" class="p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-100 text-sm leading-relaxed flex items-center justify-between gap-3">
    <p>
        <span class="font-bold">{{ $title ?? 'لم نتمكن من التحديث.' }}</span>
        <span x-text="loadProblem"></span>
        <span x-show="savedAt" class="block">آخر تحديث: <span x-text="ageText(savedAt, now)"></span></span>
    </p>
    <button type="button" @click="{{ $reload }}" class="shrink-0 min-h-11 px-4 rounded-xl border border-amber-400 dark:border-amber-600 font-bold">حاول مرة أخرى</button>
</div>
