<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Model\Wire;

use Hryvinskyi\Llm\Api\Data\AnswerFactoryInterface;
use Hryvinskyi\Llm\Api\Data\AnswerInterface;
use Hryvinskyi\Llm\Api\Data\QuestionInterface;

/**
 * A yes/no question, which systemone calls `noul`.
 *
 * Asked as `{"type": "noul", "instructions": …}`; answered as an object whose `noul` is the probability of yes.
 * Anything else under the question's id is an unreadable answer.
 */
class NoulQuestion implements QuestionWireInterface
{
    public const TYPE = 'noul';
    public const ANSWER_KEY = 'noul';

    /**
     * @param AnswerFactoryInterface $answers
     * @param Probability $probability
     */
    public function __construct(
        private readonly AnswerFactoryInterface $answers,
        private readonly Probability $probability
    ) {
    }

    /**
     * @inheritDoc
     */
    public function asked(QuestionInterface $question): array
    {
        return ['type' => self::TYPE, 'instructions' => $question->getInstructions()];
    }

    /**
     * @inheritDoc
     */
    public function answer(QuestionInterface $question, mixed $sent): AnswerInterface
    {
        $fields = $sent instanceof \stdClass ? get_object_vars($sent) : [];
        $probability = $this->probability->of($fields[self::ANSWER_KEY] ?? null);

        return $probability === null
            ? $this->answers->unreadable($question->getId())
            : $this->answers->yesNo($question->getId(), $probability);
    }
}
