<?php

declare(strict_types=1);

namespace Esanweb\Sentinel\Symfony;

use Esanweb\Sentinel\Client;
use Symfony\Component\Console\Event\ConsoleErrorEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Throwable;

final readonly class ExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(private Client $client) {}

    public static function getSubscribedEvents(): array
    {
        return ['kernel.exception' => ['onException', 100], 'console.error' => 'onConsoleError'];
    }

    public function onException(ExceptionEvent $event): void
    {
        try {
            $request = $event->getRequest();
            $this->client->captureException($event->getThrowable(), [
                'url' => $request->getPathInfo(), 'method' => $request->getMethod(),
                'tags' => ['route' => $request->attributes->get('_route')],
            ]);
        } catch (Throwable) {
            // Leave Symfony's own error handling intact.
        } finally {
            $this->client->clearBreadcrumbs();
        }
    }

    public function onConsoleError(ConsoleErrorEvent $event): void
    {
        $this->client->captureException($event->getError(), ['tags' => ['command' => $event->getCommand()?->getName()]]);
        $this->client->clearBreadcrumbs();
    }
}
