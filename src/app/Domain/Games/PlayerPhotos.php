<?php

namespace App\Domain\Games;

use App\Events\GameStateChanged;
use App\Models\Participant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * A player's photo replaces their avatar (and, for a captain, their team's): the image is cropped to a square,
 * resized, re-encoded (which also drops its metadata) and served by the application.
 *
 * The avatar then reads "photo:{participant}:{version}", so every screen that shows avatars shows the photo.
 */
final class PlayerPhotos
{
    public const PREFIX = 'photo:';

    private const SIZE = 512;

    public function store(Participant $participant, UploadedFile $file): Participant
    {
        $bytes = $this->encode((string) file_get_contents($file->getRealPath()));

        $version = bin2hex(random_bytes(6));
        Storage::disk('photos')->put(self::fileName($participant->id, $version), $bytes);
        $this->deleteFile($participant);
        $participant->update([
            'previous_avatar' => self::isPhoto($participant->avatar) ? $participant->previous_avatar : $participant->avatar,
            'avatar' => self::PREFIX.$participant->id.':'.$version,
        ]);
        GameStateChanged::dispatch($participant->gameSession()->firstOrFail());

        return $participant;
    }

    public function remove(Participant $participant): Participant
    {
        if (! self::isPhoto($participant->avatar)) {
            return $participant;
        }
        $this->deleteFile($participant);
        $participant->update(['avatar' => $participant->previous_avatar ?: 'crown-fox', 'previous_avatar' => null]);
        GameStateChanged::dispatch($participant->gameSession()->firstOrFail());

        return $participant;
    }

    /**
     * Crops the image to a square and re-encodes it: WebP when the server's GD can write it, JPEG otherwise.
     * Without GD, the picture the phone already reduced is kept as it is.
     */
    private function encode(string $source): string
    {
        if (! function_exists('imagecreatefromstring')) {
            return $source;
        }
        $image = @imagecreatefromstring($source);
        if (! $image) {
            throw ValidationException::withMessages(['photo' => "Cette image n'a pas pu être lue. Essayez une autre photo (JPEG ou PNG)."]);
        }
        $side = min(imagesx($image), imagesy($image));
        $square = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagecopyresampled(
            $square, $image, 0, 0,
            intdiv(imagesx($image) - $side, 2), intdiv(imagesy($image) - $side, 2),
            self::SIZE, self::SIZE, $side, $side,
        );
        ob_start();
        $written = function_exists('imagewebp') && (imagetypes() & IMG_WEBP) ? imagewebp($square, null, 82) : false;
        if (! $written) {
            ob_clean();
            imagejpeg($square, null, 85);
        }
        $bytes = (string) ob_get_clean();
        imagedestroy($image);
        imagedestroy($square);

        return $bytes;
    }

    /** The type of a stored photo, read from its first bytes (WebP, or JPEG/PNG on servers without WebP). */
    public static function mimeType(string $bytes): string
    {
        return match (true) {
            str_starts_with($bytes, "\xFF\xD8") => 'image/jpeg',
            str_starts_with($bytes, "\x89PNG") => 'image/png',
            default => 'image/webp',
        };
    }

    public static function isPhoto(?string $avatar): bool
    {
        return str_starts_with((string) $avatar, self::PREFIX);
    }

    public static function fileName(int $participantId, string $version): string
    {
        return "{$participantId}-{$version}.webp";
    }

    private function deleteFile(Participant $participant): void
    {
        if (self::isPhoto($participant->avatar)) {
            [, $id, $version] = explode(':', $participant->avatar) + [null, null, null];
            Storage::disk('photos')->delete(self::fileName((int) $id, (string) $version));
        }
    }
}
