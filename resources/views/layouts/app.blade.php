<!DOCTYPE html>
<html lang="ar" dir="rtl" class="h-full bg-slate-50 dark:bg-slate-900">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'المواصلات في غزة - مشوار')</title>

    <!-- Phones are shared, so what the app saves on one belongs to a single account. Runs before any other script. -->
    <script>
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

            signOut() {
                if (!navigator.onLine) {
                    alert('لا يمكن تسجيل الخروج بدون إنترنت. حاول مرة أخرى عند عودة الاتصال.');
                    return false;
                }

                const isWaiting = Object.keys(localStorage)
                    .some(key => key.includes('outbox') && !['[]', 'null'].includes(localStorage.getItem(key)));
                if (isWaiting && !confirm('لديك حجز أو طلب أو رسالة لم تُرسل بعد، وستُحذف إذا خرجت الآن. هل تريد الخروج؟')) {
                    return false;
                }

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
    <meta name="theme-color" content="#0d9488">
    <link rel="manifest" href="/manifest.json">

    <!-- Styles, scripts and the Cairo font. All of them come from Mishwar itself. -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <!-- Alpine.js Cloak Pre-render Shield -->
    <style>
        [x-cloak] { display: none !important; }
    </style>

    @stack('styles')
</head>
<body class="flex flex-col min-h-dvh text-slate-800 dark:text-slate-100 antialiased selection:bg-teal-500 selection:text-white" style="padding-top: env(safe-area-inset-top); padding-bottom: env(safe-area-inset-bottom);">
    <!-- Top Header -->
    <header class="sticky top-0 z-40 bg-white/90 dark:bg-slate-800/90 backdrop-blur border-b border-slate-200 dark:border-slate-700 px-4 h-14 flex items-center justify-between">
        <div class="flex items-center gap-2">
            <a href="{{ Auth::check() && Auth::user()->role === 'driver' ? route('driver.dashboard') : route('home') }}" class="flex items-center gap-2 font-bold text-lg text-teal-600 dark:text-teal-400">
                <span class="text-2xl">🚐</span>
                <span>مشوار</span>
            </a>
            <span class="text-xs px-2 py-0.5 rounded-full bg-teal-100 text-teal-800 dark:bg-teal-900/60 dark:text-teal-300 font-medium">غزة</span>
        </div>

        <div class="flex items-center gap-2">
            @auth
                <!-- Notification Bell Center -->
                <div class="relative" x-data="notificationCenter()" @click.away="open = false">
                    <button 
                        @click="toggle()" 
                        class="relative p-2 rounded-2xl hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 transition"
                        aria-label="الإشعارات"
                        :aria-expanded="open"
                    >
                        <span class="text-lg">🔔</span>
                        <template x-if="unreadCount > 0">
                            <span 
                                class="absolute -top-0.5 -right-0.5 min-w-4 h-4 px-1 rounded-full bg-rose-500 text-white text-[10px] font-black flex items-center justify-center font-mono shadow-sm animate-pulse"
                                x-text="unreadCount > 99 ? '+99' : unreadCount"
                            ></span>
                        </template>
                    </button>

                    <!-- Mobile Backdrop Overlay -->
                    <div 
                        x-show="open" 
                        x-cloak 
                        @click="open = false" 
                        aria-hidden="true"
                        class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs z-40 sm:hidden"
                    ></div>

                    <!-- Dropdown Panel -->
                    <div 
                        x-show="open" 
                        x-cloak 
                        x-transition:enter="transition ease-out duration-150 transform"
                        x-transition:enter-start="opacity-0 translate-y-2 sm:translate-y-0 sm:scale-95"
                        x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                        x-transition:leave="transition ease-in duration-100 transform"
                        x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                        x-transition:leave-end="opacity-0 translate-y-2 sm:translate-y-0 sm:scale-95"
                        class="fixed left-3 right-3 top-16 sm:absolute sm:inset-auto sm:left-0 sm:top-full sm:mt-2 sm:w-96 rounded-3xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-2xl overflow-hidden z-50 flex flex-col max-h-[78vh]"
                    >
                        <!-- Header -->
                        <div class="p-3.5 border-b border-slate-100 dark:border-slate-700 flex items-center justify-between bg-slate-50 dark:bg-slate-900/40">
                            <div class="flex items-center gap-2">
                                <span class="font-black text-xs text-slate-800 dark:text-slate-100">الإشعارات والتنبيهات</span>
                                <template x-if="unreadCount > 0">
                                    <span class="px-2 py-0.5 rounded-full bg-teal-100 dark:bg-teal-900/60 text-teal-700 dark:text-teal-300 font-bold text-[10px]" x-text="counted(unreadCount, 'news')"></span>
                                </template>
                            </div>
                            <template x-if="unreadCount > 0">
                                <button @click="markAllAsRead()" class="text-[11px] font-bold text-teal-600 dark:text-teal-400 hover:underline">
                                    تحديد الكل كمقروء
                                </button>
                            </template>
                        </div>

                        <!-- Notification List -->
                        <div class="overflow-y-auto flex-1 divide-y divide-slate-100 dark:divide-slate-700/60">
                            <template x-for="item in notifications" :key="item.id">
                                <button 
                                    type="button"
                                    @click="handleClick(item)"
                                    class="w-full text-start p-3.5 hover:bg-slate-50 dark:hover:bg-slate-700/50 cursor-pointer transition flex items-start gap-3"
                                    :class="item.read ? 'opacity-70' : 'bg-teal-50/40 dark:bg-teal-950/20'"
                                >
                                    <span class="text-xl shrink-0 p-1 rounded-xl bg-slate-100 dark:bg-slate-700" x-text="item.icon || '🔔'"></span>
                                    <span class="flex-1 min-w-0">
                                        <span class="flex items-center justify-between gap-1">
                                            <span class="font-bold text-xs text-slate-800 dark:text-slate-100 truncate" x-text="item.title"></span>
                                            <span class="text-[10px] text-slate-400 shrink-0 font-medium" x-text="item.time_ago"></span>
                                        </span>
                                        <span class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5 leading-relaxed line-clamp-2" x-text="item.message"></span>
                                    </span>
                                    <span x-show="!item.read" role="img" aria-label="لم تُقرأ" class="w-2 h-2 rounded-full bg-teal-500 shrink-0 mt-1.5"></span>
                                </button>
                            </template>

                            <div x-show="notifications.length === 0" class="p-8 text-center text-xs text-slate-400 flex flex-col items-center gap-1.5">
                                <span class="text-2xl">📭</span>
                                <span>لا توجد إشعارات حالياً</span>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="p-2.5 border-t border-slate-100 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/40 flex items-center justify-between text-[11px]">
                            <button @click="requestWebNotifications()" class="text-slate-500 dark:text-slate-400 hover:text-teal-600 flex items-center gap-1 font-bold">
                                <span>🔔 تفعيل إشعارات المتصفح</span>
                            </button>
                            <button @click="open = false" class="text-slate-400 hover:text-slate-600 font-bold">
                                إغلاق
                            </button>
                        </div>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <a href="{{ route('profile.show') }}" class="flex items-center gap-1.5 p-1 rounded-2xl hover:bg-slate-100 dark:hover:bg-slate-800 transition group" title="الملف الشخصي وتعديل البيانات">
                        @if(Auth::user()->avatar)
                            <img src="{{ Auth::user()->avatar }}" alt="{{ Auth::user()->name }}" class="w-8 h-8 rounded-full border border-teal-500 shrink-0">
                        @else
                            <div class="w-8 h-8 rounded-full bg-teal-600 text-white flex items-center justify-center font-bold text-xs shrink-0">
                                {{ mb_substr(Auth::user()->name, 0, 1) }}
                            </div>
                        @endif
                        <span class="text-xs text-slate-700 dark:text-slate-300 font-bold group-hover:text-teal-600 hidden sm:inline truncate max-w-[120px]">{{ Auth::user()->name }}</span>
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="inline" onsubmit="return phoneStorage.signOut()">
                        @csrf
                        <button type="submit" class="text-xs text-rose-600 dark:text-rose-400 font-medium px-2 py-1 rounded-xl hover:bg-rose-50 dark:hover:bg-rose-950/40 transition">خروج</button>
                    </form>
                </div>
            @elseif(! $isSavedCopy)
                <a href="{{ route('login') }}" class="text-xs font-semibold px-3 py-1.5 rounded-full bg-teal-600 text-white hover:bg-teal-700 transition">
                    تسجيل الدخول
                </a>
            @endauth
        </div>
    </header>

    <!-- Main Content Area -->
    <main class="flex-1 flex flex-col w-full max-w-lg mx-auto">
        @includeWhen($isSavedCopy, 'layouts.saved-copy-note')
        @include('layouts.waiting-panel')
        {{ $slot ?? '' }}
        @yield('content')
    </main>

    <!-- Bottom Navigation Bar (Fixed for Mobile) -->
    <nav class="sticky bottom-0 z-40 bg-white/95 dark:bg-slate-800/95 backdrop-blur border-t border-slate-200 dark:border-slate-700 px-4 h-16 flex items-center justify-around">
        <a href="{{ route('home') }}" class="flex flex-col items-center justify-center text-xs gap-1 {{ request()->is('/', 'offline/home') ? 'text-teal-600 dark:text-teal-400 font-bold' : 'text-slate-500 dark:text-slate-400' }}">
            <span class="text-lg">🗺️</span>
            <span>الرئيسية</span>
        </a>

        <a href="{{ route('rides.plan') }}" class="flex flex-col items-center justify-center text-xs gap-1 {{ request()->is('plan', 'offline/plan') ? 'text-teal-600 dark:text-teal-400 font-bold' : 'text-slate-500 dark:text-slate-400' }}">
            <span class="text-lg">🧭</span>
            <span>المخطط</span>
        </a>

        @auth
            @if(Auth::user()->role === 'driver')
                <a href="{{ route('driver.offers') }}" class="flex flex-col items-center justify-center text-xs gap-1 {{ request()->routeIs('driver.offers') ? 'text-teal-600 dark:text-teal-400 font-bold' : 'text-slate-500 dark:text-slate-400' }}">
                    <span class="text-lg">💼</span>
                    <span>الطلبات</span>
                </a>
                <a href="{{ route('driver.manifest') }}" class="flex flex-col items-center justify-center text-xs gap-1 {{ request()->routeIs('driver.manifest') ? 'text-teal-600 dark:text-teal-400 font-bold' : 'text-slate-500 dark:text-slate-400' }}">
                    <span class="text-lg">📋</span>
                    <span>البيان</span>
                </a>
                <a href="{{ route('driver.history') }}" class="flex flex-col items-center justify-center text-xs gap-1 {{ request()->routeIs('driver.history') ? 'text-teal-600 dark:text-teal-400 font-bold' : 'text-slate-500 dark:text-slate-400' }}">
                    <span class="text-lg">📊</span>
                    <span>السجل</span>
                </a>
                <a href="{{ route('driver.dashboard') }}" class="flex flex-col items-center justify-center text-xs gap-1 {{ request()->routeIs('driver.dashboard') ? 'text-teal-600 dark:text-teal-400 font-bold' : 'text-slate-500 dark:text-slate-400' }}">
                    <span class="text-lg">🚗</span>
                    <span>لوحة السائق</span>
                </a>
            @else
                <a href="{{ route('rides.requests') }}" class="flex flex-col items-center justify-center text-xs gap-1 {{ request()->routeIs('rides.requests*') ? 'text-teal-600 dark:text-teal-400 font-bold' : 'text-slate-500 dark:text-slate-400' }}">
                    <span class="text-lg">🚕</span>
                    <span>مشوار خاص</span>
                </a>
                <a href="{{ route('rider.bookings') }}" class="flex flex-col items-center justify-center text-xs gap-1 {{ request()->routeIs('rider.bookings') ? 'text-teal-600 dark:text-teal-400 font-bold' : 'text-slate-500 dark:text-slate-400' }}">
                    <span class="text-lg">🎟️</span>
                    <span>حجوزاتي</span>
                </a>
                <a href="{{ route('rides.history') }}" class="flex flex-col items-center justify-center text-xs gap-1 {{ request()->routeIs('rides.history') ? 'text-teal-600 dark:text-teal-400 font-bold' : 'text-slate-500 dark:text-slate-400' }}">
                    <span class="text-lg">📜</span>
                    <span>رحلاتي</span>
                </a>
            @endif
        @elseif($isSavedCopy)
            <a href="{{ route('rider.bookings') }}" class="flex flex-col items-center justify-center text-xs gap-1 {{ request()->is('offline/bookings') ? 'text-teal-600 dark:text-teal-400 font-bold' : 'text-slate-500 dark:text-slate-400' }}">
                <span class="text-lg">🎟️</span>
                <span>حجوزاتي</span>
            </a>
        @else
            <a href="{{ route('login') }}" class="flex flex-col items-center justify-center text-xs gap-1 {{ request()->routeIs('login') ? 'text-teal-600 dark:text-teal-400 font-bold' : 'text-slate-500 dark:text-slate-400' }}">
                <span class="text-lg">👤</span>
                <span>تسجيل الدخول</span>
            </a>
        @endauth
    </nav>

    <!-- Offline pages. The version makes every phone save them again after a deployment. -->
    <script>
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
    <script>
    function notificationCenter() {
        return {
            open: false,
            unreadCount: 0,
            notifications: [],
            news: new News(),

            init() {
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
                    for (const item of items) {
                        await showAlert(item, registration);
                    }
                }
            },

            async requestWebNotifications() {
                if (!('Notification' in window) || !('serviceWorker' in navigator)) {
                    alert('هذا المتصفح لا يعرض التنبيهات. ستجد إشعاراتك هنا.');
                    return;
                }

                if (await Notification.requestPermission() !== 'granted') {
                    alert('التنبيهات ممنوعة في هذا المتصفح. اسمح بها لموقع مشوار من إعداداته.');
                    return;
                }

                await showAlert({
                    id: 'alerts-on',
                    title: 'تم تفعيل التنبيهات في مشوار ✅',
                    message: 'ستصلك تنبيهات الحجوزات والعروض والرسائل ما دام مشوار مفتوحاً.',
                }, await navigator.serviceWorker.ready);
            }
        };
    }
    </script>
    @endauth

    @stack('scripts')
</body>
</html>
