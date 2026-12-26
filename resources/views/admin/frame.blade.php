@extends('layouts.app')

@section('content')
<div class="pt-3 flex flex-col gap-4">
    <h1 class="px-4 text-xl font-extrabold">لوحة الإدارة</h1>

    <nav aria-label="أقسام لوحة الإدارة" class="px-4 grid grid-cols-4 gap-2">
        @foreach(['admin.stops' => 'المحطات', 'admin.accounts' => 'الحسابات', 'admin.demo' => 'التجربة', 'admin.log' => 'السجل'] as $page => $label)
            <a href="{{ route($page) }}" @if(request()->routeIs($page)) aria-current="true" @endif class="choice px-1 aria-[current]:border-ink aria-[current]:bg-ink aria-[current]:text-ground">{{ $label }}</a>
        @endforeach
    </nav>

    @if(session('status'))
        <p role="status" class="notice border-y border-y-edge font-semibold">{{ session('status') }}</p>
    @endif

    @yield('admin')
</div>
@endsection
