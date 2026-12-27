@extends('layouts.app')

@section('title', 'عروض السائقين - مشوار')

@section('content')
<div class="flex flex-col" x-data="requestDetailState(@js((int) $id))">
    <a href="{{ route('rides.requests') }}" class="text-button self-start px-4">→ كل مشاويرك</a>

    @include('layouts.load-problem', ['reload' => 'fetchDetails()'])

    <div x-show="actionMessage" x-cloak role="status" class="notice border-b border-b-edge flex items-center justify-between gap-3">
        <span class="font-semibold" x-text="actionMessage"></span>
        <button type="button" @click="actionMessage = null" aria-label="إخفاء" class="icon-button"><x-icon name="close" /></button>
    </div>

    <h1 class="sr-only">طلب مشوار خاص رقم {{ $id }}</h1>
    <p x-show="loading && !requestData" role="status" class="p-4 text-soft">نحمّل الطلب والعروض...</p>

    <template x-if="requestData">
        <section aria-label="طلبك" class="part border-t flex flex-col gap-3">
            <div>
                <h2 class="text-lg font-extrabold" x-text="'من ' + requestData.origin_name + ' إلى ' + requestData.destination_name"></h2>
                <p><span x-text="dayText(requestData.departure_date)"></span>، <span x-text="requestData.departure_window"></span>، <span x-text="counted(requestData.seats_needed, 'seats')"></span></p>
                <b :class="['open', 'accepted'].includes(requestData.status) ? 'text-road' : 'text-soft'" x-text="requestData.status_arabic"></b>
            </div>
            <p x-show="requestData.notes" class="notice bg-ground" x-text="requestData.notes"></p>

            <template x-if="requestData.can_cancel && !isCancelWaiting">
                <button type="button" @click="cancelRequest()" :disabled="submitting" class="button-stop">إلغاء الطلب</button>
            </template>
            <template x-if="requestData.can_cancel && isCancelWaiting">
                <p class="notice bg-ground">طلب الإلغاء محفوظ على هاتفك، ولم يصل إلى السائقين بعد. سنرسله عند عودة الإنترنت.</p>
            </template>
        </section>
    </template>

    <h2 x-show="requestData" x-cloak class="px-4 pt-4 pb-2 text-lg font-extrabold" x-text="requestData?.offers.length ? 'العروض: ' + counted(requestData.offers.length, 'offers') : 'العروض'"></h2>

    <template x-if="requestData && requestData.status === 'open' && requestData.offers.length === 0">
        <p class="px-4">لا عروض بعد. نخبر السائقين الذين يمر خطهم بالمكانين، ويرى كل السائقين طلبك في صفحتهم. تظهر العروض هنا وحدها.</p>
    </template>

    <p x-show="requestData && requestData.status === 'open' && requestData.offers.length > 0" class="px-4 pb-3">يظهر رقم السائق بعد أن تقبل عرضه. قبل ذلك، اتفقا في المحادثة.</p>

    <div x-show="requestData && requestData.offers.length > 0" class="border-t border-edge">
        <template x-for="offer in requestData ? requestData.offers : []" :key="offer.id">
            <article class="part flex flex-col gap-3" :class="offer.status === 'rejected' && 'bg-ground'">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-extrabold" x-text="offer.driver.name"></h3>
                        <p class="text-sm text-soft" x-text="offer.driver.rating > 0 ? `تقييمه ${offer.driver.rating} من 5` : 'سائق جديد'"></p>
                    </div>
                    <p class="shrink-0 text-end">
                        <b class="block text-2xl font-extrabold" x-text="offer.price_ils + ' ₪'"></b>
                        <span class="text-sm text-soft">للمشوار كله</span>
                    </p>
                </div>

                <template x-if="offer.vehicle">
                    <div class="flex items-center justify-between gap-3">
                        <p><span x-text="offer.vehicle.type_arabic"></span>، <span x-text="counted(offer.vehicle.seat_count, 'seats')"></span><span class="block text-sm text-soft" x-text="'اللوحة: ' + offer.vehicle.license_plate"></span></p>
                        <template x-if="offer.vehicle.photo">
                            <button type="button" class="shrink-0" aria-label="كبّر صورة المركبة" @click="selectedPhoto = offer.vehicle.photo">
                                <img :src="offer.vehicle.photo" alt="صورة المركبة" class="w-24 h-16 object-cover rounded-xl border border-edge">
                            </button>
                        </template>
                    </div>
                </template>

                <p x-show="offer.notes" class="notice bg-ground" x-text="offer.notes"></p>

                <p x-show="offer.status === 'accepted'" class="font-bold text-road">قبلت هذا العرض. يرى كل منكما رقم الآخر الآن.</p>
                <p x-show="offer.status === 'rejected'" class="text-soft" x-text="requestData.accepted_offer_id ? 'اخترت عرض سائق آخر.' : 'هذا العرض لم يعد متاحاً.'"></p>

                <template x-if="requestData.status === 'open' && offer.status === 'pending'">
                    <button type="button" @click="acceptOffer(offer)" :disabled="submitting" class="button">اقبل هذا العرض</button>
                </template>
                <div class="flex gap-2.5">
                    <a :href="'/chat/' + offer.id" class="button-second flex-1 px-2"><x-icon name="chat" class="size-5" /> <span>محادثة <span x-text="offer.messages_count || ''"></span></span></a>
                    <template x-if="offer.driver.phone">
                        <a :href="dialLink(offer.driver.phone)" class="button-second flex-1 px-2"><x-icon name="phone" class="size-5" /> اتصل</a>
                    </template>
                </div>
            </article>
        </template>
    </div>

    <div x-show="selectedPhoto" x-cloak @keydown.escape.window="selectedPhoto = null" class="sheet">
        <div role="dialog" aria-modal="true" aria-labelledby="photo-title" @click.outside="selectedPhoto = null" class="flex flex-col gap-3">
            <div class="flex items-center justify-between gap-3">
                <h2 id="photo-title" class="text-xl font-extrabold">صورة المركبة</h2>
                <button type="button" @click="selectedPhoto = null" aria-label="إغلاق" class="icon-button"><x-icon name="close" /></button>
            </div>
            <img :src="selectedPhoto" alt="صورة المركبة" class="w-full h-64 object-cover rounded-xl border border-edge">
        </div>
    </div>
</div>

<script nonce="{{ Vite::cspNonce() }}">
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
            if (!confirm(`هل تقبل عرض السائق ${driver.name} بسعر ${price_ils} ₪؟ سنخبر السائق، ويرى كل منكما رقم الآخر.`)) {
                return;
            }

            this.submitting = true;
            const { ok, data, problem } = await server.post(`/api/requests/${this.requestId}/offers/${id}/accept`, { price_ils });
            this.submitting = false;

            if (ok) {
                this.show(data.request);
                this.actionMessage = 'قبلت العرض وتأكد المشوار. رقم السائق ظاهر لك الآن.';
            } else {
                alert('لم يتأكد قبول العرض. ' + problem);
                this.fetchDetails();
            }
        }
    };
}
</script>
@endsection
