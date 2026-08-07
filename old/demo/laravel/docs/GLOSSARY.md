# Photon Laravel Glossary

## Canonical Main Branch

The foundation-owned `photon_profile_branches` row with `name = 'main'` and
`is_main = true`. It is bootstrap state for a profile and is not created by
`App\Domain\Profiles\Events\WebsiteProfileWasBranched`.

## Non-Main Branch Event

`App\Domain\Profiles\Events\WebsiteProfileWasBranched`. The demo Laravel branch
append path emits this event only for Unicode-trimmed, safe-ASCII, non-empty,
non-`main` branch names. The registered `Init\Photon\Profile\Aggregates\Profile`
aggregate replays the same event through
`Init\Photon\Profile\Contracts\ProfileBranchingEvent`, so mixed `profile`
streams remain reconstitutable.

## Website Profile Branch Projector

`App\Domain\Profiles\Projectors\WebsiteProfileBranchProjector`. A demo-app
adapter projector that accepts `WebsiteProfileWasBranched`, requires a profile
dispatch context with a canonical lower-case UUID aggregate id plus an existing
canonical main branch, rejects Unicode-whitespace `main` aliases and
non-ASCII/confusable branch names, offers `replayingInTransaction()` as the
dedicated multi-event replay path, and terminates writes at
`Init\Photon\Profile\Branches\ProfileBranchProjectionWriter`.

## Profile Branch Manager

`Init\Photon\Profiles\Services\WebsiteProfileManager`. The live service
orchestration surface that validates canonical profile ids plus safe non-main
branch names, rejects names already visible through either projected branches
or imported branch history, resolves the source revision on the existing
profile, dispatches `Init\Photon\Profile\Commands\CreateBranch`, and returns
the visible named branch payload for that same profile without rewriting the
canonical `main` branch owner metadata.

## Profile Branch Projection Writer

`Init\Photon\Profile\Branches\ProfileBranchProjectionWriter`. The only
sanctioned write boundary for `photon_profile_branches` during the current
transition. Demo-app projectors and foundation projectors both write through
this contract.

## Projection Boundary Contract

`tests/laravel/tests/Feature/Profile/ProfileBranchProjectionBoundaryTest.php`.
The cross-boundary regression suite that proves the guarded branch projection
ownership, mixed legacy/projected read path, and supported-driver projection
behavior.
