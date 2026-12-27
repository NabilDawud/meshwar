@extends('layouts.app')

@section('title', 'مركبتي - مشوار')

@section('content')
<div class="flex flex-col" x-data="vehicleForm({
    type: @js(old('type', $vehicle->type ?? 'ajala')),
    seatCount: @js((int) old('seat_count', $vehicle->seat_count ?? 10)),
    licensePlate: @js(old('license_plate', $vehicle->license_plate ?? '')),
    status: @js(old('status', $vehicle->status ?? 'active')),
    existingPhotos: @js($vehicle->photos ?? [])
})">
    @include('layouts.unsaved-draft')

    <h1 class="px-4 pt-3 pb-2 text-xl font-extrabold">مركبتي</h1>

    <form @submit.prevent="saveVehicle" class="part border-t flex flex-col gap-5">
        @csrf

        <div role="group" aria-labelledby="type-title" class="flex flex-col gap-1">
            <h2 id="type-title" class="font-bold">ما نوعها؟</h2>
            <div class="grid grid-cols-3 gap-2">
                @foreach(['ajala' => 'عجلة', 'car' => 'سيارة', 'bus' => 'باص'] as $type => $name)
                    <button type="button" @click="type = '{{ $type }}'" :aria-pressed="type === '{{ $type }}'" class="choice">{{ $name }}</button>
                @endforeach
            </div>
        </div>

        <div role="group" aria-labelledby="seats-title" class="flex items-center justify-between gap-3">
            <h2 id="seats-title" class="font-bold">مقاعد الركاب</h2>
            <div class="flex items-center gap-2">
                <button type="button" @click="seatCount = Math.max(1, seatCount - 1)" :disabled="seatCount <= 1" aria-label="مقعد أقل" class="choice"><x-icon name="minus" /></button>
                <output class="w-24 text-center text-lg font-extrabold" x-text="counted(seatCount, 'seats')"></output>
                <button type="button" @click="seatCount = Math.min(60, seatCount + 1)" :disabled="seatCount >= 60" aria-label="مقعد إضافي" class="choice"><x-icon name="plus" /></button>
            </div>
        </div>

        <label class="flex flex-col gap-1 font-bold">
            رقم اللوحة، أو علامة تميّزها
            <input type="text" id="plate" x-model="licensePlate" placeholder="مثال: غزة - 7890 أو عجلة أبو العبد" class="field">
        </label>

        <div role="group" aria-labelledby="status-title" class="flex flex-col gap-1">
            <h2 id="status-title" class="font-bold">هل تعمل الآن؟</h2>
            <div class="grid grid-cols-2 gap-2">
                <button type="button" @click="status = 'active'" :aria-pressed="status === 'active'" class="choice">نعم، جاهزة</button>
                <button type="button" @click="status = 'maintenance'" :aria-pressed="status !== 'active'" class="choice">لا، في الصيانة</button>
            </div>
            <p x-show="status !== 'active'" x-cloak class="text-sm text-soft">لا يستطيع الركاب حجزها وهي في الصيانة.</p>
        </div>

        <div class="flex flex-col gap-2">
            <div>
                <h2 class="font-bold">صورها <span class="font-normal text-soft" x-text="photos.length + ' من 4'"></span></h2>
                <p class="text-sm text-soft">يعرفك الركاب منها في الشارع. نصغّرها على هاتفك قبل إرسالها، لتصل حتى مع إنترنت ضعيف.</p>
            </div>
            <div class="grid grid-cols-2 gap-2.5">
                <template x-for="(photo, index) in photos" :key="index">
                    <div class="relative aspect-video rounded-xl overflow-hidden bg-ground border border-edge">
                        <img :src="photo" alt="صورة المركبة" class="w-full h-full object-cover">
                        <button type="button" @click="removePhoto(index)" :aria-label="'احذف الصورة ' + (index + 1)" class="icon-button absolute top-1 end-1 rounded-xl bg-sheet text-warn"><x-icon name="close" /></button>
                    </div>
                </template>
                <label x-show="photos.length < 4" class="aspect-video rounded-xl border-2 border-dashed border-soft flex flex-col items-center justify-center gap-1 font-bold text-road cursor-pointer has-focus-visible:outline-3">
                    <x-icon name="camera" />
                    أضف صورة
                    <input type="file" accept="image/*" capture="environment" @change="handlePhotoUpload($event)" class="sr-only">
                </label>
            </div>
        </div>

        <button type="submit" :disabled="isSubmitting" class="button" x-text="isSubmitting ? 'نحفظ...' : 'احفظ المركبة'">احفظ المركبة</button>
    </form>
</div>

@push('scripts')
<script nonce="{{ Vite::cspNonce() }}">
// Photos need minutes on weak internet
const PHOTOS_GIVE_UP_AFTER = 5 * 60 * 1000;

function vehicleForm(initialData) {
    return {
        type: initialData.type,
        seatCount: initialData.seatCount,
        licensePlate: initialData.licensePlate,
        status: initialData.status,
        photos: [...initialData.existingPhotos],
        isSubmitting: false,
        draftAt: null,

        init() {
            const draft = savedCopies.find('vehicle_draft');
            if (draft) {
                this.draftAt = draft.at;
                Object.assign(this, draft.value);
            }
        },

        dropDraft() {
            savedCopies.drop('vehicle_draft');
            location.reload();
        },

        // Frontend Client-Side Canvas Image Resizer (Compress to max 1200x1200px / JPEG 0.8)
        async handlePhotoUpload(event) {
            const file = event.target.files[0];
            if (!file) return;

            const resizedBase64 = await this.resizeImage(file, 1200, 1200, 0.8);
            if (this.photos.length < 4) {
                this.photos.push(resizedBase64);
            }
            event.target.value = '';
        },

        resizeImage(file, maxWidth, maxHeight, quality) {
            return new Promise((resolve) => {
                const reader = new FileReader();
                reader.onload = (e) => {
                    const img = new Image();
                    img.onload = () => {
                        let width = img.width;
                        let height = img.height;

                        if (width > height) {
                            if (width > maxWidth) {
                                height = Math.round((height * maxWidth) / width);
                                width = maxWidth;
                            }
                        } else {
                            if (height > maxHeight) {
                                width = Math.round((width * maxHeight) / height);
                                height = maxHeight;
                            }
                        }

                        const canvas = document.createElement('canvas');
                        canvas.width = width;
                        canvas.height = height;
                        const ctx = canvas.getContext('2d');
                        ctx.drawImage(img, 0, 0, width, height);
                        resolve(canvas.toDataURL('image/jpeg', quality));
                    };
                    img.src = e.target.result;
                };
                reader.readAsDataURL(file);
            });
        },

        removePhoto(index) {
            this.photos.splice(index, 1);
        },

        async saveVehicle() {
            this.isSubmitting = true;
            const { ok, problem } = await server.post('{{ route('api.driver.vehicle.store') }}', {
                type: this.type,
                seat_count: this.seatCount,
                license_plate: this.licensePlate,
                status: this.status,
                photos: this.photos
            }, PHOTOS_GIVE_UP_AFTER);
            this.isSubmitting = false;

            if (ok) {
                savedCopies.drop('vehicle_draft');
                window.location.href = '{{ route('driver.dashboard') }}';
            } else {
                savedCopies.keep('vehicle_draft', {
                    type: this.type,
                    seatCount: this.seatCount,
                    licensePlate: this.licensePlate,
                    status: this.status,
                    photos: this.photos
                });
                alert('لم تُحفظ بيانات المركبة، ولا يراها الركاب بعد. ' + problem);
            }
        }
    };
}
</script>
@endpush
@endsection
