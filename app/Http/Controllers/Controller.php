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

    /**
     * No list is ever this long. A larger number would be too large for the database.
     */
    protected const int MAX_PAGE_NUMBER = 1_000_000;

    protected function pageSize(Request $request, int $default): int
    {
        return min(self::MAX_PAGE_SIZE, max(1, (int) $request->query('per_page', $default)));
    }

    protected function pageNumber(Request $request): int
    {
        return min(self::MAX_PAGE_NUMBER, max(1, (int) $request->query('page', 1)));
    }

    /**
     * Nothing is saved yet. The page shows the question and sends the same again with `confirmed` when the driver agrees.
     */
    protected function askFirst(string $question, int $riders = 0): JsonResponse
    {
        return response()->json(['ok' => false, 'needs_confirmation' => true, 'riders' => $riders, 'error' => $question], 409);
    }
}
