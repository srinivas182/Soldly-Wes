<?php

namespace App\Http\Controllers\Academy;

use App\Domain\Academy\Video\VideoStore;
use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Academy videos and thumbnails on the droplet store, for signed-in people, with seeking (Sprint 42.4). */
class AcademyMediaController extends Controller
{
    public function __invoke(string $path, VideoStore $store): BinaryFileResponse
    {
        $file = $store->localPath($path);
        abort_if($file === null, 404);

        return response()->file($file, ['Cache-Control' => 'private, max-age=86400']);
    }
}
