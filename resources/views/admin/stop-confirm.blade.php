@extends('layouts.app')

@php
    [$question, $button, $colour] = match (true) {
        $isSameStatus => ['تجديد فحص محطة', 'احفظ تاريخ الفحص', 'bg-teal-700'],
        $status === 'closed' => ['إغلاق محطة', 'أغلق المحطة', 'bg-rose-700'],
        $status === 'warning' => ['وضع تحذير على محطة', 'ضع التحذير', 'bg-amber-700'],
        default => ['فتح محطة', 'افتح المحطة', 'bg-teal-700'],
    };
@endphp

@section('title', $question.' - مشوار')

@section('content')
<form method="POST" action="{{ route('admin.stops.update', [$stop['id'], $status]) }}" class="p-4 sm:p-6 flex flex-col gap-5">
    @csrf

    <h1 class="text-xl font-black leading-relaxed text-slate-800 dark:text-slate-100">{{ $question }} «{{ $stop['name_ar'] }}»؟</h1>

    <div class="p-4 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex flex-col gap-3 text-sm leading-relaxed text-slate-700 dark:text-slate-200">
        @if($isSameStatus)
            <p>تبقى حالة المحطة كما هي ({{ \App\Models\StopStatus::LABELS[$status] }})، ويتغيّر تاريخ آخر فحص فقط.</p>
        @elseif($status === 'closed')
            <p>تختفي المحطة من القوائم ومن خطوط السائقين، ويحذفها كل هاتف عند اتصاله بالإنترنت.</p>
            <p>الحجوزات القائمة لا تُلغى، لكن الراكب والسائق يريان تنبيهاً عليها.</p>
        @elseif($status === 'warning')
            <p>تبقى المحطة مستخدمة وتظهر بجانبها علامة ⚠️، ومعناها للناس: قريبة من منطقة عسكرية خطرة (أقل من كيلومتر، أو أبعد قليلاً).</p>
        @else
            <p>تعود المحطة إلى القوائم وإلى خطوط السائقين بلا علامة تحذير.</p>
        @endif

        <dl class="pt-3 border-t border-slate-200 dark:border-slate-700 flex flex-col gap-1.5">
            <div class="flex justify-between gap-3">
                <dt>سائقون على خطوطهم هذه المحطة</dt>
                <dd class="font-black">{{ $driversAffected }}</dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt>ركاب لهم حجز قادم منها أو إليها</dt>
                <dd class="font-black">{{ $ridersAffected }}</dd>
            </div>
        </dl>
    </div>

    <div class="flex flex-col gap-1.5">
        <label for="checked_on" class="text-sm font-bold text-slate-700 dark:text-slate-200">متى فُحصت المحطة؟</label>
        <input
            type="date"
            id="checked_on"
            name="checked_on"
            value="{{ old('checked_on', $suggestedDate) }}"
            min="{{ $stop['status_checked_on'] ?? '' }}"
            max="{{ $today }}"
            required
            dir="ltr"
            class="w-full min-h-[48px] px-3.5 rounded-2xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 dark:scheme-dark"
        >
        @isset($stop['status_checked_on'])
            <p class="text-xs text-slate-500 dark:text-slate-400">آخر فحص مسجّل: <span dir="ltr" class="tabular-nums">{{ $stop['status_checked_on'] }}</span></p>
        @endisset
        @error('checked_on')
            <p role="alert" class="text-sm font-bold text-rose-700 dark:text-rose-300">{{ $message }}</p>
        @enderror
    </div>

    @if($opensDanger)
        <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border-2 border-rose-600 flex flex-col gap-3 text-sm leading-relaxed text-rose-900 dark:text-rose-100">
            <p class="font-bold">الخريطة تضع هذه المحطة داخل الخط الأصفر، وهو منطقة عسكرية خطرة. فتحها قد يرسل الناس إلى مكان خطر.</p>
            <label class="min-h-[44px] flex items-center gap-3 font-bold">
                <input type="checkbox" name="danger_checked" value="1" required class="w-6 h-6 shrink-0 accent-rose-700">
                <span>تحققت بنفسي من أن الوصول إلى المحطة آمن الآن.</span>
            </label>
            @error('danger_checked')
                <p role="alert" class="font-bold">{{ $message }}</p>
            @enderror
        </div>
    @endif

    <div class="flex flex-col gap-2">
        <button type="submit" class="min-h-[52px] rounded-2xl {{ $colour }} text-white text-base font-bold active:scale-[0.98] transition">{{ $button }}</button>
        <a href="{{ route('admin.stops') }}" class="min-h-[48px] flex items-center justify-center rounded-2xl text-sm font-bold text-slate-600 dark:text-slate-300">رجوع بلا تغيير</a>
    </div>
</form>
@endsection
