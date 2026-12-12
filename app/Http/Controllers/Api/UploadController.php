<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** POST /uploads/photo (API.md §3.4) */
class UploadController extends ApiController
{
    public const MAX_BYTES = 300 * 1024;

    /** A JPEG of at most 300 KB (the app sends 200×200 px). purpose: account | worker. → 201 { url } */
    public function photo(Request $request): JsonResponse
    {
        $request->validate(['purpose' => ['nullable', 'in:account,worker']]);

        $file = $request->file('file');

        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            // PHP drops a file bigger than upload_max_filesize before we see it
            if ($file instanceof UploadedFile && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                throw ApiException::make('FILE_TOO_LARGE', 'The photo must be 300 KB or smaller.', 413);
            }

            throw ApiException::field('file', 'Choose a photo.');
        }

        if ($file->getSize() > self::MAX_BYTES) {
            throw ApiException::make('FILE_TOO_LARGE', 'The photo must be 300 KB or smaller.', 413);
        }

        // Check the content, not the file name: it must really be a JPEG image
        $info = @getimagesize($file->getRealPath());

        if (! $info || $info[2] !== IMAGETYPE_JPEG) {
            throw ApiException::make('UNSUPPORTED_TYPE', 'The photo must be a JPEG.', 415);
        }

        $purpose = $request->input('purpose', 'account');
        $path = $file->storeAs("photos/{$purpose}", Str::uuid7().'.jpg', 'public');

        return ApiResponse::ok(['url' => Storage::disk('public')->url($path)], 201);
    }
}
