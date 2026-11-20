<?php

namespace App\Models;

use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GameSession extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => GameStatus::class,
            'current_phase' => GamePhaseType::class,
            'phase_deadline_at' => 'datetime',
            'started_at' => 'datetime',
            'paused_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    public function settings(): HasOne
    {
        return $this->hasOne(GameSetting::class);
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(GameRound::class);
    }

    public function phases(): HasMany
    {
        return $this->hasMany(GamePhase::class);
    }

    public function stores(): HasMany
    {
        return $this->hasMany(Store::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(GameEventLog::class);
    }

    public function pointTransactions(): HasMany
    {
        return $this->hasMany(PointTransaction::class);
    }

    public function bids(): HasMany
    {
        return $this->hasMany(Bid::class);
    }

    public function miniGameSessions(): HasMany
    {
        return $this->hasMany(MiniGameSession::class);
    }

    public function distributions(): HasMany
    {
        return $this->hasMany(StoreDistributionBatch::class);
    }

    public function liquidationMatches(): HasMany
    {
        return $this->hasMany(LiquidationMatch::class);
    }

    public function cardStocks(): HasMany
    {
        return $this->hasMany(GameCardStock::class);
    }

    public function cardActivations(): HasMany
    {
        return $this->hasMany(CardActivation::class);
    }

    public function surpriseEvents(): HasMany
    {
        return $this->hasMany(SurpriseEvent::class);
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'winner_team_id');
    }
}
