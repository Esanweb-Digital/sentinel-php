<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Esanweb\Sentinel\Client;
use Esanweb\Sentinel\Laravel\SentinelServiceProvider;
use Esanweb\Sentinel\SentinelBundle;
use Esanweb\Sentinel\Symfony\ExceptionSubscriber;
use Esanweb\Sentinel\TestCommand;
use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Exceptions\Handler;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Event\ConsoleErrorEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ControllerResolver;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernel;

require __DIR__.'/vendor/autoload.php';

$events = [];
$client = new Client('https://sentinel.test', 'snt_live_test', transport: function ($json) use (&$events) {
    $events[] = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

    return true;
});
$app = new Application(__DIR__);
$app->instance('config', new Repository(['sentinel' => ['key' => 'demo']]));
$app->instance(LoggerInterface::class, new NullLogger);
$provider = new SentinelServiceProvider($app);
$provider->register();
if (! $app->make(Client::class) instanceof Client) {
    throw new RuntimeException('Laravel client binding');
}
$app->instance(Client::class, $client);
$handler = new Handler($app);
$provider->boot($handler);
$handler->report(new RuntimeException('laravel'));
$container = new ContainerBuilder;
$container->setParameter('kernel.environment', 'test');
(new SentinelBundle)->build($container);
if (! $container->getDefinition(ExceptionSubscriber::class)->hasTag('kernel.event_subscriber')
    || ! $container->getDefinition(Client::class)->hasTag('kernel.reset')) {
    throw new RuntimeException('Symfony bundle registration');
}
$container->getDefinition(ExceptionSubscriber::class)->setPublic(true);
$container->compile();
if (! $container->get(ExceptionSubscriber::class) instanceof ExceptionSubscriber) {
    throw new RuntimeException('Symfony subscriber resolution');
}
$dispatcher = new EventDispatcher;
$dispatcher->addSubscriber(new ExceptionSubscriber($client));
$request = Request::create('https://shop.test/orders?secret=42', 'POST');
$kernel = new HttpKernel($dispatcher, new ControllerResolver);
$dispatcher->dispatch(new ExceptionEvent($kernel, $request, 1, new RuntimeException('symfony')), 'kernel.exception');
$dispatcher->dispatch(new ConsoleErrorEvent(new ArrayInput([]), new NullOutput, new Error('console')), 'console.error');
if (array_column($events, 'message') !== ['laravel', 'symfony', 'console'] || $events[1]['url'] !== '/orders' || $events[1]['method'] !== 'POST') {
    throw new RuntimeException('Framework adapters');
}
$tester = new CommandTester(new TestCommand($client));
if ($tester->execute([]) !== 0 || ! str_contains($tester->getDisplay(), $events[3]['message'])) {
    throw new RuntimeException('Test command failed');
}
$failed = new CommandTester(new TestCommand(new Client('', '')));
if ($failed->execute([]) !== 1 || ! str_contains($failed->getDisplay(), 'SENTINEL_API_KEY')) {
    throw new RuntimeException('Missing configuration should fail');
}
echo 'Integration OK · Laravel '.Application::VERSION.' · Symfony '.InstalledVersions::getPrettyVersion('symfony/http-kernel').PHP_EOL;
