{{-- What has no tab of its own. It is already on the page, so it opens without internet too. --}}
@php
    $links = [
        ...(Auth::user()->role === 'driver' ? [
            ['driver.route', 'route', 'خط السير والمحطات والأجرة'],
            ['driver.vehicle', 'van', 'مركبتي وصورها'],
            ['driver.history', 'clock', 'الرحلات السابقة والتقييمات'],
            ['home', 'map', 'كل المركبات على الخريطة'],
            ['rides.plan', 'pin', 'مخطط الرحلات'],
        ] : []),
        ['profile.show', 'person', 'اسمي ورقم هاتفي'],
    ];
@endphp
<div x-data="{ open: false }" @open-menu.window="open = true" @keydown.escape.window="open = false" x-show="open" x-cloak class="sheet">
    <section role="dialog" aria-modal="true" aria-labelledby="menu-title" @click.outside="open = false" class="flex flex-col">
        <div class="flex items-center justify-between gap-3">
            <h2 id="menu-title" class="text-xl font-extrabold">{{ Auth::user()->name }}</h2>
            <button type="button" @click="open = false" aria-label="إغلاق" class="icon-button"><x-icon name="close" /></button>
        </div>
        @foreach($links as [$name, $icon, $text])
            <a href="{{ route($name) }}" @if(request()->routeIs($name)) aria-current="page" @endif class="min-h-13 flex items-center gap-3 border-b border-edge font-semibold aria-[current]:text-road">
                <x-icon :name="$icon" />
                {{ $text }}
            </a>
        @endforeach
        <form method="POST" action="{{ route('logout') }}" class="mt-4" @submit="phoneStorage.signOut($el) || $event.preventDefault()">
            @csrf
            <input type="hidden" name="phone_address">
            <button type="submit" class="button-stop w-full">تسجيل الخروج</button>
        </form>
    </section>
</div>
