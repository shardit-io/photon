<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\ScheduledReleasePublishFailedNotification;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Init\Photon\Authorization\CurrentActorResolver;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\RecordReleasePublishFailureActivity;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

function bindScheduledReleaseNotificationAccess(array $allowedDocumentKeys): void
{
    app()->bind(PhotonAuthorizer::class, static fn (): PhotonAuthorizer => new class($allowedDocumentKeys) implements PhotonAuthorizer
    {
        public function __construct(private readonly array $allowedDocumentKeys) {}

        public function canManage(Request $request, string $documentKey): bool
        {
            return Auth::user() !== null
                && in_array($documentKey, $this->allowedDocumentKeys, true);
        }
    });

    app()->bind(PhotonMutationAccess::class, static fn (): PhotonMutationAccess => new class($allowedDocumentKeys) implements PhotonMutationAccess
    {
        public function __construct(private readonly array $allowedDocumentKeys) {}

        public function authorize(string $documentKey): string
        {
            if (! in_array($documentKey, $this->allowedDocumentKeys, true)) {
                throw new AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
            }

            $actor = CurrentActorResolver::standardize(Auth::user());

            if ($actor === null) {
                throw new AuthorizationException(sprintf('You are not allowed to manage [%s].', $documentKey));
            }

            return $actor;
        }
    });
}

function makeScheduledReleaseNotificationAdminUser(): User
{
    Role::findOrCreate('admin', 'web');

    /** @var User $user */
    $user = UserFactory::new()->create();
    $user->assignRole('admin');

    return $user;
}

function authenticateScheduledReleaseNotificationActor(User $user): void
{
    Auth::shouldUse('web');
    auth()->guard('web')->login($user);
    Sanctum::actingAs($user);
    app('request')->setUserResolver(static fn (): User => $user);
}

beforeEach(function (): void {
    app()->bind(ConnectionInterface::class, fn () => DB::connection());
});

it('sends one application notification when a scheduled publish failure is first recorded', function (): void {
    bindScheduledReleaseNotificationAccess(['releases']);
    $user = makeScheduledReleaseNotificationAdminUser();
    authenticateScheduledReleaseNotificationActor($user);

    Notification::fake();
    config()->set('photon.versioned_state.releases.failure_notifications.recipient', 'ops@example.test');

    $store = app(EventStore::class);
    $releaseId = (string) Str::uuid7();

    $store->append(Release::create('Notified release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));
    $scheduled = $release->schedule(new \DateTimeImmutable('2026-05-01T09:00:00Z'));
    $store->append($scheduled, Release::TYPE, $releaseId, expectedAggregateVersion: 1);

    $activity = app(RecordReleasePublishFailureActivity::class);
    $ctx = new WorkflowContext((string) Str::uuid7(), (string) Str::uuid7(), actor: 'ReleaseTestUser:user-2|Scheduler Ivy');

    WorkflowContext::scope($ctx, function () use ($activity, $releaseId, $scheduled): void {
        $activity->record($releaseId, $scheduled->eventId, 'Scheduled release publish failed.');
        $activity->record($releaseId, $scheduled->eventId, 'Scheduled release publish failed.');
    });

    Notification::assertSentOnDemand(
        ScheduledReleasePublishFailedNotification::class,
        function (ScheduledReleasePublishFailedNotification $notification, array $channels, object $notifiable) use ($releaseId, $scheduled): bool {
            return in_array('mail', $channels, true)
                && $notification->releaseId === $releaseId
                && $notification->scheduledEventId === $scheduled->eventId
                && ($notifiable->routes['mail'] ?? null) === 'ops@example.test';
        },
    );
    Notification::assertSentOnDemandTimes(ScheduledReleasePublishFailedNotification::class, 1);

    $events = iterator_to_array($store->loadStream(Release::TYPE, $releaseId), false);

    expect(array_values(array_filter($events, static fn (object $event): bool => $event instanceof \Init\Photon\VersionedState\Releases\Events\ReleasePublishFailed)))
        ->toHaveCount(1);
});
