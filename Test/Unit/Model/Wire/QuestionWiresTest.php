<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Test\Unit\Model\Wire;

use Hryvinskyi\Llm\Api\Data\QuestionKind;
use Hryvinskyi\LlmSystemOne\Model\Wire\ChoiceQuestion;
use Hryvinskyi\LlmSystemOne\Model\Wire\NoulQuestion;
use Hryvinskyi\LlmSystemOne\Model\Wire\Probability;
use Hryvinskyi\LlmSystemOne\Model\Wire\QuestionWires;
use Hryvinskyi\LlmSystemOne\Test\Unit\Fake\AnswerFactory;
use PHPUnit\Framework\TestCase;

/**
 * The pool of wires: every question kind has one, or the pool is not built
 */
class QuestionWiresTest extends TestCase
{
    public function testEachKindHasItsWire(): void
    {
        $noul = new NoulQuestion(new AnswerFactory(), new Probability());
        $choice = new ChoiceQuestion(new AnswerFactory(), new Probability());

        $wires = new QuestionWires(['yes_no' => $noul, 'choice' => $choice]);

        self::assertSame($noul, $wires->of(QuestionKind::YesNo));
        self::assertSame($choice, $wires->of(QuestionKind::Choice));
    }

    public function testAKindWithoutAWireFailsWhenThePoolIsBuilt(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"choice"');

        new QuestionWires(['yes_no' => new NoulQuestion(new AnswerFactory(), new Probability())]);
    }

    public function testAnItemThatIsNotAWireFailsWhenThePoolIsBuilt(): void
    {
        $this->expectException(\LogicException::class);

        new QuestionWires([
            'yes_no' => new NoulQuestion(new AnswerFactory(), new Probability()),
            'choice' => new \stdClass(),
        ]);
    }
}
