@extends('layouts.app')

@section('title', ($change === 'suspend' ? 'إيقاف حساب' : 'إعادة حساب').' - مشوار')

@section('content')
<form method="POST" action="{{ route('admin.accounts.update', [$account, $change]) }}" class="p-4 flex flex-col gap-5">
    @csrf

    <h1 class="text-xl font-extrabold">
        {{ $change === 'suspend' ? 'إيقاف' : 'إعادة' }} حساب «<bdi>{{ $account->name }}</bdi>»؟
    </h1>

    <dl class="part border-t -mx-4 flex flex-col gap-1.5">
        <div class="flex justify-between gap-3">
            <dt class="text-soft">النوع</dt>
            <dd class="font-bold">{{ ['driver' => 'سائق', 'rider' => 'راكب'][$account->role] ?? 'لم يختر بعد' }}</dd>
        </div>
        <div class="flex justify-between gap-3">
            <dt class="text-soft">الجوال</dt>
            <dd dir="ltr" class="font-bold tabular-nums">{{ $account->phone ?? '-' }}</dd>
        </div>
        <div class="flex justify-between gap-3">
            <dt class="text-soft shrink-0">البريد</dt>
            <dd dir="ltr" class="font-bold break-all">{{ $account->email }}</dd>
        </div>
        <div class="flex justify-between gap-3">
            <dt class="text-soft">مسجّل منذ</dt>
            <dd dir="ltr" class="font-bold tabular-nums">{{ $account->created_at?->timezone('Asia/Gaza')->toDateString() ?? '-' }}</dd>
        </div>
    </dl>

    <div class="flex flex-col gap-2">
        @if($change === 'suspend')
            <p>يخرج الحساب من كل هاتف، ولا يستطيع صاحبه الدخول إلى أن تعيده.</p>
            @if($account->role === 'driver')
                <p>تختفي سيارته وخطوطه عن الركاب.</p>
            @endif
            <dl class="notice-warn mt-1 flex flex-col gap-1.5">
                <div class="flex justify-between gap-3">
                    <dt>رحلات قادمة ستُلغى</dt>
                    <dd class="font-extrabold">{{ $tripsAffected }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt>أشخاص سيصلهم إشعار بالإلغاء</dt>
                    <dd class="font-extrabold">{{ $peopleAffected }}</dd>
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
        <button type="submit" class="{{ $change === 'suspend' ? 'button-stop' : 'button' }}">
            {{ $change === 'suspend' ? 'أوقف الحساب' : 'أعد الحساب' }}
        </button>
        <a href="{{ route('admin.accounts') }}" class="button-second">رجوع بلا تغيير</a>
    </div>
</form>
@endsection
