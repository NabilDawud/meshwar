{{-- A saved page doesn't know who is signed in, so once the internet is back people have to open the real one. --}}
<div x-data="{ isBack: false }" @online.window="isBack = true" @offline.window="isBack = false" role="status" class="m-4 mb-0 p-4 rounded-2xl bg-slate-600 text-white text-sm leading-relaxed flex items-center justify-between gap-3">
    <p>
        <span x-show="!isBack">لا يوجد إنترنت الآن. تعرض هذه الصفحة ما هو محفوظ على هاتفك.</span>
        <span x-show="isBack" x-cloak>عاد الإنترنت. افتح الصفحة من جديد لترى حسابك وآخر المستجدات.</span>
    </p>
    <button type="button" @click="location.reload()" class="shrink-0 min-h-11 px-4 rounded-xl border border-white/60 font-bold">افتح من جديد</button>
</div>
