<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Test\Integration;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\ProviderStatusInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * The providers' settings saved through the fields this module declares, the way the admin form saves them: the
 * key is stored encrypted and bound to the origin of the endpoint it was saved with, the platform hands it back
 * decrypted, and a key is never aimed at another endpoint by editing the endpoint alone
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class ProviderSettingsFormTest extends TestCase
{
    use SystemOneDoubles;
    use SavesSettings;

    private const KEY = 'sk-integration-systemone-5e1d';

    protected function setUp(): void
    {
        $this->noteSettings();
    }

    protected function tearDown(): void
    {
        $this->restoreSettings();
    }

    public function testAKeyForTheHostedProviderIsStoredEncryptedAndBoundToTheDefaultOrigin(): void
    {
        $this->saveAsTheForm(['provider_jev' => ['credential' => self::KEY]]);

        $stored = $this->stored('hryvinskyi_llm/provider_jev/credential');
        self::assertNotNull($stored);
        self::assertNotSame(self::KEY, $stored);
        self::assertSame(self::KEY, $this->service(EncryptorInterface::class)->decrypt($stored));
        self::assertSame('https://jev-ai.pro', $this->stored('hryvinskyi_llm/provider_jev/credential_origin'));
        $status = $this->service(ProviderStatusInterface::class)->of('jev');
        self::assertTrue($status->isCredentialSet());
        self::assertSame('https://jev-ai.pro', $status->getBoundOrigin());
        self::assertSame('https://jev-ai.pro', $status->getEndpointOrigin());
        self::assertNull($status->getRefusal());
        self::assertTrue($status->isUsable());
    }

    public function testAKeyAndAnEndpointForTheCustomProviderAreBoundToThatEndpoint(): void
    {
        $this->saveAsTheForm(['provider_systemone_custom' => [
            'credential' => self::KEY,
            'endpoint' => 'https://decide.example.test/api/',
            'model' => 'typed-model-1',
        ]]);

        self::assertSame(
            'https://decide.example.test/api',
            $this->stored('hryvinskyi_llm/provider_systemone_custom/endpoint')
        );
        self::assertSame('typed-model-1', $this->stored('hryvinskyi_llm/provider_systemone_custom/model'));
        self::assertSame(
            'https://decide.example.test',
            $this->stored('hryvinskyi_llm/provider_systemone_custom/credential_origin')
        );
        self::assertNotSame(self::KEY, $this->stored('hryvinskyi_llm/provider_systemone_custom/credential'));
        $status = $this->service(ProviderStatusInterface::class)->of('systemone_custom');
        self::assertSame('https://decide.example.test', $status->getBoundOrigin());
        self::assertTrue($status->isUsable());
    }

    public function testTheObscuredKeySavedWithAnotherEndpointLeavesTheProviderUnusable(): void
    {
        $this->saveAsTheForm(['provider_systemone_custom' => [
            'credential' => self::KEY,
            'endpoint' => 'https://decide.example.test/api',
            'model' => 'typed-model-1',
        ]]);

        $this->saveAsTheForm(['provider_systemone_custom' => [
            'credential' => '******',
            'endpoint' => 'https://elsewhere.example.test/api',
            'model' => 'typed-model-1',
        ]]);

        $status = $this->service(ProviderStatusInterface::class)->of('systemone_custom');
        self::assertTrue($status->isCredentialSet());
        self::assertSame('https://decide.example.test', $status->getBoundOrigin());
        self::assertSame('https://elsewhere.example.test', $status->getEndpointOrigin());
        self::assertSame(ConnectionRefusal::OriginMismatch, $status->getRefusal());
        self::assertFalse($status->isUsable());
    }

    public function testACustomProvidersKeyWithoutAnEndpointIsRefused(): void
    {
        try {
            $this->saveAsTheForm(['provider_systemone_custom' => [
                'credential' => self::KEY,
                'endpoint' => '',
                'model' => 'typed-model-1',
            ]]);
            self::fail('A key without the endpoint it is for was saved.');
        } catch (LocalizedException $exception) {
            self::assertSame(
                'Enter the endpoint this key is for: Custom typed-question endpoint has no default endpoint.',
                $exception->getMessage()
            );
            self::assertStringNotContainsString(self::KEY, $exception->getMessage());
        }

        self::assertNull($this->stored('hryvinskyi_llm/provider_systemone_custom/credential'));
        self::assertNull($this->stored('hryvinskyi_llm/provider_systemone_custom/credential_origin'));
    }
}
