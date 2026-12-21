<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\EventSubscriber\TrailingSlashSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

final class TrailingSlashSubscriberTest extends TestCase
{
    public function testSubscribesToKernelRequest(): void
    {
        $events = TrailingSlashSubscriber::getSubscribedEvents();

        self::assertArrayHasKey(KernelEvents::REQUEST, $events);
        self::assertSame(['onRequest', 64], $events[KernelEvents::REQUEST]);
    }

    public function testRedirectsTrailingSlashWith301(): void
    {
        $subscriber = new TrailingSlashSubscriber();
        $event = $this->makeEvent(Request::create('/full/'));

        $subscriber->onRequest($event);

        $response = $event->getResponse();
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(301, $response->getStatusCode());
        self::assertSame('http://localhost/full', $response->getTargetUrl());
    }

    public function testPreservesQueryStringWhenRedirecting(): void
    {
        $subscriber = new TrailingSlashSubscriber();
        $event = $this->makeEvent(Request::create('/sched/?group=B14U&open=1'));

        $subscriber->onRequest($event);

        $response = $event->getResponse();
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(301, $response->getStatusCode());
        self::assertSame('http://localhost/sched?group=B14U&open=1', $response->getTargetUrl());
    }

    public function testLeavesRootPathAlone(): void
    {
        $subscriber = new TrailingSlashSubscriber();
        $event = $this->makeEvent(Request::create('/'));

        $subscriber->onRequest($event);

        self::assertNull($event->getResponse());
    }

    public function testLeavesPathWithoutTrailingSlashAlone(): void
    {
        $subscriber = new TrailingSlashSubscriber();
        $event = $this->makeEvent(Request::create('/full'));

        $subscriber->onRequest($event);

        self::assertNull($event->getResponse());
    }

    public function testIgnoresSubRequests(): void
    {
        $subscriber = new TrailingSlashSubscriber();
        $event = $this->makeEvent(
            Request::create('/full/'),
            HttpKernelInterface::SUB_REQUEST,
        );

        $subscriber->onRequest($event);

        self::assertNull($event->getResponse());
    }

    private function makeEvent(Request $request, int $type = HttpKernelInterface::MAIN_REQUEST): RequestEvent
    {
        $kernel = $this->createStub(HttpKernelInterface::class);

        return new RequestEvent($kernel, $request, $type);
    }
}
