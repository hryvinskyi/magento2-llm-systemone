<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\LlmSystemOne\Test\Integration;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\ModelCatalogueInterface;
use Hryvinskyi\Llm\Api\Protocol\ConversationProtocolPoolInterface;
use Hryvinskyi\Llm\Api\Protocol\ProtocolPoolInterface;
use Hryvinskyi\Llm\Api\ProviderPresentationsInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Model\Connection\ListingPool;
use Hryvinskyi\Llm\Model\Connection\ProbePool;
use Hryvinskyi\LlmSystemOne\Model\SystemOneProbe;
use Hryvinskyi\LlmSystemOne\Model\SystemOneProtocol;
use Magento\Config\Model\Config\TypePool;
use PHPUnit\Framework\TestCase;

/**
 * What the module adds to the core's pools, read back through the real container: its two providers, its
 * decision protocol, its connection probe, the providers' presentation, and its credential paths marked
 * sensitive
 */
class SystemOneWiringTest extends TestCase
{
    use SystemOneDoubles;

    public function testTheHostedProviderIsDeclared(): void
    {
        $provider = $this->service(ProviderRegistryInterface::class)->get('jev');

        self::assertSame('Jev', $provider->getLabel());
        self::assertSame('systemone', $provider->getProtocol());
        self::assertSame([Ability::Decision], $provider->getAbilities());
        self::assertSame('https://jev-ai.pro/api', $provider->getDefaultEndpoint());
        self::assertSame('jev-latest', $provider->getDefaultModel());
        self::assertTrue($provider->requiresCredential());
        self::assertFalse($provider->requiresEndpoint());
    }

    public function testTheCustomEndpointProviderIsDeclared(): void
    {
        $provider = $this->service(ProviderRegistryInterface::class)->get('systemone_custom');

        self::assertSame('Custom typed-question endpoint', $provider->getLabel());
        self::assertSame('systemone', $provider->getProtocol());
        self::assertSame([Ability::Decision], $provider->getAbilities());
        self::assertSame('', $provider->getDefaultEndpoint());
        self::assertSame('', $provider->getDefaultModel());
        self::assertTrue($provider->requiresCredential());
        self::assertTrue($provider->requiresEndpoint());
    }

    public function testBothProvidersAreListedForDecisions(): void
    {
        $registry = $this->service(ProviderRegistryInterface::class);
        $forDecision = $registry->forAbility(Ability::Decision);
        $forConversation = $registry->forAbility(Ability::Conversation);

        self::assertArrayHasKey('jev', $forDecision);
        self::assertArrayHasKey('systemone_custom', $forDecision);
        self::assertArrayNotHasKey('jev', $registry->forDecisionByEstimate());
        self::assertArrayNotHasKey('jev', $forConversation);
        self::assertArrayNotHasKey('systemone_custom', $forConversation);
    }

    public function testTheProtocolPoolAnswersSystemOneForDecisionsOnly(): void
    {
        $pool = $this->service(ProtocolPoolInterface::class);

        self::assertInstanceOf(SystemOneProtocol::class, $pool->decision('systemone'));
        self::assertNull($pool->writing('systemone'));
        self::assertNull($this->service(ConversationProtocolPoolInterface::class)->conversation('systemone'));
    }

    public function testTheProbePoolAnswersSystemOneAndNoListingIsDeclared(): void
    {
        self::assertInstanceOf(SystemOneProbe::class, $this->service(ProbePool::class)->get('systemone'));
        self::assertNull($this->service(ListingPool::class)->get('systemone'));
    }

    public function testBothProvidersArePresentedWithoutACatalogue(): void
    {
        $presentations = $this->service(ProviderPresentationsInterface::class);

        $hosted = $presentations->of('jev');
        self::assertSame('Answers typed questions with probabilities.', $hosted->getDescription());
        self::assertSame('quiz', $hosted->getIcon());
        self::assertSame('', $hosted->getKeyHint());
        self::assertSame('', $hosted->getConsoleHint());
        self::assertSame(60, $hosted->getSortOrder());

        $custom = $presentations->of('systemone_custom');
        self::assertSame(
            'A service that answers typed questions the same way, at an address you choose. Needs a base URL.',
            $custom->getDescription()
        );
        self::assertSame('dns', $custom->getIcon());
        self::assertSame('The key or token your endpoint expects.', $custom->getConsoleHint());
        self::assertSame(70, $custom->getSortOrder());

        self::assertSame([], $this->service(ModelCatalogueInterface::class)->forProvider('jev'));
    }

    public function testBothCredentialPathsAreSensitive(): void
    {
        $types = $this->service(TypePool::class);

        self::assertTrue($types->isPresent('hryvinskyi_llm/provider_jev/credential', TypePool::TYPE_SENSITIVE));
        self::assertTrue(
            $types->isPresent('hryvinskyi_llm/provider_systemone_custom/credential', TypePool::TYPE_SENSITIVE)
        );
    }
}
