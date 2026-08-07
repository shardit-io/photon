<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Handlers;

use Illuminate\Support\Str;
use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\Profile\Commands\CreateProfile;
use Init\Photon\Profile\Events\ProfileActivated;
use Init\Photon\Profile\Events\ProfileCreated;
use Init\Photon\Profiles\Services\WebsiteProfileManager;
use Init\Photon\Profiles\Support\WebsiteProfileTree;
use Init\Photon\VersionedState\EventStore;

final class CreateProfileHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly WebsiteProfileManager $manager,
    ) {}

    public function handle(CreateProfile $command): void
    {
        $normalizedTree = WebsiteProfileTree::normalize($command->tree);
        $treeHash = WebsiteProfileTree::hash($normalizedTree);
        $revisionId = (string) Str::uuid();

        $this->events->append(
            new ProfileCreated(
                profileId: $command->profileId,
                key: $command->key,
                name: $command->name,
                source: $command->source,
                meta: $command->meta,
                actor: $command->actor,
                revisionId: $revisionId,
                tree: $normalizedTree,
                treeHash: $treeHash,
                activate: $command->activate,
            ),
            Profile::TYPE,
            $command->profileId,
            $command->expectedAggregateVersion,
        );

        if ($command->activate) {
            $activationKey = (string) config('photon.profiles_activation_key', 'public-site');

            $this->events->append(
                new ProfileActivated(
                    profileId: $command->profileId,
                    activationKey: $activationKey,
                    branchName: 'main',
                    revisionId: $revisionId,
                    actor: $command->actor,
                ),
                Profile::TYPE,
                $command->profileId,
                1,
            );
        }
    }
}
