<?php

use Illuminate\Support\Facades\DB;

it('serves the home page', function () {
    $this->get('/')->assertOk()->assertSee('Онлайн-запись');
});

it('uses an isolated PostgreSQL database in UTC', function () {
    expect(DB::selectOne('select current_database() as name')->name)->toContain('_test')
        ->and(DB::selectOne('show timezone')->TimeZone)->toBe('UTC');
});
