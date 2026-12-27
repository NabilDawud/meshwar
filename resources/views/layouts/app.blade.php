<!DOCTYPE html>
<html lang="ar" dir="rtl" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'المواصلات في غزة - مشوار')</title>

    <!-- Phones are shared, so what the app saves on one belongs to a single account. Runs before any other script. -->
    <script nonce="{{ Vite::cspNonce() }}">
        const phoneStorage = {
            account: @js((string) Auth::id()),
            forEveryone: ['meshwar_active_vehicles_cache', 'mishwar_route_graph', 'mishwar_stops_checked_on'],
            stopsCheckedOn: @js((string) max(app(\App\Services\GazetteerService::class)->lastCheckedOn(), app(\App\Services\DemoCars::class)->changedAt())),

            isMine() {
                return !this.account || localStorage.getItem('mishwar_account') === this.account;
            },

            forget() {
                Object.keys(localStorage)
                    .filter(key => !this.forEveryone.includes(key))
                    .forEach(key => localStorage.removeItem(key));
            },

            claim() {
                const isOldCopy = performance.getEntriesByType('navigation')[0]?.type === 'back_forward';

                if (!this.isMine() && isOldCopy) {
                    this.reload();
                } else if (!this.isMine()) {
                    this.forget();
                    localStorage.setItem('mishwar_account', this.account);
                } else if (!localStorage.getItem('mishwar_account')) {
                    this.forget();
                }
            },

            // A stop can close and the demo cars can be turned off, so nothing saved before the last of those changes is used again
            dropOlderStops() {
                if ((localStorage.getItem('mishwar_stops_checked_on') ?? '') >= this.stopsCheckedOn) {
                    return;
                }

                localStorage.removeItem('meshwar_active_vehicles_cache');
                localStorage.removeItem('mishwar_route_graph');

                // Pages wait for this before they ask for the list, or a slow phone would still get the old one
                this.olderStopsGone = window.caches?.keys()
                    .then(names => Promise.all(names.map(async name => (await caches.open(name)).delete('/api/gazetteer'))))
                    .then(() => localStorage.setItem('mishwar_stops_checked_on', this.stopsCheckedOn))
                    .catch(() => {});
            },

            // The back button can show a page from before someone signed out
            reload() {
                document.documentElement.style.display = 'none';
                location.reload();
            },

            signOut(form) {
                if (!navigator.onLine) {
                    alert('لا يمكن تسجيل الخروج بدون إنترنت. حاول مرة أخرى عند عودة الاتصال.');
                    return false;
                }

                const isWaiting = Object.keys(localStorage)
                    .some(key => key.includes('outbox') && !['[]', 'null'].includes(localStorage.getItem(key)));
                if (isWaiting && !confirm('لديك حجز أو طلب أو رسالة لم تُرسل بعد، وستُحذف إذا خرجت الآن. هل تريد الخروج؟')) {
                    return false;
                }

                // So the server stops the alerts on this phone
                form.phone_address.value = localStorage.getItem('mishwar_alerts') ?? '';
                this.forget();
                return true;
            }
        };

        try {
            phoneStorage.claim();
            phoneStorage.dropOlderStops();
            window.addEventListener('pageshow', (event) => {
                if (event.persisted && !phoneStorage.isMine()) {
                    phoneStorage.reload();
                }
            });
        } catch (e) {
            // Storage is blocked, so nothing can be saved on this phone
        }

        // A stop's name as every list shows it, with the other name people know it by
        function stopLabel(stop) {
            return (stop.status === 'warning' ? '⚠️ ' : '') + (stop.name_ar ?? stop.name) + (stop.also ? ` (${stop.also})` : '');
        }
    </script>

    <!-- Open Graph / WhatsApp / Facebook Preview Tags -->
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:title" content="مشوار - شبكة المواصلات والرحلات في قطاع غزة">
    <meta property="og:description" content="تتبع حي لمركبات الخطوط، حجز مقاعد فوري، مشاوير خاصة ومراسلة، ومخطط مسارات متكامل يعمل بدون إنترنت.">
    <meta property="og:image" content="{{ asset('images/og-preview.png') }}">
    <meta property="og:image:secure_url" content="{{ asset('images/og-preview.png') }}">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="مشوار - شبكة المواصلات الحية بغزة">
    <meta property="og:site_name" content="مشوار">

    <!-- Twitter / Telegram Preview Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="مشوار - شبكة المواصلات والرحلات في قطاع غزة">
    <meta name="twitter:description" content="تتبع حي لمركبات الخطوط، حجز مقاعد فوري، مشاوير خاصة ومراسلة، ومخطط مسارات متكامل يعمل بدون إنترنت.">
    <meta name="twitter:image" content="{{ asset('images/og-preview.png') }}">

    <!-- Favicon & Touch Icons -->
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="apple-touch-icon" href="/images/icon-180.png">

    <!-- Mobile PWA Standalone Meta Tags -->
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="مشوار">
    <meta name="theme-color" content="#FFFFFF" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#13282C" media="(prefers-color-scheme: dark)">
    <link rel="manifest" href="/manifest.json">

    <!-- Styles, scripts and the Cairo font. All of them come from Mishwar itself. -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <!-- Alpine.js Cloak Pre-render Shield -->
    <style>
        [x-cloak] { display: none !important; }
    </style>

    @stack('styles')
