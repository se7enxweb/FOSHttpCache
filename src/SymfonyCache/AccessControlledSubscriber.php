<?php

/*
 * This file is part of the FOSHttpCache package.
 *
 * (c) FriendsOfSymfony <http://friendsofsymfony.github.com/>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FOS\HttpCache\SymfonyCache;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcher;

/**
 * Base class for handlers for the symfony built-in HttpCache that need access
 * control on requests.
 *
 * @author David Buchmann <mail@davidbu.ch>
 *
 * {@inheritdoc}
 */
abstract class AccessControlledSubscriber implements EventSubscriberInterface
{
    /**
     * @var RequestMatcher
     */
    private $requestMatcher;

    /**
     * @var bool whether access is granted by client IP rather than by a custom request matcher
     */
    private $matchClientIp = false;

    /**
     * Initializes this subscriber with either a request matcher or an IP or
     * list of IPs.
     *
     * Only one of request matcher or IPs may be a non-null value. If you use a
     * RequestMatcher, configure your IPs into it.
     *
     * If neither parameter is set, the filter is IP 127.0.0.1
     *
     * @param RequestMatcher|null  $requestMatcher request matcher configured to only match allowed requests
     * @param string|string[]|null $ips            IP or list of IPs that are allowed to send requests
     *
     * @throws \InvalidArgumentException if both $requestMatcher and $ips are set
     */
    public function __construct(RequestMatcher $requestMatcher = null, $ips = null)
    {
        if ($requestMatcher && $ips) {
            throw new \InvalidArgumentException('You may not set both a request matcher and an IP.');
        }
        if (!$requestMatcher) {
            $this->matchClientIp = true;
            $requestMatcher = new RequestMatcher(null, null, null, $ips ?: '127.0.0.1');
        }

        $this->requestMatcher = $requestMatcher;
    }

    /**
     * Check whether the request is allowed.
     *
     * @param Request $request the request to check
     *
     * @return bool whether access is granted
     */
    protected function isRequestAllowed(Request $request)
    {
        if ($this->matchClientIp && !$this->isClientIpKnown($request)) {
            return false;
        }

        return $this->requestMatcher->matches($request);
    }

    /**
     * Check whether the client IP of the request is the one of the client, not of a proxy.
     *
     * A forwarded request must come from a trusted proxy, with a trusted header for the client IP. The cache usually
     * runs before the kernel configures the trusted proxies.
     *
     * @param Request $request
     *
     * @return bool
     */
    private function isClientIpKnown(Request $request)
    {
        $isTrustedProxy = IpUtils::checkIp((string) $request->server->get('REMOTE_ADDR'), Request::getTrustedProxies());

        foreach (array('X-Forwarded-For', 'Forwarded') as $header) {
            if ($request->headers->has($header) && !($isTrustedProxy && $this->isTrustedHeader($header))) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param string $header "X-Forwarded-For" or "Forwarded"
     *
     * @return bool
     */
    private function isTrustedHeader($header)
    {
        $class = 'Symfony\Component\HttpFoundation\Request';
        $isForwarded = 'Forwarded' === $header;

        // Symfony 3.3 and later
        if (method_exists($class, 'getTrustedHeaderSet')) {
            return (bool) (Request::getTrustedHeaderSet() & ($isForwarded ? Request::HEADER_FORWARDED : Request::HEADER_X_FORWARDED_FOR));
        }

        // Symfony 2.3 does not know the Forwarded header
        if ($isForwarded && !defined($class.'::HEADER_FORWARDED')) {
            return false;
        }

        $name = Request::getTrustedHeaderName($isForwarded ? Request::HEADER_FORWARDED : Request::HEADER_CLIENT_IP);

        return 0 === strcasecmp(str_replace('_', '-', (string) $name), $header);
    }
}
