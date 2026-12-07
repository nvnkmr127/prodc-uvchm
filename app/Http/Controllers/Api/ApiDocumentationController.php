<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Route as IlluminateRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

class ApiDocumentationController extends Controller
{
    public function json(): JsonResponse
    {
        $paths = [];
        $tags = [];

        /** @var IlluminateRoute $route */
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/v1')) {
                continue;
            }

            $openApiPath = '/'.preg_replace('/\{(\w+)\?\}/', '{$1}', $uri);
            $methods = array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']));

            foreach ($methods as $httpMethod) {
                $methodLower = strtolower($httpMethod);
                $operation = $this->buildOperation($route, $methodLower, $openApiPath);

                foreach ($operation['tags'] as $tag) {
                    $tags[$tag] = true;
                }

                $paths[$openApiPath][$methodLower] = $operation;
            }
        }

        ksort($paths);
        $tagNames = array_keys($tags);
        sort($tagNames);

        return response()->json([
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'UVCHM Campus API',
                'version' => '1.0.0',
                'description' => implode("\n\n", [
                    'Public API reference for the UVCHM College ERP, Student/Parent/Learner Portal (`/api/v1/*`), and Staff Mobile API (`/api/v1/staff/*`).',
                    '**Response Envelope:** Every endpoint returns `{ "success": boolean, "data": mixed, "error": { "code": string, "message": string, "errors"?: object } | null, "meta": object | null }`.',
                    '**Authentication:** Protected endpoints require a Sanctum Bearer token (`Authorization: Bearer <token>`) with the appropriate ability (`student` or `staff`) and Spatie role/permission.',
                ]),
            ],
            'servers' => [
                ['url' => url('/'), 'description' => 'Current Server'],
                ['url' => 'https://uvchm.digicloudify.com', 'description' => 'Production Server'],
            ],
            'tags' => array_map(fn (string $name) => ['name' => $name], $tagNames),
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'Sanctum Token',
                        'description' => 'Paste your Sanctum token (without the "Bearer " prefix).',
                    ],
                ],
                'schemas' => [
                    'ApiSuccess' => [
                        'type' => 'object',
                        'properties' => [
                            'success' => ['type' => 'boolean', 'example' => true],
                            'data' => ['nullable' => true],
                            'error' => ['nullable' => true, 'example' => null],
                            'meta' => ['type' => 'object', 'nullable' => true],
                        ],
                    ],
                    'ApiError' => [
                        'type' => 'object',
                        'properties' => [
                            'success' => ['type' => 'boolean', 'example' => false],
                            'data' => ['nullable' => true, 'example' => null],
                            'error' => [
                                'type' => 'object',
                                'properties' => [
                                    'code' => ['type' => 'string', 'example' => 'VALIDATION_FAILED'],
                                    'message' => ['type' => 'string', 'example' => 'The given data was invalid.'],
                                    'errors' => ['type' => 'object', 'nullable' => true],
                                ],
                            ],
                            'meta' => ['nullable' => true, 'example' => null],
                        ],
                    ],
                ],
            ],
            'paths' => $paths,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildOperation(IlluminateRoute $route, string $method, string $openApiPath): array
    {
        $middlewares = $route->gatherMiddleware();
        $requiresAuth = in_array('auth:sanctum', $middlewares, true);
        $tag = $this->resolveTag($route->uri());
        $reflection = $this->reflectAction($route->getActionName());

        $descriptionParts = [];
        if ($reflection['doc'] !== '') {
            $descriptionParts[] = $reflection['doc'];
        }

        $authNotes = $this->formatMiddlewareNotes($middlewares);
        if ($authNotes !== []) {
            $descriptionParts[] = implode(' | ', $authNotes);
        }

        $parameters = $this->extractPathParameters($route->uri());
        $rules = $this->extractFormRequestRules($reflection['method']);
        $isWrite = in_array($method, ['post', 'put', 'patch'], true);

        if (! $isWrite && $rules !== []) {
            foreach ($rules as $field => $fieldRules) {
                $schema = $this->rulesToSchema($fieldRules);
                $parameters[] = [
                    'name' => $field,
                    'in' => 'query',
                    'required' => $this->isRequired($fieldRules),
                    'schema' => $schema,
                ];
            }
        }

        $operation = [
            'tags' => [$tag],
            'summary' => $reflection['summary'] ?: $this->humanizeSummary($method, $route->uri(), $route->getName()),
            'operationId' => $this->makeOperationId($method, $route->getName(), $route->uri()),
            'security' => $requiresAuth ? [['bearerAuth' => []]] : [],
            'responses' => $this->buildResponses($requiresAuth, $isWrite),
        ];

        if ($descriptionParts !== []) {
            $operation['description'] = implode("\n\n", $descriptionParts);
        }

        if ($parameters !== []) {
            $operation['parameters'] = $parameters;
        }

        if ($isWrite && $rules !== []) {
            $operation['requestBody'] = $this->buildRequestBody($rules);
        }

        return $operation;
    }

    private function resolveTag(string $uri): string
    {
        $trimmed = Str::after($uri, 'api/v1/');

        if ($trimmed === 'health' || $trimmed === 'app-config' || str_starts_with($trimmed, 'catalog') || str_starts_with($trimmed, 'webhooks')) {
            return 'Public & Webhooks';
        }

        if (str_starts_with($trimmed, 'auth/') || str_starts_with($trimmed, 'staff/auth/')) {
            return 'Authentication';
        }

        if (str_starts_with($trimmed, 'staff/')) {
            $segment = Str::before(Str::after($trimmed, 'staff/'), '/');
            $group = match ($segment) {
                'me', 'calendar', 'lookups', 'global-search', 'search', 'server-time', 'dashboard', 'college-admin', 'faculty', 'devices', 'notifications', 'notification-preferences' => 'Core & Dashboard',
                'admissions', 'enquiries', 'visitors', 'follow-ups', 'referral-reports' => 'Admissions & Enquiries',
                'students', 'my-mentees', 'mentor-allocations' => 'Students & Mentoring',
                'fees', 'fee-structures', 'component-payments', 'payment-reminders', 'payments' => 'Fees & Payments',
                'attendance', 'attendance-settings', 'leave', 'leaves' => 'Attendance & Leave',
                'academics', 'timetable', 'time-slots', 'labs', 'syllabus', 'marks', 'daily-updates', 'announcements' => 'Academics & Timetable',
                'hr', 'payroll', 'salary', 'staff' => 'HR & Payroll',
                'finance', 'assets', 'expenses' => 'Finance & Assets',
                'documents', 'certificates', 'templates', 'approvals' => 'Documents & Approvals',
                'placement', 'placements', 'ojt', 'practice', 'learning', 'learners' => 'Placement & Learning',
                'reports', 'analytics' => 'Reports & Analytics',
                'users', 'roles', 'permissions', 'webhooks', 'settings', 'system', 'audit-logs', 'calls' => 'System & Calls',
                default => Str::headline($segment),
            };

            return 'Staff - '.$group;
        }

        return 'Student Portal';
    }

    /**
     * @return array{method: ?ReflectionMethod, summary: string, doc: string}
     */
    private function reflectAction(string $action): array
    {
        if (! str_contains($action, '@')) {
            return ['method' => null, 'summary' => '', 'doc' => ''];
        }

        [$class, $method] = explode('@', $action, 2);
        if (! class_exists($class) || ! method_exists($class, $method)) {
            return ['method' => null, 'summary' => '', 'doc' => ''];
        }

        $ref = new ReflectionMethod($class, $method);
        $docComment = $ref->getDocComment() ?: '';
        $summary = '';
        $doc = '';

        if ($docComment !== '') {
            $lines = array_values(array_filter(array_map(function (string $line) {
                $clean = trim(preg_replace('/^\s*\/?\*+\/?\s?/', '', $line) ?? '');

                return str_starts_with($clean, '@') ? '' : $clean;
            }, explode("\n", $docComment)), fn (string $line) => $line !== ''));

            if ($lines !== []) {
                $summary = $lines[0];
                if (count($lines) > 1) {
                    $doc = implode("\n", array_slice($lines, 1));
                }
            }
        }

        return ['method' => $ref, 'summary' => $summary, 'doc' => $doc];
    }

    /**
     * @param  array<int, string>  $middlewares
     * @return array<int, string>
     */
    private function formatMiddlewareNotes(array $middlewares): array
    {
        $notes = [];
        foreach ($middlewares as $mw) {
            if (str_starts_with($mw, 'abilities:')) {
                $notes[] = 'Ability: `'.Str::after($mw, 'abilities:').'`';
            } elseif (str_starts_with($mw, 'role:')) {
                $notes[] = 'Role: `'.Str::after($mw, 'role:').'`';
            } elseif (str_starts_with($mw, 'permission:')) {
                $notes[] = 'Permission: `'.Str::after($mw, 'permission:').'`';
            } elseif (str_starts_with($mw, 'role_or_permission:')) {
                $notes[] = 'Role/Permission: `'.Str::after($mw, 'role_or_permission:').'`';
            } elseif (str_starts_with($mw, 'throttle:')) {
                $notes[] = 'Throttle: `'.Str::after($mw, 'throttle:').'`';
            }
        }

        return $notes;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function extractPathParameters(string $uri): array
    {
        preg_match_all('/\{(\w+)(\??)\}/', $uri, $matches, PREG_SET_ORDER);
        $params = [];

        foreach ($matches as $match) {
            $params[] = [
                'name' => $match[1],
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'string'],
            ];
        }

        return $params;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractFormRequestRules(?ReflectionMethod $method): array
    {
        if ($method === null) {
            return [];
        }

        foreach ($method->getParameters() as $param) {
            $type = $param->getType();
            if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            $className = $type->getName();
            if (! is_subclass_of($className, FormRequest::class)) {
                continue;
            }

            try {
                $instance = new $className;
                if (method_exists($instance, 'rules')) {
                    /** @var array<string, mixed> */
                    return $instance->rules();
                }
            } catch (Throwable) {
                return [];
            }
        }

        return $this->extractInlineValidationRules($method);
    }

    /**
     * Best-effort extraction of literal `$request->validate([...])` rules without executing controller code.
     *
     * @return array<string, mixed>
     */
    private function extractInlineValidationRules(ReflectionMethod $method): array
    {
        $file = $method->getFileName();
        $start = $method->getStartLine();
        $end = $method->getEndLine();

        if (! $file || ! $start || ! $end || ! is_readable($file)) {
            return [];
        }

        $lines = file($file);
        if ($lines === false) {
            return [];
        }

        $source = implode('', array_slice($lines, $start - 1, $end - $start + 1));
        if (! str_contains($source, '->validate(')) {
            return [];
        }

        $tokens = token_get_all("<?php\n".$source);
        $count = count($tokens);
        $rules = [];

        for ($i = 0; $i < $count - 3; $i++) {
            $isArrow = is_array($tokens[$i]) && $tokens[$i][0] === T_OBJECT_OPERATOR;
            $isValidate = is_array($tokens[$i + 1]) && $tokens[$i + 1][0] === T_STRING && $tokens[$i + 1][1] === 'validate';
            if (! $isArrow || ! $isValidate) {
                continue;
            }

            // Advance to '(' then '['
            $j = $i + 2;
            while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                $j++;
            }
            if (($tokens[$j] ?? null) !== '(') {
                continue;
            }
            $j++;
            while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                $j++;
            }
            if (($tokens[$j] ?? null) !== '[') {
                continue;
            }

            // Parse top-level 'field' => string | [string, ...] inside this '[' ... ']'
            $depth = 1;
            $j++;
            $currentKey = null;
            $expectingValue = false;
            $valueStrings = [];
            $inValueArray = false;

            for (; $j < $count && $depth > 0; $j++) {
                $tok = $tokens[$j];
                if ($tok === '[' || $tok === '(') {
                    if ($depth === 1 && $expectingValue && $tok === '[') {
                        $inValueArray = true;
                    }
                    $depth++;

                    continue;
                }
                if ($tok === ']' || $tok === ')') {
                    $depth--;
                    if ($depth === 1 && $inValueArray) {
                        $inValueArray = false;
                    }
                    if ($depth === 0 && $currentKey !== null) {
                        $rules[$currentKey] = $valueStrings;
                    }

                    continue;
                }

                if ($depth === 1 && $tok === ',') {
                    if ($currentKey !== null) {
                        $rules[$currentKey] = $valueStrings;
                    }
                    $currentKey = null;
                    $expectingValue = false;
                    $valueStrings = [];

                    continue;
                }

                if ($depth === 1 && is_array($tok) && $tok[0] === T_DOUBLE_ARROW) {
                    $expectingValue = true;

                    continue;
                }

                if (is_array($tok) && $tok[0] === T_CONSTANT_ENCAPSED_STRING) {
                    $str = substr($tok[1], 1, -1);
                    if ($depth === 1 && ! $expectingValue && $currentKey === null) {
                        $currentKey = $str;
                    } elseif ($expectingValue && ($depth === 1 || ($depth === 2 && $inValueArray))) {
                        $valueStrings[] = $str;
                    }
                }
            }

            if ($rules !== []) {
                return $rules;
            }
        }

        return $rules;
    }

    /**
     * Best-effort extraction of literal `$request->validate([...])` rules without executing controller code.
     *
     * @return array<string, mixed>
     */
    private function extractInlineValidationRules(ReflectionMethod $method): array
    {
        $file = $method->getFileName();
        $start = $method->getStartLine();
        $end = $method->getEndLine();

        if (! $file || ! $start || ! $end || ! is_readable($file)) {
            return [];
        }

        $lines = file($file);
        if ($lines === false) {
            return [];
        }

        $source = implode('', array_slice($lines, $start - 1, $end - $start + 1));
        if (! str_contains($source, '->validate(')) {
            return [];
        }

        $tokens = token_get_all("<?php\n".$source);
        $count = count($tokens);
        $rules = [];

        for ($i = 0; $i < $count - 3; $i++) {
            $isArrow = is_array($tokens[$i]) && $tokens[$i][0] === T_OBJECT_OPERATOR;
            $isValidate = is_array($tokens[$i + 1]) && $tokens[$i + 1][0] === T_STRING && $tokens[$i + 1][1] === 'validate';
            if (! $isArrow || ! $isValidate) {
                continue;
            }

            // Advance to '(' then '['
            $j = $i + 2;
            while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                $j++;
            }
            if (($tokens[$j] ?? null) !== '(') {
                continue;
            }
            $j++;
            while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                $j++;
            }
            if (($tokens[$j] ?? null) !== '[') {
                continue;
            }

            // Parse top-level 'field' => string | [string, ...] inside this '[' ... ']'
            $depth = 1;
            $j++;
            $currentKey = null;
            $expectingValue = false;
            $valueStrings = [];
            $inValueArray = false;

            for (; $j < $count && $depth > 0; $j++) {
                $tok = $tokens[$j];
                if ($tok === '[' || $tok === '(') {
                    if ($depth === 1 && $expectingValue && $tok === '[') {
                        $inValueArray = true;
                    }
                    $depth++;
                    continue;
                }
                if ($tok === ']' || $tok === ')') {
                    $depth--;
                    if ($depth === 1 && $inValueArray) {
                        $inValueArray = false;
                    }
                    if ($depth === 0 && $currentKey !== null) {
                        $rules[$currentKey] = $valueStrings;
                    }
                    continue;
                }

                if ($depth === 1 && $tok === ',') {
                    if ($currentKey !== null) {
                        $rules[$currentKey] = $valueStrings;
                    }
                    $currentKey = null;
                    $expectingValue = false;
                    $valueStrings = [];
                    continue;
                }

                if ($depth === 1 && is_array($tok) && $tok[0] === T_DOUBLE_ARROW) {
                    $expectingValue = true;
                    continue;
                }

                if (is_array($tok) && $tok[0] === T_CONSTANT_ENCAPSED_STRING) {
                    $str = substr($tok[1], 1, -1);
                    if ($depth === 1 && ! $expectingValue && $currentKey === null) {
                        $currentKey = $str;
                    } elseif ($expectingValue && ($depth === 1 || ($depth === 2 && $inValueArray))) {
                        $valueStrings[] = $str;
                    }
                }
            }

            if ($rules !== []) {
                return $rules;
            }
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function buildRequestBody(array $rules): array
    {
        $properties = [];
        $required = [];
        $hasFile = false;

        foreach ($rules as $field => $fieldRules) {
            if (str_contains($field, '*')) {
                continue;
            }

            $schema = $this->rulesToSchema($fieldRules);
            if (($schema['format'] ?? null) === 'binary') {
                $hasFile = true;
            }

            $properties[$field] = $schema;
            if ($this->isRequired($fieldRules)) {
                $required[] = $field;
            }
        }

        $schemaObj = [
            'type' => 'object',
            'properties' => $properties ?: (object) [],
        ];

        if ($required !== []) {
            $schemaObj['required'] = $required;
        }

        $contentType = $hasFile ? 'multipart/form-data' : 'application/json';

        return [
            'required' => $required !== [],
            'content' => [
                $contentType => [
                    'schema' => $schemaObj,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rulesToSchema(mixed $rules): array
    {
        $list = $this->normalizeRules($rules);
        $schema = ['type' => 'string'];

        foreach ($list as $rule) {
            if (! is_string($rule)) {
                continue;
            }

            $lower = strtolower($rule);
            if ($lower === 'integer' || $lower === 'int') {
                $schema['type'] = 'integer';
            } elseif ($lower === 'numeric' || $lower === 'decimal') {
                $schema['type'] = 'number';
            } elseif ($lower === 'boolean' || $lower === 'bool') {
                $schema['type'] = 'boolean';
            } elseif ($lower === 'array') {
                $schema['type'] = 'array';
                $schema['items'] = ['type' => 'string'];
            } elseif ($lower === 'email') {
                $schema['format'] = 'email';
            } elseif ($lower === 'date' || str_starts_with($lower, 'date_format:')) {
                $schema['format'] = 'date';
            } elseif ($lower === 'file' || $lower === 'image' || str_starts_with($lower, 'mimes:')) {
                $schema['type'] = 'string';
                $schema['format'] = 'binary';
            } elseif (str_starts_with($lower, 'in:')) {
                $schema['enum'] = explode(',', substr($rule, 3));
            } elseif ($lower === 'nullable') {
                $schema['nullable'] = true;
            }
        }

        return $schema;
    }

    private function isRequired(mixed $rules): bool
    {
        foreach ($this->normalizeRules($rules) as $rule) {
            if (is_string($rule) && strtolower($rule) === 'required') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, mixed>
     */
    private function normalizeRules(mixed $rules): array
    {
        if (is_string($rules)) {
            return explode('|', $rules);
        }

        return is_array($rules) ? $rules : [];
    }

    private function humanizeSummary(string $method, string $uri, ?string $name): string
    {
        if ($name) {
            $clean = Str::after($name, 'api.v1.');
            $clean = str_replace(['staff.', '.', '-', '_'], ['', ' ', ' ', ' '], $clean);

            return Str::ucfirst(trim($clean));
        }

        return strtoupper($method).' /'.$uri;
    }

    private function makeOperationId(string $method, ?string $name, string $uri): string
    {
        $base = $name ?: preg_replace('/[^a-zA-Z0-9]+/', '_', $uri);

        return $method.'_'.trim((string) $base, '_');
    }

    /**
     * @return array<int|string, mixed>
     */
    private function buildResponses(bool $requiresAuth, bool $isWrite): array
    {
        $responses = [
            '200' => [
                'description' => 'Successful response',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/ApiSuccess'],
                    ],
                ],
            ],
        ];

        if ($requiresAuth) {
            $responses['401'] = [
                'description' => 'Unauthenticated',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/ApiError'],
                    ],
                ],
            ];
            $responses['403'] = [
                'description' => 'Forbidden (missing ability, role, or permission)',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/ApiError'],
                    ],
                ],
            ];
        }

        if ($isWrite) {
            $responses['422'] = [
                'description' => 'Validation failed',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/ApiError'],
                    ],
                ],
            ];
        }

        return $responses;
    }
}
