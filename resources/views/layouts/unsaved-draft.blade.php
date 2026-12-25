{{-- What a driver changed earlier and could not save. The page sets draftAt and has dropDraft(). --}}
<div x-show="draftAt" x-cloak x-data="{ now: Date.now() }" role="status" class="p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-100 text-sm leading-relaxed flex items-center justify-between gap-3">
    <p><span class="font-bold">هذه تغييرات لم تُحفظ بعد</span> (<span x-text="ageText(draftAt, now)"></span>). لن يراها الركاب حتى تضغط زر الحفظ.</p>
    <button type="button" @click="dropDraft()" class="shrink-0 min-h-11 px-4 rounded-xl border border-amber-400 dark:border-amber-600 font-bold">تجاهلها</button>
</div>
