<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * The most items that one answer may hold.
     */
    protected const int MAX_PAGE_SIZE = 50;

    protected function pageSize(Request $request, int $default): int
    {
        return min(self::MAX_PAGE_SIZE, max(1, (int) $request->query('per_page', $default)));
    }

    /**
     * Nothing is saved yet. The page shows the question and sends the same again with `confirmed` when the driver agrees.
     */
    protected function askFirst(string $question, int $riders = 0): JsonResponse
    {
        return response()->json(['ok' => false, 'needs_confirmation' => true, 'riders' => $riders, 'error' => $question], 409);
    }
}
