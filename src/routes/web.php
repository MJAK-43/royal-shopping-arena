<?php

use App\Http\Controllers\AdminGameController;
use App\Http\Controllers\AdminMiniGameController;
use App\Http\Controllers\CardDefinitionController;
use App\Http\Controllers\GameActionController;
use App\Http\Controllers\GameControlController;
use App\Http\Controllers\GamePlayController;
use App\Http\Controllers\GameSessionController;
use App\Http\Controllers\JoinGameController;
use App\Http\Controllers\LobbyController;
use App\Http\Controllers\MemoryGameController;
use App\Http\Controllers\ParticipantPresenceController;
use App\Http\Controllers\PyramidGameController;
use App\Http\Controllers\RoyalChanceGameController;
use App\Http\Controllers\RoyalDuelController;
use App\Http\Controllers\RpsGameController;
use App\Http\Controllers\SkillChallengeController;
use App\Http\Controllers\TeamArenaController;
use App\Http\Controllers\TimedObservationController;
use App\Http\Controllers\WordGameController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome');
})->name('home');

Route::get('join', [JoinGameController::class, 'create'])->name('join.create');
Route::post('join', [JoinGameController::class, 'store'])->middleware('throttle:join-game')->name('join.store');
Route::get('games/{game}/lobby', [LobbyController::class, 'show'])->name('games.lobby');
Route::get('games/{game}/play', [GamePlayController::class, 'show'])->name('games.play');
Route::post('games/{game}/bid', [GameActionController::class, 'bid'])->middleware('throttle:30,1')->name('games.bid');
Route::post('games/{game}/answer', [GameActionController::class, 'answer'])->middleware('throttle:60,1')->name('games.answer');
Route::post('games/{game}/distribution', [GameActionController::class, 'distribute'])->middleware('throttle:30,1')->name('games.distribution');
Route::post('games/{game}/liquidation/first', [GameActionController::class, 'selectFirst'])->middleware('throttle:30,1')->name('games.liquidation.first');
Route::post('games/{game}/liquidation/opponent', [GameActionController::class, 'selectOpponent'])->middleware('throttle:30,1')->name('games.liquidation.opponent');
Route::post('games/{game}/liquidation/answer', [GameActionController::class, 'liquidationAnswer'])->middleware('throttle:60,1')->name('games.liquidation.answer');
Route::post('games/{game}/shop/purchase', [GameActionController::class, 'purchaseCard'])->middleware('throttle:30,1')->name('games.shop.purchase');
Route::post('games/{game}/shop/skip', [GameActionController::class, 'skipShop'])->middleware('throttle:30,1')->name('games.shop.skip');
Route::post('games/{game}/cards/activate', [GameActionController::class, 'activateCard'])->middleware('throttle:30,1')->name('games.cards.activate');
Route::post('games/{game}/cards/{activation}/react', [GameActionController::class, 'reactToCard'])->middleware('throttle:30,1')->name('games.cards.react');
Route::post('games/{game}/cards/{activation}/resolve', [GameActionController::class, 'resolveCard'])->middleware('throttle:30,1')->name('games.cards.resolve');
Route::post('games/{game}/surprise/vote', [GameActionController::class, 'surpriseVote'])->middleware('throttle:30,1')->name('games.surprise.vote');
Route::post('games/{game}/surprise/open', [GameActionController::class, 'openDestinyGift'])->middleware('throttle:30,1')->name('games.surprise.open');
Route::post('games/{game}/team', [ParticipantPresenceController::class, 'changeTeam'])->middleware('throttle:20,1')->name('games.team');
Route::post('games/{game}/ready', [ParticipantPresenceController::class, 'ready'])->middleware('throttle:30,1')->name('games.ready');
Route::post('games/{game}/mini-game/ready', [ParticipantPresenceController::class, 'miniGameReady'])->middleware('throttle:30,1')->name('games.mini-game.ready');
Route::post('games/{game}/memory/flip', [MemoryGameController::class, 'flip'])->middleware('throttle:120,1')->name('games.memory.flip');
Route::post('games/{game}/pyramid/continue', [PyramidGameController::class, 'continue'])->middleware('throttle:30,1')->name('games.pyramid.continue');
Route::post('games/{game}/letters/attempt', [WordGameController::class, 'attempt'])->middleware('throttle:60,1')->name('games.letters.attempt');
Route::post('games/{game}/rps/continue', [RpsGameController::class, 'continueInauguration'])->middleware('throttle:30,1')->name('games.rps.continue');
Route::post('games/{game}/royal-duel/continue', [RoyalDuelController::class, 'continue'])->middleware('throttle:30,1')->name('games.royal-duel.continue');
Route::post('games/{game}/royal-number/continue', [RoyalChanceGameController::class, 'continueNumber'])->middleware('throttle:30,1')->name('games.royal-number.continue');
Route::post('games/{game}/royal-coin-flip/continue', [RoyalChanceGameController::class, 'continueCoin'])->middleware('throttle:30,1')->name('games.royal-coin-flip.continue');
Route::post('games/{game}/color-war/click', [TeamArenaController::class, 'click'])->middleware('throttle:600,1')->name('games.color-war.click');
Route::post('games/{game}/color-war/assign', [TeamArenaController::class, 'assign'])->middleware('throttle:30,1')->name('games.color-war.assign');
Route::post('games/{game}/royal-secret-code/attempt', [TeamArenaController::class, 'secretAttempt'])->middleware('throttle:120,1')->name('games.royal-secret-code.attempt');
Route::post('games/{game}/liquidation/rps/continue', [RpsGameController::class, 'continueLiquidation'])->middleware('throttle:30,1')->name('games.liquidation.rps.continue');
Route::post('games/{game}/count-words/continue', [TimedObservationController::class, 'continueCountWords'])->middleware('throttle:30,1')->name('games.count-words.continue');
Route::post('games/{game}/mystery-timer/stop', [TimedObservationController::class, 'stopTimer'])->middleware('throttle:30,1')->name('games.mystery-timer.stop');
Route::post('games/{game}/mystery-timer/continue', [TimedObservationController::class, 'continueTimer'])->middleware('throttle:30,1')->name('games.mystery-timer.continue');
Route::post('games/{game}/royal-puzzle/finish', [SkillChallengeController::class, 'finishPuzzle'])->middleware('throttle:20,1')->name('games.royal-puzzle.finish');
Route::post('games/{game}/royal-puzzle/continue', [SkillChallengeController::class, 'continuePuzzle'])->middleware('throttle:20,1')->name('games.royal-puzzle.continue');
Route::post('games/{game}/click-royal/finish', [SkillChallengeController::class, 'finishClicks'])->middleware('throttle:20,1')->name('games.click-royal.finish');
Route::post('games/{game}/click-royal/continue', [SkillChallengeController::class, 'continueClicks'])->middleware('throttle:20,1')->name('games.click-royal.continue');
Route::post('games/{game}/presence', [ParticipantPresenceController::class, 'touch'])->middleware('throttle:30,1')->name('games.presence');

