<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Model;

use Hryvinskyi\Llm\Api\Data\QuestionFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionProbeInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;

/**
 * The connection test of a systemone provider: the cheapest real request, one yes/no question over a one-word
 * state, sent with the connection's model and credential exactly as a decision is.
 */
class SystemOneProbe implements ConnectionProbeInterface
{
    public const STATE = 'Hello';
    public const QUESTION_ID = 'greeting';
    public const INSTRUCTIONS = 'Is this text a greeting?';

    /**
     * @param QuestionFactoryInterface $questions
     * @param RequestBody $requestBody
     * @param WireRequest $wireRequest
     */
    public function __construct(
        private readonly QuestionFactoryInterface $questions,
        private readonly RequestBody $requestBody,
        private readonly WireRequest $wireRequest
    ) {
    }

    /**
     * @inheritDoc
     */
    public function probe(ConnectionInterface $connection): HttpRequestInterface
    {
        $question = $this->questions->yesNo(self::QUESTION_ID, self::INSTRUCTIONS);

        return $this->wireRequest->post(
            $connection,
            $this->requestBody->body(self::STATE, $connection->getModel(), [$question])
        );
    }
}
