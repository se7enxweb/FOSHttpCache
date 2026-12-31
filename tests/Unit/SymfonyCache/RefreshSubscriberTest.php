<?php

/*
 * This file is part of the FOSHttpCache package.
 *
 * (c) FriendsOfSymfony <http://friendsofsymfony.github.com/>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FOS\HttpCache\Tests\Unit\SymfonyCache;

use FOS\HttpCache\SymfonyCache\CacheEvent;
use FOS\HttpCache\SymfonyCache\RefreshSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcher;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpCache\HttpCache;

class RefreshSubscriberTest extends TestCase
{
    /**
     * @var HttpCache
     */
    private $kernel;

    protected function setUp(): void
    {
        $this->kernel = $this->createMock('FOS\HttpCache\SymfonyCache\CacheInvalidationInterface');
    }

    protected function tearDown(): void
    {
        Request::setTrustedProxies(array(), Request::HEADER_X_FORWARDED_ALL);
    }

    public function testRefreshAllowed()
    {
        $request = Request::create('http://example.com/foo');
        $request->headers->addCacheControlDirective('no-cache');
        $response = new Response('Test response');
        $event = new CacheEvent($this->kernel, $request);

        $this->kernel->expects($this->once())
            ->method('fetch')
            ->with($request)
            ->will($this->returnValue($response))
        ;

        $refreshSubscriber = new RefreshSubscriber();
        $refreshSubscriber->handleRefresh($event);

        $this->assertSame($response, $event->getResponse());
    }

    public function testRefreshForbiddenMatcher()
    {
        $this->kernel->expects($this->never())
            ->method('fetch')
        ;

        $matcher = new RequestMatcher('/forbidden');
        $refreshSubscriber = new RefreshSubscriber(array('refresh_client_matcher' => $matcher));
        $request = Request::create('http://example.com/foo');
        $request->headers->addCacheControlDirective('no-cache');
        $event = new CacheEvent($this->kernel, $request);

        $refreshSubscriber->handleRefresh($event);

        $this->assertNull($event->getResponse());
    }

    public function testRefreshForbiddenIp()
    {
        $this->kernel->expects($this->never())
            ->method('fetch')
        ;

        $refreshSubscriber = new RefreshSubscriber(array('refresh_client_ips' => '1.2.3.4'));
        $request = Request::create('http://example.com/foo');
        $request->headers->addCacheControlDirective('no-cache');
        $event = new CacheEvent($this->kernel, $request);

        $refreshSubscriber->handleRefresh($event);
        $this->assertNull($event->getResponse());
    }

    public function testRefreshForwarded()
    {
        $this->kernel->expects($this->never())
            ->method('fetch')
        ;

        $request = Request::create('http://example.com/foo');
        $request->headers->addCacheControlDirective('no-cache');
        $request->headers->set('X-Forwarded-For', '1.2.3.4');
        $event = new CacheEvent($this->kernel, $request);

        $refreshSubscriber = new RefreshSubscriber();
        $refreshSubscriber->handleRefresh($event);

        $this->assertNull($event->getResponse());
    }

    /**
     * Configuring the method to something else should make this subscriber skip the request.
     */
    public function testUnsafe()
    {
        $this->kernel->expects($this->never())
            ->method('fetch')
        ;

        $refreshSubscriber = new RefreshSubscriber();
        $request = Request::create('http://example.com/foo', 'POST');
        $request->headers->addCacheControlDirective('no-cache');
        $event = new CacheEvent($this->kernel, $request);

        $refreshSubscriber->handleRefresh($event);

        $this->assertNull($event->getResponse());
    }

    /**
     * Refresh only happens if no-cache is sent.
     */
    public function testNoRefresh()
    {
        $this->kernel->expects($this->never())
            ->method('fetch')
        ;

        $refreshSubscriber = new RefreshSubscriber();
        $request = Request::create('http://example.com/foo');
        $event = new CacheEvent($this->kernel, $request);

        $refreshSubscriber->handleRefresh($event);

        $this->assertNull($event->getResponse());
    }

    public function testInvalidConfiguration()
    {
        $this->expectException('InvalidArgumentException');
        $this->expectExceptionMessage('does not exist');

        new RefreshSubscriber(array('purge_client_ip' => '1.2.3.4'));
    }
}
