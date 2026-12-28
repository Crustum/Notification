# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.5.0]

### Added

- Queued notifications are transported through Cake Queue DTOs (`SendQueuedNotificationData` envelope with `NotifiableData` and `QueuedNotificationPayload` sub-DTOs) instead of PHP serialization; a queued notification must implement `DtoNotificationInterface` — DTO-shaped public promoted properties or `JsonSerializable` with `createFromArray()` — and non-DTO queued notifications are rejected loudly by the sender. Loaded relations are captured by association property and restored on the notifiable in the worker (including contained relations), composite primary keys restore the exact owner row, and the full owner identity travels in the envelope.
- Queued notifications dispatch after the surrounding transaction commits by default; `Notification::afterCommit()` opts in explicitly and `afterCommit(false)` opts out.
- Queued jobs carry a static attempt bound (`public static ?int $maxAttempts = 3`) consumed by the Cake Queue limit-attempts extension.
- Sent-marker assertions accept closure truth-tests with the signature `function (NotificationClass $notification, EntityInterface|AnonymousNotifiable $notifiable): bool`.
- The test fake gained the missing sent/not-sent assertions, array notifiable support, an expected-data third argument with expected/actual details in failure messages, index-based sent assertions, and a queue serialization round-trip simulation matching the DTO transport; notifiables are matched by full primary key, vetoed channels are filtered out, and the resolved locale is captured.
- Bulk mark-as-unread operations on `NotificationsTable`, next to the existing mark-as-read operations.
- Mail view rendering can be configured the same way as the generic CakePHP mailer.

### Changed

- **Breaking (queue payloads):** job payloads enqueued by earlier versions are no longer readable — drain the queue before deploying 1.5.0. The queue path no longer uses PHP `serialize()` at all.
- `ChannelProviderInterface` now requires the full provider contract (`provides()`, `register()`, `getDefaultConfig()`), matching the satellite channel packages; registration docs now describe the real seams (`NotificationManager::setConfig()` and discovery providers using the registry).
- Read/unread queries in the notifiable trait are built on `notifications()`, keeping ordering and owner scoping consistent across all three query types.
- Lifecycle events are dispatched as typed event objects under their unchanged event names.
- Notification reads are scoped by the host table alias, and read-state marking is delegated to `NotificationsTable` (entities never write to the database).
- Minimum `cakephp/cakephp` is now `^5.4.1` (CakePHP 5.4.0 generated broken SQL for contained relations, which broke queued-relations restore).

### Removed

- Unused plugin `AppController`, dead channel configuration, and the unused channel send parameter.

### Fixed

- One notification id is kept across all channels of a send.
- The notification locale wins over the sender locale when queueing, and the manager rebuilds its cached sender after a direct locale mutation.
- Sender locale resolution was corrected, anonymous notifiables skip the database channel, and sender event ordering was fixed.
- The manager's configured channel list now includes the default channels.
- Channel routing methods resolve for class-string and enum channel names coming from `via()`, multi-word routing names are camelized, and routing methods are called consistently across all resolvers.
- The database channel fails loudly when a notification provides no `toDatabase()`/`toArray()` data, reads `DatabaseMessage` data objects, encodes composite primary keys in full, and serializes action objects from raw payloads.
- Empty mail routing is honored as suppression; mail display names and object recipients are preserved; the mail route falls back to the entity email; mail is delivered once per send with working attachments and complete address lists.
- Notification data helpers render nested data as JSON and only instantiate notification subclasses for display.
- `NotificationException` initializes its channel property when constructed directly, and the channel registry delegates unload to the parent registry.
- Channel discovery runs per registry instance.
- Entities preserve an explicitly assigned `id` through marshalling.
- Payload `actionUrl()` accepts routing arrays.
- The bake command warns about unknown channels and skips them.
- Bulk read-state marking bumps `modified`, and the debug panel keeps sequential deliveries as separate attempts.
- Test-suite data matching is unified across assertions, unreadable captured data fails cleanly, and captured notifications are always assigned an id.

