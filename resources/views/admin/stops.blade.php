@extends('admin.frame')

@section('title', 'محطات الإدارة - مشوار')

@section('admin')
@foreach($groups as $status => $stops)
    <section>
        <h2 class="px-4 pb-2 text-lg font-extrabold {{ $status === 'open' ? '' : 'text-warn' }}">{{ \App\Models\StopStatus::LABELS[$status] }} <span class="text-soft">{{ count($stops) }}</span></h2>

        <div class="bg-sheet border-y border-edge divide-y divide-edge">
            @foreach($stops as $stop)
                <details name="stop">
                    <summary class="min-h-[60px] px-4 py-2.5">
                        <span>
                            <b class="block">{{ $stop['name_ar'] }}</b>
                            <span class="text-sm text-soft">{{ $stop['municipality'] }}@isset($stop['status_checked_on'])، فُحصت <span dir="ltr">{{ $stop['status_checked_on'] }}</span>@endisset</span>
                        </span>
                    </summary>

                    <div class="px-4 pb-4 flex flex-col gap-3">
                        @if($gazetteer->isInsideDanger($stop['id']))
                            <p class="notice-warn">الخريطة تضع هذه المحطة داخل الخط الأصفر، وهو منطقة عسكرية خطرة.</p>
                        @endif

                        <div class="grid grid-cols-3 gap-2">
                            @foreach(['open' => 'فتح', 'warning' => 'تحذير', 'closed' => 'إغلاق'] as $next => $label)
                                <a href="{{ route('admin.stops.confirm', [$stop['id'], $next]) }}" class="button-second px-2">{{ $next === $status ? 'تجديد الفحص' : $label }}</a>
                            @endforeach
                        </div>
                    </div>
                </details>
            @endforeach
        </div>
    </section>
@endforeach
@endsection
