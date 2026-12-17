<?php

namespace App\Http\Controllers\Files;

use App\Domain\Files\Models\FileVersion;
use App\Domain\Files\Support\FileStorage;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sends a file's bytes from the local disk. Only reachable through a
 * signed link that works for a few minutes, made right after a permission
 * check (FileStorage::temporaryUrl). Disks with their own temporary links
 * (R2, S3) never come here.
 */
class FileBlobController extends Controller
{
    public function __invoke(Request $request, int $version, FileStorage $storage): StreamedResponse
    {
        $stored = FileVersion::withoutGlobalScopes()->findOrFail($version);
        $inline = $request->boolean('inline');
        $name = (string) $request->query('name', 'file');
        $disk = $storage->disk($stored->disk);

        abort_unless($disk->exists($stored->path), 404);

        return $disk->response($stored->path, $name, [
            'Content-Type' => $inline ? (string) $stored->mime_type : 'application/octet-stream',
            'Content-Disposition' => $storage->disposition($name, $inline),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
