<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Model\Wire;

use Hryvinskyi\Llm\Api\Data\QuestionKind;

/**
 * The wire form of every question kind, declared in `etc/di.xml` under the kind's value.
 *
 * Every kind the core knows must have one: a kind without a wire, or an item that is not a wire, fails when the
 * pool is built rather than when a question of that kind is first asked.
 */
class QuestionWires
{
    /**
     * @var array<string, QuestionWireInterface>
     */
    private readonly array $wires;

    /**
     * @param array<mixed> $wires question kind value => wire
     * @throws \LogicException when a kind has no wire
     */
    public function __construct(array $wires = [])
    {
        $valid = [];
        foreach (QuestionKind::cases() as $kind) {
            $wire = $wires[$kind->value] ?? null;
            if (!$wire instanceof QuestionWireInterface) {
                throw new \LogicException(
                    sprintf('No systemone wire implementing QuestionWireInterface is declared for "%s".', $kind->value)
                );
            }
            $valid[$kind->value] = $wire;
        }
        $this->wires = $valid;
    }

    /**
     * The wire form of a question kind
     *
     * @param QuestionKind $kind
     * @return QuestionWireInterface
     */
    public function of(QuestionKind $kind): QuestionWireInterface
    {
        return $this->wires[$kind->value];
    }
}
