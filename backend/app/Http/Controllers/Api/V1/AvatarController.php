<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\StoreAvatarRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AvatarController extends Controller
{
    private const FOLDER = 'avatars';

    /** Public, as an <img> can't send a token. The names can't be guessed. */
    public function show(string $avatar): StreamedResponse
    {
        $path = self::FOLDER.'/'.$avatar;

        abort_unless(Storage::exists($path), 404);

        return Storage::response($path, headers: [
            // A new photo gets a new name.
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(StoreAvatarRequest $request): JsonResponse
    {
        // A random name, with the extension of what the file really contains.
        $path = $request->file('avatar')->store(self::FOLDER);

        abort_unless($path, 500);

        try {
            return $this->change($request->user('api'), basename($path));
        } catch (Throwable $exception) {
            // Nobody would ever use or remove it.
            Storage::delete($path);

            throw $exception;
        }
    }

    public function destroy(Request $request): JsonResponse
    {
        return $this->change($request->user('api'), null);
    }

    private function change(User $user, ?string $avatar): JsonResponse
    {
        $before = $user->avatar;

        $user->forceFill(['avatar' => $avatar])->save();

        if ($before) {
            Storage::delete(self::FOLDER.'/'.$before);
        }

        return response()->json(['data' => ['avatar' => $avatar]]);
    }
}
