#!/usr/bin/env php
<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$cataloguePath = $root.'/docs/mobile-platform/08-api-catalogue.md';

if (! is_file($cataloguePath)) {
    fwrite(STDERR, "Catalogue not found: {$cataloguePath}\n");
    exit(2);
}

$cmd = 'php '.escapeshellarg($root.'/artisan').' route:list --path=api/v1 --json';
$json = shell_exec($cmd);
if (! is_string($json) || trim($json) === '') {
    fwrite(STDERR, "Failed to run artisan route:list\n");
    exit(2);
}

// Strip any PHP deprecation warnings before the JSON array.
$start = strpos($json, '[');
if ($start === false) {
    fwrite(STDERR, "Unexpected route:list output\n");
    exit(2);
}

/** @var array<int, array{method: string, uri: string, action?: string}>|null $routes */
$routes = json_decode(substr($json, $start), true);
if (! is_array($routes)) {
    fwrite(STDERR, "Failed to parse route:list JSON\n");
    exit(2);
}

$normalizeUri = static function (string $uri): string {
    $uri = ltrim(trim($uri), '/');
    $uri = preg_replace('/\{[^}]+\}/', '{*}', $uri) ?? $uri;

    return rtrim($uri, '/');
};

$registered = [];
foreach ($routes as $route) {
    $uri = $normalizeUri((string) ($route['uri'] ?? ''));
    foreach (explode('|', (string) ($route['method'] ?? '')) as $method) {
        $method = strtoupper(trim($method));
        if ($method !== '' && $method !== 'HEAD') {
            $registered[$method.' '.$uri] = true;
        }
    }
}

$webOnlyControllers = ['BackupController', 'ApiTokenController', 'InboundWebhookController'];
$lines = file($cataloguePath, FILE_IGNORE_NEW_LINES) ?: [];

$inSection8 = false;
$currentSection = '';
$total = 0;
$covered = 0;
$webOnly = 0;
$missing = [];

foreach ($lines as $line) {
    if (str_starts_with($line, '## 8.')) {
        $inSection8 = true;

        continue;
    }
    if ($inSection8 && str_starts_with($line, '## ') && ! str_starts_with($line, '## 8.')) {
        break;
    }
    if (! $inSection8) {
        continue;
    }
    if (str_starts_with($line, '### ')) {
        $currentSection = trim(substr($line, 4));

        continue;
    }

    if (! preg_match('/^\|\s*([A-Z\/]+)\s*\|\s*`(\/api\/v1\/[^`]+)`\s*\|\s*[^|]+\|\s*`([^`]+)`\s*\|/', $line, $m)) {
        continue;
    }

    $total++;
    $methods = array_map('trim', explode('/', strtoupper($m[1])));
    $uri = $normalizeUri($m[2]);
    $webAction = $m[3];

    $isWebOnly = false;
    foreach ($webOnlyControllers as $ctrl) {
        if (str_contains($webAction, $ctrl.'@')) {
            $isWebOnly = true;
            break;
        }
    }
    if ($isWebOnly) {
        $webOnly++;

        continue;
    }

    $matched = false;
    foreach ($methods as $method) {
        if (isset($registered[$method.' '.$uri])) {
            $matched = true;
            break;
        }
    }

    if ($matched) {
        $covered++;
    } else {
        $missing[] = [
            'section' => $currentSection,
            'method' => $m[1],
            'uri' => $m[2],
            'web_action' => $webAction,
        ];
    }
}

echo "Total 08 §8 endpoints: {$total}\n";
echo "Covered by /api/v1:    {$covered}\n";
echo "Web-only (§7):         {$webOnly}\n";
echo 'Missing:               '.count($missing)."\n";

if ($missing !== []) {
    echo "\nMissing endpoints:\n";
    foreach ($missing as $item) {
        echo "  [{$item['section']}] {$item['method']} {$item['uri']} ({$item['web_action']})\n";
    }
    exit(1);
}

exit(0);
