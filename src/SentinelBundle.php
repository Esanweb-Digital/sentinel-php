<?php

declare(strict_types=1);

namespace Esanweb\Sentinel;

use Esanweb\Sentinel\Symfony\ExceptionSubscriber;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\Bundle;

final class SentinelBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // Resolve credentials at runtime, never bake them into the compiled container.
        $container->setParameter('env(SENTINEL_URL)', '');
        $container->setParameter('env(SENTINEL_API_KEY)', '');
        $container->setParameter('env(SENTINEL_ENVIRONMENT)', '%kernel.environment%');
        $container->setParameter('env(SENTINEL_RELEASE)', '');
        $container->register(Client::class, Client::class)
            ->setArguments([
                '%env(SENTINEL_URL)%',
                '%env(SENTINEL_API_KEY)%',
                '%env(SENTINEL_ENVIRONMENT)%',
                '%env(SENTINEL_RELEASE)%',
            ])
            ->addTag('kernel.reset', ['method' => 'clearBreadcrumbs']);
        $container->register(ExceptionSubscriber::class, ExceptionSubscriber::class)
            ->addArgument(new Reference(Client::class))
            ->addTag('kernel.event_subscriber');
    }
}
