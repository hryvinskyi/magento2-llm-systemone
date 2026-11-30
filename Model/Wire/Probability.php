<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Model\Wire;

/**
 * Reads a probability a service sent: a JSON number from 0 to 1.
 *
 * A boolean, a string that looks like a number, a missing value and a number outside 0–1 are not a probability.
 */
class Probability
{
    /**
     * The probability a decoded JSON value holds; null when it holds none
     *
     * @param mixed $value
     * @return float|null
     */
    public function of(mixed $value): ?float
    {
        if (is_int($value)) {
            $value = (float) $value;
        }
        if (!is_float($value) || is_nan($value) || $value < 0.0 || $value > 1.0) {
            return null;
        }

        return $value;
    }
}
