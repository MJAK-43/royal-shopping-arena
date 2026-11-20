<?php

namespace App\Events;

use App\Models\GameSession;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class GameStateChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly GameSession $game) {}

    public function broadcastOn(): array
    {
        return [new Channel("games.{$this->game->code}")];
    }

    public function broadcastAs(): string
    {
        return 'game.state.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'code' => $this->game->code,
            'status' => $this->game->status->value,
            'current_phase' => $this->game->current_phase?->value,
            'current_round' => $this->game->current_round,
            'state_version' => $this->game->state_version,
            'phase_deadline_at' => $this->game->phase_deadline_at?->toIso8601String(),
        ];
    }
}
