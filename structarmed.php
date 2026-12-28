<?php
declare(strict_types=1);

use Boundwize\StructArmed\Architecture;

/**
 * Intended top-down DAG, not the as-built import graph.
 *
 * Known CATCH debt (tracker: docs/superpowers, local only):
 * - Facades <-> Job and Facades <-> Model mutual allows remain until
 *   sender/job/model ports are extracted; do not widen further.
 * - DatabaseChannel is remapped to the Model layer by FQCN pattern:
 *   persistence-backed delivery adapter. ChannelInterface is a Foundation
 *   contract leaf.
 * - Manifest and Panel stay unregistered by policy: plugin-manifest
 *   integration wiring and debug-bar DX hub respectively.
 */
return Architecture::define()
    ->layerPattern('Foundation', [
        '/^Crustum\\\\Notification\\\\(Exception|Message|Trait)(\\\\.*)?$/',
        '/^Crustum\\\\Notification\\\\(Notification|AnonymousNotifiable|ShouldQueueInterface|DtoNotificationInterface)$/',
        '/^Crustum\\\\Notification\\\\Channel\\\\ChannelInterface$/',
    ])
    ->layerPattern('Channel', '/^Crustum\\\\Notification\\\\Channel(\\\\.*)?$/', '/^Crustum\\\\Notification\\\\Channel\\\\DatabaseChannel$/')
    ->layerPattern('Registry', '/^Crustum\\\\Notification\\\\Registry(\\\\.*)?$/')
    ->layerPattern('Event', '/^Crustum\\\\Notification\\\\Event(\\\\.*)?$/')
    ->layerPattern('Job', '/^Crustum\\\\Notification\\\\Job(\\\\.*)?$/')
    ->layerPattern('Model', [
        '/^Crustum\\\\Notification\\\\Model(\\\\.*)?$/',
        '/^Crustum\\\\Notification\\\\Channel\\\\DatabaseChannel$/',
    ])
    ->layerPattern('View', '/^Crustum\\\\Notification\\\\View(\\\\.*)?$/')
    ->layerPattern('Extension', '/^Crustum\\\\Notification\\\\Extension(\\\\.*)?$/')
    ->layerPattern('Facades', [
        '/^Crustum\\\\Notification\\\\(NotificationManager|NotificationSender)$/',
    ])
    ->layerPattern('Plugin', [
        '/^Crustum\\\\Notification\\\\NotificationPlugin$/',
        '/^Crustum\\\\Notification\\\\Command(\\\\.*)?$/',
    ])
    ->layerPattern('TestSuite', '/^Crustum\\\\Notification\\\\TestSuite(\\\\.*)?$/')
    ->ruleset([
        'Foundation' => [],
        'Channel' => ['Foundation'],
        'Registry' => ['Channel', 'Foundation'],
        'Event' => ['Foundation'],
        'Job' => ['Facades', 'Foundation'],
        'Model' => ['Facades', 'Foundation'],
        'View' => ['Model', 'Foundation'],
        'Extension' => ['Registry', 'Foundation'],
        'Facades' => ['+Registry', 'Event', 'Job', 'Model'],
        'Plugin' => ['+Facades', 'Extension'],
        'TestSuite' => ['+Plugin'],
    ])
    // Convenience notify()/notifyNow() delegate to the manager facade.
    ->skipClassViolation('Crustum\\Notification\\AnonymousNotifiable', 'Crustum\\Notification\\NotificationManager');
