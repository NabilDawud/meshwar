@extends('layouts.app')

@section('title', ($change === 'suspend' ? 'إيقاف حساب' : 'إعادة حساب').' - مشوار')

@section('content')
<form method="POST" action="{{ route('admin.accounts.update', [$account, $change]) }}" class="p-4 sm:p-6 flex flex-col gap-5">
    @csrf

    <h1 class="text-xl font-black leading-relaxed text-slate-800 dark:text-slate-100">
        {{ $change === 'suspend' ? 'إيقاف' : 'إعادة' }} حساب «<bdi>{{ $account->name }}</bdi>»؟
    </h1>

    <dl class="p-4 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex flex-col gap-1.5 text-sm text-slate-700 dark:text-slate-200">
        <div class="flex justify-between gap-3">
            <dt class="text-slate-500 dark:text-slate-400">النوع</dt>
            <dd class="font-bold">{{ ['driver' => 'سائق', 'rider' => 'راكب'][$account->role] ?? 'لم يختر بعد' }}</dd>
        </div>
        <div class="flex justify-between gap-3">
            <dt class="text-slate-500 dark:text-slate-400">الجوال</dt>
            <dd dir="ltr" class="font-bold tabular-nums">{{ $account->phone ?? '-' }}</dd>
        </div>
        <div class="flex justify-between gap-3">
            <dt class="text-slate-500 dark:text-slate-400 shrink-0">البريد</dt>
            <dd dir="ltr" class="font-bold break-all">{{ $account->email }}</dd>
        </div>
        <div class="flex justify-between gap-3">
            <dt class="text-slate-500 dark:text-slate-400">مسجّل منذ</dt>
            <dd dir="ltr" class="font-bold tabular-nums">{{ $account->created_at?->timezone('Asia/Gaza')->toDateString() ?? '-' }}</dd>
        </div>
    </dl>

    <div class="flex flex-col gap-2 text-sm leading-relaxed text-slate-700 dark:text-slate-200">
        @if($change === 'suspend')
            <p>يخرج الحساب من كل هاتف، ولا يستطيع صاحبه الدخول إلى أن تعيده.</p>
            @if($account->role === 'driver')
                <p>تختفي سيارته وخطوطه عن الركاب.</p>
            @endif
            <dl class="mt-1 p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-300 dark:border-rose-800 text-rose-900 dark:text-rose-100 flex flex-col gap-1.5">
                <div class="flex justify-between gap-3">
                    <dt>رحلات قادمة ستُلغى</dt>
                    <dd class="font-black">{{ $tripsAffected }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt>أشخاص سيصلهم إشعار بالإلغاء</dt>
                    <dd class="font-black">{{ $peopleAffected }}</dd>
                </div>
            </dl>
        @else
            <p>يستطيع صاحب الحساب الدخول من جديد.</p>
            @if($account->role === 'driver')
                <p>تعود سيارته وخطوطه للركاب.</p>
            @endif
            <p>الرحلات التي أُلغيت عند الإيقاف لا تعود.</p>
        @endif
    </div>

    <div class="flex flex-col gap-2">
        <button type="submit" class="min-h-[52px] rounded-2xl {{ $change === 'suspend' ? 'bg-rose-700' : 'bg-teal-700' }} text-white text-base font-bold active:scale-[0.98] transition">
            {{ $change === 'suspend' ? 'أوقف الحساب' : 'أعد الحساب' }}
        </button>
        <a href="{{ route('admin.accounts') }}" class="min-h-[48px] flex items-center justify-center rounded-2xl text-sm font-bold text-slate-600 dark:text-slate-300">رجوع بلا تغيير</a>
    </div>
</form>
@endsection
