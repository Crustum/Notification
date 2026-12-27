<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Channel;

use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Mailer\Message;
use Cake\Mailer\TransportFactory;
use Cake\ORM\Entity;
use Cake\TestSuite\TestCase;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\Channel\MailChannel;
use Crustum\Notification\Message\MailMessage;
use Crustum\Notification\Notification;
use Crustum\Notification\NotificationManager;
use Crustum\Notification\NotificationSender;

/**
 * MailChannel Test Case
 *
 * Tests the mail notification channel
 */
class MailChannelTest extends TestCase
{
    /**
     * Test subject
     *
     * @var \Crustum\Notification\Channel\MailChannel
     */
    protected MailChannel $channel;

    /**
     * setUp method
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        TransportFactory::drop('test');
        TransportFactory::setConfig('test', [
            'className' => 'Debug',
        ]);

        $this->channel = new MailChannel([
            'profile' => [
                'transport' => 'test',
                'from' => ['noreply@example.com' => 'Test App'],
            ],
        ]);
    }

    /**
     * tearDown method
     *
     * @return void
     */
    protected function tearDown(): void
    {
        TransportFactory::drop('test');

        parent::tearDown();
    }

    /**
     * Test send with MailMessage
     *
     * @return void
     */
    public function testSendWithMailMessage(): void
    {
        $notifiable = new Entity([
            'email' => 'user@example.com',
            'name' => 'Test User',
        ]);
        $notifiable->setSource('Users');

        $notification = new TestMailNotification();

        $result = $this->channel->send($notifiable, $notification);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('headers', $result);
        $this->assertArrayHasKey('message', $result);
    }

    /**
     * Subject is derived from the notification class name when not set.
     *
     * @return void
     */
    public function testSendDerivesSubjectFromNotificationClass(): void
    {
        $notifiable = new Entity(['email' => 'user@example.com']);
        $notifiable->setSource('Users');

        $result = $this->channel->send($notifiable, new TestMailNotificationWithoutSubject());

        $this->assertIsArray($result);
        $this->assertStringContainsString('Subject: Test Mail Notification Without Subject', $result['headers'] ?? '');
    }

    /**
     * Test send with string message
     *
     * @return void
     */
    public function testSendWithStringMessage(): void
    {
        $notifiable = new Entity([
            'email' => 'user@example.com',
        ]);
        $notifiable->setSource('Users');

        $notification = new TestSimpleMailNotification();

        $result = $this->channel->send($notifiable, $notification);

        $this->assertIsArray($result);
    }

    /**
     * String mail messages are delivered exactly once.
     *
     * @return void
     */
    public function testSendWithStringMessageDeliveredOnce(): void
    {
        TransportFactory::drop('test');
        TransportFactory::setConfig('test', [
            'className' => CountingDebugTransport::class,
        ]);
        $transport = TransportFactory::get('test');
        $this->assertInstanceOf(CountingDebugTransport::class, $transport);

        $notifiable = new Entity([
            'email' => 'user@example.com',
        ]);
        $notifiable->setSource('Users');

        $result = $this->channel->send($notifiable, new TestSimpleMailNotification());

        $this->assertIsArray($result);
        $this->assertSame(1, $transport->sentCount);
        $this->assertStringContainsString('Simple email message', $result['message'] ?? '');
    }

