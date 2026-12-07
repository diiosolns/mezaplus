<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Media\MediaAsset;
use App\Models\Tenancy\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a restaurant image to members of that restaurant (ADR-0015). {media} is bound
 * inside the tenant scope, so another restaurant's image is 404. Files are re-encoded WebP;
 * the response is sandboxed, never sniffed and kept in the private browser cache only.
 */
class MediaController extends Controller
{
    public function show(Request $request, Tenant $tenant, MediaAsset $media): Response
    {
        $etag = '"'.$media->checksum.'"';
        $headers = [
            'Content-Type' => 'image/webp',
            'Content-Disposition' => 'inline; filename="'.$media->public_id.'.webp"',
            'Cache-Control' => 'private, max-age=86400',
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ];

        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304, $headers);
        }

        $disk = Storage::disk($media->disk);
        abort_unless($disk->exists($media->path), 404);

        return response((string) $disk->get($media->path), 200, $headers + ['Content-Length' => (string) $media->size]);
    }
}
