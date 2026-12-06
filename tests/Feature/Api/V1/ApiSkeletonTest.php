<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiSkeletonTest extends TestCase
{
    public function test_health_endpoint_returns_success_envelope(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => ['status', 'timestamp'],
                'error',
                'meta',
            ])
            ->assertJson([
                'success' => true,
                'data' => ['status' => 'ok'],
                'error' => null,
            ]);
    }

    public function test_validation_exception_returns_422_envelope_with_field_errors(): void
    {
        Route::middleware('api')->post('/api/v1/_test/validate', function (Request $request) {
            $request->validate(['mobile' => ['required', 'digits:10']]);
        });

        $this->postJson('/api/v1/_test/validate', [])
            ->assertStatus(422)
            ->assertJson([
                'success' => false,
                'data' => null,
                'error' => [
                    'code' => 'VALIDATION_FAILED',
                ],
                'meta' => null,
            ])
            ->assertJsonStructure([
                'error' => ['code', 'message', 'errors' => ['mobile']],
            ]);
    }

    public function test_authentication_exception_returns_401_envelope(): void
    {
        Route::middleware('api')->get('/api/v1/_test/auth', function () {
            throw new AuthenticationException;
        });

        $this->getJson('/api/v1/_test/auth')
            ->assertStatus(401)
            ->assertJson([
                'success' => false,
                'data' => null,
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                ],
                'meta' => null,
            ]);
    }

    public function test_authorization_exception_returns_403_envelope(): void
    {
        Route::middleware('api')->get('/api/v1/_test/forbidden', function () {
            throw new AuthorizationException('Not allowed.');
        });

        $this->getJson('/api/v1/_test/forbidden')
            ->assertStatus(403)
            ->assertJson([
                'success' => false,
                'data' => null,
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'Not allowed.',
                ],
                'meta' => null,
            ]);
    }

    public function test_not_found_returns_404_envelope(): void
    {
        $this->getJson('/api/v1/_test/does-not-exist')
            ->assertStatus(404)
            ->assertJson([
                'success' => false,
                'data' => null,
                'error' => [
                    'code' => 'NOT_FOUND',
                ],
                'meta' => null,
            ]);
    }

    public function test_throttle_exception_returns_429_envelope(): void
    {
        Route::middleware('api')->get('/api/v1/_test/throttle', function () {
            throw new ThrottleRequestsException('Too many attempts.');
        });

        $this->getJson('/api/v1/_test/throttle')
            ->assertStatus(429)
            ->assertJson([
                'success' => false,
                'data' => null,
                'error' => [
                    'code' => 'RATE_LIMITED',
                ],
                'meta' => null,
            ]);
    }
}
