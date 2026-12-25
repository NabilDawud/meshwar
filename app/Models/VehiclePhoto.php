<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One photo of a vehicle. Its address comes from the picture itself, so a phone that has it never needs to ask again.
 */
class VehiclePhoto extends Model
{
    private const array TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * The vehicle page shrinks a photo to 1200 pixels, which is usually under 400 KB.
     */
    private const int MAX_BYTES = 1024 * 1024;

    private const int MAX_PIXELS = 2000;

    /**
     * @var array<int, string>
     */
    protected $fillable = ['hash', 'type', 'content'];

    /**
     * Read a photo as the vehicle page sends it, or return null when it isn't a real photo. Its type is read from the
     * picture itself, so nothing else can come with it.
     */
    public static function fromForm(mixed $photo): ?self
    {
        if (! is_string($photo) || ! str_starts_with($photo, 'data:image/')) {
            return null;
        }

        $picture = base64_decode(Str::after($photo, ';base64,'), true);

        if ($picture === false || strlen($picture) > self::MAX_BYTES) {
            return null;
        }

        $details = @getimagesizefromstring($picture);

        if (
            $details === false
            || ! in_array($details['mime'], self::TYPES, true)
            || max($details[0], $details[1]) > self::MAX_PIXELS
        ) {
            return null;
        }

        return new self(['hash' => hash('sha256', $picture), 'type' => $details['mime'], 'content' => base64_encode($picture)]);
    }

    public function address(): string
    {
        return "/photos/{$this->hash}";
    }

    public function picture(): string
    {
        return base64_decode($this->content);
    }
}
