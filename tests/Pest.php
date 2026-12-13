<?php

use Tests\TestCase;

/*
| Feature tests boot the app and use a fresh database for every test.
| Unit tests are plain PHP: no app, no database.
*/
pest()->extend(TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');
