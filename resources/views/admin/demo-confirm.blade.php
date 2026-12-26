@extends('layouts.app')

@section('title', ($state === 'on' ? 'تشغيل السيارات التجريبية' : 'إيقاف السيارات التجريبية').' - مشوار')

@section('content')
<form method="POST" action="{{ route('admin.demo.update', $state) }}" class="p-4 sm:p-6 flex flex-col gap-5">
    @csrf

    <h1 class="text-xl font-black leading-relaxed text-slate-800 dark:text-slate-100">{{ $state === 'on' ? 'تشغيل السيارات التجريبية؟' : 'إيقاف السيارات التجريبية؟' }}</h1>

    <div class="p-4 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex flex-col gap-3 text-sm leading-relaxed text-slate-700 dark:text-slate-200">
        @if($state === 'on')
            <p>يراها كل من يفتح التطبيق في يوم لا توجد فيه سيارة حقيقية متاحة، ومعها تنبيه بأن أي سيارة منها لن تأتي.</p>
            <p>إذا توفرت سيارة حقيقية واحدة، تختفي السيارات التجريبية من الخريطة والقائمة.</p>
        @else
            <p>تختفي السيارات عند الجميع، ويحذف كل هاتف نسخته المحفوظة عندما يفتح التطبيق وهو متصل بالإنترنت.</p>
            <p>تُحذف الحجوزات التجريبية نهائياً. الحجوزات الحقيقية لا تتغيّر.</p>

            <dl class="pt-3 border-t border-slate-200 dark:border-slate-700 flex flex-col gap-1.5">
                <div class="flex justify-between gap-3">
                    <dt>حجوزات تجريبية ستُحذف</dt>
                    <dd class="font-black">{{ $bookings }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt>أشخاص لهم حجز تجريبي</dt>
                    <dd class="font-black">{{ $people }}</dd>
                </div>
            </dl>
        @endif
    </div>

    <div class="flex flex-col gap-2">
        <button type="submit" class="min-h-[52px] rounded-2xl {{ $state === 'on' ? 'bg-teal-700' : 'bg-rose-700' }} text-white text-base font-bold active:scale-[0.98] transition">{{ $state === 'on' ? 'شغّل السيارات التجريبية' : 'أوقف السيارات التجريبية' }}</button>
        <a href="{{ route('admin.demo') }}" class="min-h-[48px] flex items-center justify-center rounded-2xl text-sm font-bold text-slate-600 dark:text-slate-300">رجوع بلا تغيير</a>
    </div>
</form>
@endsection
