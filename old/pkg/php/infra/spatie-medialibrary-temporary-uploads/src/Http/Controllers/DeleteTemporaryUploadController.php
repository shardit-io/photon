<?php

namespace Init\Spatie\MediaLibrary\TemporaryUploads\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Spatie\MediaLibrary\TemporaryUploads\Models\TemporaryUpload;

class DeleteTemporaryUploadController extends Controller
{
    public function __invoke(
        Request $request,
        TemporaryUpload $temporaryUpload,
    ): JsonResponse {
        $user = $request->user();

        if (
            $temporaryUpload->uploaded_by_type !== null &&
            $temporaryUpload->uploaded_by_id !== null &&
            (
                $user === null ||
                $temporaryUpload->uploaded_by_type !== $user::class ||
                (string) $temporaryUpload->uploaded_by_id !== (string) $user->getAuthIdentifier()
            )
        ) {
            abort(403, 'You are not allowed to delete this temporary upload.');
        }

        $temporaryUpload->clearMediaCollection(
            (string) config('spatie-medialibrary-temporary-uploads.collection', 'temporary-uploads'),
        );
        $temporaryUpload->delete();

        return response()->json([
            'deleted' => true,
        ]);
    }
}
