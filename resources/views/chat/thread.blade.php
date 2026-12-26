@extends('layouts.app')

@section('title', 'المحادثة المباشرة - مشوار')

@section('content')
<div class="p-3 sm:p-4 flex flex-col h-[calc(100dvh-7.5rem)] max-w-lg mx-auto w-full" x-data="chatThreadState(@js((int) $offer_id))">
    <!-- Top Header Card -->
    <div class="p-3.5 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm flex items-center justify-between gap-2 shrink-0">
        <div class="flex items-center gap-2.5">
            <button @click="history.back()" aria-label="رجوع" class="p-1.5 rounded-xl bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-200 transition text-xs font-bold">
                →
            </button>
            <div>
                <div class="flex items-center gap-1.5">
                    <h1 class="font-bold text-sm text-slate-800 dark:text-slate-100" x-text="chatData ? chatData.other_party.name : (loading ? 'جاري التحميل...' : 'المحادثة')"></h1>
                    <template x-if="chatData">
                        <span class="text-[10px] px-2 py-0.5 rounded-full font-bold"
                            :class="{
                                'bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-300': chatData.status === 'pending',
                                'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300': chatData.status === 'accepted',
                                'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300': chatData.status === 'rejected'
                            }"
                            x-text="chatData.status_arabic">
                        </span>
                    </template>
                </div>
                <template x-if="chatData">
                    <div class="flex items-center gap-2 text-[11px] text-slate-400">
                        <span x-text="chatData.request.origin + ' ← ' + chatData.request.destination"></span>
                        <span>•</span>
                        <span class="font-mono font-bold text-teal-600 dark:text-teal-400" x-text="chatData.price_ils + ' ₪'"></span>
                    </div>
                </template>
            </div>
        </div>

        <!-- Tap-to-Call (Privacy protected: active only if permitted) -->
        <template x-if="chatData && chatData.other_party.can_call">
            <a :href="'tel:' + chatData.other_party.phone" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl shadow-sm transition active:scale-95 flex items-center gap-1">
                <span>📞</span>
                <span>اتصال</span>
            </a>
        </template>
    </div>

    <!-- Offline Alert -->
    <div x-show="isOffline" x-cloak class="mt-2 p-2.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700 text-amber-800 dark:text-amber-200 text-xs font-bold flex items-center justify-between shrink-0">
        <span class="flex items-center gap-1">
            <span>⏳</span>
            <span>أنت غير متصل بالإنترنت. الرسائل ستُحفظ وتُرسل فور عودة الاتصال.</span>
        </span>
    </div>

    <div x-show="!isOffline" class="mt-2 shrink-0">
        @include('layouts.load-problem', ['reload' => 'fetchMessages()'])
    </div>

    <!-- Messages Container -->
    <div class="flex-1 overflow-y-auto my-3 flex flex-col gap-2.5 p-1" id="chat-messages-container">
        <!-- Empty / Loading State -->
        <template x-if="loading && messages.length === 0">
            <div class="p-8 text-center text-slate-400 text-xs my-auto">
                <span class="text-2xl block mb-2 animate-bounce">💬</span>
                جاري تحميل المحادثة...
            </div>
        </template>

        <template x-if="!loading && !loadProblem && messages.length === 0">
            <div class="p-8 text-center bg-white/60 dark:bg-slate-800/60 rounded-3xl border border-slate-200 dark:border-slate-700 text-slate-400 text-xs my-auto flex flex-col items-center gap-2">
                <span class="text-3xl">👋</span>
                <p class="font-bold text-slate-700 dark:text-slate-300">لا توجد رسائل سابقة في هذا العرض</p>
                <p class="text-[11px] max-w-xs">يمكنك إرسال استفسار حول نقطة التجمع الدقيقة، وقت الانطلاق، أو الأمتعة.</p>
            </div>
        </template>

        <!-- Message Bubbles -->
        <template x-for="msg in messages" :key="msg.id || msg.client_mutation_id">
            <div class="flex flex-col" :class="msg.is_me ? 'items-start' : 'items-end'">
                <div class="max-w-[85%] rounded-2xl px-3.5 py-2.5 text-xs shadow-sm leading-relaxed"
                    :class="msg.is_me ? 
                        'bg-teal-600 text-white rounded-br-none' : 
                        'bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 border border-slate-200 dark:border-slate-700 rounded-bl-none'">
                    <p class="break-words" x-text="msg.message"></p>
                </div>
                <div class="flex items-center gap-1.5 mt-1 px-1 text-[10px] text-slate-400">
                    <span x-text="msg.time_arabic ?? gazaClock(msg.savedAt)"></span>
                    <template x-if="msg.outboxId && !msg.refusal">
                        <span class="text-amber-500 font-bold">⏳ في انتظار الإرسال</span>
                    </template>
                </div>
                <template x-if="msg.refusal">
                    <div role="alert" class="max-w-[85%] px-1 text-xs text-rose-700 dark:text-rose-300 leading-relaxed">
                        <p class="font-bold" x-text="'✕ لم تُرسل: ' + msg.refusal"></p>
                        <div class="flex gap-4">
                            <button type="button" @click="outbox.sendAgain(msg.outboxId)" class="min-h-11 font-bold underline">أرسلها مرة أخرى</button>
                            <button type="button" @click="outbox.remove(msg.outboxId)" class="min-h-11 font-bold underline">حذف</button>
                        </div>
                    </div>
                </template>
            </div>
        </template>
    </div>

    <!-- Closed Chat Note -->
    <p x-show="chatData?.can_send === false" x-cloak class="p-3.5 rounded-2xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-bold text-center shrink-0">
        أُغلقت هذه المحادثة لأن هذا العرض لم يعد قائماً.
    </p>

    <!-- Message Input Bar -->
    <form x-show="chatData?.can_send !== false" @submit.prevent="sendMessage" class="p-2 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-lg flex items-center gap-2 shrink-0">
        <input 
            type="text" 
            x-model="newMessage" 
            placeholder="اكتب رسالتك هنا..." 
            aria-label="رسالتك" 
            class="flex-1 h-10 px-3 bg-slate-50 dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 text-xs text-slate-800 dark:text-slate-100 outline-none focus:ring-2 focus:ring-teal-500"
            maxlength="1000"
        >
        <button 
            type="submit" 
            :disabled="!newMessage.trim() || sending" 
            class="h-10 px-4 bg-teal-600 hover:bg-teal-700 disabled:opacity-40 text-white font-bold text-xs rounded-xl shadow-sm transition active:scale-95 flex items-center justify-center gap-1"
        >
            <span x-show="!sending">إرسال</span>
            <span x-show="sending" class="animate-spin">⏳</span>
        </button>
    </form>
</div>

<script>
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
            const { ok, data, problem } = await server.get(`/api/chat/${this.offerId}?after=${last}`);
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
