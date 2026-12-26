@extends('layouts.app')

@section('title', 'الملف الشخصي - مشوار')

@section('content')
<div class="flex flex-col">
    <h1 class="px-4 pt-3 pb-2 text-xl font-extrabold">الملف الشخصي</h1>

    @if(session('status'))
        <p role="status" class="notice border-t border-t-edge font-semibold">{{ session('status') }}</p>
    @endif
    @if($errors->has('profile'))
        <p role="alert" class="notice-warn font-semibold">{{ $errors->first('profile') }}</p>
    @endif

    <section aria-label="حسابك" class="part border-t flex items-center gap-4">
        @if($user->avatar)
            <img src="{{ $user->avatar }}" alt="" class="w-16 h-16 rounded-full border border-edge shrink-0">
        @else
            <span aria-hidden="true" class="w-16 h-16 rounded-full bg-road text-on-road font-extrabold text-2xl flex items-center justify-center shrink-0">{{ mb_substr($user->name, 0, 1) }}</span>
        @endif
        <div class="min-w-0">
            <h2 class="text-lg font-extrabold">{{ $user->name }}</h2>
            <p>{{ $user->role === 'driver' ? 'سائق' : 'راكب' }}، <span dir="ltr">{{ $user->phone ?? 'لم تكتب رقمك' }}</span></p>
            <p class="text-sm text-soft break-all"><bdi>{{ $user->email }}</bdi></p>
        </div>
    </section>

    @if($user->is_admin)
        <a href="{{ route('admin.stops') }}" class="button-second m-4 mb-0">لوحة الإدارة</a>
    @endif

    <h2 class="px-4 pt-4 pb-2 text-lg font-extrabold">تعديل البيانات</h2>
    <form action="{{ route('profile.update') }}" method="POST" class="part border-t flex flex-col gap-4">
        @csrf

        <div class="flex flex-col gap-1">
            <label for="name" class="font-bold">اسمك</label>
            <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}" required minlength="3" maxlength="60" autocomplete="name" aria-describedby="name-note" class="field">
            <p id="name-note" class="text-sm text-soft">يراه السائق أو الراكب عند الحجز.</p>
            @error('name')
                <p role="alert" class="font-bold text-warn">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex flex-col gap-1">
            <label for="phone" class="font-bold">رقم الجوال</label>
            <input type="tel" id="phone" name="phone" value="{{ old('phone', $user->phone) }}" required autocomplete="tel" dir="ltr" placeholder="0599123456" aria-describedby="phone-note" class="field">
            <p id="phone-note" class="text-sm text-soft">جوال أو أوريدو، مثل <span dir="ltr">0599123456</span> أو <span dir="ltr">0569123456</span>.</p>
            @error('phone')
                <p role="alert" class="font-bold text-warn">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="button">احفظ التعديلات</button>
    </form>

    <section aria-labelledby="privacy-title" class="p-4">
        <h2 id="privacy-title" class="font-bold">من يرى رقمك؟</h2>
        <ul class="mt-1 ps-5 list-disc text-sm text-soft">
            <li>لا نكشف رقم الجوال إلا للطرف الآخر (السائق أو الراكب)، بعد تأكيد الحجز أو قبول عرض المشوار الخاص.</li>
            <li>تستطيع تغيير رقمك 3 مرات في 24 ساعة.</li>
            <li>لا يتغيّر الاسم أو الرقم أثناء رحلة جارية.</li>
        </ul>
    </section>
</div>
@endsection
