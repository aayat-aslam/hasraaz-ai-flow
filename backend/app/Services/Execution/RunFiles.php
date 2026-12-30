<?php

namespace App\Services\Execution;

use App\Exceptions\Execution\NodeFailedException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Images given to a run and audio made by it. The data only holds a reference to
 * the file, as it is limited to 64 KiB. Each organization has its own folder.
 */
class RunFiles
{
    public const KEEP_DAYS = 7;

    private const FOLDER = 'run-files';

    private const MAX_IMAGES = 4;

    private const TYPES = [
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    /** The reference to put in the input. */
    public static function store(
        string $organizationId,
        UploadedFile $file
    ): array {
        // A random name, with the extension of what the file really contains.
        $path = $file->store(self::FOLDER.'/'.$organizationId);

        abort_unless($path, 500);

        $name = preg_replace(
            '/[[:cntrl:]]/u',
            '',
            mb_scrub($file->getClientOriginalName())
        );

        return [
            'file' => basename($path),
            'name' => Str::limit($name, 100),
            'type' => self::TYPES[pathinfo($path, PATHINFO_EXTENSION)],
        ];
    }

    /** The reference to return as a node's result. */
    public static function storeAudio(
        string $organizationId,
        string $audio
    ): array {
        $file = Str::random(40).'.mp3';

        if (! Storage::put(self::FOLDER."/{$organizationId}/{$file}", $audio)) {
            throw new RuntimeException('The audio could not be saved.');
        }

        return [
            'file' => $file,
            'name' => 'speech.mp3',
            'type' => 'audio/mpeg',
        ];
    }

    /** Only names made by storeAudio(), so no other file can be read. */
    public static function audioPath(
        string $organizationId,
        string $file
    ): ?string {
        $path = self::FOLDER."/{$organizationId}/{$file}";

        return preg_match('/^[A-Za-z0-9]{40}\.mp3\z/', $file)
            && Storage::exists($path) ? $path : null;
    }

    /**
     * Takes the images out of a node's input. The text says where each was.
     *
     * @return array{0: mixed, 1: list<array{type: string, data: string}>}
     */
    public static function extract(
        mixed $input,
        string $organizationId
    ): array {
        $images = [];

        $input = self::replace($input, $organizationId, $images);

        return [$input, $images];
    }

    public static function deleteOld(): void
    {
        $before = now()->subDays(self::KEEP_DAYS)->getTimestamp();

        foreach (Storage::allFiles(self::FOLDER) as $path) {
            if (Storage::lastModified($path) < $before) {
                Storage::delete($path);
            }
        }
    }

    private static function replace(
        mixed $value,
        string $organizationId,
        array &$images
    ): mixed {
        if (! is_array($value)) {
            return $value;
        }

        // Only names made by store(), so no other file can be read.
        if (
            ! is_string($value['file'] ?? null)
            || ! preg_match(
                '/^[A-Za-z0-9]{40}\.(jpg|png|webp)$/D',
                $value['file'],
                $match
            )
        ) {
            foreach ($value as $key => $item) {
                $value[$key] = self::replace($item, $organizationId, $images);
            }

            return $value;
        }

        if (count($images) === self::MAX_IMAGES) {
            throw new NodeFailedException(
                'An AI node can read at most '.self::MAX_IMAGES.' images.'
            );
        }

        $data = Storage::get(
            self::FOLDER."/{$organizationId}/{$value['file']}"
        );

        if ($data === null) {
            throw new NodeFailedException(
                'The image is no longer available. Images are kept for '
                .self::KEEP_DAYS.' days.'
            );
        }

        $images[] = [
            'type' => self::TYPES[$match[1]],
            'data' => base64_encode($data),
        ];

        return 'Attached image '.count($images);
    }
}
