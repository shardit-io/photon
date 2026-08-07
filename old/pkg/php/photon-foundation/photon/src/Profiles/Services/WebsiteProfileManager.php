<?php

namespace Init\Photon\Profiles\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\Authorization\CurrentActorResolver;
use Init\Photon\Profile\Branches\ProfileBranchName;
use Init\Photon\Profile\Branches\ProfileBranchProjectionReader;
use Init\Photon\Profile\Commands\ActivateProfile;
use Init\Photon\Profile\Commands\CommitWorkspace;
use Init\Photon\Profile\Commands\CreateBranch;
use Init\Photon\Profile\Commands\CreateProfile;
use Init\Photon\Profile\Commands\LockMainBranch;
use Init\Photon\Profile\Commands\MergeBranches;
use Init\Photon\Profile\Support\ProfileAggregateId;
use Init\Photon\Profile\Support\ProfileWorkspacePayloadBuilder;
use Init\Photon\Profile\Views\ProfileRevisionView;
use Init\Photon\Profile\Views\ProfileView;
use Init\Photon\Profiles\Data\WebsiteProfileDashboardScope;
use Init\Photon\Profiles\Data\WebsiteProfileSource;
use Init\Photon\Profiles\Data\WebsiteProfileWorkspace;
use Init\Photon\Profiles\Exceptions\LockedProfileBranchException;
use Init\Photon\Profiles\Exceptions\ProfileBranchDirectWritesForbiddenException;
use Init\Photon\Profiles\Exceptions\ProfileBranchHeadMismatchException;
use Init\Photon\Profiles\Exceptions\ProfileRevisionReadonlyException;
use Init\Photon\Profiles\Exceptions\ProfileWorkspaceNotFoundException;
use Init\Photon\Profiles\Support\WebsiteProfileTree;
use Init\Photon\VersionedState\CommandBus;

class WebsiteProfileManager
{
    public function __construct(
        private readonly CommandBus $bus,
        private readonly CurrentActorResolver $actorResolver,
        private readonly ProfileBranchProjectionReader $branchProjectionReader,
    ) {}

