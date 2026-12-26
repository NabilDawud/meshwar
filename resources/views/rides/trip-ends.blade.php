{{-- Where from and where to. $from and $to are what the page calls them, $empty what a list says before anything is chosen. --}}
<div class="trip-ends">
    @foreach([$from => 'من', $to => 'إلى'] as $model => $label)
        <label>
            <span class="w-6 text-sm text-soft">{{ $label }}</span>
            <select x-model="{{ $model }}" @change="{{ $changed }}">
                <option value="">{{ $empty }}</option>
                @include('rides.stop-options', ['value' => 'name_ar'])
            </select>
            <x-icon name="down" />
        </label>
    @endforeach
</div>
