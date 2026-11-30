<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Test\Unit\Model;

use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\LlmSystemOne\Model\OversizedRequestException;
use Hryvinskyi\LlmSystemOne\Test\Unit\SystemOneFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The bodies of a decision: the token estimate, the two bounds and the split by questions
 */
class RequestBodyTest extends TestCase
{
    use SystemOneFixture;

    /**
     * @param string $state
     * @param int $expected
     */
    #[DataProvider('estimates')]
    public function testTheEstimateCountsFromTheStatesBytes(string $state, int $expected): void
    {
        self::assertSame($expected, $this->requestBody()->estimatedTokens($state));
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function estimates(): array
    {
        return [
            'one ASCII byte' => ['a', 1],
            'three ASCII bytes' => ['abc', 2],
            'sixty thousand ASCII bytes' => [str_repeat('a', 60000), 20001],
            'two-byte letters count a token per byte' => [str_repeat('ї', 10), 21],
            'three-byte characters count three' => [str_repeat('日', 10), 31],
            'mixed' => ['Привіт, world', 2 + 12 + 1],
        ];
    }

    public function testAStateAtItsBoundIsSentAndOneAboveIsNot(): void
    {
        $questions = [$this->yesNo('is_complaint')];

        self::assertCount(1, $this->requestBody()->parts(str_repeat('a', 59997), 'jev-latest', $questions));
        $this->assertRefused(
            OversizedRequestException::REASON_STATE_TOO_LARGE,
            str_repeat('a', 60000),
            $questions
        );
    }

    public function testAStateWhoseBodyAloneIsTooLargeIsRefused(): void
    {
        $this->assertRefused(
            OversizedRequestException::REASON_STATE_TOO_LARGE,
            str_repeat("\x01", 40000),
            [$this->yesNo('is_complaint')]
        );
    }

    public function testAQuestionThatCannotFitBesideTheStateIsRefused(): void
    {
        $criteria = [];
        for ($option = 0; $option < 32; $option++) {
            $criteria['o' . $option] = str_repeat("\u{1F600}", 2000);
        }

        $this->assertRefused(
            OversizedRequestException::REASON_QUESTION_TOO_LARGE,
            'The parcel arrived late.',
            [$this->yesNo('small'), $this->choice('huge', $criteria)]
        );
    }

    public function testSixtyFourQuestionsAreOneRequestAndSixtyFiveAreTwo(): void
    {
        self::assertCount(1, $this->requestBody()->parts('State.', 'jev-latest', $this->questions(64)));

        $parts = $this->requestBody()->parts('State.', 'jev-latest', $this->questions(65));

        self::assertCount(2, $parts);
        self::assertCount(64, $parts[0]['questions']);
        self::assertSame('q64', $parts[1]['questions'][0]->getId());
    }

    public function testABodyOneByteUnderTheBoundIsOneRequestAndOneAtTheBoundIsSplit(): void
    {
        $questions = [$this->wideChoice('first'), $this->wideChoice('second'), $this->wideChoice('third')];
        $base = strlen($this->requestBody()->body('x', 'jev-latest', $questions));
        $fits = str_repeat('x', 1 + 239999 - $base);
        $over = $fits . 'x';

        $one = $this->requestBody()->parts($fits, 'jev-latest', $questions);
        $two = $this->requestBody()->parts($over, 'jev-latest', $questions);

        self::assertCount(1, $one);
        self::assertSame(239999, strlen($one[0]['body']));
        self::assertCount(2, $two);
        self::assertSame(['first', 'second'], $this->ids($two[0]['questions']));
        self::assertSame(['third'], $this->ids($two[1]['questions']));
        foreach ($two as $part) {
            self::assertLessThan(240000, strlen($part['body']));
            self::assertStringStartsWith('{"state":"' . $over . '","model":"jev-latest","questions":{', $part['body']);
        }
    }

    public function testEveryPartIsTheBodyOfItsQuestions(): void
    {
        $questions = $this->questions(130);

        $parts = $this->requestBody()->parts('State.', 'jev-latest', $questions);

        self::assertCount(3, $parts);
        $ids = [];
        foreach ($parts as $part) {
            self::assertSame(
                $this->requestBody()->body('State.', 'jev-latest', $part['questions']),
                $part['body']
            );
            $ids = [...$ids, ...$this->ids($part['questions'])];
        }
        self::assertSame($this->ids($questions), $ids);
    }

    public function testTheBodyKeepsUnicodeAndSlashesUnescaped(): void
    {
        $body = $this->requestBody()->body('Посилка / пакет', 'jev-latest', [$this->yesNo('is_late', 'Late?')]);

        self::assertSame(
            '{"state":"Посилка / пакет","model":"jev-latest","questions":{"is_late":{"type":"noul",'
            . '"instructions":"Late?"}}}',
            $body
        );
    }

    /**
     * The decision is refused with the reason, and the message names neither the state nor a question
     *
     * @param string $reason
     * @param string $state
     * @param list<QuestionInterface> $questions
     * @return void
     */
    private function assertRefused(string $reason, string $state, array $questions): void
    {
        try {
            $this->requestBody()->parts($state, 'jev-latest', $questions);
            self::fail('The decision was not refused.');
        } catch (OversizedRequestException $exception) {
            self::assertSame($reason, $exception->getReason());
            self::assertStringNotContainsString(substr($state, 0, 16), $exception->getMessage());
            foreach ($questions as $question) {
                self::assertStringNotContainsString($question->getInstructions(), $exception->getMessage());
            }
        }
    }

    /**
     * Yes/no questions q0, q1, …
     *
     * @param int $count
     * @return list<QuestionInterface>
     */
    private function questions(int $count): array
    {
        $questions = [];
        for ($index = 0; $index < $count; $index++) {
            $questions[] = $this->yesNo('q' . $index, 'Question ' . $index . '?');
        }

        return $questions;
    }

    /**
     * The ids of questions, in order
     *
     * @param list<QuestionInterface> $questions
     * @return list<string>
     */
    private function ids(array $questions): array
    {
        return array_map(static fn (QuestionInterface $question): string => $question->getId(), $questions);
    }

    /**
     * A choice of 32 options with criteria of 2000 characters
     *
     * @param string $id
     * @return QuestionInterface
     */
    private function wideChoice(string $id): QuestionInterface
    {
        $criteria = [];
        for ($option = 0; $option < 32; $option++) {
            $criteria['o' . $option] = str_repeat('c', 2000);
        }

        return $this->choice($id, $criteria);
    }
}
