<?php
declare(strict_types=1);

namespace Crustum\Notification\Message;

use Cake\Routing\Router;

/**
 * Payload Trait
 *
 * Provides fluent builder methods for notification payload data.
 * Used by DatabaseMessage and BroadcastMessage. The using class must
 * declare the data property the builders write to.
 *
 * @property array<string, mixed> $data Payload data storage declared by the using class
 */
trait PayloadTrait
{
    /**
     * Set the notification title
     *
     * @param string $title Title text
     */
    public function title(string $title): static
    {
        $this->data['title'] = $title;

        return $this;
    }

    /**
     * Set the notification message
     *
     * @param string $message Message text
     */
    public function message(string $message): static
    {
        $this->data['message'] = $message;

        return $this;
    }

    /**
     * Set the notification type
     *
     * @param string $type Type (success, info, warning, danger)
     */
    public function type(string $type): static
    {
        $this->data['type'] = $type;

        return $this;
    }

    /**
     * Set the action URL
     *
     * @param array<array-key, mixed>|string $url Target URL or routing array
     */
    public function actionUrl(array|string $url): static
    {
        $this->data['action_url'] = is_array($url) ? Router::url($url, true) : $url;

        return $this;
    }

    /**
     * Set the icon
     *
     * @param string $icon Icon identifier
     */
    public function icon(string $icon): static
    {
        $this->data['icon'] = $icon;

        return $this;
    }

    /**
     * Set the icon CSS class
     *
     * @param string $iconClass CSS class (e.g., 'fa fa-check')
     */
    public function iconClass(string $iconClass): static
    {
        $this->data['icon_class'] = $iconClass;

        return $this;
    }

    /**
     * Set notification actions
     *
     * @param array<\Crustum\Notification\Message\Action|array<string, mixed>> $actions Action buttons
     */
    public function actions(array $actions): static
    {
        $this->data['actions'] = array_map(
            fn($action) => $action instanceof Action ? $action->toArray() : $action,
            $actions,
        );

        return $this;
    }

    /**
     * Add a single action
     *
     * @param \Crustum\Notification\Message\Action|array<string, mixed> $action Action button
     */
    public function addAction(Action|array $action): static
    {
        $this->data['actions'] ??= [];

        $this->data['actions'][] = $action instanceof Action ? $action->toArray() : $action;

        return $this;
    }
}
