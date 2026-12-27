@extends('layouts.app')

@section('title', 'طلبات المشاوير الخاصة - مشوار')

@section('content')
<div class="flex flex-col" x-data="driverOffersState()">
    <div class="px-4 pt-2 flex items-center justify-between gap-3">
        <h1 class="text-xl font-extrabold">طلبات المشاوير الخاصة</h1>
        <button type="button" @click="fetchRequests()" class="text-button"><x-icon name="refresh" class="size-5" /> تحديث</button>
    </div>
    <p class="px-4 pb-3 text-sm text-soft">ينشر الركاب مشاويرهم هنا، وتعرض أنت السعر.</p>

    <template x-if="acceptedJobsCount > 0 && activeTab !== 'accepted'">
        <section class="notice border-t border-t-edge border-b border-b-edge flex items-center justify-between gap-3">
            <p><b>قبل الركاب عرضك:</b> <span x-text="counted(acceptedJobsCount, 'specialTrips')"></span>. ترى رقم الراكب الآن.</p>
            <button type="button" @click="setTab('accepted')" class="button-second shrink-0">اعرضها</button>
        </section>
    </template>

    @include('layouts.load-problem', ['reload' => 'fetchRequests(pagination.current_page)'])

    <div x-show="notification" x-cloak role="status" class="notice border-b border-b-edge flex items-center justify-between gap-3">
        <span class="font-semibold" x-text="notification"></span>
        <button type="button" @click="notification = null" aria-label="إخفاء" class="icon-button"><x-icon name="close" /></button>
    </div>

    <div role="group" aria-label="أي طلبات" class="px-4 py-3 grid grid-cols-3 gap-2">
        <button type="button" @click="setTab('all')" :aria-pressed="activeTab === 'all'" class="choice px-1">الكل</button>
        <button type="button" @click="setTab('open')" :aria-pressed="activeTab === 'open'" class="choice px-1">متاحة <span x-text="openOpportunitiesCount || ''"></span></button>
        <button type="button" @click="setTab('accepted')" :aria-pressed="activeTab === 'accepted'" class="choice px-1">قُبل عرضي <span x-text="acceptedJobsCount || ''"></span></button>
    </div>

    <p x-show="loading && requests.length === 0" role="status" class="p-4 text-soft">نحمّل الطلبات...</p>
    <p x-show="!loading && !loadProblem && requests.length === 0" class="p-4" x-text="activeTab === 'accepted' ? 'لا مشاوير مقبولة الآن.' : 'لا طلبات الآن. تظهر هنا عندما ينشرها الركاب.'"></p>

    <div x-show="requests.length > 0" class="border-t border-edge">
        <template x-for="r in requests" :key="r.id">
            <article class="part flex flex-col gap-3">
                <div>
                    <h2 class="text-lg font-extrabold" x-text="'من ' + r.origin_name + ' إلى ' + r.destination_name"></h2>
                    <p><span x-text="dayText(r.departure_date)"></span>، <span x-text="r.departure_window"></span>، <span x-text="counted(r.seats_needed, 'seats')"></span></p>
                    <p class="text-sm text-soft"><span x-text="r.rider_name"></span>، <span x-text="r.offers_count > 0 ? counted(r.offers_count, 'offers') : 'لا عروض بعد'"></span></p>
                    <b x-show="r.my_offer || r.is_accepted" :class="r.my_offer?.status === 'rejected' ? 'text-soft' : 'text-road'" x-text="r.is_accepted ? 'قُبل عرضك' : r.my_offer?.status_arabic"></b>
                </div>

                <p x-show="r.notes" class="notice bg-ground" x-text="r.notes"></p>

                <template x-if="r.is_accepted && r.status === 'accepted'">
                    <div class="flex flex-col gap-2.5">
                        <p><b x-text="(r.my_offer ? r.my_offer.price_ils : '') + ' ₪'"></b>. اتصل بالراكب قبل أن تتحرك.</p>
                        <a :href="dialLink(r.rider_phone)" class="button"><x-icon name="phone" /> <span>اتصل <span dir="ltr" x-text="r.rider_phone"></span></span></a>
                        <button type="button" @click="completeTrip(r.id)" class="button-second">وصلنا، أنهِ المشوار</button>
                    </div>
                </template>

                <p x-show="r.status === 'completed'" class="flex items-center gap-2 font-bold text-road"><x-icon name="check" class="size-5" /> اكتمل هذا المشوار</p>

                <template x-if="waitingOffer(r)">
                    <p class="font-bold">عرضك (<span x-text="waitingOffer(r).price_ils + ' ₪'"></span>) ينتظر الإرسال، ولم يصل للراكب بعد.</p>
                </template>

                <template x-if="r.my_offer && !r.is_accepted">
                    <p>عرضك: <b class="text-lg" x-text="r.my_offer.price_ils + ' ₪'"></b></p>
                </template>
                <div x-show="r.my_offer" class="flex gap-2.5">
                    <a :href="'/chat/' + r.my_offer?.id" class="button-second flex-1 px-2"><x-icon name="chat" class="size-5" /> محادثة الراكب</a>
                    <button type="button" x-show="r.my_offer?.status === 'pending' && r.status === 'open'" @click="openOfferModal(r)" class="button-second flex-1 px-2">غيّر السعر</button>
                </div>
                <button type="button" x-show="!r.my_offer && r.status === 'open'" @click="openOfferModal(r)" class="button">اعرض سعرك</button>
            </article>
        </template>
    </div>

    @include('layouts.page-buttons')

    <div x-show="showOfferModal" x-cloak @keydown.escape.window="showOfferModal = false" class="sheet">
        <div role="dialog" aria-modal="true" aria-labelledby="offer-title" @click.outside="showOfferModal = false" class="flex flex-col gap-4">
            <div class="flex items-center justify-between gap-3">
                <h2 id="offer-title" class="text-xl font-extrabold">سعرك للمشوار</h2>
                <button type="button" @click="showOfferModal = false" aria-label="إغلاق" class="icon-button"><x-icon name="close" /></button>
            </div>

            <template x-if="activeRequest">
                <p>
                    <b x-text="'من ' + activeRequest.origin_name + ' إلى ' + activeRequest.destination_name"></b>
                    <span class="block text-soft" x-text="dayText(activeRequest.departure_date) + '، ' + counted(activeRequest.seats_needed, 'seats')"></span>
                </p>
            </template>

            <form @submit.prevent="submitOffer" class="flex flex-col gap-4">
                <div class="flex flex-col gap-1">
                    <label for="offer-price" class="font-bold">السعر للمشوار كله (₪)</label>
                    <input type="text" inputmode="decimal" autocomplete="off" id="offer-price" x-model="offerForm.price_ils" pattern="\d+(\.\d{1,2})?" title="اكتب السعر بالأرقام، مثل 70" required aria-describedby="offer-price-note" class="field text-lg font-bold">
                    <p id="offer-price-note" class="text-sm text-soft">لكل المقاعد معاً، من {{ \App\Models\SpecialOffer::MIN_PRICE }} إلى {{ \App\Models\SpecialOffer::MAX_PRICE }} ₪.</p>
                    <p x-show="priceProblem" x-text="priceProblem" role="alert" class="font-bold text-warn"></p>
                </div>

                <label class="flex flex-col gap-1 font-bold">
                    ملاحظة للراكب (اختياري)
                    <textarea x-model="offerForm.notes" rows="2" placeholder="مثال: سيارة مكيفة، وفيها مكان للحقائب" class="field"></textarea>
                </label>

                <button type="submit" :disabled="submitting" class="button" x-text="submitting ? 'نرسل العرض...' : 'أرسل العرض'">أرسل العرض</button>
            </form>
        </div>
    </div>
</div>

<script nonce="{{ Vite::cspNonce() }}">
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
                this.notification = 'وافق الراكب على عرض السعر المقدم من طرفك!';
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
                ? 'تم إرسال عرض السعر للراكب بنجاح!'
                : 'لم يصل عرضك للراكب بعد. حفظناه على هاتفك وسنرسله عند عودة الإنترنت.';
        },

        async completeTrip(requestId) {
            if (!confirm('هل أنت متأكد من إنهاء هذا المشوار الخاص وتأكيد وصول الركاب؟')) return;

            const { ok, problem } = await server.post(`/api/requests/${requestId}/complete`);
            if (ok) {
                this.notification = 'تم إنهاء المشوار وتأكيد الوصول بنجاح! يمكنك مراجعة الأرباح في سجل الرحلات.';
                this.fetchRequests(this.pagination.current_page);
            } else {
                alert('لم يتم إنهاء المشوار. ' + problem);
            }
        }
    };
}
</script>
@endsection
