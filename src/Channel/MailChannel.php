<?php
declare(strict_types=1);

namespace Crustum\Notification\Channel;

use Cake\Datasource\EntityInterface;
use Cake\Mailer\Mailer;
use Cake\Utility\Inflector;
use Cake\View\ViewBuilder;
use Crustum\Notification\AnonymousNotifiable;
use Crustum\Notification\Message\MailMessage;
use Crustum\Notification\Notification;

/**
 * Mail Channel
 *
 * Sends notifications via email using CakePHP's Mailer component.
 */
class MailChannel implements ChannelInterface
{
    /**
     * Channel configuration
     *
     * @var array<string, mixed>
     */
    protected array $config;

    /**
     * Constructor
     *
     * @param array<string, mixed> $config Channel configuration
     */
    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    /**
     * Send the notification via email
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The entity receiving the notification
     * @param \Crustum\Notification\Notification $notification The notification to send
     * @return array<string, string>|null Email result or null if not sent
     */
    public function send(EntityInterface|AnonymousNotifiable $notifiable, Notification $notification): mixed
    {
        $message = $notification->toMail($notifiable);

        if (!$message) {
            return null;
        }

        $recipients = $this->getRecipients($notifiable, $notification);

        if ($recipients === []) {
            return null;
        }

        return $this->sendMessage($message, $recipients, $notifiable, $notification);
    }

