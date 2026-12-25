<?php

namespace App\Http\Controllers;

use App\Models\VehiclePhoto;
use Illuminate\Http\Response;

class VehiclePhotoController extends Controller
{
    /**
     * Another picture always has another address, so a phone may keep this one for good.
     */
    public function __invoke(string $hash): Response
    {
        $photo = VehiclePhoto::query()->where('hash', $hash)->firstOrFail();

        return response($photo->picture(), 200, [
            'Content-Type' => $photo->type,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
