@extends('admin.frame')

@section('title', 'السيارات التجريبية - مشوار')

@section('admin')
<section class="part border-t flex flex-col gap-3">
    <h2 class="text-lg font-extrabold">{{ $isOn ? 'السيارات التجريبية تعمل' : 'السيارات التجريبية متوقفة' }}</h2>
    <p>سيارات رمادية عليها كلمة «{{ \App\Services\DemoCars::LABEL }}»، ليجرّب الناس التطبيق. تظهر فقط في يوم لا توجد فيه أي سيارة حقيقية متاحة.</p>
    <a href="{{ route('admin.demo.confirm', $isOn ? 'off' : 'on') }}" class="{{ $isOn ? 'button-stop' : 'button' }}">{{ $isOn ? 'إيقاف' : 'تشغيل' }}</a>
</section>

<section>
    <h2 class="px-4 pb-2 text-lg font-extrabold">خطوط السيارات التجريبية <span class="text-soft">{{ $cars->count() }}</span></h2>
    <ul class="bg-sheet border-y border-edge divide-y divide-edge">
        @foreach($cars as $car)
            <li class="px-4 py-3"><b>{{ $car['vehicle_type_arabic'] }}</b>: {{ $car['route_name'] }}</li>
        @endforeach
    </ul>
    <p class="px-4 pt-2 text-sm text-soft">لا تمر هذه السيارات بأي محطة مغلقة أو عليها تحذير. إذا تغيّرت حالة محطة، تتغيّر الخطوط وحدها.</p>
</section>
@endsection
