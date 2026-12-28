<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Job;

use Cake\Queue\Job\Message;
use Cake\TestSuite\TestCase;
use Crustum\Notification\Channel\DatabaseChannel;
use Crustum\Notification\Job\Dto\NotifiableData;
use Crustum\Notification\Job\Dto\QueuedNotificationPayload;
use Crustum\Notification\Job\Dto\SendQueuedNotificationData;
use Crustum\Notification\Job\SendQueuedNotificationJob;
use Crustum\Notification\NotificationManager;
use Crustum\Notification\Test\TestCase\Channel\CompositeOwnerTable;
use Crustum\Notification\Test\TestCase\TestFailOnTimeoutNotification;
use DateTime;
use Interop\Queue\Processor;
use InvalidArgumentException;
use JMac\Testing\Double;
use JMac\Testing\Integrations\PHPUnit\VerifiesDoubles;
use Override;
use TestApp\Model\Entity\User;

/**
 * SendQueuedNotificationJob Test Case
 *
 * Tests the queued notification job execution
 */
class SendQueuedNotificationJobTest extends TestCase
{
    use VerifiesDoubles;

    /**
     * Test subject
     *
     * @var \Crustum\Notification\Job\SendQueuedNotificationJob
     */
    protected SendQueuedNotificationJob $job;

    /**
     * Fixtures
     *
     * @var array<string>
     */
    #[Override]
    protected array $fixtures = [
        'plugin.Crustum/Notification.Users',
        'plugin.Crustum/Notification.Posts',
        'plugin.Crustum/Notification.Notifications',
    ];

    /**
     * setUp method
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->job = new SendQueuedNotificationJob();

        NotificationManager::resetSender();
        NotificationManager::drop('database');
        NotificationManager::setConfig('database', [
            'className' => DatabaseChannel::class,
        ]);
    }

    /**
     * tearDown method
     *
     * @return void
     */
    protected function tearDown(): void
    {
        NotificationManager::drop('database');
        $this->getTableLocator()->clear();

        parent::tearDown();
    }

    /**
     * The job declares a bounded attempt count for the Cake Queue
     * limit-attempts extension.
     *
     * @return void
     */
    public function testJobDeclaresAttemptBound(): void
    {
        $this->assertSame(3, SendQueuedNotificationJob::$maxAttempts);
    }

    /**
     * Test execute method with valid DTO data
     *
     * @return void
     */
    public function testExecuteWithValidData(): void
    {
        $message = $this->createDtoMessage($this->makeDto());

        $result = $this->job->execute($message);

        $this->assertEquals(Processor::ACK, $result);

        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $count = $notificationsTable->find()
            ->where([
                'model' => 'Users',
                'foreign_key' => '1',
            ])
            ->count();

        $this->assertGreaterThan(0, $count);
    }

    /**
     * Test execute rejects a payload that is not a valid DTO envelope
     *
     * @return void
     */
    public function testExecuteWithInvalidDtoPayloadRejects(): void
    {
        $message = $this->createInvalidDtoMessage();

        $result = $this->job->execute($message);

        $this->assertEquals(Processor::REJECT, $result);
    }

    /**
     * Notifiable identities validate their shape in the DTO constructor
     *
     * @return void
     */
    public function testNotifiableDataValidation(): void
    {
        $thrown = [];
        try {
            new NotifiableData(kind: NotifiableData::KIND_ENTITY, foreignKey: ['1']);
        } catch (InvalidArgumentException) {
            $thrown[] = 'missing-model';
        }
        try {
            new NotifiableData(kind: NotifiableData::KIND_ENTITY, model: 'Users');
        } catch (InvalidArgumentException) {
            $thrown[] = 'missing-key';
        }
        try {
            new NotifiableData(kind: NotifiableData::KIND_ENTITY, model: 'Users', foreignKey: ['']);
        } catch (InvalidArgumentException) {
            $thrown[] = 'empty-component';
        }
        try {
            new NotifiableData(kind: 'unknown-kind');
        } catch (InvalidArgumentException) {
            $thrown[] = 'unknown-kind';
        }

        $this->assertEquals(['missing-model', 'missing-key', 'empty-component', 'unknown-kind'], $thrown);

        $zeroKey = new NotifiableData(
            kind: NotifiableData::KIND_ENTITY,
            model: 'Users',
            foreignKey: ['0'],
        );
        $this->assertSame(['0'], $zeroKey->foreignKey);
    }

