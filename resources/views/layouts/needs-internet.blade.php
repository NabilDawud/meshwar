@extends('layouts.app')

@section('title', 'لا يوجد إنترنت - مشوار')

@section('content')
<div class="p-4 flex flex-col gap-4 text-base leading-relaxed text-ink">
    <h1 class="text-xl font-extrabold text-ink">هذه الصفحة لا تعمل بدون إنترنت</h1>
    <p>هذه الصفحات محفوظة على هاتفك وتفتح الآن:</p>
    <ul class="flex flex-col gap-2 font-bold">
        <li><a href="{{ route('rider.bookings') }}" class="button-second">حجوزاتي وأرقام السائقين</a></li>
        <li><a href="{{ route('rides.plan') }}" class="button-second">مخطط الرحلات</a></li>
        <li><a href="{{ route('home') }}" class="button-second">الخريطة وآخر قائمة للمركبات</a></li>
    </ul>
</div>
@endsection
