{{-- The stops of a list, in groups. $value is what the page keeps of the chosen stop: "id" or "name_ar". --}}
<template x-for="group in stopGroups(landmarks)" :key="group.name">
    <optgroup :label="group.name">
        <template x-for="item in group.stops" :key="item.id">
            <option :value="item.{{ $value }}" x-text="stopLabel(item)"></option>
        </template>
    </optgroup>
</template>
