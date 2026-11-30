<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Model;

/**
 * A decision that no systemone request can carry, so nothing is sent.
 *
 * Thrown by RequestBody and caught by the protocol adapter, which answers it with a `failed` result: it never
 * leaves this module. Its message names sizes only, never the state or a question's text.
 */
class OversizedRequestException extends \OutOfBoundsException
{
    public const REASON_STATE_TOO_LARGE = 'state_too_large';
    public const REASON_QUESTION_TOO_LARGE = 'question_too_large';

    /**
     * @param string $reason one of the REASON_* constants
     * @param string $message what was too large, in plain English, for a log
     */
    public function __construct(
        private readonly string $reason,
        string $message
    ) {
        parent::__construct($message);
    }

    /**
     * Why the decision cannot be sent, as a code
     *
     * @return string
     */
    public function getReason(): string
    {
        return $this->reason;
    }
}
