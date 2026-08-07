<?php

it('uses dedicated test postgres connection', function () {
    expect(config('database.default'))->toBe('pgsql');
    expect(config('database.connections.pgsql.host'))->toBe('postgres_test');
    expect(config('database.connections.pgsql.database'))->toBe('laravel_test_db');
});
