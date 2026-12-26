@extends('layouts.app')

@section('title', 'تسجيل الدخول - مشوار')

@section('content')
<div class="px-4 pt-8 flex flex-col gap-4">
    <div>
        <h1 class="text-2xl font-extrabold">ادخل إلى مشوار</h1>
        <p class="text-soft">احجز مقعدك، أو سجّل مركبتك واستقبل الركاب.</p>
    </div>

    @error('auth')
        <p role="alert" class="notice-warn">{{ $message }}</p>
    @enderror

    <a href="{{ route('auth.google') }}" class="button-second bg-sheet">
        <svg class="w-5 h-5" viewBox="0 0 24 24" aria-hidden="true">
            <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
            <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
            <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
            <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
        </svg>
        المتابعة باستخدام Google
    </a>
    <p class="text-sm text-soft">تدخل بحسابك في Google، ولا تحتاج إلى كلمة مرور جديدة.</p>

    @env(['local', 'testing'])
        <section aria-labelledby="quick-title" class="pt-4 border-t border-edge flex flex-col gap-2">
            <h2 id="quick-title" class="font-bold">دخول سريع للتجربة</h2>
            <div class="grid grid-cols-2 gap-2">
                <a href="{{ route('auth.google.mock', ['role' => 'rider']) }}" class="button-second">كراكب</a>
                <a href="{{ route('auth.google.mock', ['role' => 'driver']) }}" class="button-second">كسائق</a>
            </div>
        </section>
    @endenv

    <a href="{{ route('home') }}" class="text-button self-start">تابع بدون دخول</a>
</div>
@endsection
