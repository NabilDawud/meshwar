@extends('layouts.app')

@section('title', 'مقارنة عروض السائقين - مشوار')

@section('content')
<div class="p-4 flex flex-col gap-4 max-w-lg mx-auto" x-data="requestDetailState(@js((int) $id))">
    <!-- Navigation Back -->
    <div class="flex items-center justify-between">
        <a href="{{ route('rides.requests') }}" class="text-xs font-bold text-teal-600 dark:text-teal-400 flex items-center gap-1 hover:underline">
            <span>→</span>
            <span>العودة لطلبات المشاوير</span>
        </a>
        <h1 class="text-xs text-slate-600 dark:text-slate-300 font-bold">طلب مشوار خاص #{{ $id }}</h1>
    </div>

    @include('layouts.load-problem', ['reload' => 'fetchDetails()'])

    <!-- Success / Action Alert -->
    <div x-show="actionMessage" x-cloak class="p-4 rounded-2xl bg-teal-50 dark:bg-teal-950/40 border border-teal-300 dark:border-teal-700 text-teal-800 dark:text-teal-200 text-xs font-bold flex items-center justify-between">
        <span x-text="actionMessage"></span>
        <button @click="actionMessage = null" aria-label="إخفاء" class="px-2">✕</button>
    </div>

    <!-- Loading State -->
    <div x-show="loading && !requestData" class="p-12 text-center text-slate-400 text-xs">
        <span class="text-3xl block mb-2 animate-bounce">⏳</span>
        جاري تحميل تفاصيل الطلب وعروض السائقين...
    </div>

    <!-- Request Overview Card -->
    <template x-if="requestData">
        <div class="p-5 rounded-3xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex flex-col gap-3 shadow-sm">
            <div class="flex items-start justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="text-xl">🚕</span>
                    <div class="min-w-0 break-words">
                        <div class="flex flex-wrap items-center gap-x-2">
                            <span class="font-black text-base text-slate-800 dark:text-slate-100" x-text="requestData.origin_name"></span>
                            <span class="text-slate-400 text-xs">←</span>
                            <span class="font-black text-base text-slate-800 dark:text-slate-100" x-text="requestData.destination_name"></span>
                        </div>
                        <span class="text-[11px] text-slate-400" x-text="'تاريخ النشر: ' + gazaDay(0, requestData.created_at)"></span>
                    </div>
                </div>

                <span class="shrink-0 text-xs px-2.5 py-1 rounded-full font-bold"
                    :class="{
                        'bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-300': requestData.status === 'open',
                        'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300': requestData.status === 'accepted',
                        'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300': requestData.status === 'cancelled'
                    }"
                    x-text="requestData.status_arabic">
                </span>
            </div>

            <!-- Details Grid -->
            <div class="grid grid-cols-3 gap-2 text-xs p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-center">
                <div>
                    <span class="text-slate-400 block text-[10px]">تاريخ الانطلاق</span>
                    <span class="font-bold text-slate-800 dark:text-slate-200 font-mono" x-text="requestData.departure_date"></span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px]">الوقت المفضل</span>
                    <span class="font-bold text-slate-800 dark:text-slate-200" x-text="requestData.departure_window"></span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px]">المقاعد المطلوبة</span>
                    <span class="font-bold text-slate-800 dark:text-slate-200" x-text="requestData.seats_needed"></span>
                </div>
            </div>

            <template x-if="requestData.notes">
                <p class="text-xs text-slate-500 bg-slate-50 dark:bg-slate-900/40 p-2.5 rounded-xl border border-slate-100 dark:border-slate-800" x-text="'ملاحظاتك: ' + requestData.notes"></p>
            </template>

            <template x-if="requestData.can_cancel && !isCancelWaiting">
                <button type="button" @click="cancelRequest()" :disabled="submitting" class="min-h-[44px] w-full rounded-2xl border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-sm font-bold disabled:opacity-50">
                    إلغاء الطلب
                </button>
            </template>
            <template x-if="requestData.can_cancel && isCancelWaiting">
                <p class="p-3.5 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700 text-xs leading-relaxed text-amber-900 dark:text-amber-100">
                    طلب الإلغاء محفوظ على هاتفك، ولم يصل إلى السائقين بعد. سنرسله عند عودة الإنترنت.
                </p>
            </template>
        </div>
    </template>

    <!-- Side-by-Side Offers Header -->
    <div class="flex items-center justify-between pt-2">
        <h2 class="text-sm font-black text-slate-800 dark:text-slate-100 flex items-center gap-1.5">
            <span>🏷️</span>
            <span>عروض السائقين المقدمة</span>
            <span class="text-xs px-2 py-0.5 rounded-full bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-300 font-bold" x-text="requestData ? requestData.offers.length : 0"></span>
        </h2>
        <span class="text-[11px] text-slate-400">قارن السعر والمركبة واختر الأنسب</span>
    </div>

    <!-- Empty Offers State -->
    <template x-if="requestData && requestData.status === 'open' && requestData.offers.length === 0">
        <div class="p-8 text-center bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 flex flex-col items-center gap-2">
            <span class="text-3xl">⏳</span>
            <p class="font-bold text-xs text-slate-700 dark:text-slate-200">في انتظار عروض السائقين الأولى</p>
            <p class="text-[11px] text-slate-400 max-w-xs">نخبر السائقين الذين يمر خطهم بالمكانين، ويرى كل السائقين طلبك في صفحتهم. تظهر العروض هنا تلقائياً.</p>
        </div>
    </template>

    <!-- Side-by-Side Offers List -->
    <div class="flex flex-col gap-4" x-show="requestData && requestData.offers.length > 0">
        <template x-for="offer in requestData ? requestData.offers : []" :key="offer.id">
            <div class="p-5 rounded-3xl bg-white dark:bg-slate-800 border flex flex-col gap-3.5 shadow-sm transition"
                :class="{
                    'border-emerald-500 ring-2 ring-emerald-500/20 bg-emerald-50/20 dark:bg-emerald-950/20': offer.status === 'accepted',
                    'border-slate-200 dark:border-slate-700': offer.status === 'pending',
                    'opacity-60 border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/50': offer.status === 'rejected'
                }">
                <!-- Top Header: Driver & Price -->
                <div class="flex items-start justify-between">
                    <!-- Driver Info -->
                    <div class="flex items-center gap-3">
                        <div class="w-12 h-12 rounded-2xl bg-teal-100 dark:bg-teal-900/50 border border-teal-200 dark:border-teal-700 flex items-center justify-center text-xl font-black text-teal-700 dark:text-teal-300">
                            👨‍✈️
                        </div>
                        <div>
                            <div class="flex items-center gap-1.5">
                                <span class="font-bold text-sm text-slate-800 dark:text-slate-100" x-text="offer.driver.name"></span>
                                <template x-if="offer.driver.rating && offer.driver.rating > 0">
                                    <span class="text-[11px] text-amber-500 flex items-center gap-0.5">
                                        <span>★</span>
                                        <span class="font-mono font-bold" x-text="offer.driver.rating"></span>
                                    </span>
                                </template>
                                <template x-if="!offer.driver.rating || offer.driver.rating === 0">
                                    <span class="text-[10px] font-bold px-1.5 py-0.5 rounded-md bg-teal-50 dark:bg-teal-950/60 text-teal-700 dark:text-teal-300">
                                        جديد
                                    </span>
                                </template>
                            </div>
                            <span class="text-[11px] text-slate-400 font-mono" x-text="'عرض مقدم: ' + gazaClock(offer.created_at)"></span>
                        </div>
                    </div>

                    <!-- Price in ILS -->
                    <div class="text-left">
                        <div class="flex items-baseline gap-1 text-teal-600 dark:text-teal-400 font-black">
                            <span class="text-2xl font-mono" x-text="offer.price_ils"></span>
                            <span class="text-xs">₪</span>
                        </div>
                        <span class="text-[10px] text-slate-400 block">شامل كامل المشوار</span>
                    </div>
                </div>

                <!-- Vehicle Details & Photo -->
                <template x-if="offer.vehicle">
                    <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 flex items-center justify-between gap-3">
                        <div class="flex flex-col gap-1 text-xs">
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-slate-700 dark:text-slate-300" x-text="offer.vehicle.type_arabic"></span>
                                <span class="text-[10px] text-slate-400">·</span>
                                <span class="text-slate-500" x-text="counted(offer.vehicle.seat_count, 'seats')"></span>
                            </div>
                            <span class="text-[11px] text-slate-400 font-mono" x-text="'لوحة: ' + offer.vehicle.license_plate"></span>
                        </div>

                        <!-- Recognition Photo -->
                        <template x-if="offer.vehicle.photo">
                            <button type="button" class="relative shrink-0" aria-label="تكبير صورة المركبة" @click="selectedPhoto = offer.vehicle.photo">
                                <img :src="offer.vehicle.photo" alt="صورة المركبة" class="w-16 h-12 object-cover rounded-xl border border-slate-200 dark:border-slate-700">
                                <span class="absolute bottom-0 right-0 bg-slate-900/70 text-[9px] text-white px-1 rounded-tl-md">معاينة</span>
                            </button>
                        </template>
                    </div>
                </template>

                <!-- Driver's Note -->
                <template x-if="offer.notes">
                    <p class="text-xs text-slate-600 dark:text-slate-300 italic bg-amber-50/50 dark:bg-amber-950/20 p-2.5 rounded-xl border border-amber-200/60 dark:border-amber-800/40" x-text="'ملاحظة السائق: ' + offer.notes"></p>
                </template>

                <!-- Status Badge (if accepted / rejected) -->
                <template x-if="offer.status === 'accepted'">
                    <div class="p-2.5 rounded-xl bg-emerald-100 dark:bg-emerald-950/60 text-emerald-800 dark:text-emerald-200 text-xs font-bold flex items-center justify-between">
                        <span class="flex items-center gap-1.5">
                            <span>✓</span>
                            <span>تم قبول هذا العرض وتأكيد المشوار</span>
                        </span>
                        <span class="text-[10px] text-emerald-700 dark:text-emerald-300">تمت مشاركة رقمك للتنسيق</span>
                    </div>
                </template>

                <template x-if="offer.status === 'rejected'">
                    <div class="p-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500 text-xs font-medium text-center"
                        x-text="requestData.accepted_offer_id ? 'تم اختيار عرض سائق آخر لهذا الطلب' : 'هذا العرض لم يعد متاحاً'"></div>
                </template>

                <!-- Action Buttons: Call, Chat & Accept -->
                <div class="pt-2 border-t border-slate-100 dark:border-slate-700/60 flex flex-wrap items-center gap-2">
                    <!-- Tap-to-Call Driver (Always available to rider on offers) -->
                    <template x-if="offer.driver.phone">
                        <a :href="'tel:' + offer.driver.phone" class="px-3 py-2 bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 border border-emerald-300 dark:border-emerald-800 text-xs font-bold rounded-xl flex items-center gap-1.5 transition active:scale-95 shadow-sm">
                            <span>📞</span>
                            <span>اتصال</span>
                        </a>
                    </template>

                    <!-- Direct Chat Thread Link -->
                    <a :href="'/chat/' + offer.id" class="flex-1 px-3 py-2 bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 text-slate-800 dark:text-slate-100 text-xs font-bold rounded-xl flex items-center justify-center gap-1.5 transition active:scale-95">
                        <span>💬</span>
                        <span>محادثة السائق</span>
                        <template x-if="offer.messages_count > 0">
                            <span class="px-1.5 py-0.2 rounded-full bg-teal-600 text-white text-[10px]" x-text="offer.messages_count"></span>
                        </template>
                    </a>

                    <!-- Accept Offer Button (Shown only when request is still open) -->
                    <template x-if="requestData.status === 'open' && offer.status === 'pending'">
                        <button @click="acceptOffer(offer)" :disabled="submitting" class="px-4 py-2 bg-teal-600 hover:bg-teal-700 text-white text-xs font-black rounded-xl shadow-sm transition active:scale-95 flex items-center gap-1">
                            <span>✓</span>
                            <span>قبول العرض</span>
                        </button>
                    </template>
                </div>
            </div>
        </template>
    </div>

    <!-- Vehicle Photo Modal -->
    <div x-show="selectedPhoto" x-cloak class="fixed inset-0 z-50 bg-slate-900/80 backdrop-blur-sm flex items-center justify-center p-4">
        <div @click.away="selectedPhoto = null" class="max-w-md w-full bg-white dark:bg-slate-800 rounded-3xl p-4 flex flex-col gap-3 shadow-2xl">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-slate-700 dark:text-slate-200">صورة التعرف على المركبة</span>
                <button @click="selectedPhoto = null" aria-label="إغلاق" class="text-slate-400 font-bold p-1">✕</button>
            </div>
            <img :src="selectedPhoto" alt="صورة المركبة" class="w-full h-64 object-cover rounded-2xl border border-slate-200 dark:border-slate-700">
        </div>
    </div>
