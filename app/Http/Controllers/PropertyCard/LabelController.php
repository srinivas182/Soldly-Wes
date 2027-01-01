<?php

namespace App\Http\Controllers\PropertyCard;

use App\Domain\PropertyCard\LabelReader;
use App\Domain\PropertyCard\PropertyCards;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;
use RuntimeException;

/**
 * Read the label (Sprint 72.4): the owner presses the button after covering the serial number. Free; the picture is
 * read and thrown away, never stored.
 */
class LabelController extends Controller
{
    /** Labels one owner can read in a day. */
    public const PER_DAY = 40;

    public function __construct(private readonly LabelReader $reader) {}

    public function read(Request $request, string $card): JsonResponse
    {
        abort_unless(PropertyCards::on(), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 404);
        PropertyCards::ownedBy($user, $card);
        $request->validate(['label' => ['required', 'file', 'image', 'max:8192']], ['label.max' => 'The photo is too big. Try a smaller one.']);

        $key = 'card-label:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::PER_DAY)) {
            return response()->json(['message' => 'That\'s a lot of labels for one day. Type the rest in, or try again tomorrow.'], 429);
        }
        RateLimiter::hit($key, 86400);

        try {
            $result = $this->reader->read((string) file_get_contents($request->file('label')->getRealPath()));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['label' => [$e->getMessage()]]], 422);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json($result);
    }
}
