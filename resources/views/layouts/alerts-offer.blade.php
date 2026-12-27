{{-- Offered once, when there is something to hear about. It sits in the page but belongs to the notifications at the top. --}}
<template x-teleport="#alerts-offer">
    <section x-show="isOffering" x-cloak aria-labelledby="alerts-offer-title" class="part flex flex-col gap-3">
        <h2 id="alerts-offer-title" class="text-lg font-extrabold">{{ $isDriver ? 'هل نخبرك عند كل حجز جديد؟' : 'هل نخبرك إذا أُلغي حجزك؟' }}</h2>
        <p>يصلك التنبيه على هذا الهاتف حتى لو كان مشوار مغلقاً.</p>

        <div x-show="needsHomeScreen" class="flex flex-col gap-3">
            <p>على iPhone، أضف مشوار إلى الشاشة الرئيسية أولاً:</p>
            @include('layouts.iphone-steps')
            <button type="button" @click="alerts.notNow()" class="button-second">فهمت</button>
        </div>

        <div x-show="!needsHomeScreen" class="flex flex-col gap-2">
            <button type="button" @click="requestWebNotifications()" :disabled="isAsking" class="button-second">تفعيل تنبيهات هذا الهاتف</button>
            <button type="button" @click="alerts.notNow()" class="text-button self-center px-4">ليس الآن</button>
        </div>
    </section>
</template>
