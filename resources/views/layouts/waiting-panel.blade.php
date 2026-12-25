{{-- What this phone could not send yet. A guest only sees that something waits, because phones are shared. --}}
<section x-data="waitingPanel()" x-show="items.length > 0 || sent || isSignedOut" x-cloak aria-label="بانتظار الإرسال" role="status" class="m-4 mb-0 p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-100 text-sm leading-relaxed flex flex-col gap-3">
    <p x-show="isSignedOut">
        انتهت جلستك، فما تراه قد يكون قديماً.
        <a href="{{ route('login') }}" class="inline-flex items-center min-h-11 font-bold underline">سجّل الدخول من جديد</a>
        <span x-show="items.length > 0">وسنرسل ما ينتظر تلقائياً.</span>
    </p>

    <p x-show="sent" class="flex items-center justify-between gap-3">
        <span>✓ تم الإرسال: <span x-text="sent"></span></span>
        <button type="button" @click="sent = null" class="min-w-11 min-h-11 font-bold" aria-label="إخفاء">✕</button>
    </p>

    <template x-if="items.length > 0">
        <div class="flex flex-col gap-3">
            <h2 class="font-bold">لم يُرسل بعد (<span x-text="items.length"></span>)</h2>
            <ul class="flex flex-col gap-3">
                <template x-for="item in items" :key="item.stamp">
                    <li class="flex items-start justify-between gap-3 border-t border-amber-200 dark:border-amber-800 pt-3">
                        <div class="min-w-0">
                            <p class="font-bold break-words"><span x-text="item.label"></span>@auth<span x-show="item.details" x-text="': ' + item.details"></span>@endauth</p>
                            <p x-text="item.isRefused ? 'لم يُقبل: ' + item.problem : item.problem + (isSignedOut ? '' : ' سنرسله تلقائياً.')"></p>
                            <template x-if="item.isRefused && item.whenRefused">
                                <a :href="item.whenRefused.url" class="inline-flex items-center min-h-11 font-bold underline" x-text="item.whenRefused.text"></a>
                            </template>
                        </div>
                        <button type="button" @click="remove(item)" class="shrink-0 min-h-11 px-4 rounded-xl border border-amber-400 dark:border-amber-600 font-bold">حذف</button>
                    </li>
                </template>
            </ul>
        </div>
    </template>
</section>