    /**
     * Attachments are handed to the mailer with display names and both survive.
     *
     * @return void
     */
    public function testSendWithAttachmentsUsesDisplayNames(): void
    {
        $first = tempnam(sys_get_temp_dir(), 'att1');
        $second = tempnam(sys_get_temp_dir(), 'att2');
        $this->assertIsString($first);
        $this->assertIsString($second);
        file_put_contents($first, 'first attachment');
        file_put_contents($second, 'second attachment');

        try {
            $notification = new class ($first, $second) extends Notification
            {
                public function __construct(private string $first, private string $second)
                {
                }

                public function via(EntityInterface|AnonymousNotifiable $notifiable): array
                {
                    return ['mail'];
                }

                public function toMail(EntityInterface|AnonymousNotifiable $notifiable): MailMessage
                {
                    return MailMessage::create()
                        ->subject('With attachments')
                        ->line('See attached files.')
                        ->attach($this->first, ['as' => 'report.pdf', 'mime' => 'application/pdf'])
                        ->attach($this->second, ['as' => 'notes.txt', 'mime' => 'text/plain']);
                }
            };

            $notifiable = new Entity(['email' => 'user@example.com']);
            $notifiable->setSource('Users');

            $result = $this->channel->send($notifiable, $notification);

            $this->assertIsArray($result);
            $message = ($result['message'] ?? '') . ($result['headers'] ?? '');
            $this->assertStringContainsString('report.pdf', $message);
            $this->assertStringContainsString('notes.txt', $message);
        } finally {
            if (is_file($first)) {
                unlink($first);
            }
            if (is_file($second)) {
                unlink($second);
            }
        }
    }

    /**
     * Multiple reply-to, cc and bcc addresses all reach the mailer.
     *
     * @return void
     */
    public function testSendKeepsAllReplyToCcBccAddresses(): void
    {
        TransportFactory::drop('test');
        TransportFactory::setConfig('test', [
            'className' => CountingDebugTransport::class,
        ]);
        $transport = TransportFactory::get('test');
        $this->assertInstanceOf(CountingDebugTransport::class, $transport);

        $notification = new class extends Notification
        {
            public function via(EntityInterface|AnonymousNotifiable $notifiable): array
            {
                return ['mail'];
            }

            public function toMail(EntityInterface|AnonymousNotifiable $notifiable): MailMessage
            {
                return MailMessage::create()
                    ->subject('Many addresses')
                    ->replyTo('reply1@example.com', 'Reply One')
                    ->replyTo('reply2@example.com', 'Reply Two')
                    ->cc('cc1@example.com', 'Cc One')
                    ->cc('cc2@example.com', 'Cc Two')
                    ->bcc('bcc1@example.com')
                    ->bcc('bcc2@example.com')
                    ->line('Hello.');
            }
        };

        $notifiable = new Entity(['email' => 'user@example.com']);
        $notifiable->setSource('Users');

        $this->channel->send($notifiable, $notification);

        $message = $transport->lastMessage;
        $this->assertInstanceOf(Message::class, $message);
        $this->assertCount(2, $message->getReplyTo());
        $this->assertCount(2, $message->getCc());
        $this->assertCount(2, $message->getBcc());
        $this->assertArrayHasKey('reply2@example.com', $message->getReplyTo());
        $this->assertArrayHasKey('cc2@example.com', $message->getCc());
        $this->assertArrayHasKey('bcc2@example.com', $message->getBcc());
    }

    /**
     * Test send with routeNotificationForMail
     *
     * @return void
     */
    public function testSendWithRouting(): void
    {
        $notifiable = new TestRoutableEntity();
        $notification = new TestMailNotification();

        $result = $this->channel->send($notifiable, $notification);

        $this->assertIsArray($result);
    }

    /**
     * Protected routing methods are ignored; the email property is used.
     *
     * @return void
     */
    public function testSendIgnoresProtectedRoutingMethod(): void
    {
        $notifiable = new class (['email' => 'fallback@example.com']) extends Entity
        {
            protected function routeNotificationForMail(?Notification $notification = null): string
            {
                return 'protected@example.com';
            }
        };
        $notifiable->setSource('Users');

        $result = $this->channel->send($notifiable, new TestMailNotification());

        $this->assertIsArray($result);
        $this->assertStringContainsString('fallback@example.com', $result['headers']);
        $this->assertStringNotContainsString('protected@example.com', $result['headers']);
    }

    /**
     * An empty routing result suppresses mail instead of falling back
     * to the email property.
     *
     * @return void
     */
    public function testSendEmptyRoutingMethodSuppressesMail(): void
    {
        $notifiable = new class (['email' => 'fallback@example.com']) extends Entity
        {
            public function routeNotificationForMail(?Notification $notification = null): null
            {
                return null;
            }
        };
        $notifiable->setSource('Users');

        $result = $this->channel->send($notifiable, new TestMailNotification());

        $this->assertNull($result);
    }

