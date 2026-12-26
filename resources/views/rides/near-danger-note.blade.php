{{-- Explains the ⚠️ in front of a stop. The danger area moves, so the note says how old our information is. --}}
@inject('gazetteer', 'App\Services\GazetteerService')
@if($checkedOn = $gazetteer->warningsCheckedOn())
    <p class="py-2 text-sm text-soft">
        ⚠️ تعني محطة قريبة من منطقة عسكرية خطرة (أقل من كيلومتر، أو أبعد قليلاً). فحصنا الخريطة في <span dir="ltr" class="whitespace-nowrap">{{ $checkedOn }}</span> وقد يكون الوضع تغيّر. غالباً يسلك السائق طريقاً فرعياً قربها، فاسأله أو اسأل أهل المنطقة قبل أن تتحرك.
    </p>
@endif
