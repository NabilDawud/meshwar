@extends('admin.frame')

@section('title', 'حسابات الإدارة - مشوار')

@section('admin')
<form method="GET" action="{{ route('admin.accounts') }}" role="search" class="flex gap-2">
    <input
        type="search"
        name="q"
        value="{{ $search }}"
        aria-label="ابحث عن حساب"
        placeholder="الاسم أو الجوال أو البريد"
        class="flex-1 min-w-0 min-h-[48px] px-4 rounded-2xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100"
    >
    <button type="submit" class="min-h-[48px] px-5 rounded-2xl bg-teal-700 text-white text-sm font-bold active:scale-95 transition">ابحث</button>
</form>

@if($accounts->isEmpty())
    <p class="p-6 text-center text-sm leading-relaxed text-slate-600 dark:text-slate-300">
        لا يوجد حساب بهذا الاسم أو الرقم أو البريد. جرّب جزءاً أقصر منه.
    </p>
@else
    <ul class="rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 divide-y divide-slate-200 dark:divide-slate-700">
        @foreach($accounts as $account)
            <li class="min-h-[68px] px-4 py-3 flex items-center justify-between gap-3">
                <div class="min-w-0 flex flex-col">
                    <span class="text-sm font-bold text-slate-800 dark:text-slate-100 break-words"><bdi>{{ $account->name }}</bdi></span>
                    <span class="text-xs text-slate-500 dark:text-slate-400">
                        {{ ['driver' => 'سائق', 'rider' => 'راكب'][$account->role] ?? 'لم يختر نوع الحساب' }}@if($account->phone)، <span dir="ltr" class="tabular-nums">{{ $account->phone }}</span>@endif
                    </span>
                    @if($account->suspended_at)
                        <span class="text-xs font-bold text-rose-700 dark:text-rose-300">موقوف منذ <span dir="ltr" class="tabular-nums">{{ $account->suspended_at->timezone('Asia/Gaza')->toDateString() }}</span></span>
                    @endif
                </div>

                @if($account->is_admin)
                    <span class="text-xs font-bold text-slate-500 dark:text-slate-400 shrink-0">حساب المدير</span>
                @else
                    <a
                        href="{{ route('admin.accounts.confirm', [$account, $account->suspended_at ? 'restore' : 'suspend']) }}"
                        aria-label="{{ $account->suspended_at ? 'إعادة' : 'إيقاف' }} حساب {{ $account->name }}"
                        class="min-h-[44px] px-4 flex items-center rounded-xl border text-xs font-bold shrink-0 active:scale-95 transition {{ $account->suspended_at ? 'border-teal-700 text-teal-700 dark:border-teal-400 dark:text-teal-300' : 'border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-200' }}"
                    >{{ $account->suspended_at ? 'إعادة' : 'إيقاف' }}</a>
                @endif
            </li>
        @endforeach
    </ul>

    {{ $accounts->links() }}
@endif
@endsection
