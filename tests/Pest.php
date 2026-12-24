<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

// Child processes must see committed rows, so these tests cannot run inside a transaction.
pest()->extend(TestCase::class)->use(DatabaseTruncation::class)
    ->afterEach(fn () => $this->truncateDatabaseTables())
    ->in('Concurrency');
