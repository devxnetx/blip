<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CrashReport;
use App\Models\Report;
use Illuminate\View\View;

class ReportsController extends Controller
{
    public function index(): View
    {
        return view('admin.reports.index', [
            'crashes' => CrashReport::query()->latest()->limit(40)->get(),
            'reports' => Report::query()->with('pin')->latest()->limit(40)->get(),
        ]);
    }
}
