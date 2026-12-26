{{-- The line of a route: its stops, the part the rider takes, and the vehicle where it was last seen. $line is what routeLine() answers, $age how old that place is. --}}
<div x-data="{ line: routeLine({ stops: [] }) }" x-effect="line = {{ $line }}" class="flex flex-col">
    <template x-if="line.car">
        <p class="mt-2 max-w-[70%] text-sm leading-normal text-soft" :class="line.car.at > 50 && 'self-end text-end'"
            :style="line.car.at > 50 ? `margin-inline-end: calc((100% - 40px) * ${(100 - line.car.at) / 100})` : `margin-inline-start: calc((100% - 40px) * ${line.car.at / 100})`">
            <span class="block text-base font-bold text-ink" x-text="line.car.name"></span>
            <span x-text="{{ $age ?? "''" }}"></span>
        </p>
    </template>
    <div class="line" role="img" :aria-label="'المحطات بالترتيب: ' + line.stops.map(stop => stop.name).join('، ')">
        <span class="line-all"></span>
        <span class="line-ride" :style="`inset-inline: ${line.ride.start}% ${100 - line.ride.end}%`"></span>
        <template x-for="(stop, index) in line.stops" :key="index">
            <span class="stop" :class="{ 'is-in-ride': stop.isInRide, 'is-near-danger': stop.isNearDanger }" :style="`inset-inline-start: ${stop.at}%`">
                <svg x-show="stop.isNearDanger" class="icon size-5.5" viewBox="0 0 24 24"><use href="#icon-warn"></use></svg>
            </span>
        </template>
        <template x-if="line.car">
            <span class="car" :class="line.car.isOld && 'is-old'" :style="`inset-inline-start: ${line.car.at}%`"><x-icon name="van" class="size-5.5" /></span>
        </template>
    </div>
    <p class="flex justify-between gap-4 text-sm leading-normal text-soft">
        <span><span x-show="line.ride.start > 0 || line.ride.end < 100">تركب من </span><b class="text-ink" x-text="line.from"></b></span>
        <span class="text-end"><span x-show="line.ride.start > 0 || line.ride.end < 100">تنزل في </span><b class="text-ink" x-text="line.to"></b></span>
    </p>
    <p x-show="line.nearDanger.length > 0" class="mt-1.5 flex items-start gap-1.5 text-sm font-semibold text-warn">
        <x-icon name="warn" class="size-5" />
        <span x-text="'قرب منطقة عسكرية خطرة: ' + line.nearDanger.join('، ')"></span>
    </p>
</div>
