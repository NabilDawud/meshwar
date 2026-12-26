@extends('admin.frame')

@section('title', 'حسابات الإدارة - مشوار')

@section('admin')
<form method="GET" action="{{ route('admin.accounts') }}" role="search" class="px-4 flex gap-2">
    <input
        type="search"
        name="q"
        value="{{ $search }}"
        aria-label="ابحث عن حساب"
        placeholder="الاسم أو الجوال أو البريد"
        class="field flex-1"
    >
    <button type="submit" class="button min-h-12">ابحث</button>
</form>

@if($accounts->isEmpty())
    <p class="px-4">
        لا يوجد حساب بهذا الاسم أو الرقم أو البريد. جرّب جزءاً أقصر منه.
    </p>
@else
    <ul class="bg-sheet border-y border-edge divide-y divide-edge">
        @foreach($accounts as $account)
            <li class="min-h-[68px] px-4 py-3 flex items-center justify-between gap-3">
                <div class="min-w-0 flex flex-col">
                    <span class="text-base font-bold text-ink break-words"><bdi>{{ $account->name }}</bdi></span>
                    <span class="text-sm text-soft">
                        {{ ['driver' => 'سائق', 'rider' => 'راكب'][$account->role] ?? 'لم يختر نوع الحساب' }}@if($account->phone)، <span dir="ltr" class="tabular-nums">{{ $account->phone }}</span>@endif
                    </span>
                    @if($account->suspended_at)
                        <span class="text-sm font-bold text-warn">موقوف منذ <span dir="ltr" class="tabular-nums">{{ $account->suspended_at->timezone('Asia/Gaza')->toDateString() }}</span></span>
                    @endif
                </div>

                @if($account->is_admin)
                    <span class="text-sm font-bold text-soft shrink-0">حساب المدير</span>
                @else
                    <a
                        href="{{ route('admin.accounts.confirm', [$account, $account->suspended_at ? 'restore' : 'suspend']) }}"
                        aria-label="{{ $account->suspended_at ? 'إعادة' : 'إيقاف' }} حساب {{ $account->name }}"
                        class="button-second shrink-0"
                    >{{ $account->suspended_at ? 'إعادة' : 'إيقاف' }}</a>
                @endif
            </li>
        @endforeach
    </ul>

    <div class="px-4">{{ $accounts->links() }}</div>
@endif
@endsection
