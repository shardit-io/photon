<?php

namespace Init\Spatie\MediaLibrary\TemporaryUploads\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Spatie\MediaLibrary\TemporaryUploads\Actions\StoreTemporaryUploadAction;
use Init\Spatie\MediaLibrary\TemporaryUploads\Contracts\TemporaryUploadAuthorizer;

class StoreTemporaryUploadController extends Controller
{
    public function __invoke(
        Request $request,
        TemporaryUploadAuthorizer $authorizer,
        StoreTemporaryUploadAction $storeTemporaryUpload,
    ): JsonResponse {
        $allowedMimetypes = (array) config('spatie-medialibrary-temporary-uploads.allowed_mimetypes', []);
        $validationPayload = [
            ...$request->except('file'),
            'file' => $request->file('file'),
        ];

        $validated = validator($validationPayload, [
            'file' => [
                'required',
                'file',
                sprintf('max:%d', (int) config('spatie-medialibrary-temporary-uploads.max_file_size_kb', 20 * 1024)),
                ...(
                    filled($allowedMimetypes)
                        ? [sprintf('mimetypes:%s', implode(',', $allowedMimetypes))]
                        : []
                ),
            ],
            'context' => ['nullable', 'string', 'max:120'],
            'metadata' => ['nullable', 'array'],
        ])->validate();

        abort_unless(
            $authorizer->canStore(
                $request,
                $validated['context'] ?? null,
                $validated['metadata'] ?? [],
            ),
            403,
            'You are not allowed to upload Photon media.',
        );

        $temporaryUpload = $storeTemporaryUpload->execute(
            $validated['file'],
            $request->user(),
            $validated['context'] ?? null,
            $validated['metadata'] ?? [],
        );

        return response()->json([
            'upload' => $temporaryUpload->toArray(),
        ], 201);
    }
}
