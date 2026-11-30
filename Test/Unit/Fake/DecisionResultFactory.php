<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Model\Data\DecisionResult;
use Hryvinskyi\Llm\Model\Data\Usage;

/**
 * Creates the core's own result value, which refuses an answered result that does not fit its request
 */
class DecisionResultFactory implements DecisionResultFactoryInterface
{
    /**
     * @inheritDoc
     */
    public function answered(
        DecisionRequestInterface $request,
        array $answers,
        ThresholdsInterface $thresholds,
        UsageInterface $usage,
        string $provider,
        string $model,
        bool $estimated
    ): DecisionResultInterface {
        return new DecisionResult(
            Outcome::Answered,
            $thresholds,
            $usage,
            $answers,
            $provider,
            $model,
            $estimated,
            request: $request
        );
    }

    /**
     * @inheritDoc
     */
    public function unanswered(
        Outcome $outcome,
        ThresholdsInterface $thresholds,
        string $provider = '',
        string $model = '',
        ?UsageInterface $usage = null,
        string $reason = ''
    ): DecisionResultInterface {
        return new DecisionResult(
            $outcome,
            $thresholds,
            $usage ?? new Usage(0, 0, 0),
            [],
            $provider,
            $model,
            reason: $reason
        );
    }
}
