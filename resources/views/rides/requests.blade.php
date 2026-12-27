@extends('layouts.app')

@section('title', 'المشاوير الخاصة - مشوار')

@section('content')
<div class="flex flex-col" x-data="specialRequestsState()">
    <div class="px-4 pt-3 pb-3">
        <h1 class="text-xl font-extrabold">المشاوير الخاصة</h1>
        <p class="text-sm text-soft">اكتب مشوارك، ويعرض السائقون أسعارهم، وتختار أنت.</p>
        <button type="button" @click="showCreateModal = true" class="button w-full mt-3"><x-icon name="plus" /> مشوار جديد</button>
    </div>

    @include('layouts.load-problem', ['reload' => 'fetchRequests(pagination.current_page)'])

    <p x-show="loading && requests.length === 0" role="status" class="p-4 text-soft">نحمّل مشاويرك...</p>
    <p x-show="!loading && !loadProblem && requests.length === 0" class="p-4">لم تنشر أي مشوار بعد. ينفعك هذا إذا أردت مركبة لك وحدك، أو لمجموعة في وقت محدد.</p>

    <div x-show="requests.length > 0" class="border-t border-edge">
        <template x-for="r in requests" :key="r.id">
            <article class="part flex flex-col gap-3">
                <div>
                    <h2 class="text-lg font-extrabold" x-text="'من ' + r.origin_name + ' إلى ' + r.destination_name"></h2>
                    <p><span x-text="dayText(r.departure_date)"></span>، <span x-text="r.departure_window"></span>، <span x-text="counted(r.seats_needed, 'seats')"></span></p>
                    <b :class="['open', 'accepted'].includes(r.status) ? 'text-road' : 'text-soft'" x-text="r.status_arabic"></b>
                </div>
                <p x-show="r.notes" class="notice bg-ground" x-text="r.notes"></p>
                <a :href="'/requests/' + r.id" class="button-second" x-text="r.offers_count > 0 ? 'افتح العروض: ' + counted(r.offers_count, 'offers') : 'افتح الطلب، لا عروض بعد'"></a>
            </article>
        </template>
    </div>

    @include('layouts.page-buttons')

    <div x-show="showCreateModal" x-cloak @keydown.escape.window="showCreateModal = false" class="sheet">
        <div role="dialog" aria-modal="true" aria-labelledby="request-title" @click.outside="showCreateModal = false" class="flex flex-col gap-4">
            <div class="flex items-center justify-between gap-3">
                <h2 id="request-title" class="text-xl font-extrabold">مشوار جديد</h2>
                <button type="button" @click="showCreateModal = false" aria-label="إغلاق" class="icon-button"><x-icon name="close" /></button>
            </div>

            <form @submit.prevent="submitRequest" class="flex flex-col gap-4">
                <label class="flex flex-col gap-1 font-bold">
                    من أين؟
                    <input id="request-origin-name" type="text" x-model="form.origin_name" list="known-places" autocomplete="off" required placeholder="مثال: دوار البركة - دير البلح" class="field">
                </label>
                <label class="flex flex-col gap-1 font-bold">
                    إلى أين؟
                    <input id="request-destination-name" type="text" x-model="form.destination_name" list="known-places" autocomplete="off" required placeholder="مثال: ميدان فلسطين - غزة" class="field">
                </label>
                <p class="-mt-2 text-sm text-soft">اختر من الأماكن المقترحة ليصل طلبك إلى السائقين على هذا الخط. المكان الذي عليه ⚠️ قرب منطقة عسكرية خطرة.</p>
                <datalist id="known-places">
                    @foreach ($stops as $stop)
                        <option value="{{ $stop['name_ar'] }}"@if (($stop['status'] ?? null) === 'warning') label="⚠️ {{ $stop['name_ar'] }}، قرب منطقة خطرة"@endif></option>
                    @endforeach
                </datalist>

                <div class="grid grid-cols-2 gap-3">
                    <label class="flex flex-col gap-1 font-bold">
                        اليوم
                        <select @change="form.departure_date = $event.target.value" class="field">
                            <template x-for="date in daysFrom(gazaDay(), 60)" :key="date">
                                <option :value="date" :selected="date === form.departure_date" x-text="dayText(date)"></option>
                            </template>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 font-bold">
                        الوقت
                        <input id="request-departure-window" type="text" x-model="form.departure_window" required placeholder="مثال: 08:00 - 09:00 صباحاً" class="field">
                    </label>
                </div>

                <label class="flex flex-col gap-1 font-bold">
                    كم مقعداً تحتاج؟
                    <input id="request-seats-needed" type="text" inputmode="numeric" x-model="form.seats_needed" pattern="\d+" title="اكتب عدد المقاعد بالأرقام، مثل 3" required class="field">
                </label>
                <label class="flex flex-col gap-1 font-bold">
                    ملاحظة للسائق (اختياري)
                    <textarea id="request-notes" x-model="form.notes" rows="2" placeholder="مثال: معنا حقائب سفر" class="field"></textarea>
                </label>

                <p x-show="formProblem" x-text="formProblem" role="alert" class="notice-warn font-bold"></p>

                <button type="submit" :disabled="submitting" class="button" x-text="submitting ? 'ننشر الطلب...' : 'انشر الطلب'">انشر الطلب</button>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script nonce="{{ Vite::cspNonce() }}">
