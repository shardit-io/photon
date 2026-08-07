<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Profiles;

use App\Domain\Profiles\Events\WebsiteProfileWasBranched;
use App\Domain\Profiles\WebsiteProfile;
use Init\Photon\Profile\Events\ProfileBranchCreated;
use Init\Photon\Profile\Events\ProfileWasBranched;
use Init\Photon\Profiles\Exceptions\ProfileBranchAlreadyExistsException;
use Tests\TestCase;

/**
 * Unit tests for the WebsiteProfile aggregate root and its event-sourced branching logic.
 *
 * Verifies that branching actions produce the expected event, that aggregate state
 * is correctly reconstituted, and that invalid inputs throw appropriate exceptions.
 */
class WebsiteProfileTest extends TestCase
{
    /**
     * Test branching a clean WebsiteProfile aggregate.
     */
    public function test_branching_creates_and_applies_website_profile_was_branched_event(): void
    {
        $aggregate = WebsiteProfile::reconstitute([]);

        $this->assertEquals(0, $aggregate->version());
        $this->assertEmpty($aggregate->branchNames());

        $actor = ['user_id' => 'actor-123', 'ip' => '127.0.0.1'];
        $event = $aggregate->branch('  feature-a  ', 'rev-123', $actor);

        $this->assertInstanceOf(WebsiteProfileWasBranched::class, $event);
        $this->assertEquals('feature-a', $event->branchName);
        $this->assertEquals('rev-123', $event->sourceRevisionId);
        $this->assertEquals($actor, $event->actor);
        $this->assertNotEmpty($event->eventId);
        $this->assertEquals(1, $event::schemaVersion());

        // The aggregate should apply the event, which increments version and adds to branch names
        $this->assertEquals(1, $aggregate->version());
        $this->assertEquals(['feature-a'], $aggregate->branchNames());
    }

    /**
     * Test reconstituting WebsiteProfile from a stream of events.
     */
    public function test_reconstitution_replays_events_and_updates_aggregate_state(): void
    {
        $events = [
            new WebsiteProfileWasBranched(' feature-a ', 'rev-1', ['user_id' => 'user-1']),
            new WebsiteProfileWasBranched('feature-b', 'rev-2', ['user_id' => 'user-2']),
        ];

        $aggregate = WebsiteProfile::reconstitute($events);

        $this->assertEquals(2, $aggregate->version());
        $this->assertEquals(['feature-a', 'feature-b'], $aggregate->branchNames());
    }

    public function test_reconstitution_accepts_core_branch_event_types(): void
    {
        $events = [
            new ProfileWasBranched(' feature-a ', 'rev-1', ['user_id' => 'user-1']),
            new ProfileBranchCreated(
                '123e4567-e89b-12d3-a456-426614174000',
                'feature-b',
                'rev-2',
                ['user_id' => 'user-2'],
            ),
        ];

        $aggregate = WebsiteProfile::reconstitute($events);

        $this->assertEquals(2, $aggregate->version());
        $this->assertEquals(['feature-a', 'feature-b'], $aggregate->branchNames());
    }

    public function test_reconstitution_rejects_invalid_historical_branch_events(): void
    {
        foreach ([
            'blank' => [
                'branchName' => '   ',
                'expectedMessage' => 'Branch name cannot be empty or whitespace-only.',
            ],
            'reserved-main' => [
                'branchName' => "\u{00A0}main\u{00A0}",
                'expectedMessage' => 'Branch name "main" is reserved.',
            ],
            'confusable-main' => [
                'branchName' => "m\u{0430}in",
                'expectedMessage' => 'Branch name may contain only ASCII letters, numbers, spaces, dots, underscores, and hyphens.',
            ],
        ] as $label => $case) {
            try {
                WebsiteProfile::reconstitute([
                    new WebsiteProfileWasBranched('feature-a', 'rev-1', ['user_id' => 'user-1']),
                    new WebsiteProfileWasBranched($case['branchName'], 'rev-2', ['user_id' => 'system']),
                ]);

                $this->fail(sprintf('Expected historical branch payload [%s] to be rejected during replay.', $label));
            } catch (\InvalidArgumentException $exception) {
                $this->assertSame($case['expectedMessage'], $exception->getMessage());
            }
        }
    }

    /**
     * Test validation throws InvalidArgumentException for empty branch name.
     */
    public function test_branching_with_empty_name_throws_exception(): void
    {
        $aggregate = WebsiteProfile::reconstitute([]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Branch name cannot be empty or whitespace-only.');

        $aggregate->branch('', 'rev-123', []);
    }

    /**
     * Test validation throws InvalidArgumentException for whitespace-only branch name.
     */
    public function test_branching_with_whitespace_name_throws_exception(): void
    {
        $aggregate = WebsiteProfile::reconstitute([]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Branch name cannot be empty or whitespace-only.');

        $aggregate->branch('   ', 'rev-123', []);
    }

    /**
     * Test validation rejects reserved main branch names after trimming and case folding.
     */
    public function test_branching_with_reserved_main_name_throws_exception(): void
    {
        foreach (['main', 'Main', 'MAIN', ' main', 'main ', ' MaIn ', "\u{00A0}main\u{00A0}"] as $branchName) {
            $aggregate = WebsiteProfile::reconstitute([]);

            try {
                $aggregate->branch($branchName, 'rev-123', []);
                $this->fail(sprintf('Expected reserved branch name "%s" to be rejected.', $branchName));
            } catch (\InvalidArgumentException $exception) {
                $this->assertSame('Branch name "main" is reserved.', $exception->getMessage());
            }
        }
    }

    /**
     * Test validation rejects non-ASCII/confusable branch aliases before they enter aggregate state.
     */
    public function test_branching_with_unsupported_characters_throws_exception(): void
    {
        foreach (["m\u{0430}in", "draft\u{200B}copy"] as $branchName) {
            $aggregate = WebsiteProfile::reconstitute([]);

            try {
                $aggregate->branch($branchName, 'rev-123', []);
                $this->fail(sprintf('Expected unsupported branch name "%s" to be rejected.', $branchName));
            } catch (\InvalidArgumentException $exception) {
                $this->assertSame(
                    'Branch name may contain only ASCII letters, numbers, spaces, dots, underscores, and hyphens.',
                    $exception->getMessage(),
                );
            }
        }
    }

    /**
     * Test duplicate branch name throws ProfileBranchAlreadyExistsException from historical state.
     */
    public function test_branching_with_duplicate_historical_name_throws_exception(): void
    {
        $events = [
            new WebsiteProfileWasBranched(' feature-a ', 'rev-1', ['user_id' => 'user-1']),
        ];
        $aggregate = WebsiteProfile::reconstitute($events);

        $this->expectException(ProfileBranchAlreadyExistsException::class);
        $this->expectExceptionMessage("Branch 'feature-a' already exists.");

        $aggregate->branch('feature-a', 'rev-2', ['user_id' => 'user-2']);
    }

    /**
     * Test duplicate branch name throws ProfileBranchAlreadyExistsException when branched in same instance.
     */
    public function test_branching_with_duplicate_in_memory_name_throws_exception(): void
    {
        $aggregate = WebsiteProfile::reconstitute([]);

        $aggregate->branch(' feature-a ', 'rev-1', ['user_id' => 'user-1']);

        $this->expectException(ProfileBranchAlreadyExistsException::class);
        $this->expectExceptionMessage("Branch 'feature-a' already exists.");

        $aggregate->branch('feature-a', 'rev-2', ['user_id' => 'user-2']);
    }
}
