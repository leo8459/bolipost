<?php

namespace App\Http\Controllers;

use App\Support\FestiveDesign;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DesignController extends Controller
{
    public function index(): View
    {
        return view('admin.disenos.index', [
            'themes' => FestiveDesign::themes(),
            'activeTheme' => FestiveDesign::activeTheme(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'theme' => ['required', 'string', Rule::in(array_merge(['off'], array_keys(FestiveDesign::themes())))],
        ]);

        FestiveDesign::activate($validated['theme']);

        $message = $validated['theme'] === 'off'
            ? 'Se desactivaron los diseños festivos.'
            : 'Se activó el diseño de '.FestiveDesign::details($validated['theme'])['name'].'.';

        return redirect()
            ->route('admin.designs.index')
            ->with('success', $message);
    }
}
