<?php

namespace App\Http\Controllers;

use App\Domain\Games\MiniGameEngine;
use App\Enums\UserRole;
use App\Models\MiniGameType;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminMiniGameController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeAdmin($request);

        $miniGames = MiniGameType::query()
            // Retired games stay in the database for the history of past games, but leave the catalog.
            ->where('active', true)
            ->withCount([
                'contents',
                'contents as active_contents_count' => fn ($query) => $query->where('active', true),
            ])
            ->orderBy('name')
            ->get(['id', 'slug', 'name', 'input_type', 'mechanic', 'gameplay_scope', 'instructions', 'cover_image', 'active']);

        return Inertia::render('admin/mini-games/Index', [
            'mini_games' => $miniGames,
            'totals' => [
                'games' => $miniGames->count(),
                'questions' => $miniGames->sum('active_contents_count'),
            ],
        ]);
    }

    public function show(Request $request, MiniGameType $miniGame): Response
    {
        $this->authorizeAdmin($request);

        $contents = $miniGame->contents()
            ->where('active', true)
            ->get()
            // Every test run draws a new selection, in a new order.
            ->shuffle()
            ->values();
        if ($miniGame->slug === 'visual_memory') {
            $contents = $contents->take(1)->values();
        }
        if (in_array($miniGame->slug, ['general_knowledge', 'deduction'], true)) {
            $contents = $contents->take(10)->values();
        }
        if (in_array($miniGame->slug, ['color_war', 'royal_secret_code', 'royal_reflex', 'royal_minefield', 'royal_sequence'], true)) {
            $contents = $contents->take(1)->values();
        }
        foreach (['mystery_images' => MiniGameEngine::MYSTERY_IMAGES_DIFFICULTIES, 'sequence' => MiniGameEngine::SEQUENCE_DIFFICULTIES] as $slug => $difficulties) {
            if ($miniGame->slug === $slug) {
                // Same progression as a real game: one puzzle per round, from easy to hard.
                $pool = $contents->groupBy(fn ($content) => (int) ($content->metadata['round'] ?? 1));
                $contents = collect($difficulties)->map(fn (int $difficulty) => $pool->get($difficulty)?->shift())->filter()->values();
            }
        }
        if ($miniGame->slug === 'logic') {
            $contents = $contents->groupBy(fn ($content) => $content->metadata['logic_category'] ?? 'legacy')
                ->shuffle()->take(3)->map(fn ($category) => $category->random())->values();
        }
        if ($miniGame->slug === 'royal_pyramid') {
            $contents = $contents->shuffle()->take(3)->values();
        }
        if ($miniGame->slug === 'royal_baccalaureate') {
            $contents = $contents->shuffle()->take(5)->values();
        }
        if ($miniGame->slug === 'word_scramble') {
            $contents = $contents->shuffle()->take(3)->values();
        }
        if ($miniGame->slug === 'rock_paper_scissors') {
            $contents = $contents->shuffle()->take(1)->values();
        }
        if ($miniGame->slug === 'royal_duel') {
            $contents = $contents->shuffle()->take(5)->values();
        }
        if ($miniGame->slug === 'count_words') {
            $contents = $contents->groupBy(fn ($content) => (int) ($content->metadata['round'] ?? 0))
                ->sortKeys()->map(fn ($round) => $round->random())->values();
        }
        if ($miniGame->slug === 'mystery_timer') {
            $contents = $contents->shuffle()->take(1)->values();
        }
        if ($miniGame->slug === 'royal_puzzle') {
            $contents = $contents->shuffle()->take(1)->values();
        }
        if ($miniGame->slug === 'click_royal') {
            $contents = $contents
                ->filter(fn ($content) => (int) ($content->metadata['round'] ?? 0) === 1)
                ->take(1)
                ->values();
        }

        $questions = $contents->map(fn ($content) => [
            'id' => $content->id,
            'prompt' => $content->prompt,
            'options' => $content->options,
            'correct_answer' => (string) ($content->correct_answer['value'] ?? ''),
            'difficulty' => $content->difficulty,
            'metadata' => $content->metadata,
        ]);

        return Inertia::render('admin/mini-games/Test', [
            'mini_game' => $miniGame->only(['id', 'slug', 'name', 'input_type', 'mechanic', 'gameplay_scope', 'instructions', 'cover_image', 'active']),
            'questions' => $questions,
        ]);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === UserRole::Admin, 403);
    }
}
