{{-- A rating that was given. $count is what the page calls the number of stars. --}}
<span role="img" :aria-label="{{ $count }} + ' من 5'" class="flex text-road">
    <template x-for="star in 5" :key="star">
        <x-icon name="star" class="size-5" ::class="star <= {{ $count }} ? 'fill-current' : 'text-soft'" />
    </template>
</span>
