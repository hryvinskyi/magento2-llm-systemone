<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Model;

use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\LlmSystemOne\Model\Wire\QuestionWires;

/**
 * The JSON bodies of a systemone decision: `{"state": …, "model": …, "questions": {id: question}}`, kept inside
 * the service's bounds.
 *
 * - The state is never cut. A state estimated above MAX_STATE_TOKENS tokens, or one whose body alone would not be
 *   under MAX_BODY_BYTES, cannot be sent (`state_too_large`). The estimate counts from the state's bytes, so it
 *   needs no tokenizer and counts generously: one token per three ASCII bytes, one token per byte of a multi-byte
 *   character, and one more — so text in another script than Latin counts at least twice per character.
 * - A request carries at most MAX_QUESTIONS questions and its body is under MAX_BODY_BYTES bytes. A decision over
 *   either bound is split by questions, in their order, into as many requests as needed, each repeating the
 *   state; a request is closed when the next question would pass a bound. A question that does not fit beside
 *   the state on its own cannot be sent (`question_too_large`).
 * - The JSON is encoded with unescaped UTF-8 and slashes and fails rather than emit anything invalid; the state,
 *   instructions and criteria are valid UTF-8 by construction.
 */
class RequestBody
{
    /**
     * The most questions one request carries: the service's own limit
     */
    public const MAX_QUESTIONS = 64;

    /**
     * Every body is shorter than this, below the 256 000 bytes the service accepts
     */
    public const MAX_BODY_BYTES = 240000;

    /**
     * The most tokens a state is estimated at, leaving the rest of the model's context to the questions
     */
    public const MAX_STATE_TOKENS = 20000;

    private const JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /**
     * @param QuestionWires $wires
     */
    public function __construct(
        private readonly QuestionWires $wires
    ) {
    }

    /**
     * The tokens a state is estimated at
     *
     * A third of its ASCII bytes, plus one per byte of a multi-byte character, plus one.
     *
     * @param string $state
     * @return int
     */
    public function estimatedTokens(string $state): int
    {
        $multiByte = 0;
        foreach (count_chars($state, 1) as $byte => $count) {
            if ($byte > 0x7F) {
                $multiByte += $count;
            }
        }

        return intdiv(strlen($state) - $multiByte, 3) + $multiByte + 1;
    }

    /**
     * The requests a decision is sent in, in order: the questions each one asks and its body
     *
     * @param string $state
     * @param string $model
     * @param list<QuestionInterface> $questions
     * @return list<array{questions: list<QuestionInterface>, body: string}>
     * @throws OversizedRequestException when the state or a single question cannot be sent
     * @throws \JsonException when a text is not valid UTF-8
     */
    public function parts(string $state, string $model, array $questions): array
    {
        $tokens = $this->estimatedTokens($state);
        if ($tokens > self::MAX_STATE_TOKENS) {
            throw new OversizedRequestException(
                OversizedRequestException::REASON_STATE_TOO_LARGE,
                sprintf('The state is estimated at %d tokens; at most %d are sent.', $tokens, self::MAX_STATE_TOKENS)
            );
        }
        $bare = strlen($this->body($state, $model, []));
        if ($bare >= self::MAX_BODY_BYTES) {
            throw new OversizedRequestException(
                OversizedRequestException::REASON_STATE_TOO_LARGE,
                sprintf('The state alone makes a body of %d bytes; a body stays under %d.', $bare, self::MAX_BODY_BYTES)
            );
        }

        $parts = [];
        $current = [];
        $size = $bare;
        foreach ($questions as $question) {
            $entry = $this->entryBytes($question);
            if ($bare + $entry >= self::MAX_BODY_BYTES) {
                throw new OversizedRequestException(
                    OversizedRequestException::REASON_QUESTION_TOO_LARGE,
                    sprintf(
                        'A question of %d bytes does not fit beside the state in a body under %d bytes.',
                        $entry,
                        self::MAX_BODY_BYTES
                    )
                );
            }
            $grown = $current === [] ? $bare + $entry : $size + 1 + $entry;
            if ($current !== [] && (count($current) >= self::MAX_QUESTIONS || $grown >= self::MAX_BODY_BYTES)) {
                $parts[] = $current;
                $current = [];
                $grown = $bare + $entry;
            }
            $current[] = $question;
            $size = $grown;
        }
        if ($current !== []) {
            $parts[] = $current;
        }

        return array_map(
            fn (array $asked): array => ['questions' => $asked, 'body' => $this->body($state, $model, $asked)],
            $parts
        );
    }

    /**
     * The body of one request, without checking its bounds
     *
     * @param string $state
     * @param string $model
     * @param list<QuestionInterface> $questions
     * @return string
     * @throws \JsonException when a text is not valid UTF-8
     */
    public function body(string $state, string $model, array $questions): string
    {
        $asked = [];
        foreach ($questions as $question) {
            $asked[$question->getId()] = $this->wires->of($question->getKind())->asked($question);
        }

        return json_encode(
            ['state' => $state, 'model' => $model, 'questions' => $asked === [] ? (object) [] : $asked],
            self::JSON_FLAGS
        );
    }

    /**
     * The bytes a question adds to a body: `"id":{…}`, without the comma that separates it from another
     *
     * @param QuestionInterface $question
     * @return int
     * @throws \JsonException when a text is not valid UTF-8
     */
    private function entryBytes(QuestionInterface $question): int
    {
        $entry = [$question->getId() => $this->wires->of($question->getKind())->asked($question)];

        return strlen(json_encode($entry, self::JSON_FLAGS)) - 2;
    }
}
