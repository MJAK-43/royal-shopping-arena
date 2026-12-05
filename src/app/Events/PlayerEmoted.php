<?php

namespace App\Events;

use App\Models\GameSession;
use App\Models\Participant;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** A player sent an emote from their phone: their character plays it on every screen. Nothing is stored. */
class PlayerEmoted implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public readonly GameSession $game, public readonly Participant $participant, public readonly string $emote) {}

    public function broadcastOn(): array
    {
        return [new Channel("games.{$this->game->code}")];
    }

    public function broadcastAs(): string
    {
        return 'player.emoted';
    }

    public function broadcastWith(): array
    {
        return [
            'participant_id' => $this->participant->id,
            'team_id' => $this->participant->team_id,
            'nickname' => $this->participant->nickname,
            'emote' => $this->emote,
            'at' => now()->getTimestampMs(),
        ];
    }
}
