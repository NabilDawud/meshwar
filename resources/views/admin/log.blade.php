@extends('admin.frame')

@section('title', 'سجل الإدارة - مشوار')

@section('admin')
@if($actions->isEmpty())
    <p class="px-4">لا توجد تغييرات بعد. كل تغيير على محطة أو حساب يُكتب هنا، ولا يمكن تعديله أو حذفه.</p>
@else
    <ol class="bg-sheet border-y border-edge divide-y divide-edge">
        @foreach($actions as $action)
            <li class="px-4 py-3 flex flex-col gap-1">
                <span class="font-bold text-ink">{{ $action->label }}: <bdi>{{ $action->subject }}</bdi></span>
                <span>من «{{ $action->before }}» إلى «{{ $action->after }}»</span>
                <time datetime="{{ $action->created_at->toIso8601String() }}" dir="ltr" class="self-start text-sm text-soft tabular-nums">{{ $action->created_at->timezone('Asia/Gaza')->format('Y-m-d H:i') }}</time>
            </li>
        @endforeach
    </ol>

    <div class="px-4">{{ $actions->links() }}</div>
@endif
@endsection
