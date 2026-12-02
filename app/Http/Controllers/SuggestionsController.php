<?php

namespace App\Http\Controllers;

use App\Enums\SuggesterRelationship;
use App\Jobs\EvaluateSuggestedOrganization;
use App\Models\SuggestedOrganization;
use App\Models\Technology;
use Illuminate\Validation\Rule;

class SuggestionsController extends Controller
{
    public function create()
    {
        return view('suggestions.create', [
            'technologies' => Technology::orderBy('name')->get(),
            'relationships' => SuggesterRelationship::cases(),
        ]);
    }

    public function store()
    {
        $input = request()->validate([
            'name' => 'required',
            'url' => 'required|url',
            'public_source' => '',
            'private_source' => '',
            'sites' => '',
            'technologies' => 'array',
            'traction' => 'required|min:40',
            'press_links' => '',
            'suggester_name' => 'required',
            'suggester_email' => 'required|email',
            'suggester_relationship' => ['required', Rule::enum(SuggesterRelationship::class)],
        ]);

        $suggested = SuggestedOrganization::create([
            'name' => $input['name'],
            'url' => $input['url'],
            'public_source' => $input['public_source'],
            'private_source' => $input['private_source'],
            'suggester_name' => $input['suggester_name'],
            'suggester_email' => $input['suggester_email'],
            'suggester_relationship' => $input['suggester_relationship'],
            'traction' => $input['traction'],
            'press_links' => array_values(array_filter(array_map('trim', explode("\n", $input['press_links'] ?? '')))),
            'sites' => array_filter(explode("\n", $input['sites'])),
            'technologies' => $input['technologies'] ?? [],
            'ip_address' => request()->ip(),
        ]);

        EvaluateSuggestedOrganization::dispatch($suggested);

        return redirect()->back()->with('flash', 'Thanks for your suggestion!');
    }
}
