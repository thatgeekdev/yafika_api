<?php

use Illuminate\Support\Facades\DB;

it('runs the PostgreSQL session in UTC, whatever the server timezone', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Só aplicável ao PostgreSQL.');
    }

    expect(DB::selectOne('show timezone')->TimeZone)->toBe('UTC');
});

it('stores and reads back the same instant in a timestamptz column', function () {
    $instant = now()->addMinutes(10)->startOfSecond();

    DB::statement('create temporary table tz_probe (at timestamptz not null)');
    DB::table('tz_probe')->insert(['at' => $instant]);

    $read = Illuminate\Support\Carbon::parse(DB::table('tz_probe')->value('at'));

    expect($read->getTimestamp())->toBe($instant->getTimestamp());
});
