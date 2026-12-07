<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

class ApiDocumentationTest extends TestCase
{
    public function test_public_api_docs_page_is_accessible_without_authentication(): void
    {
        foreach (['/api-docs', '/api/documentation'] as $url) {
            $response = $this->get($url);

            $response->assertStatus(200)
                ->assertSee('UVCHM Campus API v1')
                ->assertSee('/api-docs/json')
                ->assertSee('@scalar/api-reference');
        }
    }

    public function test_public_openapi_json_contains_v1_student_and_staff_routes(): void
    {
        $response = $this->getJson('/api-docs/json');

        $response->assertStatus(200)
            ->assertJsonPath('openapi', '3.0.3')
            ->assertJsonPath('info.title', 'UVCHM Campus API')
            ->assertJsonStructure([
                'openapi',
                'info',
                'servers',
                'tags',
                'components' => ['securitySchemes' => ['bearerAuth'], 'schemas' => ['ApiSuccess', 'ApiError']],
                'paths',
            ]);

        $spec = $response->json();

        $this->assertArrayHasKey('/api/v1/health', $spec['paths']);
        $this->assertArrayHasKey('/api/v1/catalog', $spec['paths']);
        $this->assertArrayHasKey('/api/v1/me', $spec['paths']);
        $this->assertArrayHasKey('/api/v1/staff/me', $spec['paths']);

        // Public route has no security requirement; protected routes require bearerAuth.
        $this->assertSame([], $spec['paths']['/api/v1/health']['get']['security']);
        $this->assertSame([['bearerAuth' => []]], $spec['paths']['/api/v1/me']['get']['security']);
        $this->assertSame([['bearerAuth' => []]], $spec['paths']['/api/v1/staff/me']['get']['security']);

        // FormRequest rules are reflected into requestBody schema.
        $this->assertArrayHasKey(
            'mobile',
            $spec['paths']['/api/v1/auth/student/request-otp']['post']['requestBody']['content']['application/json']['schema']['properties']
        );

        // Inline $request->validate([...]) rules are also reflected into requestBody schema.
        $this->assertArrayHasKey(
            'ids',
            $spec['paths']['/api/v1/staff/timetable/bulk-delete']['post']['requestBody']['content']['application/json']['schema']['properties']
        );
    }
}