</head>
@php
    $user = Auth::user();
    $isDriver = $user?->role === 'driver';
    $tabs = match (true) {
        $isDriver => [
            ['driver.dashboard', 'van', 'رحلتي', request()->routeIs('driver.dashboard')],
            ['driver.manifest', 'people', 'الركاب', request()->routeIs('driver.manifest')],
            ['driver.offers', 'chat', 'الطلبات', request()->routeIs('driver.offers', 'chat.*')],
            ['driver.schedule', 'week', 'الجدول', request()->routeIs('driver.schedule')],
        ],
        default => [
            ['home', 'home', 'الرئيسية', request()->is('/', 'rides', 'offline/home')],
            ['rides.plan', 'route', 'المخطط', request()->is('plan', 'offline/plan')],
            ...($user || $isSavedCopy ? [['rider.bookings', 'ticket', 'حجوزاتي', request()->is('bookings', 'offline/bookings')]] : [['login', 'person', 'تسجيل الدخول', request()->routeIs('login')]]),
            ...($user ? [
                ['rides.requests', 'chat', 'مشوار خاص', request()->routeIs('rides.requests*', 'chat.*')],
                ['rides.history', 'clock', 'رحلاتي', request()->routeIs('rides.history')],
            ] : []),
        ],
    };
@endphp
<body class="flex flex-col min-h-dvh antialiased" style="padding-top: env(safe-area-inset-top); padding-bottom: env(safe-area-inset-bottom);">
    @include('layouts.icons')

    <header class="sticky top-0 z-40 h-14 ps-4 pe-1.5 flex items-center justify-between bg-sheet border-b border-edge">
        <a href="{{ $isDriver ? route('driver.dashboard') : route('home') }}" class="min-h-11 flex items-center text-2xl font-extrabold text-road">مشوار</a>

        @auth
            <div class="flex">
                <div x-data="notificationCenter()" @keydown.escape.window="open = false">
                    <button type="button" @click="toggle()" :aria-expanded="open" aria-label="الإشعارات" class="icon-button relative">
                        <x-icon name="bell" />
                        <template x-if="unreadCount > 0">
                            <span class="absolute top-1 end-0.5 min-w-5 h-5 px-1 rounded-full bg-warn text-sheet text-sm leading-5 font-bold text-center" x-text="unreadCount > 99 ? '+99' : unreadCount"></span>
                        </template>
                    </button>

                    <template x-teleport="body">
                        <div x-show="open" x-cloak class="sheet">
                            <section role="dialog" aria-modal="true" aria-labelledby="news-title" @click.outside="open = false" class="flex flex-col">
                                <div class="flex items-center justify-between gap-3">
                                    <h2 id="news-title" class="text-xl font-extrabold">الإشعارات</h2>
                                    <button type="button" @click="open = false" aria-label="إغلاق" class="icon-button"><x-icon name="close" /></button>
                                </div>

                                <button type="button" x-show="unreadCount > 0" @click="markAllAsRead()" class="text-button self-start">
                                    <x-icon name="check" class="size-5" /> تحديد الكل كمقروء
                                </button>

                                <div class="-mx-4 divide-y divide-edge">
                                    <template x-for="item in notifications" :key="item.id">
                                        <button type="button" @click="handleClick(item)" class="w-full px-4 py-3 text-start flex items-start gap-3" :class="item.read ? 'text-soft' : 'bg-ground'">
                                            <svg class="icon mt-0.5" viewBox="0 0 24 24" aria-hidden="true"><use :href="'#icon-' + item.icon"></use></svg>
                                            <span class="flex-1 min-w-0">
                                                <span class="flex items-start justify-between gap-2">
                                                    <span class="font-bold" x-text="item.title"></span>
                                                    <span class="shrink-0 text-sm text-soft" x-text="item.time_ago"></span>
                                                </span>
                                                <span class="block text-sm" x-text="item.message"></span>
                                            </span>
                                            <span x-show="!item.read" role="img" aria-label="لم تُقرأ" class="w-3 h-3 rounded-full bg-warn shrink-0 mt-2"></span>
                                        </button>
                                    </template>
                                </div>

                                <p x-show="notifications.length === 0" class="py-6 text-center text-soft">لا توجد إشعارات. تصلك هنا أخبار الحجوزات والعروض والرسائل.</p>

                                <div x-show="needsHomeScreen" x-cloak class="mt-3 border-t border-edge pt-3 flex flex-col gap-2">
                                    <h3 class="font-bold">لتصلك التنبيهات على iPhone</h3>
                                    @include('layouts.iphone-steps')
                                </div>
                                <button type="button" x-show="!alerts.isOn && !needsHomeScreen" @click="requestWebNotifications()" :disabled="isAsking" class="button-second mt-3">تفعيل تنبيهات هذا الهاتف</button>
                                <button type="button" x-show="alerts.isOn" x-cloak @click="alerts.turnOff()" class="button-second mt-3">إيقاف تنبيهات هذا الهاتف</button>
                            </section>
                        </div>
                    </template>

                    @includeWhen($offersAlerts ?? false, 'layouts.alerts-offer')
                </div>

                <button type="button" x-data @click="$dispatch('open-menu')" aria-label="حسابي" class="icon-button">
                    <x-icon name="person" />
                </button>
            </div>
        @elseif(! $isSavedCopy)
            <a href="{{ route('login') }}" class="text-button px-2.5">تسجيل الدخول</a>
        @endauth
    </header>

    <!-- Main Content Area -->
    <main class="flex-1 flex flex-col w-full max-w-lg mx-auto pb-6">
        @includeWhen($isSavedCopy, 'layouts.saved-copy-note')
        @include('layouts.waiting-panel')
        <div id="alerts-offer"></div>
        {{ $slot ?? '' }}
        @yield('content')
    </main>

    <nav aria-label="أقسام التطبيق" class="sticky bottom-0 z-40 bg-sheet border-t border-edge flex justify-around">
        @foreach($tabs as [$name, $icon, $text, $isOpen])
            <a href="{{ route($name) }}" @if($isOpen) aria-current="page" @endif class="tab">
                <x-icon :name="$icon" />
                {{ $text }}
            </a>
        @endforeach
        @if($isDriver)
            <button type="button" x-data @click="$dispatch('open-menu')" @if(! in_array(true, array_column($tabs, 3), true)) aria-current="page" @endif class="tab">
                <x-icon name="more" />
                المزيد
            </button>
        @endif
    </nav>

    @includeWhen($user, 'layouts.menu')

    <!-- Offline pages. The version makes every phone save them again after a deployment. -->
    <script nonce="{{ Vite::cspNonce() }}">
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/sw.js?v={{ config('app.commit') }}').catch(err => {
                    console.warn('Service worker registration note:', err);
                });
            });
        }
    </script>

    <!-- Notification Center State -->
    @auth
    <script nonce="{{ Vite::cspNonce() }}">
    function notificationCenter() {
        return {
            open: false,
            unreadCount: 0,
            notifications: [],
            news: new News(),
            alerts: phoneAlerts(@js(\App\Notifications\PhoneChannel::publicKey())),
            isAsking: false,

            // Whether alerts can also come while the app is closed
            get reachesClosedApp() {
                return this.alerts.key !== null && 'PushManager' in window && 'serviceWorker' in navigator;
            },

            // An iPhone only gives alerts to a website that was opened from the Home Screen
            get needsHomeScreen() {
                return this.alerts.key !== null && navigator.standalone === false && !('PushManager' in window);
            },

            get isOffering() {
                return this.alerts.isOffered && (this.reachesClosedApp || this.needsHomeScreen);
            },

            init() {
                if (this.reachesClosedApp) {
                    this.alerts.check();
                }
                this.fetchNotifications();
                // Periodic background poll every 20s
                repeatEvery(20000, async () => {
                    if (navigator.onLine) {
                        await this.fetchNotifications();
                    }
                });
            },

            toggle() {
                this.open = !this.open;
                if (this.open) {
                    this.fetchNotifications();
                }
            },

            async fetchNotifications() {
                const { ok, data } = await server.get('{{ route('api.notifications.index') }}');
                if (!ok) return;

                this.unreadCount = data.unread_count;
                this.notifications = data.notifications;

                const arrived = this.news.arrived(data.notifications);
                if (arrived.length > 0) {
                    this.notifyArrival(arrived);
                }
            },

            async handleClick(item) {
                if (!item.read) {
                    const { ok } = await server.post(`/api/notifications/${item.id}/read`);
                    if (ok) {
                        item.read = true;
                        this.unreadCount = Math.max(0, this.unreadCount - 1);
                    }
                }
                if (item.action_url) {
                    window.location.href = item.action_url;
                }
            },

            async markAllAsRead() {
                const { ok } = await server.post('{{ route('api.notifications.read_all') }}');
                if (ok) {
                    this.unreadCount = 0;
                    this.notifications.forEach(n => n.read = true);
                }
            },

            async notifyArrival(items) {
                navigator.vibrate?.([100, 50, 100]);

                if ('Notification' in window && Notification.permission === 'granted') {
                    const registration = await navigator.serviceWorker.ready;
                    for (const item of this.alerts.toShow(items)) {
                        await showAlert(item, registration);
                    }
                }
            },

            async requestWebNotifications() {
                if (!('Notification' in window) || !('serviceWorker' in navigator)) {
                    alert('هذا المتصفح لا يعرض التنبيهات. ستجد إشعاراتك هنا.');
                    return;
                }

                const answer = await Notification.requestPermission();
                if (answer !== 'granted') {
                    if (answer === 'denied') {
                        this.alerts.notNow();
                    }
                    alert('التنبيهات ممنوعة في هذا المتصفح. اسمح بها لموقع مشوار من إعداداته.');
                    return;
                }

                if (this.reachesClosedApp) {
                    this.isAsking = true;
                    const isOn = await this.alerts.turnOn();
                    this.isAsking = false;

                    if (!isOn) {
                        alert('لم نتمكن من تفعيل التنبيهات. تحقق من الإنترنت ثم حاول مرة أخرى.');
                        return;
                    }
                }

                await showAlert({
                    id: 'alerts-on',
                    title: 'تم تفعيل التنبيهات في مشوار',
                    message: this.alerts.isOn
                        ? 'تصلك أخبار الحجوزات والمشاوير الخاصة والرسائل حتى لو كان مشوار مغلقاً.'
                        : 'ستصلك تنبيهات الحجوزات والعروض والرسائل ما دام مشوار مفتوحاً.',
                }, await navigator.serviceWorker.ready);
            }
        };
    }
    </script>
    @endauth

    @stack('scripts')
</body>
</html>
