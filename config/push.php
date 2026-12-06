<?php

return [
    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID'),
        'client_email' => env('FIREBASE_CLIENT_EMAIL'),
        'private_key' => env('FIREBASE_PRIVATE_KEY'),
    ],

    'quiet_hours' => [
        'start' => '21:00',
        'end' => '07:00',
        'timezone' => 'Asia/Kolkata',
        'exempt_channels' => ['urgent', 'alerts'],
    ],

    'unmutable_categories' => [
        'urgent',
        'fees',
        'attendance',
        'alerts',
        'account',
    ],

    'channels' => [
        // Student app channels
        'urgent' => ['importance' => 'high', 'sound' => true],
        'attendance' => ['importance' => 'high', 'sound' => true],
        'fees' => ['importance' => 'high', 'sound' => true],
        'classes' => ['importance' => 'default', 'sound' => true],
        'learning' => ['importance' => 'low', 'sound' => false],
        'placements' => ['importance' => 'default', 'sound' => true],
        'announcements' => ['importance' => 'default', 'sound' => true],
        'account' => ['importance' => 'default', 'sound' => true],

        // Staff app channels
        'calls' => ['importance' => 'high', 'sound' => true],
        'approvals' => ['importance' => 'high', 'sound' => true],
        'admissions' => ['importance' => 'high', 'sound' => true],
        'faculty' => ['importance' => 'default', 'sound' => true],
        'alerts' => ['importance' => 'high', 'sound' => true],
        'updates' => ['importance' => 'low', 'sound' => false],
    ],
];
