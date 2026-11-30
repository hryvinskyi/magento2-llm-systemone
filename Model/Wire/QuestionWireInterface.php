<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Model\Wire;

use Hryvinskyi\Llm\Api\Data\AnswerInterface;
use Hryvinskyi\Llm\Api\Data\QuestionInterface;

/**
 * How one kind of question is put to a systemone service and how its answer is read back.
 *
 * One implementation per question kind, collected by QuestionWires under the kind's value.
 */
interface QuestionWireInterface
{
    /**
     * The question as the request carries it under its id
     *
     * @param QuestionInterface $question
     * @return array{type: string, instructions: string, criteria?: array<string, string>}
     */
    public function asked(QuestionInterface $question): array;

    /**
     * The answer to the question, read from what the service sent under its id
     *
     * Anything that cannot be read becomes an unreadable answer; it never throws for what the service sent.
     *
     * @param QuestionInterface $question
     * @param mixed $sent the decoded JSON value under the question's id; null when there was none
     * @return AnswerInterface
     */
    public function answer(QuestionInterface $question, mixed $sent): AnswerInterface;
}