    /**
     * Anonymous associative routes keep their display names.
     *
     * @return void
     */
    public function testAnonymousRoutePreservesDisplayName(): void
    {
        $anonymous = NotificationManager::route('mail', ['admin@example.com' => 'Admin User']);

        $result = $this->channel->send($anonymous, new TestMailNotification());

        $this->assertIsArray($result);
        $this->assertStringContainsString('Admin User <admin@example.com>', $result['headers']);
    }

    /**
     * Object recipients resolve through their email and name properties.
     *
     * @return void
     */
    public function testObjectRecipientFromRoutingMethod(): void
    {
        $recipient = new class {
            public string $email = 'object@example.com';

            public string $name = 'Object User';
        };
        $notifiable = new class (['email' => 'fallback@example.com'], $recipient) extends Entity
        {
            /**
             * @param array<string, mixed> $data Entity data
             * @param object $recipient Recipient object
             */
            public function __construct(array $data, protected object $recipient)
            {
                parent::__construct($data);
            }

            /**
             * @return array<int, object>
             */
            public function routeNotificationForMail(?Notification $notification = null): array
            {
                return [$this->recipient];
            }
        };
        $notifiable->setSource('Users');

        $result = $this->channel->send($notifiable, new TestMailNotification());

        $this->assertIsArray($result);
        $this->assertStringContainsString('Object User <object@example.com>', $result['headers']);
    }

    /**
     * Anonymous mail delivery works end to end through the real sender.
     *
     * @return void
     */
    public function testSenderDeliversToAnonymousMailRoute(): void
    {
        $notification = new class extends Notification
        {
            public function via(EntityInterface|AnonymousNotifiable $notifiable): array
            {
                return ['mail'];
            }

            public function toMail(EntityInterface|AnonymousNotifiable $notifiable): MailMessage
            {
                return MailMessage::create()->line('Hello anonymous');
            }
        };

        $anonymous = NotificationManager::route('mail', 'anon@example.com');
        $registry = NotificationManager::getRegistry();
        $registry->set('mail', $this->channel);

        $responses = [];
        $sender = new NotificationSender();
        $sender->getEventManager()->on(
            'Model.Notification.sent',
            function ($event) use (&$responses): void {
                $responses[$event->getData('channel')] = $event->getData('response');
            },
        );

        try {
            $sender->sendNow($anonymous, $notification);
        } finally {
            $registry->unload('mail');
        }

        $this->assertArrayHasKey('mail', $responses);
        $this->assertIsArray($responses['mail']);
        $this->assertStringContainsString('anon@example.com', $responses['mail']['headers']);
        $this->assertStringContainsString('Hello anonymous', $responses['mail']['message']);
    }

    /**
     * Each channel of a multi-route anonymous notifiable receives its
     * own route value during one send.
     *
     * @return void
     */
    public function testSenderConsumesEachAnonymousRoutePerChannel(): void
    {
        $notification = new class extends Notification
        {
            public function via(EntityInterface|AnonymousNotifiable $notifiable): array
            {
                return ['mail', 'sms'];
            }

            public function toMail(EntityInterface|AnonymousNotifiable $notifiable): MailMessage
            {
                return MailMessage::create()->line('Hello anonymous');
            }
        };

        $anonymous = NotificationManager::routes([
            'mail' => 'anon@example.com',
            'sms' => 'sms-route-value',
        ]);
        $smsChannel = new TestRouteRecordingChannel(['channelName' => 'sms']);
        $registry = NotificationManager::getRegistry();
        $registry->set('mail', $this->channel);
        $registry->set('sms', $smsChannel);

        $responses = [];
        $sender = new NotificationSender();
        $sender->getEventManager()->on(
            'Model.Notification.sent',
            function ($event) use (&$responses): void {
                $responses[$event->getData('channel')] = $event->getData('response');
            },
        );

        try {
            $sender->sendNow($anonymous, $notification);
        } finally {
            $registry->unload('mail');
            $registry->unload('sms');
        }

        $this->assertSame(1, $smsChannel->callCount);
        $this->assertEquals('sms-route-value', $smsChannel->lastRoute);
        $this->assertIsArray($responses['mail'] ?? null);
        $this->assertStringContainsString('anon@example.com', $responses['mail']['headers']);
    }

