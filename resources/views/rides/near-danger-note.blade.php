{{-- Explains the ⚠️ in front of a stop. The danger area moves, so the note says how old our information is. --}}
@inject('gazetteer', 'App\Services\GazetteerService')
@if($checkedOn = $gazetteer->warningsCheckedOn())
    <p class="text-xs leading-relaxed text-amber-800 dark:text-amber-200">
        ⚠️ تعني محطة قريبة من منطقة عسكرية خطرة (أقل من كيلومتر، أو أبعد قليلاً). فحصنا الخريطة في <span dir="ltr" class="font-mono whitespace-nowrap">{{ $checkedOn }}</span> وقد يكون الوضع تغيّر، فاسأل أهل المنطقة أو السائق قبل أن تتحرك.
    </p>
@endif
