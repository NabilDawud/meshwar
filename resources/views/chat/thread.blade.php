@extends('layouts.app')

@section('title', 'المحادثة - مشوار')

@section('content')
<div class="h-[calc(100dvh-7.65rem)] -mb-6 flex flex-col" x-data="chatThreadState(@js((int) $offer_id))">
    <div class="shrink-0 py-2 pe-4 border-b border-edge bg-sheet flex items-center gap-1">
        <button type="button" @click="history.back()" aria-label="رجوع" class="icon-button text-xl">→</button>
        <div class="flex-1 min-w-0">
            <h1 class="text-lg font-extrabold truncate" x-text="chatData ? chatData.other_party.name : (loading ? 'نحمّل المحادثة...' : 'المحادثة')"></h1>
            <template x-if="chatData">
                <p class="text-sm text-soft">
                    <span x-text="'من ' + chatData.request.origin + ' إلى ' + chatData.request.destination"></span>،
                    <b class="text-ink whitespace-nowrap" x-text="chatData.price_ils + ' ₪'"></b> (<span x-text="chatData.status_arabic"></span>)
                </p>
            </template>
        </div>
        <template x-if="chatData && chatData.other_party.can_call">
            <a :href="dialLink(chatData.other_party.phone)" class="button shrink-0 px-4"><x-icon name="phone" class="size-5" /> اتصل</a>
        </template>
    </div>

    <p x-show="isOffline" x-cloak role="status" class="notice shrink-0">لا يوجد إنترنت الآن. نحفظ رسالتك ونرسلها عند عودته.</p>
    <div x-show="!isOffline" class="shrink-0">
        @include('layouts.load-problem', ['reload' => 'fetchMessages()'])
    </div>

    <div class="flex-1 overflow-y-auto px-4 py-3 flex flex-col gap-3" id="chat-messages-container">
        <p x-show="!loading && !loadProblem && messages.length === 0" class="my-auto text-center text-soft">لا رسائل بعد. اتفقا هنا على مكان اللقاء والوقت والحقائب.</p>

        <template x-for="msg in messages" :key="msg.id || msg.client_mutation_id">
            <div class="flex flex-col" :class="msg.is_me ? 'items-start' : 'items-end'">
                <p class="max-w-[85%] px-3.5 py-2 rounded-2xl break-words" :class="msg.is_me ? 'bg-road text-on-road rounded-ss-sm' : 'bg-sheet border border-edge rounded-se-sm'" x-text="msg.message"></p>
                <p class="mt-0.5 px-1 text-sm text-soft">
                    <span x-text="msg.time_arabic ?? gazaClock(msg.savedAt)"></span><b x-show="msg.outboxId && !msg.refusal">، تنتظر الإرسال</b>
                </p>
                <template x-if="msg.refusal">
                    <div role="alert" class="max-w-[85%] px-1">
                        <p class="font-bold text-warn" x-text="'لم تُرسل: ' + msg.refusal"></p>
                        <div class="flex gap-4">
                            <button type="button" @click="outbox.sendAgain(msg.outboxId)" class="text-button">أرسلها مرة أخرى</button>
                            <button type="button" @click="outbox.remove(msg.outboxId)" class="text-button text-warn">حذف</button>
                        </div>
                    </div>
                </template>
            </div>
        </template>
    </div>

    <p x-show="chatData?.can_send === false" x-cloak class="part border-t shrink-0">أُغلقت هذه المحادثة لأن هذا العرض لم يعد قائماً.</p>

    <form x-show="chatData?.can_send !== false" @submit.prevent="sendMessage" class="shrink-0 px-4 py-2.5 border-t border-edge bg-sheet flex items-center gap-2.5">
        <input type="text" x-model="newMessage" placeholder="اكتب رسالة" aria-label="رسالتك" class="field flex-1" maxlength="1000">
        <button type="submit" :disabled="!newMessage.trim() || sending" class="button min-h-12">أرسل</button>
    </form>
</div>

<script nonce="{{ Vite::cspNonce() }}">
function chatThreadState(offerId) {
    return {
        offerId: offerId,
        chatData: null,
        serverMessages: [],
        waitingMessages: [],
        hasWholeChat: false,
        loadProblem: null,
        savedAt: null,
        newMessage: '',
        loading: true,
        sending: false,
        isOffline: !navigator.onLine,

        init() {
            const saved = savedCopies.find('chat_' + this.offerId);
            if (saved) {
                this.show(saved.value, saved.at);
                this.loading = false;
                this.scrollToBottom();
            }

            this.refreshWaiting();
            outbox.addEventListener('change', () => this.refreshWaiting());
            outbox.addEventListener('sent', () => this.fetchMessages());

            this.fetchMessages();
            repeatEvery(4000, async () => {
                if (navigator.onLine && !this.sending) {
                    await this.fetchMessages();
                }
            });

            window.addEventListener('online', () => {
                this.isOffline = false;
                this.fetchMessages();
            });

            window.addEventListener('offline', () => {
                this.isOffline = true;
            });
        },

        // What the server has, then what is still on this phone. A message can be in both when its answer was lost.
        get messages() {
            const arrived = this.serverMessages.map(message => message.client_mutation_id);

            return [...this.serverMessages, ...this.waitingMessages.filter(message => !arrived.includes(message.client_mutation_id))];
        },

        refreshWaiting() {
            this.waitingMessages = chatMessages.waitingMessages(outbox.items, this.offerId);
        },

        show(data, savedAt) {
            this.chatData = data;
            this.serverMessages = data.messages || [];
            this.savedAt = savedAt;
        },

        // The whole conversation once, and after that only what is newer
        async fetchMessages() {
            const last = this.hasWholeChat ? Math.max(0, ...this.serverMessages.map(({ id }) => id)) : 0;
            const { ok, data, problem } = await server.get(`/api/chat/${this.offerId}?after=${last}&seen=${document.hidden ? 0 : 1}`);
            this.loading = false;
            this.loadProblem = problem;
            if (!ok) return;

            const messages = chatMessages.mergeMessages(last > 0 ? this.serverMessages : [], data.messages);
            const isNew = messages.length > this.serverMessages.length;
            const wasAtBottom = chatMessages.isAtBottom(document.getElementById('chat-messages-container'));

            this.hasWholeChat = true;
            this.show({ ...data, messages }, Date.now());
            savedCopies.keep('chat_' + this.offerId, { ...data, messages });
            if (isNew && wasAtBottom) {
                this.scrollToBottom();
            }
        },

        async sendMessage() {
            const text = this.newMessage.trim();
            if (!text || this.sending) return;

            this.newMessage = '';
            this.sending = true;
            const isSent = outbox.add({ label: 'رسالة', details: text, url: `/api/chat/${this.offerId}`, body: { message: text } });
            this.scrollToBottom();
            const { isRefused, problem } = await isSent;
            this.sending = false;

            if (isRefused) {
                this.newMessage = text;
                alert('لم تُرسل رسالتك. ' + problem);
            }
        },

        scrollToBottom() {
            this.$nextTick(() => {
                const container = document.getElementById('chat-messages-container');
                if (container) {
                    container.scrollTop = container.scrollHeight;
                }
            });
        }
    };
}
</script>
@endsection
