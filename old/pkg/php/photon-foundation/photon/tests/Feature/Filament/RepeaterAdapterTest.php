<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use Init\Photon\Filament\Repeater\RepeaterAdapter;
use InvalidArgumentException;
use Tests\TestCase;

final class RepeaterAdapterTest extends TestCase
{
    public function test_value_object_repeaters_stay_dehydrated_and_do_not_bind_a_relationship(): void
    {
        $repeater = RepeaterAdapter::valueObjects('addresses');

        $this->assertTrue($repeater->isDehydrated());
        $this->assertNull($repeater->getRelationship());
        $this->assertSame('value-objects', $repeater->getExtraAttributes()['data-photon-repeater-mode'] ?? null);
    }

    public function test_separate_aggregate_repeaters_are_explicitly_non_dehydrated_and_reference_a_relation_manager(): void
    {
        $repeater = RepeaterAdapter::separateAggregates('line_items', RelationManagerFixture::class);

        $this->assertFalse($repeater->isDehydrated());
        $this->assertNull($repeater->getRelationship());
        $this->assertSame('separate-aggregates', $repeater->getExtraAttributes()['data-photon-repeater-mode'] ?? null);
        $this->assertSame(RelationManagerFixture::class, $repeater->getExtraAttributes()['data-photon-relation-manager'] ?? null);
    }

    public function test_separate_aggregate_repeaters_reject_non_event_sourced_relation_managers(): void
    {
        $this->expectException(InvalidArgumentException::class);

        RepeaterAdapter::separateAggregates('line_items', self::class);
    }
}
