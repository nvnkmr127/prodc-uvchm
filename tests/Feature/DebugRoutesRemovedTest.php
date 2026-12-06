<?php

namespace Tests\Feature;

use Tests\TestCase;

class DebugRoutesRemovedTest extends TestCase
{
    public function test_debug_routes_return_404(): void
    {
        $this->get('/csrf-debug')->assertStatus(404);
        $this->get('/test-route-conflict')->assertStatus(404);
        $this->getJson('/api/debug-realtime')->assertStatus(404);
        $this->getJson('/api/test')->assertStatus(404);
        $this->getJson('/api/v1/test')->assertStatus(404);
        $this->getJson('/api/v1/profile')->assertStatus(404);
    }
}
