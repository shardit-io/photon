@php
    /** @var \Init\Parties\Models\Party|null $party */
    /** @var \Illuminate\Support\Collection<int, \Init\Parties\Membership\Models\PartyUserMembership> $memberships */

    $isReady = filled($party?->getKey());
    $totalCount = $memberships->count();
    $activeCount = $memberships
        ->filter(
            fn($membership) => $membership->status === \Init\Parties\Membership\Enums\PartyUserMembershipStatus::ACTIVE,
        )
        ->count();
    $statusLabel = $totalCount ? (string) $activeCount : 'Не настроена';
    $actionLabel = $totalCount ? sprintf('Активных: %s из %s', $activeCount, $totalCount) : 'Настроить доступы';
@endphp

@include('parties::filament.components.extension-plate', [
    'title' => 'Пользователи',
    'statusLabel' => $statusLabel,
    'actionLabel' => $actionLabel,
    'url' => $url,
    'isReady' => $isReady,
])