    /**
     * Test execute method with non-existent notifiable
     *
     * @return void
     */
    public function testExecuteWithNonExistentNotifiable(): void
    {
        $message = $this->createDtoMessage($this->makeDto(foreignKey: ['non-existent-uuid']));

        $result = $this->job->execute($message);

        $this->assertEquals(Processor::REQUEUE, $result);
    }

    /**
     * Test execute ACKs when notifiable is missing and deleteWhenMissingModels is enabled
     *
     * @return void
     */
    public function testExecuteAcksWhenMissingNotifiableAndDeleteWhenMissingModels(): void
    {
        $message = $this->createDtoMessage($this->makeDto(
            foreignKey: ['999999'],
            deleteWhenMissingModels: true,
        ));

        $result = $this->job->execute($message);

        $this->assertEquals(Processor::ACK, $result);
    }

    /**
     * Anonymous DTO identities restore without touching storage
     *
     * @return void
     */
    public function testExecuteAnonymousDtoAcksWithoutStoring(): void
    {
        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $before = $notificationsTable->find()->count();

        $dto = new SendQueuedNotificationData(
            notifiable: new NotifiableData(
                kind: NotifiableData::KIND_ANONYMOUS,
                anonymousRoutes: ['mail' => 'ops@example.com'],
            ),
            notification: new QueuedNotificationPayload(
                class: TestJobNotification::class,
                data: ['title' => 'Test Title'],
            ),
            channels: ['database'],
        );
        $message = $this->createDtoMessage($dto);

        $result = $this->job->execute($message);

        $this->assertEquals(Processor::ACK, $result);
        $this->assertSame($before, $notificationsTable->find()->count());
    }

    /**
     * Test serialization preserves notification properties
     *
     * @return void
     */
    public function testSerializationPreservesProperties(): void
    {
        $original = new TestJobNotification('Test Title');
        $serialized = serialize($original);

        $restored = unserialize($serialized);

        $this->assertInstanceOf(TestJobNotification::class, $restored);
        $this->assertEquals('Test Title', $restored->getTitle());
    }

    /**
     * Test complex notification serialization
     *
     * @return void
     */
    public function testComplexNotificationSerialization(): void
    {
        $original = new TestComplexJobNotification(
            'Title',
            ['tag1', 'tag2'],
            new DateTime('2025-10-14 12:00:00'),
        );

        $serialized = serialize($original);
        $restored = unserialize($serialized);

        $this->assertInstanceOf(TestComplexJobNotification::class, $restored);
        $this->assertEquals('Title', $restored->getTitle());
        $this->assertEquals(['tag1', 'tag2'], $restored->getTags());
        $this->assertInstanceOf(DateTime::class, $restored->getCreatedAt());
        $this->assertEquals('2025-10-14 12:00:00', $restored->getCreatedAt()->format('Y-m-d H:i:s'));
    }

    /**
     * Test execute reads failOnTimeout from DTO
     *
     * @return void
     */
    public function testExecuteReadsFailOnTimeoutFromMessage(): void
    {
        $message = $this->createDtoMessage($this->makeDto(failOnTimeout: true));

        $this->job->execute($message);

        $this->assertTrue($this->job->failOnTimeout);
    }

    /**
     * Test execute defaults failOnTimeout to false
     *
     * @return void
     */
    public function testExecuteDefaultsFailOnTimeoutToFalse(): void
    {
        $message = $this->createDtoMessage($this->makeDto());

        $this->job->execute($message);

        $this->assertFalse($this->job->failOnTimeout);
    }

