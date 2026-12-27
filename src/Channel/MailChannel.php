<?php
declare(strict_types=1);

namespace Crustum\Notification\Channel;

use Cake\Datasource\EntityInterface;
use Cake\Mailer\Mailer;
use Cake\Utility\Inflector;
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
     * @return array<string> Array of email addresses
     */
    protected function getRecipients(EntityInterface|AnonymousNotifiable $notifiable, Notification $notification): array
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            $route = $notifiable->routeNotificationFor('mail', $notification);
            if ($route) {
                if (is_string($route)) {
                    return [$route];
                }

                if (is_array($route)) {
                    $recipients = [];
                    foreach ($route as $email => $name) {
                        $recipients[] = is_numeric($email) ? $name : $email;
                    }

                    return $recipients;
                }
            }

            return [];
        }

        if (is_callable([$notifiable, 'routeNotificationForMail'])) {
            $route = $notifiable->routeNotificationForMail($notification);
            if (!$route) {
                return [];
            }

            return is_array($route) ? $route : [$route];
        }

        if (isset($notifiable->email)) {
            return [$notifiable->email];
        }

        return [];
    }

    /**
     * Send the email message
     *
     * @param \Crustum\Notification\Message\MailMessage|string $message The message
     * @param array<string> $recipients Recipient email addresses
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

        if ($message->view) {
            $mailer->viewBuilder()->setTemplate($message->view);
            $mailer->setViewVars($message->viewData);
        } else {
            $mailer->viewBuilder()
                ->setTemplate('Crustum/Notification.notification')
                ->setLayout('Crustum/Notification.default');

            $mailer->setViewVars([
                'level' => $message->level,
                'greeting' => $message->greeting,
                'introLines' => $message->introLines,
                'actionText' => $message->actionText,
                'actionUrl' => $message->actionUrl,
                'outroLines' => $message->outroLines,
                'salutation' => $message->salutation,
            ]);
        }
    }
}
