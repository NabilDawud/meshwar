@extends('layouts.app')

@section('title', 'لا يوجد إنترنت - مشوار')

@section('content')
<div class="p-4 flex flex-col gap-4 text-sm leading-relaxed text-slate-700 dark:text-slate-200">
    <h1 class="text-xl font-black text-slate-800 dark:text-slate-100">هذه الصفحة لا تعمل بدون إنترنت</h1>
    <p>هذه الصفحات محفوظة على هاتفك وتفتح الآن:</p>
    <ul class="flex flex-col gap-2 font-bold">
        <li><a href="{{ route('rider.bookings') }}" class="min-h-12 px-4 flex items-center rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700">حجوزاتي وأرقام السائقين</a></li>
        <li><a href="{{ route('rides.plan') }}" class="min-h-12 px-4 flex items-center rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700">مخطط الرحلات</a></li>
        <li><a href="{{ route('home') }}" class="min-h-12 px-4 flex items-center rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700">الخريطة وآخر قائمة للمركبات</a></li>
    </ul>
</div>
@endsection
