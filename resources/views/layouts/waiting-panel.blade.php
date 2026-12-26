{{-- What this phone could not send yet. A guest only sees that something waits, because phones are shared. --}}
<section x-data="waitingPanel()" x-show="items.length > 0 || sent || isSignedOut" x-cloak aria-label="بانتظار الإرسال" role="status" class="notice border-b border-b-edge flex flex-col gap-3">
    <p x-show="isSignedOut">
        انتهت جلستك، فما تراه قد يكون قديماً.
        <a href="{{ route('login') }}" class="text-button">سجّل الدخول من جديد</a>
        <span x-show="items.length > 0">وسنرسل ما ينتظر تلقائياً.</span>
    </p>

    <p x-show="sent" class="flex items-center justify-between gap-3">
        <span class="flex items-center gap-2"><x-icon name="check" class="size-5" /> <span>تم الإرسال: <span x-text="sent"></span></span></span>
        <button type="button" @click="sent = null" class="icon-button" aria-label="إخفاء"><x-icon name="close" class="size-5" /></button>
    </p>

    <template x-if="items.length > 0">
        <div class="flex flex-col gap-3">
            <h2 class="font-bold">لم يُرسل بعد (<span x-text="items.length"></span>)</h2>
            <ul class="flex flex-col gap-3">
                <template x-for="item in items" :key="item.stamp">
                    <li class="flex items-start justify-between gap-3 border-t border-edge pt-3">
                        <div class="min-w-0">
                            <p class="font-bold break-words"><span x-text="item.label"></span>@auth<span x-show="item.details" x-text="': ' + item.details"></span>@endauth</p>
                            <p x-text="item.isRefused ? 'لم يُقبل: ' + item.problem : item.problem + (isSignedOut ? '' : ' سنرسله تلقائياً.')"></p>
                            <template x-if="item.isRefused && item.whenRefused">
                                <a :href="item.whenRefused.url" class="text-button" x-text="item.whenRefused.text"></a>
                            </template>
                        </div>
                        <button type="button" @click="remove(item)" class="button-second shrink-0">حذف</button>
                    </li>
                </template>
            </ul>
        </div>
    </template>
</section>
