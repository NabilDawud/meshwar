{{-- What a driver changed earlier and could not save. The page sets draftAt and has dropDraft(). --}}
<div x-show="draftAt" x-cloak x-data="{ now: Date.now() }" role="status" class="notice flex items-center justify-between gap-3">
    <p><span class="font-bold">هذه تغييرات لم تُحفظ بعد</span> (<span x-text="ageText(draftAt, now)"></span>). لن يراها الركاب حتى تضغط زر الحفظ.</p>
    <button type="button" @click="dropDraft()" class="button-second shrink-0">تجاهلها</button>
</div>
