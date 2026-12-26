@extends('admin.frame')

@section('title', 'سجل الإدارة - مشوار')

@section('admin')
@if($actions->isEmpty())
    <p class="p-6 text-center text-sm leading-relaxed text-slate-600 dark:text-slate-300">لا توجد تغييرات بعد. كل تغيير على محطة أو حساب يُكتب هنا، ولا يمكن تعديله أو حذفه.</p>
@else
    <ol class="rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 divide-y divide-slate-200 dark:divide-slate-700">
        @foreach($actions as $action)
            <li class="px-4 py-3 flex flex-col gap-1 text-sm leading-relaxed text-slate-700 dark:text-slate-200">
                <span class="font-bold text-slate-800 dark:text-slate-100">{{ $action->label }}: <bdi>{{ $action->subject }}</bdi></span>
                <span>من «{{ $action->before }}» إلى «{{ $action->after }}»</span>
                <time datetime="{{ $action->created_at->toIso8601String() }}" dir="ltr" class="self-start text-xs text-slate-500 dark:text-slate-400 tabular-nums">{{ $action->created_at->timezone('Asia/Gaza')->format('Y-m-d H:i') }}</time>
            </li>
        @endforeach
    </ol>

    {{ $actions->links() }}
@endif
@endsection
