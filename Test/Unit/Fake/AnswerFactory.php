<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\AnswerFactoryInterface;
use Hryvinskyi\Llm\Api\Data\AnswerInterface;
use Hryvinskyi\Llm\Model\Data\Answer\ChoiceAnswer;
use Hryvinskyi\Llm\Model\Data\Answer\UnreadableAnswer;
use Hryvinskyi\Llm\Model\Data\Answer\YesNoAnswer;

/**
 * Creates the core's own answer values
 */
class AnswerFactory implements AnswerFactoryInterface
{
    /**
     * @inheritDoc
     */
    public function yesNo(string $questionId, float $probability): AnswerInterface
    {
        return new YesNoAnswer($questionId, $probability);
    }

    /**
     * @inheritDoc
     */
    public function choice(string $questionId, array $probabilities): AnswerInterface
    {
        return new ChoiceAnswer($questionId, $probabilities);
    }

    /**
     * @inheritDoc
     */
    public function unreadable(string $questionId): AnswerInterface
    {
        return new UnreadableAnswer($questionId);
    }
}
