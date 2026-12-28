<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('app.settings.profile', [
            'user' => $request->user(),
            'office' => $request->user()->office,
        ]);
    }
}
