<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use Illuminate\Contracts\View\View;

class LogController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.log', ['actions' => AdminAction::query()->latest('id')->simplePaginate(30)]);
    }
}
