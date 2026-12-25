<?php

namespace App\Http\Controllers;

use App\Services\GazetteerService;
use Illuminate\Http\JsonResponse;

class GazetteerController extends Controller
{
    /**
     * Return verified OpenStreetMap landmarks and transit stops for the Gaza Strip.
     */
    public function index(GazetteerService $gazetteer): JsonResponse
    {
        $stops = $gazetteer->stops();

        return response()->json([
            'ok' => true,
            'count' => $stops->count(),
            'landmarks' => $stops,
        ]);
    }
}
