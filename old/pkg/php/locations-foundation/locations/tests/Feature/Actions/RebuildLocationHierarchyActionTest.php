<?php

use Init\Locations\Actions\RebuildLocationHierarchyAction;

it('resolves RebuildLocationHierarchyAction from the container', function () {
    expect(app(RebuildLocationHierarchyAction::class))->toBeInstanceOf(RebuildLocationHierarchyAction::class);
});

it('covers RebuildLocationHierarchyAction behavior')->todo();