    /**
     * Test send returns null when no email
     *
     * @return void
     */
    public function testSendReturnsNullWhenNoEmail(): void
    {
        $notifiable = new Entity(['id' => 1]);
        $notifiable->setSource('Users');

        $notification = new TestMailNotification();

        $result = $this->channel->send($notifiable, $notification);

        $this->assertNull($result);
    }

    /**
     * Test send returns null when toMail returns null
     *
     * @return void
     */
    public function testSendReturnsNullWhenToMailReturnsNull(): void
    {
        $notifiable = new Entity(['email' => 'user@example.com']);
        $notifiable->setSource('Users');

        $notification = new TestNullMailNotification();

        $result = $this->channel->send($notifiable, $notification);

        $this->assertNull($result);
    }

    /**
     * Explicit from, subject and recipients reach the mailer message.
     *
     * @return void
     */
    public function testSendPreservesFromSubjectAndRecipients(): void
    {
        TransportFactory::drop('test');
        TransportFactory::setConfig('test', [
            'className' => CountingDebugTransport::class,
        ]);
        $transport = TransportFactory::get('test');
        $this->assertInstanceOf(CountingDebugTransport::class, $transport);

        $notifiable = new Entity([
            'email' => 'user@example.com',
            'name' => 'Test User',
        ]);
        $notifiable->setSource('Users');

        $this->channel->send($notifiable, new TestComplexMailNotification());

        $message = $transport->lastMessage;
        $this->assertInstanceOf(Message::class, $message);
        $this->assertSame(['sender@example.com' => 'Sender Name'], $message->getFrom());
        $this->assertSame('Complex Notification', $message->getSubject());
        $this->assertArrayHasKey('user@example.com', $message->getTo());
    }

    /**
     * Default template rendering includes greeting and lines.
     *
     * @return void
     */
    public function testSendRendersGreetingAndLines(): void
    {
        $notifiable = new Entity([
            'email' => 'user@example.com',
            'name' => 'Test User',
        ]);
        $notifiable->setSource('Users');

        $result = $this->channel->send($notifiable, new TestMailNotification());

        $this->assertIsArray($result);
        $this->assertStringContainsString('Subject: Test Notification', $result['headers']);
        $this->assertStringContainsString('Hello!', $result['message']);
        $this->assertStringContainsString('This is a test notification.', $result['message']);
    }

    /**
     * Custom view receives its view data.
     *
     * @return void
     */
    public function testSendCustomViewReceivesViewData(): void
    {
        $notification = new class extends Notification
        {
            public function via(EntityInterface|AnonymousNotifiable $notifiable): array
            {
                return ['mail'];
            }

            public function toMail(EntityInterface|AnonymousNotifiable $notifiable): MailMessage
            {
                return MailMessage::create()
                    ->view('Crustum/Notification.notification', [
                        'level' => 'info',
                        'greeting' => 'Custom hello',
                        'introLines' => ['Custom line'],
                        'actionText' => null,
                        'actionUrl' => null,
                        'outroLines' => [],
                        'salutation' => null,
                    ]);
            }
        };

        $notifiable = new Entity(['email' => 'user@example.com']);
        $notifiable->setSource('Users');

        $result = $this->channel->send($notifiable, $notification);

        $this->assertIsArray($result);
        $this->assertStringContainsString('Custom hello', $result['message']);
        $this->assertStringContainsString('Custom line', $result['message']);
    }

    /**
     * The documented custom template form renders the template placed
     * under templates/email/html and templates/email/text.
     *
     * @return void
     */
    public function testSendCustomViewDocumentedFormRenders(): void
    {
        $notification = new class extends Notification
        {
            public function via(EntityInterface|AnonymousNotifiable $notifiable): array
            {
                return ['mail'];
            }

            public function toMail(EntityInterface|AnonymousNotifiable $notifiable): MailMessage
            {
                return MailMessage::create()
                    ->view('invoice_paid', ['invoice' => 'INV-42']);
            }
        };

        $notifiable = new Entity(['email' => 'user@example.com']);
        $notifiable->setSource('Users');

        $previousPaths = Configure::read('App.paths.templates');
        Configure::write('App.paths.templates', [APP . 'templates' . DS]);

        try {
            $result = $this->channel->send($notifiable, $notification);
        } finally {
            Configure::write('App.paths.templates', $previousPaths);
        }

        $this->assertIsArray($result);
        $this->assertStringContainsString('Invoice INV-42 paid.', $result['message']);
    }

