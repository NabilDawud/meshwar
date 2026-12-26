@extends('admin.frame')

@section('title', 'محطات الإدارة - مشوار')

@section('admin')
@foreach($groups as $status => $stops)
    <section class="flex flex-col gap-2">
        <h2 class="flex items-center gap-2 text-sm font-black text-slate-700 dark:text-slate-200">
            <span aria-hidden="true" class="w-3 h-3 rounded-full {{ ['closed' => 'bg-rose-600', 'warning' => 'bg-amber-500', 'open' => 'bg-emerald-600'][$status] }}"></span>
            {{ \App\Models\StopStatus::LABELS[$status] }}
            <span class="text-slate-500 dark:text-slate-400 font-bold">{{ count($stops) }}</span>
        </h2>

        <div class="rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 divide-y divide-slate-200 dark:divide-slate-700 overflow-hidden">
            @foreach($stops as $stop)
                <details name="stop">
                    <summary class="min-h-[60px] px-4 py-2.5 flex items-center justify-between gap-3 cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                        <span class="flex flex-col">
                            <span class="text-sm font-bold text-slate-800 dark:text-slate-100">{{ $stop['name_ar'] }}</span>
                            <span class="text-xs text-slate-500 dark:text-slate-400">
                                {{ $stop['municipality'] }}@isset($stop['status_checked_on'])، فُحصت <span dir="ltr" class="tabular-nums">{{ $stop['status_checked_on'] }}</span>@endisset
                            </span>
                        </span>
                        <span class="text-xs font-bold text-teal-700 dark:text-teal-300 shrink-0">تغيير</span>
                    </summary>

                    <div class="px-4 pb-4 flex flex-col gap-3">
                        @if($gazetteer->isInsideDanger($stop['id']))
                            <p class="text-xs leading-relaxed text-rose-700 dark:text-rose-300">الخريطة تضع هذه المحطة داخل الخط الأصفر، وهو منطقة عسكرية خطرة.</p>
                        @endif

                        <div class="grid grid-cols-3 gap-2">
                            @foreach(['open' => 'فتح', 'warning' => 'تحذير', 'closed' => 'إغلاق'] as $next => $label)
                                <a href="{{ route('admin.stops.confirm', [$stop['id'], $next]) }}" class="min-h-[44px] px-2 flex items-center justify-center text-center rounded-xl border border-slate-300 dark:border-slate-600 text-xs font-bold text-slate-700 dark:text-slate-200 active:scale-95 transition">
                                    {{ $next === $status ? 'تجديد الفحص' : $label }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                </details>
            @endforeach
        </div>
    </section>
@endforeach
@endsection
