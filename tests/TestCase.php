<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    // ko "atgriež" Open Library - tests var ielikt savus rezultātus
    protected array $catalogDocs = [];

    protected function setUp(): void
    {
        parent::setUp();

        // testos uz īsto Open Library neiet
        Http::fake(fn($request) => str_contains($request->url(), 'openlibrary.org')
            ? Http::response(['docs' => $this->catalogDocs])
            : null);
    }
}
