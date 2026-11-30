<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Test\Integration;

use Hryvinskyi\Llm\Api\ConnectionTesterInterface;
use Hryvinskyi\Llm\Api\Data\ConnectionTestReason;
use Magento\TestFramework\Fixture\AppArea;
use PHPUnit\Framework\TestCase;

/**
 * The core's connection test for the hosted provider sends this module's probe, with a key typed and not saved,
 * through a recording transport, and reads what came back as a reason
 */
#[
    AppArea('adminhtml'),
]
class SystemOneConnectionTestTest extends TestCase
{
    use SystemOneDoubles;

    private const KEY = 'sk-integration-systemone-c0nn';

    /**
     * @var RecordingTransport
     */
    private RecordingTransport $transport;

    protected function setUp(): void
    {
        $this->transport = $this->plantDoubles(false);
    }

    protected function tearDown(): void
    {
        $this->forgetDoubles();
    }

    public function testAnAnsweredProbeIsOk(): void
    {
        $this->transport->script($this->delivered(200, '{"answers":{"greeting":{"type":"noul","noul":0.99}}}'));

        $result = $this->service(ConnectionTesterInterface::class)->test('jev', '', self::KEY);

        self::assertSame(ConnectionTestReason::Ok, $result->getReason());
        self::assertTrue($result->isSuccessful());
        self::assertCount(1, $this->transport->sent);
        $sent = $this->transport->sent[0];
        self::assertSame('https://jev-ai.pro/api', $sent->getConnection()->getEndpoint());
        self::assertSame('/v1/systemone', $sent->getPath());
        self::assertSame('Bearer ' . self::KEY, $sent->getHeaders()['Authorization'] ?? null);
        self::assertSame(
            '{"state":"Hello","model":"jev-latest","questions":{"greeting":{"type":"noul",'
            . '"instructions":"Is this text a greeting?"}}}',
            $sent->getBody()
        );
    }

    public function testARefusedKeyIsUnauthorized(): void
    {
        $this->transport->script($this->delivered(401, '{"error":{"code":401,"message":"invalid key"}}'));

        $result = $this->service(ConnectionTesterInterface::class)->test('jev', '', self::KEY);

        self::assertSame(ConnectionTestReason::Unauthorized, $result->getReason());
        self::assertFalse($result->isSuccessful());
        self::assertCount(1, $this->transport->sent);
    }
}
