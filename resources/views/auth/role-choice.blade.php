@extends('layouts.app')

@section('title', 'راكب أم سائق؟ - مشوار')

@section('content')
<form method="POST" action="{{ route('role.choice.store') }}" class="px-4 pt-6 flex flex-col gap-4">
    @csrf

    <div>
        <h1 class="text-2xl font-extrabold">مرحباً بك{{ Auth::user()?->name ? '، '.Auth::user()->name : '' }}!</h1>
        <p class="text-soft">هل أنت راكب أم سائق؟ لا يتغيّر هذا الاختيار بعد حفظه.</p>
    </div>

    @if($errors->any())
        <ul role="alert" class="notice-warn">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <div role="radiogroup" aria-label="نوع الحساب" class="flex flex-col gap-2.5">
        <label class="p-4 rounded-xl border-2 border-edge bg-sheet flex items-start gap-3 cursor-pointer has-checked:border-road has-focus-visible:outline-3">
            <input type="radio" name="role" value="rider" @checked(old('role') === 'rider') required class="size-6 mt-0.5 shrink-0 accent-road">
            <span class="flex-1"><b class="block text-lg">أنا راكب</b> <span class="text-soft">أرى المركبات على طريقي وأحجز مقعداً.</span></span>
            <x-icon name="ticket" class="size-8 text-road" />
        </label>
        <label class="p-4 rounded-xl border-2 border-edge bg-sheet flex items-start gap-3 cursor-pointer has-checked:border-road has-focus-visible:outline-3">
            <input type="radio" name="role" value="driver" @checked(old('role') === 'driver') class="size-6 mt-0.5 shrink-0 accent-road">
            <span class="flex-1"><b class="block text-lg">أنا سائق</b> <span class="text-soft">أسجّل مركبتي وخط سيري، وأستقبل الحجوزات.</span></span>
            <x-icon name="van" class="size-8 text-road" />
        </label>
    </div>

    <div class="flex flex-col gap-1">
        <label for="phone" class="font-bold">رقم الجوال</label>
        <input type="tel" name="phone" id="phone" dir="ltr" required inputmode="tel" autocomplete="tel" placeholder="0591234567" value="{{ old('phone', Auth::user()->phone) }}" aria-describedby="phone-note" class="field text-lg font-bold">
        <p id="phone-note" class="text-sm text-soft">يبدأ بـ <span dir="ltr">059</span> أو <span dir="ltr">056</span>. يتصل به السائق أو الراكب عند الرحلة.</p>
    </div>

    <button type="submit" class="button">احفظ وتابع</button>
</form>
@endsection
