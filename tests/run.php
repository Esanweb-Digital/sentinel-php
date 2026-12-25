<?php

declare(strict_types=1);

use Esanweb\Sentinel\Client;

require __DIR__.'/../src/Client.php';

function check(bool $passed, string $message): void
{
    if (! $passed) {
        throw new RuntimeException($message);
    }
}
$events = [];
$client = new Client('https://sentinel.test', 'snt_live_secret', 'test', 'v1', function ($json) use (&$events) {
    $events[] = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

    return true;
});
$client->breadcrumb('opened', 'test');
$previous = new LogicException('previous');
$error = new RuntimeException('oops Bearer abcsecret', 0, $previous);
check($client->captureException($error, ['url' => 'https://shop.test/checkout?private=abcsecret', 'context' => ['password' => 'abcsecret', 'ref' => 'checkout', 'token' => 'snt_live_secret'], 'user_id' => '42']), 'sending');
$event = $events[0];
check($event['url'] === 'https://shop.test/checkout' && $event['release'] === 'v1', 'context');
check(! str_contains(json_encode($event), 'abcsecret') && ! str_contains(json_encode($event), 'snt_live_secret'), 'redaction');
check($event['frames'][0]['file'] === __FILE__ && $event['exceptions'][0]['message'] === 'previous', 'trace and cause');
check($event['breadcrumbs'][0]['message'] === 'opened', 'breadcrumbs');
$client->clearBreadcrumbs();
check($client->captureException(new Error('')) && $events[1]['message'] === 'Error' && ! $events[1]['breadcrumbs'], 'errors');
check(! (new Client('https://sentinel.test', 'test', transport: fn () => throw new Exception('offline')))->captureException($error), 'offline');
check(! (new Client('', ''))->captureException($error), 'disabled');
$first = $client->sendTestAlert();
$second = $client->sendTestAlert();
check($first !== $second && $events[2]['fingerprint'] !== $events[3]['fingerprint'], 'unique alert');
check($events[2]['tags']['sentinel_test'] === 'true' && str_contains($first, $events[2]['message']), 'search reference');
foreach ([new Client('', ''), new Client('https://test.invalid', 'snt_web_demo'), new Client('https://test.invalid', 'snt_live_demo', transport: fn () => false)] as $invalid) {
    try {
        $invalid->sendTestAlert();
        throw new LogicException('Expected test failure');
    } catch (RuntimeException $error) {
        check(! str_contains($error->getMessage(), 'snt_'), 'no key in CLI output');
    }
}
echo 'PHP SDK OK '.PHP_VERSION.PHP_EOL;
