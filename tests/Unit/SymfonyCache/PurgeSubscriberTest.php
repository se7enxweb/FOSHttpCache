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
use FOS\HttpCache\SymfonyCache\PurgeSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcher;
use Symfony\Component\HttpKernel\HttpCache\HttpCache;

class PurgeSubscriberTest extends TestCase
{
    /**
     * @var HttpCache
     */
    private $kernel;

    protected function setUp(): void
    {
        $this->kernel = $this
            ->getMockBuilder('FOS\HttpCache\SymfonyCache\CacheInvalidationInterface')
            ->disableOriginalConstructor()
            ->getMock()
        ;
    }

    protected function tearDown(): void
    {
        Request::setTrustedProxies(array(), Request::HEADER_X_FORWARDED_ALL);
    }

    public function testPurgeAllowed()
    {
        $store = $this->createMock('Symfony\Component\HttpKernel\HttpCache\StoreInterface');
        $store->expects($this->once())
            ->method('purge')
            ->with('http://example.com/foo')
            ->will($this->returnValue(true))
        ;
        $this->kernel->expects($this->once())
            ->method('getStore')
            ->with()
            ->will($this->returnValue($store))
        ;

        $purgeSubscriber = new PurgeSubscriber();
        $request = Request::create('http://example.com/foo', 'PURGE');
        $event = new CacheEvent($this->kernel, $request);

        $purgeSubscriber->handlePurge($event);
        $response = $event->getResponse();

        $this->assertInstanceOf('Symfony\\Component\\HttpFoundation\\Response', $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testPurgeAllowedMiss()
    {
        $store = $this->createMock('Symfony\Component\HttpKernel\HttpCache\StoreInterface');
        $store->expects($this->once())
            ->method('purge')
            ->with('http://example.com/foo')
            ->will($this->returnValue(false))
        ;
        $this->kernel->expects($this->once())
            ->method('getStore')
            ->with()
            ->will($this->returnValue($store))
        ;

        $purgeSubscriber = new PurgeSubscriber();
        $request = Request::create('http://example.com/foo', 'PURGE');
        $event = new CacheEvent($this->kernel, $request);

        $purgeSubscriber->handlePurge($event);
        $response = $event->getResponse();

        $this->assertInstanceOf('Symfony\\Component\\HttpFoundation\\Response', $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testPurgeForbiddenMatcher()
    {
        $this->kernel->expects($this->never())
            ->method('getStore')
        ;

        $matcher = new RequestMatcher('/forbidden');
        $purgeSubscriber = new PurgeSubscriber(array('purge_client_matcher' => $matcher));
        $request = Request::create('http://example.com/foo', 'PURGE');
        $event = new CacheEvent($this->kernel, $request);

        $purgeSubscriber->handlePurge($event);
        $response = $event->getResponse();

        $this->assertInstanceOf('Symfony\\Component\\HttpFoundation\\Response', $response);
        $this->assertSame(400, $response->getStatusCode());
    }

    public function testPurgeForbiddenIp()
    {
        $this->kernel->expects($this->never())
            ->method('getStore')
        ;

        $purgeSubscriber = new PurgeSubscriber(array('purge_client_ips' => '1.2.3.4'));
        $request = Request::create('http://example.com/foo', 'PURGE');
        $event = new CacheEvent($this->kernel, $request);

        $purgeSubscriber->handlePurge($event);
        $response = $event->getResponse();

        $this->assertInstanceOf('Symfony\\Component\\HttpFoundation\\Response', $response);
        $this->assertSame(400, $response->getStatusCode());
    }

    /**
     * @dataProvider provideForwardedRequests
     */
    public function testPurgeForwarded($expectedStatus, array $headers, array $trustedProxies = array(), $trustedHeaders = Request::HEADER_X_FORWARDED_ALL)
    {
        Request::setTrustedProxies($trustedProxies, $trustedHeaders);

        $store = $this->createMock('Symfony\Component\HttpKernel\HttpCache\StoreInterface');
        $store->expects(200 === $expectedStatus ? $this->once() : $this->never())
            ->method('purge')
            ->will($this->returnValue(true))
        ;
        $this->kernel->expects($this->any())
            ->method('getStore')
            ->will($this->returnValue($store))
        ;

        $request = Request::create('http://example.com/foo', 'PURGE');
        $request->headers->add($headers);
        $event = new CacheEvent($this->kernel, $request);

        $purgeSubscriber = new PurgeSubscriber();
        $purgeSubscriber->handlePurge($event);

        $this->assertSame($expectedStatus, $event->getResponse()->getStatusCode());
    }

    public function provideForwardedRequests()
    {
        return array(
            'no trusted proxy' => array(400, array('X-Forwarded-For' => '1.2.3.4')),
            'no trusted proxy, Forwarded header' => array(400, array('Forwarded' => 'for=1.2.3.4')),
            'no trusted proxy, client names an allowed address' => array(400, array('X-Forwarded-For' => '127.0.0.1')),
            'another proxy is trusted' => array(400, array('X-Forwarded-For' => '1.2.3.4'), array('10.0.0.1')),
            'trusted proxy, other client' => array(400, array('X-Forwarded-For' => '1.2.3.4'), array('127.0.0.1')),
            'trusted proxy, client names an allowed address' => array(400, array('X-Forwarded-For' => '127.0.0.1, 1.2.3.4'), array('127.0.0.1')),
            'trusted proxy, header not trusted' => array(400, array('Forwarded' => 'for=1.2.3.4'), array('127.0.0.1')),
            'trusted proxy, allowed client' => array(200, array('X-Forwarded-For' => '127.0.0.1'), array('127.0.0.1')),
            'trusted proxy, allowed client, Forwarded header' => array(200, array('Forwarded' => 'for=127.0.0.1'), array('127.0.0.1'), Request::HEADER_FORWARDED),
        );
    }

    /**
     * A request matcher decides alone, as before.
     */
    public function testPurgeForwardedWithMatcher()
    {
        $store = $this->createMock('Symfony\Component\HttpKernel\HttpCache\StoreInterface');
        $store->expects($this->once())->method('purge')->will($this->returnValue(true));
        $this->kernel->expects($this->once())->method('getStore')->will($this->returnValue($store));

        $request = Request::create('http://example.com/foo', 'PURGE');
        $request->headers->set('X-Forwarded-For', '1.2.3.4');
        $event = new CacheEvent($this->kernel, $request);

        $purgeSubscriber = new PurgeSubscriber(array('purge_client_matcher' => new RequestMatcher('/foo')));
        $purgeSubscriber->handlePurge($event);

        $this->assertSame(200, $event->getResponse()->getStatusCode());
    }

    /**
     * Configuring the method to something else should make this subscriber skip the request.
     */
    public function testOtherMethod()
    {
        $this->kernel->expects($this->never())
            ->method('getStore')
        ;
        $matcher = $this->createMock('Symfony\Component\HttpFoundation\RequestMatcher');
        $matcher->expects($this->never())
            ->method('matches')
        ;

        $purgeSubscriber = new PurgeSubscriber(array(
            'purge_client_matcher' => $matcher,
            'purge_method' => 'FOO',
        ));
        $request = Request::create('http://example.com/foo', 'PURGE');
        $event = new CacheEvent($this->kernel, $request);

        $purgeSubscriber->handlePurge($event);
        $this->assertNull($event->getResponse());
    }

    public function testInvalidConfiguration()
    {
        $this->expectException('InvalidArgumentException');
        $this->expectExceptionMessage('does not exist');

        new PurgeSubscriber(array('purge_client_ip' => '1.2.3.4'));
    }
}
