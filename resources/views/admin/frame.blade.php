@extends('layouts.app')

@section('content')
<div class="p-4 sm:p-6 flex flex-col gap-5">
    <h1 class="text-xl font-black text-slate-800 dark:text-slate-100">لوحة الإدارة</h1>

    <nav aria-label="أقسام لوحة الإدارة" class="grid grid-cols-4 gap-1 p-1 rounded-2xl bg-slate-200/70 dark:bg-slate-800">
        @foreach(['admin.stops' => 'المحطات', 'admin.accounts' => 'الحسابات', 'admin.demo' => 'التجربة', 'admin.log' => 'السجل'] as $page => $label)
            <a
                href="{{ route($page) }}"
                @if(request()->routeIs($page)) aria-current="page" @endif
                class="min-h-[44px] flex items-center justify-center rounded-xl text-sm font-bold transition {{ request()->routeIs($page) ? 'bg-white dark:bg-slate-700 text-teal-700 dark:text-teal-300 shadow-sm' : 'text-slate-600 dark:text-slate-300' }}"
            >{{ $label }}</a>
        @endforeach
    </nav>

    @if(session('status'))
        <p role="status" class="p-4 rounded-2xl bg-teal-50 dark:bg-teal-950/40 border border-teal-300 dark:border-teal-700 text-teal-800 dark:text-teal-200 text-sm font-bold leading-relaxed">
            {{ session('status') }}
        </p>
    @endif

    @yield('admin')
</div>
@endsection
