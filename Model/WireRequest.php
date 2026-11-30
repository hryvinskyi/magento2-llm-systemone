<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Model;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpMethod;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;

/**
 * The one systemone request: `POST <endpoint>/v1/systemone` with a JSON body.
 *
 * The credential goes into the `Authorization` header as a bearer token and nowhere else: not the path, not the
 * body. The path is fixed here; an endpoint a merchant types never chooses it.
 */
class WireRequest
{
    public const PATH = '/v1/systemone';
    public const JSON = 'application/json';

    /**
     * @param HttpRequestFactoryInterface $requests
     */
    public function __construct(
        private readonly HttpRequestFactoryInterface $requests
    ) {
    }

    /**
     * The request that sends a body over a connection
     *
     * @param ConnectionInterface $connection
     * @param string $body
     * @return HttpRequestInterface
     * @throws InvalidRequestException when the credential cannot be a header value; the message names no value
     */
    public function post(ConnectionInterface $connection, string $body): HttpRequestInterface
    {
        $headers = ['Content-Type' => self::JSON, 'Accept' => self::JSON];
        $credential = $connection->getCredential();
        if ($credential !== '') {
            $headers['Authorization'] = 'Bearer ' . $credential;
        }

        return $this->requests->create($connection, HttpMethod::Post, self::PATH, $headers, $body);
    }
}