## [1.4.0]

### Added

- `NotificationSender::locale()` setter for applying a pending locale to the sender
- `NotificationSender::markFailedEventDispatched()` hook for channels that dispatch `Model.Notification.failed` themselves before throwing
- `Notification::countCrashesAsExceptions()` / `shouldCountCrashesAsExceptions()` forward-compat hint, carried through `SendQueuedNotificationJob::$countCrashesAsExceptions` queue payload (ignored by the Cake queue worker)
- `jasonmccreary/double` dev dependency; test suite converted from PHPUnit built-in mocks to `Double::for()` + `VerifiesDoubles`
- Optional `$expectedData` property map on `assertNotificationSentTo()`, `assertNotificationSentToAt()`, `assertNotificationNotSentTo()` and `assertOnDemandNotificationSent()`

### Fixed

- Manager-selected locale no longer leaks into later notifications (pending locale is consumed on resolve)
- The failed event is dispatched exactly once per channel send, even when the channel already reported failure itself

## [1.3.0]

### Added

- `NotificationSkippedEvent` (`Model.Notification.skipped`) — dispatched when a notification is skipped due to `shouldSend()` returning `false` or the sending event being stopped
- `Notification::failOnTimeout()` — queued notification jobs can be marked as failed on timeout instead of released back to the queue
- `Notification::shouldFailOnTimeout()` getter for checking the fail-on-timeout setting
- `SendQueuedNotificationJob::$failOnTimeout` property reads the setting from queue message data
- Ignis skill for CakePHP Notification plugin development workflow
- StructArmed architecture layer definition

### Changed

- `NotificationSender::sendToNotifiable()` now dispatches `Model.Notification.skipped` event when notification is not sent
- `NotificationSender::queueNotification()` passes `failOnTimeout` flag in queue job data

## [1.2.0]

### Added

- Optional `afterSending($notifiable, $channel, $response)` hook after successful channel delivery
- Optional `viaConnections()` / `viaQueues()` per-channel queue routing with fallback to notification defaults
- `NotificationManager` reuses a single `NotificationSender` instance until locale or sender class changes
- `Notification::deleteWhenMissingModels()` — queued job ACKs when the notifiable entity is missing
- `NotificationManager::channel()` accepts backed and unit enums for channel names

### Fixed

- `sendNow()` preserves state mutated inside `via()` (call `via()` / locale preference on the cloned original)
- `send()` no longer double-formats notifiables; `queueNotification()` formats its own input
- Queued notification reconstructs before loading notifiable so missing-model policy can be honored

## [1.1.0]

### Added

- `NotifiableTrait` for providing notification methods on table classes

### Changed

- **BREAKING**: Refactored `NotifiableBehavior` - notification methods moved to `NotifiableTrait`
  - Behavior now only creates the `Notifications` association
  - Table classes must use both `NotifiableTrait` and `NotifiableBehavior`
  - See updated documentation for migration guide

## [1.0.1]

### Added

- Plugin manifest integration for automated configuration installation
- `manifest()` method to `NotificationPlugin` implementing `ManifestInterface`
- Automatic installation of `config/notification.php` configuration file
- Automatic installation of database migrations
- Automatic bootstrap file configuration loading
- GitHub star repository prompt support

### Changed

- Plugin now uses manifest system for configuration setup
- Configuration files are installed via `bin/cake manifest install --plugin Crustum/Notification`

## [1.0.0]

### Added

- Multi-channel notification system supporting email, database, and extensible custom channels
- NotificationManager and NotificationSender for sending notifications via NotifiableBehavior or manager
- Database notification storage with migrations, entity, and table for displaying notifications in web interface
- Queue support with ShouldQueueInterface for async notification delivery via CakePHP Queue
- Testing utilities with NotificationTrait for comprehensive test assertions and custom channel registry