    /**
     * Test notification with failOnTimeout set
     *
     * @return void
     */
    public function testNotificationWithFailOnTimeoutSet(): void
    {
        $notification = new TestFailOnTimeoutNotification();

        $this->assertTrue($notification->shouldFailOnTimeout());
    }

    /**
     * Test execute reads countCrashesAsExceptions from DTO
     *
     * @return void
     */
    public function testExecuteReadsCountCrashesAsExceptionsFromMessage(): void
    {
        $message = $this->createDtoMessage($this->makeDto(countCrashesAsExceptions: true));

        $this->job->execute($message);

        $this->assertTrue($this->job->countCrashesAsExceptions);
    }

    /**
     * Test execute defaults countCrashesAsExceptions to false
     *
     * @return void
     */
    public function testExecuteDefaultsCountCrashesAsExceptionsToFalse(): void
    {
        $message = $this->createDtoMessage($this->makeDto());

        $this->job->execute($message);

        $this->assertFalse($this->job->countCrashesAsExceptions);
    }

    /**
     * Loaded relations are restored on the notifiable in the worker.
     *
     * @return void
     */
    public function testExecuteRestoresContainedRelations(): void
    {
        $message = $this->createDtoMessage($this->makeDto(
            notificationData: ['title' => 'With posts'],
            notificationClass: TestContainedPostsNotification::class,
            relations: ['Posts'],
        ));

        $result = $this->job->execute($message);

        $this->assertEquals(Processor::ACK, $result);

        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $row = $notificationsTable->find()
            ->where(['type' => TestContainedPostsNotification::class])
            ->firstOrFail();
        $this->assertSame(2, $row->get('data')['posts_count'] ?? null);
    }

    /**
     * Composite primary keys restore the exact owner row.
     *
     * @return void
     */
    public function testExecuteRestoresCompositeNotifiable(): void
    {
        $locator = $this->getTableLocator();
        $locator->remove('CompositeOwners');
        $locator->setConfig('CompositeOwners', [
            'className' => CompositeOwnerTable::class,
        ]);

        try {
            $owners = $locator->get('CompositeOwners');
            $saved = $owners->save($owners->newEntity([
                'tenant_id' => 7,
                'id' => 9,
                'name' => 'Acme',
            ]));
            $this->assertNotFalse($saved);

            $dto = new SendQueuedNotificationData(
                notifiable: new NotifiableData(
                    kind: NotifiableData::KIND_ENTITY,
                    model: 'CompositeOwners',
                    foreignKey: [7, 9],
                ),
                notification: new QueuedNotificationPayload(
                    class: TestJobNotification::class,
                    data: ['title' => 'Composite'],
                ),
                channels: ['database'],
            );

            $result = $this->job->execute($this->createDtoMessage($dto));

            $this->assertEquals(Processor::ACK, $result);

            $notificationsTable = $locator->get('Crustum/Notification.Notifications');
            $count = $notificationsTable->find()->where(['foreign_key' => '["7","9"]'])->count();
            $this->assertSame(1, $count);
        } finally {
            $locator->remove('CompositeOwners');
        }
    }

    /**
     * Custom DTO notifications refetch contained entities by id.
     *
     * @return void
     */
    public function testExecuteCustomDtoRefetchesContainedEntity(): void
    {
        $message = $this->createDtoMessage($this->makeDto(
            notificationData: ['userId' => 1],
            notificationClass: TestDtoUserNotification::class,
        ));

        $result = $this->job->execute($message);

        $this->assertEquals(Processor::ACK, $result);

        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $row = $notificationsTable->find()
            ->where(['type' => TestDtoUserNotification::class])
            ->firstOrFail();
        $this->assertSame(1, $row->get('data')['contained_id'] ?? null);
        $this->assertSame('john', $row->get('data')['contained_name'] ?? null);
    }

