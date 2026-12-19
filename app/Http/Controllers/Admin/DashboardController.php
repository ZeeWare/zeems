<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'siteName' => Setting::get('site.name', config('app.name')),
            'mode' => Setting::get('site.mode', 'dynamic'),
        ]);
    }
}
