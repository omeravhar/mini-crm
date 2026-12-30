<?php

namespace App\Http\Controllers;

use App\Models\DataDeletionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DataDeletionController extends Controller
{
    public function create(): View
    {
        return view('data-deletion');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'confirmation' => ['accepted'],
        ], [
            'confirmation.accepted' => 'יש לאשר שהבקשה מתייחסת לנתונים שלך.',
        ]);

        unset($validated['confirmation']);
        $validated['status'] = 'pending';
        DataDeletionRequest::create($validated);

        return redirect()->route('data-deletion.create')->with('deletion_submitted', true);
    }
}
