<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Test\Unit\Model;

use Hryvinskyi\Llm\Api\Protocol\HttpMethod;
use Hryvinskyi\LlmSystemOne\Model\SystemOneProbe;
use Hryvinskyi\LlmSystemOne\Test\Unit\Fake\QuestionFactory;
use Hryvinskyi\LlmSystemOne\Test\Unit\SystemOneFixture;
use PHPUnit\Framework\TestCase;

/**
 * The connection test's request: one yes/no question over a one-word state, sent like a decision
 */
class SystemOneProbeTest extends TestCase
{
    use SystemOneFixture;

    public function testTheProbeIsTheCheapestRealRequest(): void
    {
        $probe = new SystemOneProbe(new QuestionFactory(), $this->requestBody(), $this->wireRequest());

        $request = $probe->probe($this->connection());

        self::assertSame(HttpMethod::Post, $request->getMethod());
        self::assertSame('/v1/systemone', $request->getPath());
        self::assertSame([
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . self::key(),
        ], $request->getHeaders());
        self::assertSame(
            '{"state":"Hello","model":"jev-latest","questions":{"greeting":{"type":"noul",'
            . '"instructions":"Is this text a greeting?"}}}',
            $request->getBody()
        );
        self::assertStringNotContainsString(self::key(), $request->getBody());
        self::assertStringNotContainsString(self::key(), $request->getPath());
    }
}
