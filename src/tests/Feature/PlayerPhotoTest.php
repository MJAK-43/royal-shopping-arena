<?php

namespace Tests\Feature;

use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\Participant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PlayerPhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        Storage::fake('photos');
        $this->seed(DatabaseSeeder::class);
    }

    /** @return array{game: GameSession, organizer: User, players: list<array{token: string, model: Participant}>} */
    private function lobby(): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Photos', 'team_count' => 2, 'max_participants' => 8, 'store_count' => 6,
            'stores_per_inauguration' => 2, 'phase_duration_seconds' => 60, 'mystery_box_price' => 600,
        ])->assertRedirect();
        $game = GameSession::query()->latest('id')->firstOrFail();
        $players = [];
        foreach ($game->teams()->orderBy('id')->get() as $index => $team) {
            $token = bin2hex(random_bytes(32));
            $players[] = ['token' => $token, 'model' => $game->participants()->create([
                'team_id' => $team->id, 'nickname' => "Joueur {$index}", 'avatar' => 'royal-lion',
                'session_token_hash' => hash('sha256', $token), 'is_captain' => true, 'is_ready' => true, 'last_seen_at' => now(),
            ])];
        }
        auth()->logout();

        return ['game' => $game, 'organizer' => $organizer, 'players' => $players];
    }

    public function test_a_player_puts_a_photo_in_place_of_their_avatar_and_it_becomes_their_teams_image(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'players' => $players] = $this->lobby();

        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.photo.store', $game), [
            'photo' => UploadedFile::fake()->image('moi.jpg', 900, 600),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $participant = $players[0]['model']->fresh();
        $this->assertMatchesRegularExpression('/^photo:\d+:[0-9a-f]{12}$/', $participant->avatar);
        $this->assertSame('royal-lion', $participant->previous_avatar);
        [, $id, $version] = explode(':', $participant->avatar);
        $file = "{$id}-{$version}.webp";
        Storage::disk('photos')->assertExists($file);
        // Cropped to a square and reduced.
        [$width, $height] = getimagesizefromstring(Storage::disk('photos')->get($file));
        $this->assertSame([512, 512], [$width, $height]);
        $this->get(route('photos.show', $file))->assertOk()->assertHeader('Content-Type', 'image/webp');

        // The captain's photo is the team's image during the game.
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => $game->fresh()->state_version, 'idempotency_key' => 'start'])
            ->assertSessionHasNoErrors();
        $this->actingAs($organizer)->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('game.teams.0.avatar', $participant->avatar));

        // The player removes it: the emoji avatar comes back and the file is deleted.
        auth()->logout();
        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.photo.destroy', $game))->assertRedirect();
        $this->assertSame('royal-lion', $participant->fresh()->avatar);
        Storage::disk('photos')->assertMissing($file);
    }

    public function test_the_organiser_can_remove_a_photo_but_another_player_cannot(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'players' => $players] = $this->lobby();
        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.photo.store', $game), [
            'photo' => UploadedFile::fake()->image('moi.png', 400, 400),
        ])->assertSessionHasNoErrors();

        $this->withCookie('rsa_reconnect', $players[1]['token'])
            ->post(route('games.photo.moderate', ['game' => $game, 'participant' => $players[0]['model']]))->assertRedirect(route('login'));
        $this->assertStringStartsWith('photo:', $players[0]['model']->fresh()->avatar);

        $this->actingAs($organizer)->post(route('games.photo.moderate', ['game' => $game, 'participant' => $players[0]['model']]))
            ->assertRedirect();
        $this->assertSame('royal-lion', $players[0]['model']->fresh()->avatar);
    }

    public function test_a_file_that_is_not_an_image_is_refused(): void
    {
        ['game' => $game, 'players' => $players] = $this->lobby();

        $this->withCookie('rsa_reconnect', $players[0]['token'])->from(route('games.lobby', $game))->post(route('games.photo.store', $game), [
            'photo' => UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('photo');
        $this->assertSame('royal-lion', $players[0]['model']->fresh()->avatar);
    }

    public function test_a_photo_stored_as_jpeg_is_served_as_jpeg(): void
    {
        // Servers whose GD cannot write WebP keep a JPEG under the same name.
        $jpeg = UploadedFile::fake()->image('moi.jpg', 20, 20)->getContent();
        Storage::disk('photos')->put('7-0123456789ab.webp', $jpeg);

        $this->get(route('photos.show', '7-0123456789ab.webp'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_an_organiser_who_joined_as_a_player_plays_on_their_phone(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'players' => $players] = $this->lobby();
        $players[0]['model']->update(['is_ready' => false]);

        // On the phone where they joined, the organiser sees the player's lobby, photo included.
        $this->actingAs($organizer)->withCookie('rsa_reconnect', $players[0]['token'])->get(route('games.lobby', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('viewer.is_staff', false)->where('viewer.can_switch_view', true)
                ->where('viewer.participant_id', $players[0]['model']->id));
        // They can switch that device to the organiser's view, and back.
        $this->actingAs($organizer)->withCookie('rsa_reconnect', $players[0]['token'])->get(route('games.lobby', ['game' => $game, 'vue' => 'organisateur']))
            ->assertInertia(fn ($page) => $page->where('viewer.is_staff', true));
        $this->actingAs($organizer)->withCookie('rsa_reconnect', $players[0]['token'])->get(route('games.lobby', $game))
            ->assertInertia(fn ($page) => $page->where('viewer.is_staff', true));
        $this->actingAs($organizer)->withCookie('rsa_reconnect', $players[0]['token'])->get(route('games.lobby', ['game' => $game, 'vue' => 'joueur']))
            ->assertInertia(fn ($page) => $page->where('viewer.is_staff', false));

        // The main screen, without a player, stays the organiser's.
        $this->defaultCookies = [];
        $this->actingAs($organizer)->get(route('games.lobby', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('viewer.is_staff', true)->where('viewer.can_switch_view', false));

        // Once the game runs, the phone answers as the player.
        $players[0]['model']->update(['is_ready' => true]);
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => $game->fresh()->state_version, 'idempotency_key' => 'start'])
            ->assertSessionHasNoErrors();
        $this->actingAs($organizer)->withCookie('rsa_reconnect', $players[0]['token'])->get(route('games.play', ['game' => $game, 'vue' => 'joueur']))->assertOk()
            ->assertInertia(fn ($page) => $page->where('viewer.is_staff', false)->where('viewer.team_id', $players[0]['model']->team_id));
    }

    public function test_a_player_puts_a_photo_during_the_game(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'players' => $players] = $this->lobby();
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => $game->fresh()->state_version, 'idempotency_key' => 'start'])
            ->assertSessionHasNoErrors();
        auth()->logout();

        $this->withCookie('rsa_reconnect', $players[1]['token'])->post(route('games.photo.store', $game), [
            'photo' => UploadedFile::fake()->image('moi.jpg', 600, 600),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $avatar = $players[1]['model']->fresh()->avatar;
        $this->assertStringStartsWith('photo:', $avatar);
        $this->withCookie('rsa_reconnect', $players[1]['token'])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('viewer.avatar', $avatar));
    }
}
