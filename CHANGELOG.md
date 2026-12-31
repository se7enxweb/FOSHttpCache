Changelog
=========

1.4.6.1
-------

* The package is `se7enxweb/friendsofsymfony-http-cache`. It has the classes of `friendsofsymfony/http-cache` 1.4 and
  cannot be installed next to it. Packages that need it require it by this name.
* [Symfony HttpCache] Fixed
  [GHSA-wgcm-9hf2-993w](https://github.com/FriendsOfSymfony/FOSHttpCache/security/advisories/GHSA-wgcm-9hf2-993w):
  In long-running processes, `UserContextSubscriber` reused the user context
  hash of the first request for all following requests. `CacheEvent` has the
  request type; an own cache class that creates the event for
  `Events::PRE_HANDLE` should pass it as the third argument, so that the hash
  is looked up once for a page and its sub-requests.
* [Symfony HttpCache] Fixed `PurgeSubscriber` and `RefreshSubscriber` allowing
  requests from any client when a proxy on an allowed IP, by default
  `127.0.0.1`, forwards them. A request with an `X-Forwarded-For` or
  `Forwarded` header is only allowed if it comes from a trusted proxy, that
  header is trusted and the IP of the client is allowed. If you send
  invalidation requests through a proxy, call `Request::setTrustedProxies` in
  your front controller before the cache handles the request.

1.4.6
-----

* [Symfony HttpCache] Added a neutral "Bad Request" body to user hash mismatch
  response to have something searchable in the code when debugging.

1.4.5
-----

* Symfony user context: You can now also specify which headers are used for
  authentication to detect anonymous requests. By default, the headers are the
  previously hardcoded `Authorization`, `HTTP_AUTHORIZATION` and
  `PHP_AUTH_USER`.

1.4.4
-----

* Avoid problem with [http_method_override](http://symfony.com/doc/current/reference/configuration/framework.html#configuration-framework-http-method-override).

1.4.3
-----

* Avoid warning about `count(null)` in PHP 7.2.

1.4.2
-----

* The TagHandler constructor now accepts a ``headerLenght`` argument which will
  cause it's ``invalidateTags`` function to invalidate in batches if the header
  length exceeds this value.

1.3.3
-----

* **2015-05-08** Added a client for the Symfony built-in HttpCache

1.3.0
-----

* Added [TagHandler](http://foshttpcache.readthedocs.org/en/latest/invalidation-handlers.html#tag-handler).
* It is no longer possible to change the event dispatcher of the
  CacheInvalidator once its instantiated. If you need a custom dispatcher, set
  it right after creating the invalidator instance.
* Deprecated `CacheInvalidator::addSubscriber` in favor of either using the event
  dispatcher instance you inject or doing `getEventDispatcher()->addSubscriber($subscriber)`.

1.2.0
-----

* **2014-12-05** Added support for the symfony/http-kernel component reverse proxy HttpCache.

1.1.2
-----

* **2014-11-17** Fixed documentation for user context varnish configuration to also work when
  client omits the `Accept` HTTP header.
