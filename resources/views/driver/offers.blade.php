@extends('layouts.app')

@section('title', 'فرص وطلبات المشاوير الخاصة - مشوار')

@section('content')
<div class="p-4 flex flex-col gap-4 max-w-lg mx-auto" x-data="driverOffersState()">
    <!-- Header -->
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-black text-slate-800 dark:text-slate-100 flex items-center gap-2">
                <span>💼</span>
                <span>فرص المشاوير الخاصة</span>
            </h1>
            <p class="text-xs text-slate-500">طلبات مشاوير خاصة من الركاب يمكنك تقديم عروض أسعار عليها</p>
        </div>
        <button @click="fetchRequests()" class="p-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold hover:bg-slate-200 transition">
            🔄 تحديث
        </button>
    </div>

    <!-- Prominent Notification Banner for Accepted Offers -->
    <template x-if="acceptedJobsCount > 0">
        <div class="p-4 rounded-3xl bg-gradient-to-r from-emerald-600 to-teal-600 text-white shadow-md flex flex-col gap-2.5 transition">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="text-2xl animate-bounce">🎉</span>
                    <span class="font-black text-sm">تم قبول عرضك لمشوار خاص!</span>
                </div>
                <span class="px-2.5 py-1 rounded-full bg-white/20 text-xs font-bold font-mono" x-text="counted(acceptedJobsCount, 'specialTrips')"></span>
            </div>
            <p class="text-xs text-emerald-50 leading-relaxed">
                وافق الراكب على عرض السعر المقدم من طرفك. رقم هاتف الراكب ظاهر لك الآن، فاتصل به واتفقا على التفاصيل.
            </p>
            <div class="flex items-center gap-2 pt-1">
                <button @click="setTab('accepted')" class="px-3.5 py-1.5 bg-white text-emerald-800 font-bold text-xs rounded-xl hover:bg-emerald-50 transition shadow-sm flex items-center gap-1">
                    <span>عرض المشاوير المقبولة للتنفيذ</span>
                    <span>←</span>
                </button>
            </div>
        </div>
    </template>

    @include('layouts.load-problem', ['reload' => 'fetchRequests(pagination.current_page)'])

    <!-- Notification Toast -->
    <div x-show="notification" x-cloak class="p-4 rounded-2xl bg-teal-50 dark:bg-teal-950/40 border border-teal-300 dark:border-teal-700 text-teal-800 dark:text-teal-200 text-xs font-bold flex items-center justify-between">
        <span x-text="notification"></span>
        <button @click="notification = null" aria-label="إخفاء" class="px-2">✕</button>
    </div>

    <!-- Tab Filters (All, Accepted, Open) - Server-Side Filtering -->
    <div class="flex items-center gap-1.5 p-1 bg-slate-100 dark:bg-slate-800/80 rounded-2xl text-xs font-bold">
        <button @click="setTab('all')" :class="activeTab === 'all' ? 'bg-white dark:bg-slate-700 text-teal-600 dark:text-teal-400 shadow-sm' : 'text-slate-500 hover:text-slate-700'" class="flex-1 py-2 rounded-xl transition text-center">
            جميع الطلبات (<span x-text="pagination.total"></span>)
        </button>
        <button @click="setTab('accepted')" :class="activeTab === 'accepted' ? 'bg-white dark:bg-slate-700 text-emerald-600 dark:text-emerald-400 shadow-sm' : 'text-slate-500 hover:text-slate-700'" class="flex-1 py-2 rounded-xl transition text-center flex items-center justify-center gap-1">
            <span>المقبولة للتنفيذ</span>
            <template x-if="acceptedJobsCount > 0">
                <span class="px-1.5 py-0.2 rounded-full bg-emerald-600 text-white text-[10px]" x-text="acceptedJobsCount"></span>
            </template>
        </button>
        <button @click="setTab('open')" :class="activeTab === 'open' ? 'bg-white dark:bg-slate-700 text-teal-600 dark:text-teal-400 shadow-sm' : 'text-slate-500 hover:text-slate-700'" class="flex-1 py-2 rounded-xl transition text-center">
            فرص متاحة (<span x-text="openOpportunitiesCount"></span>)
        </button>
    </div>

    <!-- Loading State -->
    <div x-show="loading && requests.length === 0" class="p-12 text-center text-slate-400 text-xs">
        <span class="text-3xl block mb-2 animate-bounce">⏳</span>
        جاري تحميل طلبات المشاوير الخاصة...
    </div>

    <!-- Empty State -->
    <div x-show="!loading && !loadProblem && requests.length === 0" class="p-8 text-center bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 flex flex-col items-center gap-3">
        <span class="text-4xl">📭</span>
        <h3 class="font-bold text-sm text-slate-700 dark:text-slate-200" x-text="activeTab === 'accepted' ? 'لا توجد مشاوير مقبولة حالياً' : 'لا توجد طلبات مشاوير خاصة مفتوحة حالياً'"></h3>
        <p class="text-xs text-slate-400 max-w-xs">ستظهر هنا أي طلبات ينشرها الركاب للتنقل بين مدن ومناطق قطاع غزة فور نشرها.</p>
    </div>

    <!-- Requests List -->
    <div class="flex flex-col gap-4">
        <template x-for="r in requests" :key="r.id">
            <div class="p-5 rounded-3xl bg-white dark:bg-slate-800 border flex flex-col gap-3.5 shadow-sm transition"
                :class="{
                    'border-emerald-500 ring-2 ring-emerald-500/20 bg-emerald-50/10 dark:bg-emerald-950/10': r.is_accepted,
                    'border-slate-200 dark:border-slate-700': !r.is_accepted
                }">
                <!-- Header: Route & Status -->
                <div class="flex items-start justify-between">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="font-black text-sm text-slate-800 dark:text-slate-100" x-text="r.origin_name"></span>
                            <span class="text-slate-400 text-xs">←</span>
                            <span class="font-black text-sm text-slate-800 dark:text-slate-100" x-text="r.destination_name"></span>
                        </div>
                        <div class="flex items-center gap-2 text-[11px] text-slate-400 mt-1">
                            <span>الراكب: <b class="text-slate-600 dark:text-slate-300" x-text="r.rider_name"></b></span>
                            <span>•</span>
                            <span x-text="counted(r.offers_count, 'offers')"></span>
                        </div>
                    </div>

                    <!-- Badge -->
                    <template x-if="r.my_offer">
                        <span class="text-xs px-2.5 py-1 rounded-full font-bold"
                            :class="{
                                'bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-300': r.my_offer.status === 'pending',
                                'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 ring-2 ring-emerald-500': r.my_offer.status === 'accepted' || r.is_accepted,
                                'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300': r.my_offer.status === 'rejected'
                            }"
                            x-text="r.is_accepted ? 'تم قبول عرضك ✓' : r.my_offer.status_arabic">
                        </span>
                    </template>
                    <template x-if="!r.my_offer">
                        <span class="text-xs px-2.5 py-1 rounded-full font-bold bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300">
                            فرصة جديدة
                        </span>
                    </template>
                </div>

                <!-- Schedule & Seats Details -->
                <div class="grid grid-cols-3 gap-2 text-xs p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-center">
                    <div>
                        <span class="text-slate-400 block text-[10px]">تاريخ المشوار</span>
                        <span class="font-bold text-slate-700 dark:text-slate-300 font-mono" x-text="r.departure_date"></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[10px]">الوقت المفضل</span>
                        <span class="font-bold text-slate-700 dark:text-slate-300" x-text="r.departure_window"></span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[10px]">المقاعد المطلوبة</span>
                        <span class="font-bold text-slate-700 dark:text-slate-300" x-text="counted(r.seats_needed, 'seats')"></span>
                    </div>
                </div>

                <template x-if="r.notes">
                    <p class="text-xs text-slate-500 italic bg-slate-50 dark:bg-slate-900/40 p-2.5 rounded-xl border border-slate-100 dark:border-slate-800" x-text="'ملاحظة الراكب: ' + r.notes"></p>
                </template>

                <!-- If My Offer Accepted: Reveal Rider Phone & Call Button & Complete Action -->
                <template x-if="r.is_accepted && r.status === 'accepted'">
                    <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-300 dark:border-emerald-700 flex flex-col gap-2.5">
                        <div class="flex items-center justify-between">
                            <span class="font-black text-xs text-emerald-800 dark:text-emerald-200 flex items-center gap-1.5">
                                <span>🎉</span>
                                <span>تم قبول عرضك وتأكيد هذا المشوار!</span>
                            </span>
                            <span class="font-mono font-black text-sm text-emerald-700 dark:text-emerald-300" x-text="(r.my_offer ? r.my_offer.price_ils : '') + ' ₪'"></span>
                        </div>
                        <p class="text-[11px] text-emerald-700 dark:text-emerald-300">
                            اتصل بالراكب قبل أن تتحرك:
                        </p>
                        <div class="flex items-center justify-between pt-1">
                            <span class="font-mono font-bold text-sm text-slate-800 dark:text-slate-100" x-text="r.rider_phone"></span>
                            <a :href="'tel:' + r.rider_phone" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl shadow-sm transition active:scale-95 flex items-center gap-1.5">
                                <span>📞</span>
                                <span>اتصال بالراكب</span>
                            </a>
                        </div>
                        <div class="pt-2 border-t border-emerald-200 dark:border-emerald-800/60 flex items-center justify-end">
                            <button @click="completeTrip(r.id)" class="px-3.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-xl shadow-sm transition active:scale-95 flex items-center gap-1">
                                <span>🏁</span>
                                <span>إنهاء المشوار بعد الوصول</span>
                            </button>
                        </div>
                    </div>
                </template>

                <template x-if="r.status === 'completed'">
                    <div class="p-3 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold text-center">
                        ✓ اكتمل هذا المشوار بنجاح
                    </div>
                </template>

                <template x-if="waitingOffer(r)">
                    <p class="text-sm font-bold text-amber-800 dark:text-amber-200">عرضك (<span x-text="waitingOffer(r).price_ils + ' ₪'"></span>) ينتظر الإرسال، ولم يصل للراكب بعد.</p>
                </template>

                <!-- Actions Bar -->
                <div class="pt-2 border-t border-slate-100 dark:border-slate-700/60 flex items-center justify-between gap-2">
                    <template x-if="r.my_offer">
                        <div class="flex items-center gap-2 w-full">
                            <div class="flex-1 flex items-center gap-1.5 text-xs text-slate-600 dark:text-slate-300">
                                <span>عرضك:</span>
                                <span class="font-mono font-black text-sm text-teal-600 dark:text-teal-400" x-text="r.my_offer.price_ils + ' ₪'"></span>
                            </div>

                            <!-- Chat Link -->
                            <a :href="'/chat/' + r.my_offer.id" class="px-3 py-2 bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 text-slate-800 dark:text-slate-100 text-xs font-bold rounded-xl flex items-center gap-1.5 transition active:scale-95">
                                <span>💬</span>
                                <span>محادثة الراكب</span>
                            </a>

                            <!-- Update Offer if Pending -->
                            <template x-if="r.my_offer.status === 'pending' && r.status === 'open'">
                                <button @click="openOfferModal(r)" class="px-3 py-2 bg-teal-50 dark:bg-teal-950/60 text-teal-700 dark:text-teal-300 hover:bg-teal-100 border border-teal-200 dark:border-teal-800 text-xs font-bold rounded-xl transition active:scale-95">
                                    تعديل العرض
                                </button>
                            </template>
                        </div>
                    </template>

                    <template x-if="!r.my_offer && r.status === 'open'">
                        <div class="flex items-center justify-end w-full">
                            <button @click="openOfferModal(r)" class="px-4 py-2 bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold rounded-xl shadow-sm transition active:scale-95 flex items-center gap-1.5">
                                <span>🏷️</span>
                                <span>تقديم عرض سعر</span>
                            </button>
                        </div>
                    </template>
                </div>
            </div>
        </template>
    </div>

    <!-- Pagination Controls (Powered directly by Laravel Controller Pagination) -->
    <div x-show="pagination.last_page > 1" class="flex flex-col sm:flex-row items-center justify-between gap-3 p-3.5 bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 shadow-sm text-xs mt-1">
        <div class="text-slate-500 font-medium">
            عرض <span class="font-black text-slate-800 dark:text-slate-200 font-mono" x-text="pagination.from || 1"></span> إلى <span class="font-black text-slate-800 dark:text-slate-200 font-mono" x-text="pagination.to || requests.length"></span> من أصل <span class="font-black text-teal-600 dark:text-teal-400 font-mono" x-text="pagination.total"></span> طلب
        </div>
        <div class="flex items-center gap-1.5">
            <button 
                @click="changePage(pagination.current_page - 1)" 
                :disabled="pagination.current_page <= 1"
                class="px-3.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 font-bold hover:bg-slate-50 dark:hover:bg-slate-700 disabled:opacity-40 disabled:cursor-not-allowed transition"
            >
                السابق
            </button>
            <span class="px-3 py-1 rounded-xl bg-slate-100 dark:bg-slate-700 font-bold font-mono text-teal-700 dark:text-teal-300">
                <span x-text="pagination.current_page"></span> / <span x-text="pagination.last_page"></span>
            </span>
            <button 
                @click="changePage(pagination.current_page + 1)" 
                :disabled="pagination.current_page >= pagination.last_page"
                class="px-3.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 font-bold hover:bg-slate-50 dark:hover:bg-slate-700 disabled:opacity-40 disabled:cursor-not-allowed transition"
            >
                التالي
            </button>
        </div>
    </div>

    <!-- Submit / Edit Offer Modal -->
    <div x-show="showOfferModal" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-0 sm:p-4">
        <div @click.away="showOfferModal = false" class="w-full max-w-lg bg-white dark:bg-slate-800 rounded-t-3xl sm:rounded-3xl p-6 border border-slate-200 dark:border-slate-700 flex flex-col gap-4 shadow-2xl">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-700">
                <div class="flex items-center gap-2">
                    <span class="text-xl">🏷️</span>
                    <h2 class="text-base font-black text-slate-800 dark:text-slate-100">تقديم عرض سعر للمشوار</h2>
                </div>
                <button @click="showOfferModal = false" aria-label="إغلاق" class="text-slate-400 font-bold p-1">✕</button>
            </div>

            <template x-if="activeRequest">
                <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs flex items-center justify-between">
                    <div>
                        <span class="font-bold text-slate-700 dark:text-slate-300" x-text="activeRequest.origin_name + ' ← ' + activeRequest.destination_name"></span>
                        <span class="text-[11px] text-slate-400 block" x-text="'المقاعد: ' + activeRequest.seats_needed + ' · التاريخ: ' + activeRequest.departure_date"></span>
                    </div>
                </div>
            </template>

            <form @submit.prevent="submitOffer" class="flex flex-col gap-3">
                <div>
                    <label for="offer-price" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">عرض السعر المطلوب (شيكل - ₪)</label>
                    <div class="relative">
                        <input type="text" inputmode="decimal" id="offer-price" x-model="offerForm.price_ils" pattern="\d+(\.\d{1,2})?" title="اكتب السعر بالأرقام، مثل 70" required placeholder="مثال: 70" class="w-full h-11 px-3 pe-10 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-base font-mono font-bold focus:ring-2 focus:ring-teal-500 outline-none">
                        <span class="absolute end-3 top-3 text-xs font-bold text-slate-400">₪</span>
                    </div>
                    <span class="text-xs text-slate-500 dark:text-slate-400 mt-1 block">من {{ \App\Models\SpecialOffer::MIN_PRICE }} إلى {{ \App\Models\SpecialOffer::MAX_PRICE }} ₪. السعر شامل كامل المشوار لجميع المقاعد المطلوبة</span>
                    <p x-show="priceProblem" x-text="priceProblem" role="alert" class="mt-1 text-sm font-bold text-rose-700 dark:text-rose-300"></p>
                </div>

                <div>
                    <label for="offer-notes" class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">ملاحظات العرض (اختياري)</label>
                    <textarea id="offer-notes" x-model="offerForm.notes" rows="2" placeholder="مثال: سيارة خاصة مكيفة وجاهز للتحرك في الوقت المحدد مع حقائبكم" class="w-full p-3 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-xs focus:ring-2 focus:ring-teal-500 outline-none"></textarea>
                </div>

                <div class="pt-2 flex items-center gap-2">
                    <button type="button" @click="showOfferModal = false" class="flex-1 h-11 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 font-bold text-xs rounded-xl hover:bg-slate-200 transition">
                        إلغاء
                    </button>
                    <button type="submit" :disabled="submitting" class="flex-1 h-11 bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs rounded-xl shadow-sm transition active:scale-95 flex items-center justify-center gap-1.5">
                        <span x-show="!submitting">إرسال العرض للراكب</span>
                        <span x-show="submitting" class="animate-spin">⏳</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function driverOffersState() {
    return {
        requests: [],
        activeTab: 'all',
        acceptedJobsCount: null,
        openOpportunitiesCount: 0,
        loading: true,
        submitting: false,
        notification: null,
        loadProblem: null,
        savedAt: null,
        waiting: [],
        showOfferModal: false,
        activeRequest: null,
        offerForm: {
            price_ils: '',
            notes: ''
        },
        priceProblem: null,
        pagination: {
            current_page: 1,
            last_page: 1,
            total: 0,
            from: 1,
            to: 8
        },

        init() {
            this.fetchRequests(1);

            // Poll every 8 seconds to catch accepted offers and notifications
            repeatEvery(8000, async () => {
                if (!this.submitting && !this.showOfferModal) {
                    await this.fetchRequests(this.pagination.current_page);
                }
            });

            this.refreshWaiting();
            outbox.addEventListener('change', () => this.refreshWaiting());
            outbox.addEventListener('sent', () => this.fetchRequests(this.pagination.current_page));
            window.addEventListener('online', () => this.fetchRequests(this.pagination.current_page));
        },

        refreshWaiting() {
            this.waiting = outbox.items.filter(item => !item.isRefused);
        },

        // The offer for this request that has not reached the server yet
        waitingOffer(request) {
            return this.waiting.find(item => item.id === `offer-${request.id}`)?.body;
        },

        setTab(tab) {
            this.activeTab = tab;
            this.requests = [];
            this.loading = true;
            this.fetchRequests(1);
        },

        changePage(p) {
            if (p >= 1 && p <= this.pagination.last_page) {
                this.fetchRequests(p);
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        },

        async fetchRequests(page = 1) {
            const tab = this.activeTab;
            const params = new URLSearchParams({ page, tab });
            const { ok, data, problem } = await server.get(`{{ route('api.requests.index') }}?${params.toString()}`);

            // The driver has opened another tab meanwhile
            if (tab !== this.activeTab) return;

            this.loading = false;
            this.loadProblem = problem;
            if (!ok) return;

            const prevCount = this.acceptedJobsCount;
            this.requests = data.requests;
            this.savedAt = Date.now();
            this.acceptedJobsCount = data.accepted_jobs_count || 0;
            this.openOpportunitiesCount = data.open_opportunities_count || 0;
            this.pagination = {
                current_page: data.current_page || page,
                last_page: data.last_page || 1,
                total: data.total ?? data.count,
                from: data.from || 1,
                to: data.to || data.count
            };

            // Only an offer that was accepted while the page is open. Older ones are in the banner.
            if (prevCount !== null && this.acceptedJobsCount > prevCount) {
                this.notification = '🎉 تنبيه جديد: وافق الراكب على عرض السعر المقدم من طرفك!';
            }
        },

        openOfferModal(request) {
            this.activeRequest = request;
            const offer = this.waitingOffer(request) ?? request.my_offer;
            this.offerForm.price_ils = offer?.price_ils ?? '';
            this.priceProblem = null;
            this.offerForm.notes = offer?.notes || '';
            this.showOfferModal = true;
        },

        async submitOffer() {
            if (!this.activeRequest || this.submitting) return;

            const price = readAmount(this.offerForm.price_ils);
            if (price === null || price < {{ \App\Models\SpecialOffer::MIN_PRICE }} || price > {{ \App\Models\SpecialOffer::MAX_PRICE }}) {
                this.priceProblem = 'اكتب سعراً من {{ \App\Models\SpecialOffer::MIN_PRICE }} إلى {{ \App\Models\SpecialOffer::MAX_PRICE }} ₪.';
                return;
            }

            this.priceProblem = null;
            this.submitting = true;

            const { ok, isRefused, problem } = await outbox.add({
                id: `offer-${this.activeRequest.id}`,
                label: 'عرض سعر',
                details: `${this.offerForm.price_ils} ₪، من ${this.activeRequest.origin_name} إلى ${this.activeRequest.destination_name}`,
                url: `/api/requests/${this.activeRequest.id}/offers`,
                body: { ...this.offerForm }
            });
            this.submitting = false;

            if (isRefused) {
                alert(problem);
                return;
            }

            this.showOfferModal = false;
            this.notification = ok
                ? '🎉 تم إرسال عرض السعر للراكب بنجاح!'
                : 'لم يصل عرضك للراكب بعد. حفظناه على هاتفك وسنرسله عند عودة الإنترنت.';
        },

        async completeTrip(requestId) {
            if (!confirm('هل أنت متأكد من إنهاء هذا المشوار الخاص وتأكيد وصول الركاب؟')) return;

            const { ok, problem } = await server.post(`/api/requests/${requestId}/complete`);
            if (ok) {
                this.notification = '🏁 تم إنهاء المشوار وتأكيد الوصول بنجاح! يمكنك مراجعة الأرباح في سجل الرحلات.';
                this.fetchRequests(this.pagination.current_page);
            } else {
                alert('لم يتم إنهاء المشوار. ' + problem);
            }
        }
    };
}
</script>
@endsection
