@extends('layouts.app')

@php
    [$question, $button, $look] = match (true) {
        $isSameStatus => ['تجديد فحص محطة', 'احفظ تاريخ الفحص', 'button'],
        $status === 'closed' => ['إغلاق محطة', 'أغلق المحطة', 'button-stop'],
        $status === 'warning' => ['وضع تحذير على محطة', 'ضع التحذير', 'button'],
        default => ['فتح محطة', 'افتح المحطة', 'button'],
    };
@endphp

@section('title', $question.' - مشوار')

@section('content')
<form method="POST" action="{{ route('admin.stops.update', [$stop['id'], $status]) }}" class="p-4 flex flex-col gap-5">
    @csrf

    <h1 class="text-xl font-extrabold">{{ $question }} «{{ $stop['name_ar'] }}»؟</h1>

    <div class="part border-t -mx-4 flex flex-col gap-3">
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

        <dl class="pt-3 border-t border-edge flex flex-col gap-1.5">
            <div class="flex justify-between gap-3">
                <dt>سائقون على خطوطهم هذه المحطة</dt>
                <dd class="font-extrabold">{{ $driversAffected }}</dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt>ركاب لهم حجز قادم منها أو إليها</dt>
                <dd class="font-extrabold">{{ $ridersAffected }}</dd>
            </div>
        </dl>
    </div>

    <div class="flex flex-col gap-1">
        <label for="checked_on" class="font-bold">متى فُحصت المحطة؟</label>
        <select id="checked_on" name="checked_on" required class="field">
            <option value="">اختر اليوم</option>
            @foreach($daysToChoose as $day => $name)
                <option value="{{ $day }}" @selected($day === old('checked_on', $suggestedDate))>{{ $name }}</option>
            @endforeach
        </select>
        @isset($stop['status_checked_on'])
            <p class="text-sm text-soft">آخر فحص مسجّل: <span dir="ltr" class="tabular-nums">{{ $stop['status_checked_on'] }}</span></p>
        @endisset
        @error('checked_on')
            <p role="alert" class="font-bold text-warn">{{ $message }}</p>
        @enderror
    </div>

    @if($opensDanger)
        <div class="notice-warn flex flex-col gap-3">
            <p class="font-bold">الخريطة تضع هذه المحطة داخل الخط الأصفر، وهو منطقة عسكرية خطرة. فتحها قد يرسل الناس إلى مكان خطر.</p>
            <label class="min-h-[44px] flex items-center gap-3 font-bold">
                <input type="checkbox" name="danger_checked" value="1" required>
                <span>تحققت بنفسي من أن الوصول إلى المحطة آمن الآن.</span>
            </label>
            @error('danger_checked')
                <p role="alert" class="font-bold">{{ $message }}</p>
            @enderror
        </div>
    @endif

    <div class="flex flex-col gap-2">
        <button type="submit" class="{{ $look }}">{{ $button }}</button>
        <a href="{{ route('admin.stops') }}" class="button-second">رجوع بلا تغيير</a>
    </div>
</form>
@endsection
