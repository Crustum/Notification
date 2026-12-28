<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Channel;

use Cake\Mailer\Message;
use Cake\Mailer\Transport\DebugTransport;

/**
 * Debug transport that counts sent messages.
 */
class CountingDebugTransport extends DebugTransport
{
    public int $sentCount = 0;

    public ?Message $lastMessage = null;

    /**
     * @param \Cake\Mailer\Message $message Message
     * @return array<string, mixed>
     */
    public function send(Message $message): array
    {
        $this->sentCount++;
        $this->lastMessage = $message;

        return parent::send($message);
    }
}
