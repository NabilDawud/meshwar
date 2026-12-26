@extends('layouts.app')

@section('title', ($state === 'on' ? 'تشغيل السيارات التجريبية' : 'إيقاف السيارات التجريبية').' - مشوار')

@section('content')
<form method="POST" action="{{ route('admin.demo.update', $state) }}" class="p-4 flex flex-col gap-5">
    @csrf

    <h1 class="text-xl font-extrabold">{{ $state === 'on' ? 'تشغيل السيارات التجريبية؟' : 'إيقاف السيارات التجريبية؟' }}</h1>

    <div class="part border-t -mx-4 flex flex-col gap-3">
        @if($state === 'on')
            <p>يراها كل من يفتح التطبيق في يوم لا توجد فيه سيارة حقيقية متاحة، ومعها تنبيه بأن أي سيارة منها لن تأتي.</p>
            <p>إذا توفرت سيارة حقيقية واحدة، تختفي السيارات التجريبية من الخريطة والقائمة.</p>
        @else
            <p>تختفي السيارات عند الجميع، ويحذف كل هاتف نسخته المحفوظة عندما يفتح التطبيق وهو متصل بالإنترنت.</p>
            <p>تُحذف الحجوزات التجريبية نهائياً. الحجوزات الحقيقية لا تتغيّر.</p>

            <dl class="pt-3 border-t border-edge flex flex-col gap-1.5">
                <div class="flex justify-between gap-3">
                    <dt>حجوزات تجريبية ستُحذف</dt>
                    <dd class="font-extrabold">{{ $bookings }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt>أشخاص لهم حجز تجريبي</dt>
                    <dd class="font-extrabold">{{ $people }}</dd>
                </div>
            </dl>
        @endif
    </div>

    <div class="flex flex-col gap-2">
        <button type="submit" class="{{ $state === 'on' ? 'button' : 'button-stop' }}">{{ $state === 'on' ? 'شغّل السيارات التجريبية' : 'أوقف السيارات التجريبية' }}</button>
        <a href="{{ route('admin.demo') }}" class="button-second">رجوع بلا تغيير</a>
    </div>
</form>
@endsection