    /**
     * Custom views receive the standard message fields merged under
     * their explicit view data.
     *
     * @return void
     */
    public function testCustomViewReceivesMergedMessageData(): void
    {
        $notification = new class extends Notification
        {
            public function via(EntityInterface|AnonymousNotifiable $notifiable): array
            {
                return ['mail'];
            }

            public function toMail(EntityInterface|AnonymousNotifiable $notifiable): MailMessage
            {
                return MailMessage::create()
                    ->level('error')
                    ->line('Intro line')
                    ->salutation('Bye now')
                    ->view('Crustum/Notification.notification', [
                        'greeting' => 'Custom hello',
                    ]);
            }
        };

        $notifiable = new Entity(['email' => 'user@example.com']);
        $notifiable->setSource('Users');

        $result = $this->channel->send($notifiable, $notification);

        $this->assertIsArray($result);
        $this->assertStringContainsString('Custom hello', $result['message']);
        $this->assertStringContainsString('Intro line', $result['message']);
        $this->assertStringContainsString('Bye now', $result['message']);
    }

    /**
     * A configured layout applies to the default notification template.
     *
     * @return void
     */
    public function testCustomLayoutAppliesToDefaultTemplate(): void
    {
        $notification = new class extends Notification
        {
            public function via(EntityInterface|AnonymousNotifiable $notifiable): array
            {
                return ['mail'];
            }

            public function toMail(EntityInterface|AnonymousNotifiable $notifiable): MailMessage
            {
                return MailMessage::create()
                    ->line('Body line')
                    ->layout('notification_custom');
            }
        };

        $notifiable = new Entity(['email' => 'user@example.com']);
        $notifiable->setSource('Users');

        $previousPaths = Configure::read('App.paths.templates');
        Configure::write('App.paths.templates', [APP . 'templates' . DS]);

        try {
            $result = $this->channel->send($notifiable, $notification);
        } finally {
            Configure::write('App.paths.templates', $previousPaths);
        }

        $this->assertIsArray($result);
        $this->assertStringContainsString('CUSTOM-LAYOUT[', $result['message']);
        $this->assertStringContainsString('Body line', $result['message']);
    }

    /**
     * Configured helpers are registered for custom views.
     *
     * @return void
     */
    public function testHelpersAreAppliedToCustomView(): void
    {
        $notification = new class extends Notification
        {
            public function via(EntityInterface|AnonymousNotifiable $notifiable): array
            {
                return ['mail'];
            }

            public function toMail(EntityInterface|AnonymousNotifiable $notifiable): MailMessage
            {
                return MailMessage::create()
                    ->view('helper_probe')
                    ->helpers(['Text']);
            }
        };

        $notifiable = new Entity(['email' => 'user@example.com']);
        $notifiable->setSource('Users');

        $previousPaths = Configure::read('App.paths.templates');
        Configure::write('App.paths.templates', [APP . 'templates' . DS]);

        try {
            $result = $this->channel->send($notifiable, $notification);
        } finally {
            Configure::write('App.paths.templates', $previousPaths);
        }

        $this->assertIsArray($result);
        $this->assertStringContainsString('hell', $result['message']);
    }

    /**
     * Test configureMailer with full MailMessage
     *
     * @return void
     */
    public function testConfigureMailerWithFullMessage(): void
    {
        $notifiable = new Entity([
            'email' => 'user@example.com',
            'name' => 'Test User',
        ]);
        $notifiable->setSource('Users');

        $notification = new TestComplexMailNotification();

        $result = $this->channel->send($notifiable, $notification);

        $this->assertIsArray($result);
    }
}
