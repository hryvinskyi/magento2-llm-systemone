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
 * A question answered by choosing one of several options.
 *
 * Asked as `{"type": "choice", "instructions": …, "criteria": {option: criterion}}`; answered as an object whose
 * `probabilities` holds a number from 0 to 1 for every option offered. An option that was not offered, an offered
 * option without a number and a number outside 0–1 each make the whole answer unreadable: a partial set of
 * probabilities is never taken as the service's view of the choice. The service's own pick (`choice`) and its
 * `confidence` are not read: the verdict comes from the probabilities and the feature's thresholds.
 */
class ChoiceQuestion implements QuestionWireInterface
{
    public const TYPE = 'choice';
    public const ANSWER_KEY = 'probabilities';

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
        return [
            'type' => self::TYPE,
            'instructions' => $question->getInstructions(),
            'criteria' => $question->getCriteria(),
        ];
    }

    /**
     * @inheritDoc
     */
    public function answer(QuestionInterface $question, mixed $sent): AnswerInterface
    {
        $probabilities = $this->probabilities($question, $sent);

        return $probabilities === null
            ? $this->answers->unreadable($question->getId())
            : $this->answers->choice($question->getId(), $probabilities);
    }

    /**
     * A probability for every offered option and for nothing else; null when the answer does not hold that
     *
     * @param QuestionInterface $question
     * @param mixed $sent
     * @return array<string, float>|null
     */
    private function probabilities(QuestionInterface $question, mixed $sent): ?array
    {
        $fields = $sent instanceof \stdClass ? get_object_vars($sent) : [];
        $given = $fields[self::ANSWER_KEY] ?? null;
        if (!$given instanceof \stdClass) {
            return null;
        }
        $given = get_object_vars($given);
        $offered = $question->getCriteria();
        if (array_diff_key($given, $offered) !== []) {
            return null;
        }
        $read = [];
        foreach (array_keys($offered) as $option) {
            $probability = $this->probability->of($given[$option] ?? null);
            if ($probability === null) {
                return null;
            }
            $read[$option] = $probability;
        }

        return $read;
    }
}
