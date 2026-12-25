<?php

namespace App\Http\Controllers;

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
}
