<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:255'], 'timezone' => ['required', 'timezone:all', 'max:64']]);
        $request->user()->forceFill($input)->save();

        return redirect()->route('profile.show', status: 303)->with('status', 'Profile saved.');
    }
}
