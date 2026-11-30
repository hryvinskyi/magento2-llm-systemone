<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Test\Unit;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterface;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Hryvinskyi\Llm\Model\Data\Connection;
use Hryvinskyi\Llm\Model\Data\DecisionRequest;
use Hryvinskyi\Llm\Model\Data\Thresholds;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;
use Hryvinskyi\Llm\Model\Protocol\ExchangeEndings;
use Hryvinskyi\Llm\Model\Protocol\TokenCounts;
use Hryvinskyi\Llm\Model\Provider\Provider;
use Hryvinskyi\Llm\Model\Transport\HttpExchange;
use Hryvinskyi\LlmSystemOne\Model\AnswerReader;
use Hryvinskyi\LlmSystemOne\Model\RequestBody;
use Hryvinskyi\LlmSystemOne\Model\SystemOneProtocol;
use Hryvinskyi\LlmSystemOne\Model\Wire\ChoiceQuestion;
use Hryvinskyi\LlmSystemOne\Model\Wire\NoulQuestion;
use Hryvinskyi\LlmSystemOne\Model\Wire\Probability;
use Hryvinskyi\LlmSystemOne\Model\Wire\QuestionWires;
use Hryvinskyi\LlmSystemOne\Model\WireRequest;
use Hryvinskyi\LlmSystemOne\Test\Unit\Fake\AnswerFactory;
use Hryvinskyi\LlmSystemOne\Test\Unit\Fake\DecisionResultFactory;
use Hryvinskyi\LlmSystemOne\Test\Unit\Fake\ExchangeEndingFactory;
use Hryvinskyi\LlmSystemOne\Test\Unit\Fake\HttpRequestFactory;
use Hryvinskyi\LlmSystemOne\Test\Unit\Fake\QuestionFactory;
use Hryvinskyi\LlmSystemOne\Test\Unit\Fake\RecordingTransport;
use Hryvinskyi\LlmSystemOne\Test\Unit\Fake\UsageFactory;

/**
 * Builds the module's classes from their real collaborators and the core's own values, with a recording transport
 * in place of the network.
 *
 * The connection is the hosted provider's: `https://jev-ai.pro/api`, model `jev-latest`, credential key().
 */
trait SystemOneFixture
{
    /**
     * A credential no test may find anywhere but in the Authorization header
     *
     * @return string
     */
    private static function key(): string
    {
        return 'sk-unit-systemone-7f3a9c';
    }

    /**
     * The wires of both question kinds
     *
     * @return QuestionWires
     */
    private function wires(): QuestionWires
    {
        $answers = new AnswerFactory();
        $probability = new Probability();

        return new QuestionWires([
            'yes_no' => new NoulQuestion($answers, $probability),
            'choice' => new ChoiceQuestion($answers, $probability),
        ]);
    }

    /**
     * The request body builder
     *
     * @return RequestBody
     */
    private function requestBody(): RequestBody
    {
        return new RequestBody($this->wires());
    }

    /**
     * The request builder
     *
     * @return WireRequest
     */
    private function wireRequest(): WireRequest
    {
        return new WireRequest(new HttpRequestFactory());
    }

    /**
     * The adapter over a transport
     *
     * @param RecordingTransport $transport
     * @return SystemOneProtocol
     */
    private function protocol(RecordingTransport $transport): SystemOneProtocol
    {
        return new SystemOneProtocol(
            $transport,
            $this->requestBody(),
            $this->wireRequest(),
            new ExchangeEndings(new ExchangeEndingFactory()),
            new AnswerReader($this->wires(), new ExchangeEndingFactory(), new TokenCounts()),
            new DecisionResultFactory(),
            new UsageFactory(),
            new TokenCounts()
        );
    }

    /**
     * A connection to the hosted provider
     *
     * @param string $credential empty for key()
     * @return ConnectionInterface
     */
    private function connection(string $credential = ''): ConnectionInterface
    {
        $provider = new Provider(
            new EndpointRules(),
            'jev',
            'Jev',
            'systemone',
            [Ability::Decision],
            'https://jev-ai.pro/api',
            'jev-latest',
            true,
            false
        );

        return new Connection(
            $provider,
            'https://jev-ai.pro/api',
            'jev-latest',
            $credential !== '' ? $credential : self::key()
        );
    }

    /**
     * The default thresholds
     *
     * @return ThresholdsInterface
     */
    private function thresholds(): ThresholdsInterface
    {
        return new Thresholds(0.85, 0.15);
    }

    /**
     * A yes/no question
     *
     * @param string $id
     * @param string $instructions
     * @return QuestionInterface
     */
    private function yesNo(string $id, string $instructions = 'Is it a complaint?'): QuestionInterface
    {
        return (new QuestionFactory())->yesNo($id, $instructions);
    }

    /**
     * A choice
     *
     * @param string $id
     * @param array<string, string> $criteria
     * @param string $instructions
     * @return QuestionInterface
     */
    private function choice(
        string $id,
        array $criteria = ['refund' => 'Asks for money back.', 'repair' => 'Asks for a repair.'],
        string $instructions = 'What does the customer want?'
    ): QuestionInterface {
        return (new QuestionFactory())->choice($id, $instructions, $criteria);
    }

    /**
     * A decision request
     *
     * @param list<QuestionInterface> $questions
     * @param string $state
     * @return DecisionRequestInterface
     */
    private function request(array $questions, string $state = 'The parcel arrived late.'): DecisionRequestInterface
    {
        return new DecisionRequest($state, $questions);
    }

    /**
     * An exchange the transport received in full
     *
     * @param int $status
     * @param string $body
     * @param int $attempts
     * @return HttpExchangeInterface
     */
    private function delivered(int $status, string $body, int $attempts = 1): HttpExchangeInterface
    {
        return new HttpExchange($status, $body, ['content-type' => 'application/json'], $attempts, 'status ' . $status);
    }

    /**
     * An exchange the transport could not complete
     *
     * @param TransportFailure $failure
     * @param int $attempts
     * @return HttpExchangeInterface
     */
    private function failed(TransportFailure $failure, int $attempts = 1): HttpExchangeInterface
    {
        return new HttpExchange(0, '', [], $attempts, $failure->value, $failure);
    }

    /**
     * A JSON document
     *
     * @param array<mixed> $value
     * @return string
     */
    private static function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
