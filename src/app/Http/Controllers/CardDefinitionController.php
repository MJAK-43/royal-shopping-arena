<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\UpdateCardDefinitionRequest;
use App\Models\CardDefinition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CardDefinitionController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->role === UserRole::Admin, 403);

        return Inertia::render('cards/Index', [
            'cards' => CardDefinition::query()->orderBy('name')->get(['id', 'key', 'name', 'description', 'base_price', 'default_stock', 'active', 'counter_card']),
        ]);
    }

    public function update(UpdateCardDefinitionRequest $request, CardDefinition $card): RedirectResponse
    {
        $card->update($request->validated());

        return back(303)->with('success', 'Le catalogue des prochaines parties est mis à jour.');
    }
}
