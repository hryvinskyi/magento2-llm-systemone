<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\QuestionFactoryInterface;
use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\Llm\Api\Data\QuestionKind;
use Hryvinskyi\Llm\Model\Data\Question;

/**
 * Creates the core's own question value
 */
class QuestionFactory implements QuestionFactoryInterface
{
    /**
     * @inheritDoc
     */
    public function yesNo(string $id, string $instructions): QuestionInterface
    {
        return new Question($id, QuestionKind::YesNo, $instructions);
    }

    /**
     * @inheritDoc
     */
    public function choice(string $id, string $instructions, array $criteria): QuestionInterface
    {
        return new Question($id, QuestionKind::Choice, $instructions, $criteria);
    }
}
