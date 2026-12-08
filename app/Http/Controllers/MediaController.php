<?php

namespace App\Http\Controllers;

use App\Domain\Listing\Media\MediaStore;
use Symfony\Component\HttpFoundation\Response;

/** Serves files from the local media store through short-lived signed links (development only). */
class MediaController extends Controller
{
    public function __invoke(string $path, MediaStore $store): Response
    {
        abort_if(str_contains($path, '..'), 404);
        $contents = $store->get($path);
        abort_if($contents === null, 404);

        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            default => 'application/octet-stream',
        };

        return response($contents, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => $mime === 'application/octet-stream' ? 'attachment' : 'inline',
        ]);
    }
}