    /**
     * @param  array<string, mixed>  $actor
     * @param  array<string, mixed>  $tree
     * @return array<string, mixed>
     */
    public function createProfile(
        string $name,
        WebsiteProfileSource $source,
        array $actor = [],
        array $tree = [],
        ?string $key = null,
        bool $activate = false,
    ): array {
        $profileId = (string) Str::uuid();
        $profileKey = is_string($key) && trim($key) !== ''
            ? trim($key)
            : $this->generateProfileKey($name);

        $this->bus->dispatch(new CreateProfile(
            profileId: $profileId,
            key: $profileKey,
            name: $name,
            source: $source->toArray(),
            meta: [],
            actor: $this->actor($actor),
            tree: $tree,
            activate: $activate,
        ));

        $profile = $this->projectionProfile($profileId);
        $branches = $this->projectionBranches($profileId);
        $mainBranch = $this->projectionBranch($branches, 'main');
        $mainDirectWritePolicy = $this->branchDirectWritePolicy($mainBranch);
        /** @var ProfileRevisionView|null $revision */
        $revision = ProfileRevisionView::query()
            ->where('profile_id', $profileId)
            ->orderByDesc('recorded_at')
            ->first();

        return [
            'profile' => $this->payloadBuilder()->profilePayloadFromProjection($profile, $mainDirectWritePolicy),
            'branch' => $mainBranch,
            'revision' => $revision instanceof ProfileRevisionView
                ? $this->payloadBuilder()->revisionPayloadFromProjection($revision)
                : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $actor
     * @return array<string, mixed>
     */
    public function activateProfile(string $profileId, array $actor = []): array
    {
        $branchName = (string) ($this->projectionProfile($profileId)->active_branch ?? 'main');
        $branches = $this->projectionBranches($profileId);
        $headRevisionId = (string) ($this->projectionBranchOrNull($branches, $branchName)['headRevisionId'] ?? '');

        $this->bus->dispatch(new ActivateProfile(
            profileId: $profileId,
            activationKey: $this->activationKey(),
            branchName: $branchName,
            revisionId: $headRevisionId !== '' ? $headRevisionId : null,
            actor: $this->actor($actor),
        ));

        return $this->resolveWorkspace(new WebsiteProfileWorkspace($profileId, $branchName));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function activeWorkspace(?string $profileId = null): ?array
    {
        $profile = $profileId !== null
            ? ProfileView::query()->find($profileId)
            : ProfileView::query()->where('status', 'active')->latest('updated_at')->first();

        if (! $profile instanceof ProfileView) {
            return null;
        }

        return [
            'profileId' => (string) $profile->getKey(),
            'branch' => (string) ($profile->getAttribute('active_branch') ?? 'main'),
            'revisionId' => null,
            'readonly' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function workspaceDashboard(
        ?WebsiteProfileWorkspace $workspace = null,
        ?WebsiteProfileDashboardScope $dashboardScope = null,
    ): array {
        $dashboardScope ??= WebsiteProfileDashboardScope::collection();

        if ($workspace === null) {
            $active = $this->activeWorkspacePayload($dashboardScope);

            if (! is_array($active)) {
                return [
                    'activeWorkspace' => null,
                    'profiles' => $this->profilesPayload($dashboardScope),
                    'workspace' => null,
                    'profile' => null,
                    'branch' => null,
                    'revision' => null,
                    'snapshot' => [],
                    'history' => [],
                    'branches' => [],
                    'branchPolicy' => null,
                    'capabilities' => [
                        'canEdit' => false,
                        'canCommit' => false,
                        'canBranch' => false,
                        'canMerge' => false,
                        'canEditMain' => false,
                        'isReadonlyRevision' => true,
                        'isMainLocked' => false,
                    ],
                ];
            }

            $workspace = WebsiteProfileWorkspace::fromArray($active);
        }

        return $this->resolveWorkspace($workspace, $dashboardScope);
    }

    /**
     * @return array<string, mixed>
     */
    public function resolveWorkspace(
        WebsiteProfileWorkspace $workspace,
        ?WebsiteProfileDashboardScope $dashboardScope = null,
    ): array {
        $dashboardScope ??= WebsiteProfileDashboardScope::collection();

        return $this->resolveEventSourcedWorkspace($workspace, $dashboardScope);
    }

    /**
     * @param  array<string, mixed>  $actor
     * @return array<string, mixed>
     */
    public function createBranch(
        string $profileId,
        string $name,
        ?string $fromRevisionId = null,
        array $actor = [],
    ): array {
        $this->assertCanonicalProfileId($profileId);

        $branchName = ProfileBranchName::normalize($name);

        if ($branchName === '') {
            throw new \InvalidArgumentException('Branch name is required.');
        }

        if (! ProfileBranchName::isSafeAscii($branchName)) {
            throw new \InvalidArgumentException('Branch name may contain only ASCII letters, numbers, spaces, dots, underscores, and hyphens.');
        }

        if (ProfileBranchName::isReservedMain($branchName)) {
            throw new \InvalidArgumentException(sprintf('Branch name "%s" is reserved.', ProfileBranchName::MAIN));
        }

        $sourceRevisionId = $this->resolveBranchSourceRevisionId($profileId, $fromRevisionId);

        $this->bus->dispatch(new CreateBranch(
            profileId: $profileId,
            branchName: $branchName,
            fromRevisionId: (string) $sourceRevisionId,
            actor: $this->actor($actor),
        ));

        return $this->projectionBranchPayloadOrNull($profileId, $branchName) ?? [];
    }

    /**
     * @param  array<string, mixed>  $tree
     * @param  array<string, mixed>  $actor
     * @param  array<string, mixed>  $changeSummary
     * @return array<string, mixed>
     */
    public function commitWorkspace(
        WebsiteProfileWorkspace $workspace,
        array $tree,
        array $actor = [],
        string $message = 'Profile update',
        array $changeSummary = [],
        ?string $expectedHeadRevisionId = null,
    ): array {
        if ($workspace->revisionId !== null || $workspace->readonly) {
            throw new ProfileRevisionReadonlyException('Historical revisions are readonly.');
        }

        $branchRow = $this->branchProjectionReader->branch($workspace->profileId, $workspace->branch);

        if ($branchRow === null) {
            throw new ProfileWorkspaceNotFoundException("Branch [{$workspace->branch}] not found.");
        }

        if ($this->branchIsLocked($branchRow)) {
            throw new LockedProfileBranchException("Branch [{$workspace->branch}] is locked.");
        }

        $this->assertBranchAllowsDirectWrites($branchRow, $workspace->branch);

        $actualHeadRevisionId = is_scalar($branchRow['head_revision_id'] ?? null) ? (string) $branchRow['head_revision_id'] : '';

        if ($expectedHeadRevisionId !== null && $expectedHeadRevisionId !== $actualHeadRevisionId) {
            throw new ProfileBranchHeadMismatchException($expectedHeadRevisionId, $actualHeadRevisionId);
        }

        $parents = $actualHeadRevisionId === '' ? [] : [$actualHeadRevisionId];

        $this->bus->dispatch(new CommitWorkspace(
            profileId: $workspace->profileId,
            branchName: $workspace->branch,
            tree: $tree,
            parents: $parents,
            message: $message,
            changeSummary: $changeSummary,
            actor: $this->actor($actor),
            expectedHeadRevisionId: $expectedHeadRevisionId,
        ));

        return $this->resolveWorkspace(new WebsiteProfileWorkspace($workspace->profileId, $workspace->branch));
    }

    /**
     * @param  array<string, mixed>  $actor
     * @return array<string, mixed>
     */
    public function lockMainBranch(string $profileId, bool $locked, array $actor = []): array
    {
        $mainBranchRow = $this->branchProjectionReader->branch($profileId, 'main');

        if ($mainBranchRow === null) {
            throw new ProfileWorkspaceNotFoundException('Website profile branch not found.');
        }

        $this->assertBranchAllowsDirectWrites($mainBranchRow, 'main');

        $this->bus->dispatch(new LockMainBranch(
            profileId: $profileId,
            locked: $locked,
            actor: $this->actor($actor),
        ));

        $branches = $this->projectionBranches($profileId);

        return $this->projectionBranchOrNull($branches, 'main') ?? [];
    }

    /**
     * @param  array<string, mixed>  $manualResolutions
     * @return array<string, mixed>
     */
    public function previewMerge(
        string $profileId,
        string $sourceBranch,
        string $targetBranch,
        string $strategy = 'manual',
        array $manualResolutions = [],
    ): array {
        $branches = $this->projectionBranches($profileId);
        $source = $this->projectionBranch($branches, $sourceBranch);
        $target = $this->projectionBranch($branches, $targetBranch);
        $sourceRevision = $this->projectionRevision($profileId, (string) ($source['headRevisionId'] ?? ''));
        $targetRevision = $this->projectionRevision($profileId, (string) ($target['headRevisionId'] ?? ''));
        $sourceTree = $sourceRevision->getAttribute('tree');
        $targetTree = $targetRevision->getAttribute('tree');
        $targetTreeHash = $targetRevision->getAttribute('tree_hash');
        $resultTree = $this->mergeTree(
            is_array($sourceTree) ? $sourceTree : [],
            is_array($targetTree) ? $targetTree : [],
            $strategy,
            $manualResolutions,
        );

        return [
            'profileId' => $profileId,
            'sourceBranch' => $source,
            'targetBranch' => $target,
            'strategy' => $strategy,
            'hasChanges' => WebsiteProfileTree::hash($resultTree) !== (string) $targetTreeHash,
            'resultTree' => $resultTree,
            'changeSummary' => [
                'sourceRevisionId' => (string) $sourceRevision->getKey(),
                'targetRevisionId' => (string) $targetRevision->getKey(),
                'strategy' => $strategy,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $manualResolutions
     * @param  array<string, mixed>  $actor
     * @return array<string, mixed>
     */
    public function mergeBranches(
        string $profileId,
        string $sourceBranch,
        string $targetBranch,
        string $strategy,
        array $manualResolutions = [],
        array $actor = [],
        string $message = 'Merge branches',
        ?WebsiteProfileDashboardScope $dashboardScope = null,
        ?string $expectedSourceHeadRevisionId = null,
        ?string $expectedTargetHeadRevisionId = null,
    ): array {
        $branchRows = $this->branchProjectionReader->branchesByNames($profileId, [$sourceBranch, $targetBranch]);
        $sourceRow = $branchRows[$sourceBranch] ?? null;
        $targetRow = $branchRows[$targetBranch] ?? null;

        if ($sourceRow === null || $targetRow === null) {
            throw new ProfileWorkspaceNotFoundException('Website profile branch not found.');
        }

        if ($this->branchIsLocked($targetRow)) {
            throw new LockedProfileBranchException("Branch [{$targetBranch}] is locked.");
        }

        $this->assertBranchAllowsDirectWrites($targetRow, $targetBranch);

        $actualSourceHeadRevisionId = is_scalar($sourceRow['head_revision_id'] ?? null) ? (string) $sourceRow['head_revision_id'] : '';
        $actualTargetHeadRevisionId = is_scalar($targetRow['head_revision_id'] ?? null) ? (string) $targetRow['head_revision_id'] : '';

        if ($expectedSourceHeadRevisionId !== null && $expectedSourceHeadRevisionId !== $actualSourceHeadRevisionId) {
            throw new ProfileBranchHeadMismatchException($expectedSourceHeadRevisionId, $actualSourceHeadRevisionId);
        }

        if ($expectedTargetHeadRevisionId !== null && $expectedTargetHeadRevisionId !== $actualTargetHeadRevisionId) {
            throw new ProfileBranchHeadMismatchException($expectedTargetHeadRevisionId, $actualTargetHeadRevisionId);
        }

        $preview = $this->previewMerge(
            profileId: $profileId,
            sourceBranch: $sourceBranch,
            targetBranch: $targetBranch,
            strategy: $strategy,
            manualResolutions: $manualResolutions,
        );

        $this->bus->dispatch(new MergeBranches(
            profileId: $profileId,
            sourceBranch: $sourceBranch,
            targetBranch: $targetBranch,
            strategy: $strategy,
            manualResolutions: $manualResolutions,
            actor: $this->actor($actor),
            message: $message,
            expectedSourceHeadRevisionId: $expectedSourceHeadRevisionId,
            expectedTargetHeadRevisionId: $expectedTargetHeadRevisionId,
        ));

        $workspace = $this->resolveWorkspace(
            new WebsiteProfileWorkspace($profileId, $targetBranch),
            $dashboardScope,
        );
        /** @var ProfileRevisionView|null $latestRevision */
        $latestRevision = ProfileRevisionView::query()
            ->where('profile_id', $profileId)
            ->where('branch_name', $targetBranch)
            ->orderByDesc('recorded_at')
            ->first();

        return [
            'preview' => $preview,
            'workspace' => $workspace,
            'revision' => $latestRevision instanceof ProfileRevisionView
                ? $this->payloadBuilder()->revisionPayloadFromProjection($latestRevision)
                : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $sourceTree
     * @param  array<string, mixed>  $targetTree
     * @param  array<string, mixed>  $manualResolutions
     * @return array<string, mixed>
     */
    protected function mergeTree(array $sourceTree, array $targetTree, string $strategy, array $manualResolutions): array
    {
        if ($strategy === 'take_newest_change') {
            return WebsiteProfileTree::normalize(array_replace_recursive($sourceTree, $targetTree));
        }

        if ($strategy === 'manual') {
            return WebsiteProfileTree::normalize(array_replace_recursive($targetTree, $manualResolutions));
        }

        return WebsiteProfileTree::normalize($sourceTree);
    }

    /**
     * @param  array<string, mixed>  $actor
     * @return array<string, mixed>
     */
    protected function actor(array $actor): array
    {
        $canonical = $this->actorResolver->payload($actor);

        return [
            ...$canonical,
            ...array_filter($actor, static fn (mixed $value, int|string $key): bool => $value !== null
                && ! in_array($key, ['id', 'type', 'label'], true), ARRAY_FILTER_USE_BOTH),
        ];
    }

    protected function activationKey(): string
    {
        return (string) config('photon.profiles_activation_key', 'public-site');
    }

    protected function generateProfileKey(string $name): string
    {
        $base = Str::slug($name);
        $base = $base !== '' ? $base : 'profile';

        if (! Schema::hasTable('photon_profile_views')) {
            return $base;
        }

        $candidate = $base;
        $suffix = 2;

        while (ProfileView::query()->where('key', $candidate)->exists()) {
            $candidate = $base.'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    protected function directWritePolicyPayload(mixed $policy): string
    {
        return $this->payloadBuilder()->normalizeDirectWritePolicy($policy);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function profilesPayload(WebsiteProfileDashboardScope $dashboardScope): array
    {
        return $this->combinedProfilesPayload($dashboardScope);
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveEventSourcedWorkspace(
        WebsiteProfileWorkspace $workspace,
        WebsiteProfileDashboardScope $dashboardScope,
    ): array {
        $profile = $this->projectionProfile($workspace->profileId);
        $branches = $this->projectionBranches($workspace->profileId);
        $branch = $this->projectionBranch($branches, $workspace->branch);
        $resolvedRevisionId = $workspace->revisionId ?: (string) ($branch['headRevisionId'] ?? '');
        $revision = $this->projectionRevision($workspace->profileId, $resolvedRevisionId);
        $readonly = $workspace->readonly || $workspace->revisionId !== null;
        $canMutateBranch = $this->branchCanMutate($branch, $readonly);
        $currentPresetId = null;
        $source = $profile->getAttribute('source');
        $source = is_array($source) ? $source : [];

        if (($source['type'] ?? null) === 'preset' && is_scalar($source['sourceId'] ?? null)) {
            $currentPresetId = (string) $source['sourceId'];
        }

        $mainBranch = $this->projectionBranchOrNull($branches, 'main');
        $mainDirectWritePolicy = is_array($mainBranch)
            ? $this->branchDirectWritePolicy($mainBranch)
            : 'allowed';
        $revisionTree = $revision->getAttribute('tree');
        /** @var Collection<int, ProfileRevisionView> $history */
        $history = ProfileRevisionView::query()
            ->where('profile_id', (string) $profile->getKey())
            ->where('branch_name', (string) ($branch['name'] ?? 'main'))
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return [
            'workspace' => [
                ...$workspace->toArray(),
                'revisionId' => $workspace->revisionId,
                'headRevisionId' => (string) ($branch['headRevisionId'] ?? ''),
                'readonly' => $readonly,
            ],
            'activeWorkspace' => $this->activeWorkspacePayload($dashboardScope),
            'profiles' => $this->profilesPayload($dashboardScope),
            'profile' => $this->payloadBuilder()->profilePayloadFromProjection($profile, $mainDirectWritePolicy),
            'branch' => $branch,
            'revision' => $this->payloadBuilder()->revisionPayloadFromProjection($revision),
            'snapshot' => $this->payloadBuilder()->normalizedSnapshot(is_array($revisionTree) ? $revisionTree : []),
            'history' => $history
                ->map(fn (ProfileRevisionView $item): array => $this->payloadBuilder()->revisionPayloadFromProjection($item))
                ->values()
                ->all(),
            'branches' => $branches,
            'branchPolicy' => $this->payloadBuilder()->branchPolicyFromImported($branch),
            'currentPresetId' => $currentPresetId,
            'capabilities' => [
                'canEdit' => $canMutateBranch,
                'canCommit' => $canMutateBranch,
                'canBranch' => true,
                'canMerge' => $canMutateBranch,
                'canEditMain' => $canMutateBranch && (($branch['name'] ?? null) === 'main'),
                'isReadonlyRevision' => $readonly,
                'isMainLocked' => (bool) ($profile->getAttribute('main_branch_locked') ?? false),
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function combinedProfilesPayload(WebsiteProfileDashboardScope $dashboardScope): array
    {
        $projectionProfilesQuery = ProfileView::query()
            ->latest('updated_at')
            ->latest('id');

        if (! $dashboardScope->includesProfileCollection) {
            if ($dashboardScope->visibleProfileIds === []) {
                return [];
            }

            $projectionProfilesQuery->whereIn('id', $dashboardScope->visibleProfileIds);
        }

        $projectionProfiles = $projectionProfilesQuery->get();
        $visibleProfileIds = collect($projectionProfiles->modelKeys())
            ->filter(static fn (mixed $profileId): bool => is_string($profileId) && $profileId !== '')
            ->unique()
            ->values()
            ->all();

        $mainPolicies = $this->mainBranchPoliciesForProfiles($visibleProfileIds);

        return $projectionProfiles
            ->map(function (ProfileView $profile) use ($mainPolicies): array {
                $profileId = (string) $profile->getKey();

                return $this->payloadBuilder()->profilePayloadFromProjection(
                    $profile,
                    $mainPolicies[$profileId] ?? 'allowed',
                );
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function activeWorkspacePayload(WebsiteProfileDashboardScope $dashboardScope): ?array
    {
        $activeWorkspace = $this->activeWorkspace();

        if (! is_array($activeWorkspace)) {
            return null;
        }

        $profileId = is_string($activeWorkspace['profileId'] ?? null)
            ? $activeWorkspace['profileId']
            : '';

        if (! $dashboardScope->allowsProfile($profileId)) {
            return null;
        }

        return $activeWorkspace;
    }

    protected function resolveBranchSourceRevisionId(string $profileId, ?string $fromRevisionId): string
    {
        $sourceRevisionId = $fromRevisionId;

        if ($sourceRevisionId === null) {
            $activeBranch = (string) ($this->projectionProfile($profileId)->active_branch ?? 'main');
            $sourceRevisionId = $this->branchProjectionReader->headRevisionId($profileId, $activeBranch);

            if (! is_string($sourceRevisionId) || $sourceRevisionId === '') {
                throw new ProfileWorkspaceNotFoundException('Website profile revision not found.');
            }
        }

        return $sourceRevisionId;
    }

    protected function projectionProfile(string $profileId): ProfileView
    {
        $profile = ProfileView::query()->find($profileId);

        if (! $profile instanceof ProfileView) {
            throw new ProfileWorkspaceNotFoundException('Website profile not found.');
        }

        return $profile;
    }

    protected function projectionRevision(string $profileId, string $revisionId): ProfileRevisionView
    {
        $revision = ProfileRevisionView::query()
            ->where('profile_id', $profileId)
            ->find($revisionId);

        if (! $revision instanceof ProfileRevisionView) {
            throw new ProfileWorkspaceNotFoundException('Website profile revision not found.');
        }

        return $revision;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function projectionBranches(string $profileId): array
    {
        $branches = array_map(
            fn (array $branch): array => $this->projectedBranchPayload($branch, $profileId),
            $this->branchProjectionReader->branches($profileId),
        );

        usort($branches, static function (array $left, array $right): int {
            $mainOrder = ((int) ($right['isMain'] ?? false)) <=> ((int) ($left['isMain'] ?? false));

            if ($mainOrder !== 0) {
                return $mainOrder;
            }

            return strcmp((string) ($left['name'] ?? ''), (string) ($right['name'] ?? ''));
        });

        return $branches;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function projectionBranchPayloadOrNull(string $profileId, string $branchName): ?array
    {
        $branchRow = $this->branchProjectionReader->branch($profileId, $branchName);

        if (! is_array($branchRow)) {
            return null;
        }

        return $this->projectedBranchPayload($branchRow, $profileId);
    }

    /**
     * @param  list<string>  $profileIds
     * @return array<string, string>
     */
    protected function mainBranchPoliciesForProfiles(array $profileIds): array
    {
        $profileIds = array_values(array_filter(
            array_unique($profileIds),
            static fn (string $profileId): bool => $profileId !== '',
        ));

        if ($profileIds === []) {
            return [];
        }

        $policies = [];

        foreach ($this->branchProjectionReader->mainBranchPoliciesByProfileIds($profileIds) as $profileId => $policy) {
            $policies[$profileId] = $this->directWritePolicyPayload($policy);
        }

        return $policies;
    }

    /**
     * @param  list<array<string, mixed>>  $branches
     * @return array<string, mixed>
     */
    protected function projectionBranch(array $branches, string $branchName): array
    {
        $branch = $this->projectionBranchOrNull($branches, $branchName);

        if (! is_array($branch)) {
            throw new ProfileWorkspaceNotFoundException('Website profile branch not found.');
        }

        return $branch;
    }

    /**
     * @param  list<array<string, mixed>>  $branches
     * @return array<string, mixed>|null
     */
    protected function projectionBranchOrNull(array $branches, string $branchName): ?array
    {
        foreach ($branches as $branch) {
            if (($branch['name'] ?? null) === $branchName) {
                return $branch;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $tableRow
     * @return array<string, mixed>
     */
    protected function projectedBranchPayload(array $tableRow, string $fallbackProfileId): array
    {
        return $this->payloadBuilder()->branchPayloadFromImported([
            'legacy_branch_id' => $tableRow['id'] ?? null,
            'profile_id' => $tableRow['profile_id'] ?? $fallbackProfileId,
            'name' => $tableRow['name'] ?? 'main',
            'head_revision_id' => $tableRow['head_revision_id'] ?? null,
            'created_from_revision_id' => $tableRow['created_from_revision_id'] ?? null,
            'is_main' => $tableRow['is_main'] ?? false,
            'is_locked' => $tableRow['is_locked'] ?? false,
            'direct_write_policy' => $tableRow['direct_write_policy'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $branch
     */
    protected function branchIsLocked(array $branch): bool
    {
        return (bool) ($branch['isLocked'] ?? $branch['is_locked'] ?? false);
    }

    /**
     * @param  array<string, mixed>  $branch
     */
    protected function branchDirectWritePolicy(array $branch): string
    {
        if (array_key_exists('directWritePolicy', $branch)) {
            return $this->directWritePolicyPayload($branch['directWritePolicy']);
        }

        if (array_key_exists('direct_write_policy', $branch)) {
            return $this->directWritePolicyPayload($branch['direct_write_policy']);
        }

        return $this->directWritePolicyPayload(null);
    }

    /**
     * @param  array<string, mixed>  $branch
     */
    protected function branchAllowsDirectWrites(array $branch): bool
    {
        return $this->branchDirectWritePolicy($branch) !== 'forbidden';
    }

    /**
     * @param  array<string, mixed>  $branch
     */
    protected function branchCanMutate(array $branch, bool $readonly): bool
    {
        return ! $readonly
            && ! $this->branchIsLocked($branch)
            && $this->branchAllowsDirectWrites($branch);
    }

    /**
     * @param  array<string, mixed>  $branch
     */
    protected function assertBranchAllowsDirectWrites(array $branch, string $branchName): void
    {
        if ($this->branchAllowsDirectWrites($branch)) {
            return;
        }

        throw new ProfileBranchDirectWritesForbiddenException(sprintf(
            'Branch [%s] does not allow direct writes through the profile workspace.',
            $branchName,
        ));
    }

    protected function payloadBuilder(): ProfileWorkspacePayloadBuilder
    {
        return app(ProfileWorkspacePayloadBuilder::class);
    }

    protected function assertCanonicalProfileId(string $profileId): void
    {
        if (ProfileAggregateId::isBlank($profileId)) {
            throw new \InvalidArgumentException('Profile aggregate ids must not be blank.');
        }

        if (
            ! ProfileAggregateId::hasExactFormatting($profileId)
            || ! ProfileAggregateId::isCanonicalLowercaseUuid($profileId)
        ) {
            throw new \InvalidArgumentException('Profile aggregate ids must use canonical lower-case UUID text.');
        }
    }
}
