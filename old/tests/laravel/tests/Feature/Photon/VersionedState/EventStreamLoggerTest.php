<?php

declare(strict_types=1);

use Init\Photon\VersionedState\EventStreamLogger;

it('returns empty string for an empty stream', function (): void {
    expect((new EventStreamLogger)->render([]))->toBe('');
});

it('groups events by command_id in first-seen order and nests by causation_id', function (): void {
    $logger = new EventStreamLogger;

    $rows = [
        [
            'event_id' => 'e1',
            'event_type' => 'ProfileCreated',
            'command_id' => 'cmd-A',
            'causation_id' => null,
        ],
        [
            'event_id' => 'e2',
            'event_type' => 'ProfileRenamed',
            'command_id' => 'cmd-B',
            'causation_id' => 'e1',
        ],
        [
            'event_id' => 'e3',
            'event_type' => 'AuditEntryWritten',
            'command_id' => 'cmd-B',
            'causation_id' => 'e2',
        ],
    ];

    $output = $logger->render($rows);

    expect($output)->toContain('[cmd cmd-A]')
        ->and($output)->toContain('[cmd cmd-B]')
        ->and($output)->toContain('ProfileCreated#e1')
        ->and($output)->toContain('ProfileRenamed#e2')
        ->and($output)->toContain('AuditEntryWritten#e3 (caused by e2)');

    // first-seen order: cmd-A line precedes cmd-B line
    expect(strpos($output, '[cmd cmd-A]'))->toBeLessThan(strpos($output, '[cmd cmd-B]'));
});

it('reads command_id and causation_id from a metadata json blob', function (): void {
    $logger = new EventStreamLogger;

    $rows = [
        (object) [
            'event_id' => 'e1',
            'event_type' => 'X',
            'metadata' => json_encode(['command_id' => 'cmd-A', 'causation_id' => null]),
        ],
        (object) [
            'event_id' => 'e2',
            'event_type' => 'Y',
            'metadata' => json_encode(['command_id' => 'cmd-A', 'causation_id' => 'e1']),
        ],
    ];

    $output = $logger->render($rows);

    expect($output)->toContain('[cmd cmd-A]')
        ->and($output)->toContain('Y#e2 (caused by e1)');
});

it('treats events with command_id=null as a single (no-command) bucket', function (): void {
    $logger = new EventStreamLogger;

    $rows = [
        ['event_id' => 'e1', 'event_type' => 'X', 'command_id' => null, 'causation_id' => null],
    ];

    expect($logger->render($rows))->toContain('[cmd (no-command)]');
});