function specialRequestsState() {
    return {
        requests: [],
        loading: false,
        showCreateModal: false,
        submitting: false,
        loadProblem: null,
        savedAt: null,
        refusedId: undefined,
        formProblem: null,
        pagination: {
            current_page: 1,
            last_page: 1,
            total: 0,
            from: 1,
            to: 10
        },
        form: {
            origin_name: '',
            destination_name: '',
            departure_date: gazaDay(),
            departure_window: '08:00 - 09:00 صباحاً',
            seats_needed: 1,
            notes: ''
        },

        init() {
            this.takeBackRefused();
            this.fetchRequests(1);

            outbox.addEventListener('change', () => this.takeBackRefused());
            outbox.addEventListener('sent', () => this.fetchRequests());
            window.addEventListener('online', () => this.fetchRequests());
        },

        // It can't be posted as it is, for example because its day has passed, so the rider gets it back to change.
        // It leaves the waiting list once they post it again or delete it there.
        takeBackRefused() {
            const refused = outbox.items.find(item => item.isRefused && item.url === '{{ route('api.requests.store') }}');
            if (!refused || refused.id === this.refusedId || this.showCreateModal) return;

            const { client_mutation_id, ...form } = refused.body;
            // A day that has passed is not in the list any more
            this.form = { ...form, departure_date: form.departure_date < gazaDay() ? gazaDay() : form.departure_date };
            this.refusedId = refused.id;
            this.formProblem = refused.problem;
            this.showCreateModal = true;
        },

        changePage(p) {
            if (p >= 1 && p <= this.pagination.last_page) {
                this.fetchRequests(p);
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        },

        async fetchRequests(page = 1) {
            this.loading = true;
            const { ok, data, problem } = await server.get(`{{ route('api.requests.index') }}?page=${page}`);
            this.loading = false;
            this.loadProblem = problem;
            if (!ok) return;

            this.requests = data.requests;
            this.savedAt = Date.now();
            this.pagination = {
                current_page: data.current_page || page,
                last_page: data.last_page || 1,
                total: data.total ?? data.count,
                from: data.from || 1,
                to: data.to || (data.requests || []).length
            };
        },

        async submitRequest() {
            if (this.submitting) return;
            this.submitting = true;

            const { ok, isRefused, problem } = await outbox.add({
                id: this.refusedId,
                label: 'طلب مشوار خاص',
                details: `من ${this.form.origin_name} إلى ${this.form.destination_name}، ${dayText(this.form.departure_date)}`,
                url: '{{ route('api.requests.store') }}',
                body: { ...this.form },
                whenRefused: { text: 'عدّل الطلب', url: '{{ route('rides.requests') }}' }
            });
            this.submitting = false;
            this.formProblem = isRefused ? problem : null;

            if (isRefused) return;

            this.refusedId = undefined;
            this.showCreateModal = false;
            if (!ok) {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }
    };
}
</script>
@endpush
@endsection