    /**
     * Get recipients for the notification
     *
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The notifiable entity
     * @param \Crustum\Notification\Notification $notification The notification
     * @return array<int|string, string> Email addresses, optionally keyed by address with display names
     */
    protected function getRecipients(EntityInterface|AnonymousNotifiable $notifiable, Notification $notification): array
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            return $this->normalizeRecipients($notifiable->routeNotificationFor('mail', $notification));
        }

        if (is_callable([$notifiable, 'routeNotificationForMail'])) {
            $route = $notifiable->routeNotificationForMail($notification);
            if (!$route) {
                return [];
            }

            return $this->normalizeRecipients($route);
        }

        if (isset($notifiable->email)) {
            return [$notifiable->email];
        }

        return [];
    }

    /**
     * Normalize a routing result to mailer-ready recipients.
     *
     * Accepts a single address, a list of addresses or recipient objects,
     * and `[email => display name]` pairs; recipient objects resolve
     * through their `email` and `name` values.
     *
     * @param mixed $route Routing result
     * @return array<int|string, string>
     */
    protected function normalizeRecipients(mixed $route): array
    {
        if (!$route) {
            return [];
        }

        $recipients = [];
        foreach ((array)$route as $key => $value) {
            $email = null;
            $name = null;

            if (is_string($key)) {
                $email = $key;
                if (is_string($value)) {
                    $name = $value;
                } elseif (is_object($value)) {
                    $email = $this->recipientEmail($value) ?? $key;
                    $name = $this->recipientName($value);
                }
            } elseif (is_string($value)) {
                $email = $value;
            } elseif (is_object($value)) {
                $email = $this->recipientEmail($value);
                $name = $this->recipientName($value);
            }

            if ($email === null || $email === '') {
                continue;
            }

            if ($name !== null && $name !== '') {
                $recipients[$email] = $name;
            } else {
                $recipients[] = $email;
            }
        }

        return $recipients;
    }

    /**
     * Resolve the email address carried by a recipient object.
     *
     * @param object $recipient Recipient object
     * @return string|null
     */
    protected function recipientEmail(object $recipient): ?string
    {
        if ($recipient instanceof EntityInterface) {
            $email = $recipient->get('email');

            return is_string($email) && $email !== '' ? $email : null;
        }

        if (isset($recipient->email) && is_string($recipient->email) && $recipient->email !== '') {
            return $recipient->email;
        }

        return null;
    }

    /**
     * Resolve the display name carried by a recipient object.
     *
     * @param object $recipient Recipient object
     * @return string|null
     */
    protected function recipientName(object $recipient): ?string
    {
        if ($recipient instanceof EntityInterface) {
            $name = $recipient->get('name');

            return is_string($name) && $name !== '' ? $name : null;
        }

        if (isset($recipient->name) && is_string($recipient->name) && $recipient->name !== '') {
            return $recipient->name;
        }

        return null;
    }

    /**
     * Send the email message
     *
     * @param \Crustum\Notification\Message\MailMessage|string $message The message
     * @param array<int|string, string> $recipients Recipient email addresses
     * @param \Cake\Datasource\EntityInterface|\Crustum\Notification\AnonymousNotifiable $notifiable The notifiable entity
     * @return array<string, string> Email send result
     */
    protected function sendMessage(MailMessage|string $message, array $recipients, EntityInterface|AnonymousNotifiable $notifiable, Notification $notification): array
    {
        $mailer = new Mailer($this->config['profile'] ?? 'default');

        if ($message instanceof MailMessage) {
            $this->configureMailer($mailer, $message, $recipients, $notification);

            return $mailer->send();
        }

        $mailer->setTo($recipients)
            ->setSubject($message);

        return $mailer->deliver($message);
    }

    /**
     * Derive the default subject from the notification class name.
     *
     * @param \Crustum\Notification\Notification $notification The notification
     * @return string Title-case class basename, e.g. "Invoice Paid"
     */
    protected function defaultSubject(Notification $notification): string
    {
        $class = $notification::class;
        $pos = strrpos($class, '\\');
        $base = $pos === false ? $class : substr($class, $pos + 1);

        return Inflector::humanize(Inflector::underscore($base));
    }

    /**
     * Apply the message-level view options to the mailer view builder.
     *
     * @param \Cake\View\ViewBuilder $viewBuilder View builder
     * @param \Crustum\Notification\Message\MailMessage $message The mail message
     * @return void
     */
    protected function applyViewOptions(ViewBuilder $viewBuilder, MailMessage $message): void
    {
        if ($message->theme !== null) {
            $viewBuilder->setTheme($message->theme);
        }
        if ($message->plugin !== null) {
            $viewBuilder->setPlugin($message->plugin);
        }
        if ($message->helpers !== []) {
            $viewBuilder->addHelpers($message->helpers);
        }
    }

    /**
     * Configure mailer from MailMessage
     *
     * @param \Cake\Mailer\Mailer $mailer The mailer instance
     * @param \Crustum\Notification\Message\MailMessage $message The mail message
     * @param array<string> $recipients Recipients
     * @return void
     */
    protected function configureMailer(Mailer $mailer, MailMessage $message, array $recipients, Notification $notification): void
    {
        $mailer->setTo($recipients);

        $mailer->setSubject($message->subject ?: $this->defaultSubject($notification));

        if ($message->from) {
            $mailer->setFrom($message->from['address'], $message->from['name'] ?? null);
        }

        foreach ($message->replyTo as $replyTo) {
            $mailer->addReplyTo($replyTo['address'], $replyTo['name'] ?? null);
        }

        foreach ($message->cc as $cc) {
            $mailer->addCc($cc['address'], $cc['name'] ?? null);
        }

        foreach ($message->bcc as $bcc) {
            $mailer->addBcc($bcc['address'], $bcc['name'] ?? null);
        }

        foreach ($message->attachments as $attachment) {
            $options = $attachment['options'];
            $mailer->addAttachment(
                $attachment['file'],
                $options['as'] ?? null,
                $options['mime'] ?? $options['mimetype'] ?? null,
                $options['contentId'] ?? null,
                $options['contentDisposition'] ?? null,
            );
        }

        $viewBuilder = $mailer->viewBuilder();
        $this->applyViewOptions($viewBuilder, $message);

        $standardVars = [
            'level' => $message->level,
            'greeting' => $message->greeting,
            'introLines' => $message->introLines,
            'actionText' => $message->actionText,
            'actionUrl' => $message->actionUrl,
            'outroLines' => $message->outroLines,
            'salutation' => $message->salutation,
            'subject' => $message->subject,
            'notificationId' => $notification->getId(),
            'notificationClass' => $notification::class,
            'notification' => $notification,
        ];

        if ($message->view) {
            $viewBuilder->setTemplate($message->view);
            if ($message->layout !== null) {
                $viewBuilder->setLayout($message->layout);
            }
            $mailer->setViewVars(array_merge($standardVars, $message->viewData));
        } else {
            $viewBuilder
                ->setTemplate('Crustum/Notification.notification')
                ->setLayout($message->layout ?? 'Crustum/Notification.default');

            $mailer->setViewVars($standardVars);
        }
    }
}
