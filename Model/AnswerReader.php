<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Model;

use Hryvinskyi\Llm\Api\Data\AnswerInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ProtocolReasonInterface;
use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\Llm\Api\Protocol\ExchangeEndingFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ExchangeEndingInterface;
use Hryvinskyi\Llm\Api\Protocol\TokenCountsInterface;
use Hryvinskyi\LlmSystemOne\Model\Wire\QuestionWires;

/**
 * Reads a systemone answer body: `{"answers": {id: answer}, "usage": {"input_tokens": n, "output_tokens": n},
 * "model": "…"}`.
 *
 * - The body is decoded with a depth limit; what it holds is checked field by field, never cast.
 * - The answers are read only for the questions the request asked, each through its kind's wire: an answer that
 *   cannot be read is that question's unreadable answer and the others stand, a missing one is unreadable too, and
 *   an answer to a question that was not asked is ignored. A body that is not a JSON object with an `answers`
 *   object has no answers at all: it ends the decision as `malformed` with the reason `unreadable_body`.
 * - A token count is kept as the core's token counts keep one (an integer the call journal can hold, else 0); it
 *   is read from any body that holds one, so a call the service billed is counted even when its answer cannot be
 *   used.
 * - The model is the one the body names when that is 1–128 characters of `[A-Za-z0-9._:-]` and does not hold the
 *   connection's credential, else the one asked for: the name is printed in the admin and kept in the call journal,
 *   so nothing else is taken from the wire for a person to see, and a service that echoes the key cannot put it
 *   there.
 */
class AnswerReader
{
    /**
     * Nesting the decoder accepts: the answer body is four levels deep
     */
    public const MAX_DEPTH = 16;

    private const MODEL_PATTERN = '/^[A-Za-z0-9._:-]{1,128}$/D';

    /**
     * @param QuestionWires $wires
     * @param ExchangeEndingFactoryInterface $endings
     * @param TokenCountsInterface $tokens
     */
    public function __construct(
        private readonly QuestionWires $wires,
        private readonly ExchangeEndingFactoryInterface $endings,
        private readonly TokenCountsInterface $tokens
    ) {
    }

    /**
     * What a body says about the questions asked, the tokens spent and the model that answered
     *
     * The ending is null when the body holds answers, which then hold one answer per question asked.
     *
     * @param string $body
     * @param list<QuestionInterface> $asked
     * @param string $askedModel
     * @param string $credential the connection's, which an echoed model must not hold
     * @return array{
     *     ending: ExchangeEndingInterface|null,
     *     answers: array<string, AnswerInterface>,
     *     inputTokens: int,
     *     outputTokens: int,
     *     model: string
     * }
     */
    public function read(
        string $body,
        array $asked,
        string $askedModel,
        #[\SensitiveParameter] string $credential
    ): array {
        $fields = $this->fields($this->decoded($body));
        $usage = $this->fields($fields['usage'] ?? null);
        $answers = $this->answers($fields['answers'] ?? null, $asked);

        return [
            'ending' => $answers === null
                ? $this->endings->create(Outcome::Malformed, ProtocolReasonInterface::UNREADABLE_BODY)
                : null,
            'answers' => $answers ?? [],
            'inputTokens' => $this->tokens->read($usage['input_tokens'] ?? null),
            'outputTokens' => $this->tokens->read($usage['output_tokens'] ?? null),
            'model' => $this->model($fields['model'] ?? null, $askedModel, $credential),
        ];
    }

    /**
     * The model a body names when it may be shown, else the one asked for
     *
     * @param mixed $echoed
     * @param string $askedModel
     * @param string $credential
     * @return string
     */
    private function model(mixed $echoed, string $askedModel, #[\SensitiveParameter] string $credential): string
    {
        if (!is_string($echoed) || preg_match(self::MODEL_PATTERN, $echoed) !== 1) {
            return $askedModel;
        }

        return $credential !== '' && str_contains($echoed, $credential) ? $askedModel : $echoed;
    }

    /**
     * One answer per question asked; null when the body holds no `answers` object
     *
     * @param mixed $answers
     * @param list<QuestionInterface> $asked
     * @return array<string, AnswerInterface>|null
     */
    private function answers(mixed $answers, array $asked): ?array
    {
        if (!$answers instanceof \stdClass) {
            return null;
        }
        $sent = get_object_vars($answers);
        $read = [];
        foreach ($asked as $question) {
            $id = $question->getId();
            $read[$id] = $this->wires->of($question->getKind())->answer($question, $sent[$id] ?? null);
        }

        return $read;
    }

    /**
     * The decoded body; null when it is not JSON within the depth limit
     *
     * @param string $body
     * @return mixed
     */
    private function decoded(string $body): mixed
    {
        try {
            return json_decode($body, false, self::MAX_DEPTH, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            return null;
        }
    }

    /**
     * The fields of a JSON object by name; none for anything else
     *
     * @param mixed $value
     * @return array<mixed>
     */
    private function fields(mixed $value): array
    {
        return $value instanceof \stdClass ? get_object_vars($value) : [];
    }
}
