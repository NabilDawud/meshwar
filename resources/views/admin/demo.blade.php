@extends('admin.frame')

@section('title', 'السيارات التجريبية - مشوار')

@section('admin')
<section class="p-4 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex flex-col gap-4 text-sm leading-relaxed text-slate-700 dark:text-slate-200">
    <h2 class="flex items-center gap-2 text-base font-black text-slate-800 dark:text-slate-100">
        <span aria-hidden="true" class="w-3 h-3 rounded-full {{ $isOn ? 'bg-emerald-600' : 'bg-slate-500' }}"></span>
        {{ $isOn ? 'السيارات التجريبية تعمل' : 'السيارات التجريبية متوقفة' }}
    </h2>
    <p>سيارات رمادية عليها كلمة «{{ \App\Services\DemoCars::LABEL }}»، ليجرّب الناس التطبيق. تظهر فقط في يوم لا توجد فيه أي سيارة حقيقية متاحة.</p>
    <a href="{{ route('admin.demo.confirm', $isOn ? 'off' : 'on') }}" class="min-h-[48px] flex items-center justify-center rounded-2xl text-base font-bold text-white {{ $isOn ? 'bg-rose-700' : 'bg-teal-700' }} active:scale-[0.98] transition">{{ $isOn ? 'إيقاف' : 'تشغيل' }}</a>
</section>

<section class="flex flex-col gap-2">
    <h2 class="text-sm font-black text-slate-700 dark:text-slate-200">خطوط السيارات التجريبية <span class="text-slate-500 dark:text-slate-400">{{ $cars->count() }}</span></h2>
    <ul class="rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 divide-y divide-slate-200 dark:divide-slate-700">
        @foreach($cars as $car)
            <li class="px-4 py-3 text-sm leading-relaxed text-slate-700 dark:text-slate-200"><span class="font-bold">{{ $car['vehicle_type_arabic'] }}</span>: {{ $car['route_name'] }}</li>
        @endforeach
    </ul>
    <p class="text-xs leading-relaxed text-slate-600 dark:text-slate-300">لا تمر هذه السيارات بأي محطة مغلقة أو عليها تحذير. إذا تغيّرت حالة محطة، تتغيّر الخطوط وحدها.</p>
</section>
@endsection
