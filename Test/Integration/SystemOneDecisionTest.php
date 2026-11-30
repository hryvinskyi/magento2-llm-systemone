<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Test\Integration;

use Hryvinskyi\Llm\Api\Data\DecisionRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\QuestionFactoryInterface;
use Hryvinskyi\Llm\Api\DecisionMakerInterface;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Model\Budget\BudgetInterface;
use Hryvinskyi\Llm\Model\ResourceModel\Call as CallResource;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * A decision asked through the core's decision maker and answered by the hosted provider over this module's
 * protocol, with the key saved the way the admin form saves it and a recording transport in place of the network:
 * one request to the provider's endpoint with the key in its header alone, an answered result, one journal line
 * and one attempt of the feature's daily limit; a refused key ends the call as failed with the reason
 * `unauthorized` on the result and on the journal line. Every row is written inside the test's transaction.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class SystemOneDecisionTest extends TestCase
{
    use SystemOneDoubles;
    use SavesSettings;

    private const KEY = 'sk-integration-systemone-d3c1';

    /**
     * @var RecordingTransport
     */
    private RecordingTransport $transport;

    protected function setUp(): void
    {
        $this->noteSettings();
        $this->saveAsTheForm([
            'general' => ['enabled' => '1'],
            'decision' => ['provider' => 'jev'],
            'provider_jev' => ['credential' => self::KEY],
        ]);
        $this->transport = $this->plantDoubles(true);
        $journal = $this->journalConnection();
        $journal->delete($this->journalTable());
    }

    protected function tearDown(): void
    {
        $this->forgetDoubles();
        $this->restoreSettings();
    }

    public function testADecisionIsAnsweredByTheHostedProvider(): void
    {
        $this->service(FeatureSettingRepositoryInterface::class)->save(
            $this->service(FeatureSettingFactoryInterface::class)->create('test_feature', true)
        );
        $usedBefore = $this->service(BudgetInterface::class)->usedToday('test_feature');
        $this->transport->script($this->delivered(
            200,
            '{"model":"jev-1.14.0","answers":{"is_complaint":{"type":"noul","noul":0.93}},'
            . '"usage":{"input_tokens":21,"output_tokens":4}}'
        ));

        $result = $this->decide();

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame('', $result->getReason());
        self::assertSame(0.93, $result->answer('is_complaint')?->probabilityOf('yes'));
        self::assertSame('jev', $result->getProvider());
        self::assertSame('jev-1.14.0', $result->getModel());
        self::assertFalse($result->isEstimated());
        self::assertCount(1, $this->transport->sent);
        $sent = $this->transport->sent[0];
        self::assertSame('https://jev-ai.pro/api', $sent->getConnection()->getEndpoint());
        self::assertSame('/v1/systemone', $sent->getPath());
        self::assertSame('Bearer ' . self::KEY, $sent->getHeaders()['Authorization'] ?? null);
        self::assertStringNotContainsString(self::KEY, $sent->getBody());
        self::assertSame($usedBefore + 1, $this->service(BudgetInterface::class)->usedToday('test_feature'));
        $line = $this->onlyJournalLine();
        self::assertSame('test_feature', $line[CallResource::FEATURE_KEY]);
        self::assertSame('jev', $line[CallResource::PROVIDER_CODE]);
        self::assertSame('jev-1.14.0', $line[CallResource::MODEL]);
        self::assertSame('answered', $line[CallResource::OUTCOME]);
        self::assertSame('', self::text($line[CallResource::REASON]));
        self::assertSame('1', self::text($line[CallResource::REQUESTS]));
        self::assertSame('21', self::text($line[CallResource::INPUT_TOKENS]));
        self::assertSame('4', self::text($line[CallResource::OUTPUT_TOKENS]));
        foreach ($line as $column) {
            self::assertStringNotContainsString(self::KEY, self::text($column));
        }
    }

    public function testARefusedKeyFailsAsUnauthorizedOnTheResultAndTheJournalLine(): void
    {
        $this->service(FeatureSettingRepositoryInterface::class)->save(
            $this->service(FeatureSettingFactoryInterface::class)->create('test_feature', true)
        );
        $this->transport->script($this->delivered(
            401,
            '{"error":{"code":401,"message":"The key ' . self::KEY . ' is missing, invalid or revoked."}}'
        ));

        $result = $this->decide();

        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame('unauthorized', $result->getReason());
        self::assertSame([], $result->getAnswers());
        self::assertSame('jev', $result->getProvider());
        self::assertSame('jev-latest', $result->getModel());
        self::assertSame(1, $result->getUsage()->getRequests());
        self::assertCount(1, $this->transport->sent);
        $line = $this->onlyJournalLine();
        self::assertSame('failed', $line[CallResource::OUTCOME]);
        self::assertSame('unauthorized', self::text($line[CallResource::REASON]));
        self::assertSame('jev', $line[CallResource::PROVIDER_CODE]);
        foreach ($line as $column) {
            self::assertStringNotContainsString(self::KEY, self::text($column));
        }
    }

    /**
     * The decision every test asks for the test feature
     *
     * @return DecisionResultInterface
     */
    private function decide(): DecisionResultInterface
    {
        return $this->service(DecisionMakerInterface::class)->decide(
            'test_feature',
            $this->service(DecisionRequestFactoryInterface::class)->create('The parcel arrived late.', [
                $this->service(QuestionFactoryInterface::class)->yesNo('is_complaint', 'Is it a complaint?'),
            ])
        );
    }

    /**
     * The one journal line of the test
     *
     * @return array<mixed>
     */
    private function onlyJournalLine(): array
    {
        $connection = $this->journalConnection();
        $rows = $connection->fetchAll($connection->select()->from($this->journalTable()));
        self::assertCount(1, $rows, 'Expected exactly one journal line.');
        $row = reset($rows);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * A column's value as text
     *
     * @param mixed $value
     * @return string
     */
    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * The journal's connection
     *
     * @return AdapterInterface
     */
    private function journalConnection(): AdapterInterface
    {
        $connection = $this->service(CallResource::class)->getConnection();
        if (!$connection instanceof AdapterInterface) {
            self::fail('The journal table cannot be reached.');
        }

        return $connection;
    }

    /**
     * The journal's table
     *
     * @return string
     */
    private function journalTable(): string
    {
        return $this->service(CallResource::class)->getMainTable();
    }
}
