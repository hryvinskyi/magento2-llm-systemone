<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Model;

use Hryvinskyi\Llm\Api\Data\AnswerInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\UsageFactoryInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\DecisionProtocolInterface;
use Hryvinskyi\Llm\Api\Protocol\ExchangeEndingsInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpTransportInterface;
use Hryvinskyi\Llm\Api\Protocol\TokenCountsInterface;

/**
 * Answers typed questions through a systemone service: `POST <endpoint>/v1/systemone`.
 *
 * - Before anything is sent the service's bounds are kept (RequestBody): a state that is too large, or a single
 *   question that cannot fit beside it, ends the decision as `failed` (`state_too_large`, `question_too_large`)
 *   with nothing sent; a decision over the
 *   question or body bound is split by questions into several requests.
 * - Each request goes through the core's transport; each exchange is read in two steps: the transport's failures
 *   and the statuses by the core's exchange endings, then a 200 body by AnswerReader. The first part that is not
 *   answered ends the decision with that part's outcome, its reason code and the usage spent so far, and the
 *   parts after it are not sent. Every reason is a fixed code; nothing the service wrote becomes a reason.
 * - A decision whose every part answered is answered: the answers merged in question order, the tokens and the
 *   requests (the transport's attempts) summed within what the call journal can hold, and the model the first
 *   part named.
 * It throws for nothing a network or the service can do: every exchange becomes an outcome. It holds nothing
 * between calls, and the credential reaches the request header only.
 */
class SystemOneProtocol implements DecisionProtocolInterface
{
    /**
     * @param HttpTransportInterface $transport
     * @param RequestBody $requestBody
     * @param WireRequest $wireRequest
     * @param ExchangeEndingsInterface $endings
     * @param AnswerReader $reader
     * @param DecisionResultFactoryInterface $results
     * @param UsageFactoryInterface $usages
     * @param TokenCountsInterface $tokens
     */
    public function __construct(
        private readonly HttpTransportInterface $transport,
        private readonly RequestBody $requestBody,
        private readonly WireRequest $wireRequest,
        private readonly ExchangeEndingsInterface $endings,
        private readonly AnswerReader $reader,
        private readonly DecisionResultFactoryInterface $results,
        private readonly UsageFactoryInterface $usages,
        private readonly TokenCountsInterface $tokens
    ) {
    }

    /**
     * @inheritDoc
     */
    public function decide(
        ConnectionInterface $connection,
        DecisionRequestInterface $request,
        ThresholdsInterface $thresholds
    ): DecisionResultInterface {
        $provider = $connection->getProvider()->getCode();
        $model = $connection->getModel();
        try {
            $parts = $this->requestBody->parts($request->getState(), $model, $request->getQuestions());
        } catch (OversizedRequestException $oversized) {
            return $this->results->unanswered(
                Outcome::Failed,
                $thresholds,
                $provider,
                $model,
                null,
                $oversized->getReason()
            );
        }

        $answers = [];
        $inputTokens = 0;
        $outputTokens = 0;
        $requests = 0;
        $answeredBy = '';
        foreach ($parts as $part) {
            $exchange = $this->transport->send($this->wireRequest->post($connection, $part['body']));
            $read = $this->reader->read(
                $exchange->getBody(),
                $part['questions'],
                $model,
                $connection->getCredential()
            );
            $inputTokens = $this->tokens->sum([$inputTokens, $read['inputTokens']]);
            $outputTokens = $this->tokens->sum([$outputTokens, $read['outputTokens']]);
            $requests += $exchange->getAttempts();
            $ending = $this->endings->endingOf($exchange) ?? $read['ending'];
            if ($ending !== null) {
                return $this->results->unanswered(
                    $ending->getOutcome(),
                    $thresholds,
                    $provider,
                    $model,
                    $this->spent($inputTokens, $outputTokens, $requests),
                    $ending->getReason()
                );
            }
            $answers = $this->merged($answers, $read['answers']);
            $answeredBy = $answeredBy !== '' ? $answeredBy : $read['model'];
        }

        return $this->results->answered(
            $request,
            $answers,
            $thresholds,
            $this->spent($inputTokens, $outputTokens, $requests),
            $provider,
            $answeredBy,
            false
        );
    }

    /**
     * The answers so far followed by a part's, which asks questions no earlier part asked
     *
     * @param array<string,AnswerInterface> $answers
     * @param array<string,AnswerInterface> $partAnswers
     * @return array<string,AnswerInterface>
     */
    private function merged(array $answers, array $partAnswers): array
    {
        foreach ($partAnswers as $questionId => $answer) {
            $answers[$questionId] = $answer;
        }

        return $answers;
    }

    /**
     * What the decision spent
     *
     * @param int $inputTokens
     * @param int $outputTokens
     * @param int $requests
     * @return UsageInterface
     */
    private function spent(int $inputTokens, int $outputTokens, int $requests): UsageInterface
    {
        return $this->usages->create($inputTokens, $outputTokens, $requests);
    }
}