Route::middleware('auth')->group(function () {
    Route::get('admin/games', [AdminGameController::class, 'index'])->name('admin.games.index');
    Route::get('admin/mini-games', [AdminMiniGameController::class, 'index'])->name('admin.mini-games.index');
    Route::get('admin/mini-games/{miniGame:slug}/test', [AdminMiniGameController::class, 'show'])->name('admin.mini-games.show');
    Route::get('admin/cards', [CardDefinitionController::class, 'index'])->name('cards.index');
    Route::patch('admin/cards/{card}', [CardDefinitionController::class, 'update'])->name('cards.update');
    Route::get('dashboard', [GameSessionController::class, 'index'])->name('dashboard');
    Route::get('games/create', [GameSessionController::class, 'create'])->name('games.create');
    Route::post('games', [GameSessionController::class, 'store'])->name('games.store');
    Route::post('games/{game}/start', [GameControlController::class, 'start'])->name('games.start');
    Route::post('games/{game}/pause', [GameControlController::class, 'pause'])->name('games.pause');
    Route::post('games/{game}/resume', [GameControlController::class, 'resume'])->name('games.resume');
    Route::post('games/{game}/cancel', [GameControlController::class, 'cancel'])->name('games.cancel');
    Route::post('games/{game}/advance', [GameControlController::class, 'advance'])->name('games.advance');
    Route::post('games/{game}/mini-game/launch', [GameControlController::class, 'launchMiniGame'])->name('games.mini-game.launch');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
