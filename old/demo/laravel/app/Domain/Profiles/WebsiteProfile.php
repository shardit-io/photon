<?php

declare(strict_types=1);

namespace App\Domain\Profiles;

use App\Domain\Profiles\Events\WebsiteProfileWasBranched;
use Init\Photon\Profile\Branches\ProfileBranchName;
use Init\Photon\Profile\Contracts\ProfileBranchingEvent;
use Init\Photon\Profile\Events\ProfileBranchCreated;
use Init\Photon\Profile\Events\ProfileWasBranched;
use Init\Photon\Profiles\Exceptions\ProfileBranchAlreadyExistsException;
use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\Event;

/**
 * Aggregate root representing a Website Profile.
 */
class WebsiteProfile extends Aggregate
{
    /** @var array<string> */
    private array $branchNames = [];

    /**
     * Reconstitutes the aggregate from a historical event stream.
     *
     * @param  iterable<Event>  $events
     */
    public static function reconstitute(iterable $events): self
    {
        $instance = new self;
        foreach ($events as $event) {
            $instance->apply($event);
        }

        return $instance;
    }

    /**
     * Create a new branch on the website profile.
     *
     * @param  string  $branchName
     * @param  string  $sourceRevisionId
     * @param  array<string, mixed>  $actor
     * @return WebsiteProfileWasBranched
     * @throws \InvalidArgumentException
     * @throws ProfileBranchAlreadyExistsException
     */
    public function branch(string $branchName, string $sourceRevisionId, array $actor = []): WebsiteProfileWasBranched
    {
        $normalizedBranchName = $this->validatedBranchName($branchName);

        if (in_array($normalizedBranchName, $this->branchNames, true)) {
            throw new ProfileBranchAlreadyExistsException("Branch '{$normalizedBranchName}' already exists.");
        }

        $event = new WebsiteProfileWasBranched($normalizedBranchName, $sourceRevisionId, $actor);

        $this->apply($event);

        return $event;
    }

    /**
     * Returns list of branch names applied to this aggregate.
     *
     * @return array<string>
     */
    public function branchNames(): array
    {
        return $this->branchNames;
    }

    protected function applyWebsiteProfileWasBranched(WebsiteProfileWasBranched $event): void
    {
        $this->applyBranchingEvent($event);
    }

    protected function applyProfileWasBranched(ProfileWasBranched $event): void
    {
        $this->applyBranchingEvent($event);
    }

    protected function applyProfileBranchCreated(ProfileBranchCreated $event): void
    {
        $this->applyBranchingEvent($event);
    }

    private function applyBranchingEvent(ProfileBranchingEvent $event): void
    {
        $normalizedBranchName = $this->validatedBranchName($event->branchName());

        if (! in_array($normalizedBranchName, $this->branchNames, true)) {
            $this->branchNames[] = $normalizedBranchName;
        }
    }

    private function validatedBranchName(string $branchName): string
    {
        $normalizedBranchName = $this->normalizeBranchName($branchName);

        if ($normalizedBranchName === '') {
            throw new \InvalidArgumentException('Branch name cannot be empty or whitespace-only.');
        }

        if (! ProfileBranchName::isSafeAscii($normalizedBranchName)) {
            throw new \InvalidArgumentException('Branch name may contain only ASCII letters, numbers, spaces, dots, underscores, and hyphens.');
        }

        if ($this->isReservedMainBranchName($normalizedBranchName)) {
            throw new \InvalidArgumentException(sprintf(
                'Branch name "%s" is reserved.',
                ProfileBranchName::MAIN,
            ));
        }

        return $normalizedBranchName;
    }

    private function normalizeBranchName(string $branchName): string
    {
        return ProfileBranchName::normalize($branchName);
    }

    private function isReservedMainBranchName(string $branchName): bool
    {
        return ProfileBranchName::isReservedMain($branchName);
    }
}
