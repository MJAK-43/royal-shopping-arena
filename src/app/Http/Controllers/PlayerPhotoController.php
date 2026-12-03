<?php

namespace App\Http\Controllers;

use App\Domain\Games\ParticipantSession;
use App\Domain\Games\PlayerPhotos;
use App\Enums\UserRole;
use App\Models\GameSession;
use App\Models\Participant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PlayerPhotoController extends Controller
{
    /** A player sends their photo, already reduced by their phone. */
    public function store(Request $request, GameSession $game, ParticipantSession $sessions, PlayerPhotos $photos): RedirectResponse
    {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant && ! $participant->is_bot, 403);
        abort_if(in_array($game->status->value, ['completed', 'cancelled'], true), 403);
        $request->validate(['photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);
        $photos->store($participant, $request->file('photo'));

        return back(303)->with('success', 'Votre photo est en place.');
    }

    /** A player removes their own photo. */
    public function destroy(Request $request, GameSession $game, ParticipantSession $sessions, PlayerPhotos $photos): RedirectResponse
    {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $photos->remove($participant);

        return back(303)->with('success', 'Votre photo est retirée.');
    }

    /** The organiser removes a photo they find inappropriate. */
    public function moderate(Request $request, GameSession $game, Participant $participant, PlayerPhotos $photos): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && ($game->organizer_id === $user->id || $user->role === UserRole::Admin), 403);
        abort_unless($participant->game_session_id === $game->id, 404);
        $photos->remove($participant);

        return back(303)->with('success', 'La photo est retirée.');
    }

    /** Serves a photo; its name changes with every new photo, so it can be cached for good. */
    public function show(string $file): BinaryFileResponse
    {
        abort_unless(preg_match('/^\d+-[0-9a-f]{12}\.webp$/', $file) === 1, 404);
        $disk = Storage::disk('photos');
        abort_unless($disk->exists($file), 404);

        return response()->file($disk->path($file), [
            'Content-Type' => PlayerPhotos::mimeType((string) $disk->get($file)),
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