</div>

<script>
function requestDetailState(requestId) {
    return {
        requestId: requestId,
        requestData: null,
        loading: true,
        submitting: false,
        loadProblem: null,
        savedAt: null,
        actionMessage: null,
        selectedPhoto: null,
        isCancelWaiting: false,

        init() {
            const readWaiting = () => {
                this.isCancelWaiting = outbox.find(`request-cancel-${this.requestId}`)?.isRefused === false;
            };
            outbox.addEventListener('change', readWaiting);
            outbox.addEventListener('sent', () => this.fetchDetails());
            readWaiting();

            const saved = savedCopies.find('request_' + this.requestId);
            if (saved) {
                this.requestData = saved.value;
                this.savedAt = saved.at;
                this.loading = false;
            }

            this.fetchDetails();

            // A new offer or a changed price shows up without a reload
            repeatEvery(10000, async () => {
                if (navigator.onLine && !this.submitting && ['open', 'accepted'].includes(this.requestData?.status)) {
                    await this.fetchDetails();
                }
            });

            window.addEventListener('online', () => this.fetchDetails());
            window.addEventListener('offline', () => this.fetchDetails());
        },

        show(request) {
            this.requestData = request;
            this.savedAt = Date.now();
            savedCopies.keep('request_' + this.requestId, request);
        },

        async fetchDetails() {
            const { ok, data, problem } = await server.get('/api/requests/' + this.requestId);
            this.loading = false;
            this.loadProblem = problem;
            if (ok) {
                this.show(data.request);
            }
        },

        async cancelRequest() {
            const warning = this.requestData.status === 'accepted'
                ? 'اتفقت مع سائق على هذا المشوار. هل تريد إلغاءه؟ سنخبر السائق.'
                : 'هل تريد إلغاء هذا الطلب؟ سنخبر السائقين الذين قدموا عروضاً.';
            if (!confirm(warning)) return;

            this.submitting = true;
            const { ok, isRefused, problem, data } = await outbox.add({
                id: `request-cancel-${this.requestId}`,
                label: 'إلغاء طلب مشوار',
                details: `${this.requestData.origin_name} إلى ${this.requestData.destination_name}`,
                url: `/api/requests/${this.requestId}/cancel`,
                body: {},
                whenRefused: { text: 'افتح الطلب', url: `/requests/${this.requestId}` }
            });
            this.submitting = false;

            if (ok) {
                this.show(data.request);
                this.actionMessage = data.message;
            } else if (isRefused) {
                alert('لم يُلغَ الطلب. ' + problem);
                this.fetchDetails();
            }
        },

        // The price goes along, so the server can say no when the driver has changed it since
        async acceptOffer({ id, price_ils, driver }) {
            if (!confirm(`هل تقبل عرض السائق ${driver.name} بسعر ${price_ils} ₪؟ سنخبر السائق ونشاركه رقم هاتفك للتنسيق.`)) {
                return;
            }

            this.submitting = true;
            const { ok, data, problem } = await server.post(`/api/requests/${this.requestId}/offers/${id}/accept`, { price_ils });
            this.submitting = false;

            if (ok) {
                this.show(data.request);
                this.actionMessage = '🎉 تم قبول العرض وتأكيد المشوار بنجاح! تم فتح بيانات التواصل مع السائق.';
            } else {
                alert('لم يتأكد قبول العرض. ' + problem);
                this.fetchDetails();
            }
        }
    };
}
</script>
@endsection
