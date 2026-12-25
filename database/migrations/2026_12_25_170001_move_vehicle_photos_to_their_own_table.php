<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const array TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * Photos used to be written out inside the vehicle itself. Each one moves to its own row and the vehicle keeps its
     * address. One vehicle at a time, so this can be run again if it stops halfway.
     */
    public function up(): void
    {
        $this->changePhotos(function (int $vehicleId, mixed $photo): mixed {
            if (! is_string($photo) || ! str_starts_with($photo, 'data:')) {
                return $photo;
            }

            $picture = (string) base64_decode(Str::after($photo, ';base64,'), true);
            $type = @getimagesizefromstring($picture)['mime'] ?? null;

            // Something that isn't a picture could be opened as a page at its own address
            if (! in_array($type, self::TYPES, true)) {
                return null;
            }

            $hash = hash('sha256', $picture);
            DB::table('vehicle_photos')->insertOrIgnore([
                'vehicle_id' => $vehicleId,
                'hash' => $hash,
                'type' => $type,
                'content' => base64_encode($picture),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return "/photos/{$hash}";
        });
    }

    public function down(): void
    {
        $this->changePhotos(function (int $vehicleId, mixed $photo): mixed {
            $saved = DB::table('vehicle_photos')->where('vehicle_id', $vehicleId)->where('hash', Str::after((string) $photo, '/photos/'))->first();

            return $saved ? "data:{$saved->type};base64,{$saved->content}" : $photo;
        });
    }

    /**
     * @param  Closure(int, mixed): mixed  $change  null leaves the photo out
     */
    private function changePhotos(Closure $change): void
    {
        foreach (DB::table('vehicles')->whereNotNull('photos')->pluck('id') as $vehicleId) {
            DB::transaction(function () use ($vehicleId, $change): void {
                $vehicle = DB::table('vehicles')->where('id', $vehicleId);
                $photos = json_decode((string) $vehicle->value('photos'), true) ?? [];
                $changed = array_values(array_filter(array_map(fn (mixed $photo): mixed => $change($vehicleId, $photo), $photos)));

                if ($changed !== $photos) {
                    $vehicle->update(['photos' => json_encode($changed)]);
                }
            });
        }
    }
};