    /**
     * Missing contained entities ACK with the delete flag and REQUEUE without.
     *
     * @return void
     */
    public function testExecuteCustomDtoMissingContainedEntityHandling(): void
    {
        $dto = $this->makeDto(
            notificationData: ['userId' => 999999],
            notificationClass: TestDtoUserNotification::class,
        );
        $result = $this->job->execute($this->createDtoMessage($dto));
        $this->assertEquals(Processor::REQUEUE, $result);

        $dto = $this->makeDto(
            notificationData: ['userId' => 999999],
            deleteWhenMissingModels: true,
            notificationClass: TestDtoUserNotification::class,
        );
        $result = $this->job->execute($this->createDtoMessage($dto));
        $this->assertEquals(Processor::ACK, $result);

        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $count = $notificationsTable->find()->where(['type' => TestDtoUserNotification::class])->count();
        $this->assertSame(0, $count);
    }

    /**
     * Nested DTO properties hydrate through the mapper.
     *
     * @return void
     */
    public function testExecuteNestedDtoNotification(): void
    {
        $message = $this->createDtoMessage($this->makeDto(
            notificationData: [
                'title' => 'Nested',
                'address' => ['city' => 'Paris', 'zip' => '75001'],
            ],
            notificationClass: TestNestedDtoNotification::class,
        ));

        $result = $this->job->execute($message);

        $this->assertEquals(Processor::ACK, $result);

        $notificationsTable = $this->getTableLocator()->get('Crustum/Notification.Notifications');
        $row = $notificationsTable->find()
            ->where(['type' => TestNestedDtoNotification::class])
            ->firstOrFail();
        $this->assertSame('Paris', $row->get('data')['city'] ?? null);
        $this->assertSame('75001', $row->get('data')['zip'] ?? null);
    }

    /**
     * Build the envelope DTO used by job tests.
     *
     * @param array<int, bool|float|int|string> $foreignKey Notifiable primary key values
     * @param array<string, mixed> $notificationData Notification DTO data
     * @param bool $deleteWhenMissingModels Whether missing models drop the job
     * @param bool $failOnTimeout Whether the job should fail on timeout
     * @param bool $countCrashesAsExceptions Whether crashes count as exceptions
     * @param string $notificationClass Notification class name
     * @param array<int, string> $relations Loaded relation names for the notifiable
     * @return \Crustum\Notification\Job\Dto\SendQueuedNotificationData
     */
    protected function makeDto(
        array $foreignKey = ['1'],
        array $notificationData = ['title' => 'Test Title'],
        bool $deleteWhenMissingModels = false,
        bool $failOnTimeout = false,
        bool $countCrashesAsExceptions = false,
        string $notificationClass = TestJobNotification::class,
        array $relations = [],
    ): SendQueuedNotificationData {
        return new SendQueuedNotificationData(
            notifiable: new NotifiableData(
                kind: NotifiableData::KIND_ENTITY,
                model: 'Users',
                entityClass: User::class,
                foreignKey: $foreignKey,
                relations: $relations,
            ),
            notification: new QueuedNotificationPayload(
                class: $notificationClass,
                data: $notificationData,
            ),
            channels: ['database'],
            failOnTimeout: $failOnTimeout,
            countCrashesAsExceptions: $countCrashesAsExceptions,
            deleteWhenMissingModels: $deleteWhenMissingModels,
        );
    }

    /**
     * Create a mock Message returning the given DTO.
     *
     * @param \Crustum\Notification\Job\Dto\SendQueuedNotificationData $dto Envelope DTO
     * @return \Cake\Queue\Job\Message
     */
    protected function createDtoMessage(SendQueuedNotificationData $dto): Message
    {
        $message = Double::for(Message::class);

        $message->allows('getDto')
            ->resolves(fn(): SendQueuedNotificationData => $dto);

        return $message;
    }

    /**
     * Create a mock Message whose DTO hydration fails.
     *
     * @return \Cake\Queue\Job\Message
     */
    protected function createInvalidDtoMessage(): Message
    {
        $message = Double::for(Message::class);

        $message->allows('getDto')
            ->resolves(function (): never {
                throw new InvalidArgumentException('Unknown DTO kind');
            });

        return $message;
    }
}
