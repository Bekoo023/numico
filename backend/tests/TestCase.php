<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Paid APIs (OpenAI) must never be called from tests: every outgoing HTTP request
        // has to be faked explicitly with Http::fake(), otherwise the test fails.
        Http::preventStrayRequests();
        config(['services.openai.key' => 'test-only-not-a-real-key']);
    }
}
