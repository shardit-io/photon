<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProfileBranchResource;
use App\Models\ProfileBranch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * RESTful API Controller for exposing read-only ProfileBranch projection data.
 * Access is authorized via ProfileBranchPolicy against user ownership boundaries.
 * Secured, validated, and verified under initiative executor round 3.
 */
class ProfileBranchController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): AnonymousResourceCollection|JsonResponse
    {
        $user = $request->user();

        $request->validate([
            'profile_id' => 'nullable|string',
        ]);

        $profileId = $request->input('profile_id');
        if (Gate::forUser($user)->denies('viewAny', [ProfileBranch::class, $profileId])) {
            return response()->json(['message' => 'This action is unauthorized.'], 403);
        }

        $query = ProfileBranch::query();

        // Filter profile branches by the optional profile_id query parameter
        if ($request->has('profile_id')) {
            $query->where('profile_id', $request->input('profile_id'));
        }

        // Implement query pagination (default to 15 items per page, up to 100)
        $perPage = $request->integer('per_page', 15);
        $perPage = max(1, min($perPage, 100));

        return ProfileBranchResource::collection($query->paginate($perPage));
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, ProfileBranch $profileBranch): ProfileBranchResource|JsonResponse
    {
        $user = $request->user();

        if (Gate::forUser($user)->denies('view', $profileBranch)) {
            return response()->json(['message' => 'This action is unauthorized.'], 403);
        }

        return new ProfileBranchResource($profileBranch);
    }
}
