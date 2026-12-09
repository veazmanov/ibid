<?php

namespace App\Http\Controllers;

use App\Bas\KeyChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('settings.edit', ['user' => $request->user()]);
    }

    public function update(Request $request, KeyChecker $checker): RedirectResponse
    {
        $validated = $request->validate([
            'anthropic_api_key' => ['required', 'string', 'starts_with:sk-ant-', 'max:300'],
        ], [
            'anthropic_api_key.starts_with' => 'Anthropic API keys start with sk-ant-.',
        ]);

        $key = trim($validated['anthropic_api_key']);

        if ($problem = $checker->problem($key)) {
            throw ValidationException::withMessages(['anthropic_api_key' => $problem]);
        }

        $request->user()->forceFill(['anthropic_api_key' => $key])->save();

        return redirect()->intended(route('home'))->with('status', 'Your API key is saved.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['anthropic_api_key' => null])->save();

        return redirect()->route('settings')->with('status', 'Your API key is removed.');
    }

    /** Choose APA 7 or Chicago 17 for one collection. */
    public function citationStyle(Request $request, \App\Readings\ReadingLibrary $library): RedirectResponse
    {
        $data = $request->validate([
            'course' => ['required', 'string', \Illuminate\Validation\Rule::in($library->courses()->keys()->all())],
            'style' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Readings\Reference::STYLES))],
        ]);
        $user = $request->user();
        $user->forceFill(['citation_styles' => [...($user->citation_styles ?? []), $data['course'] => $data['style']]])->save();

        return back();
    }
}
