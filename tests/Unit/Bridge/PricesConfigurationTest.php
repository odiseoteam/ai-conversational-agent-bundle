<?php

declare(strict_types=1);

namespace Odiseo\AiConversationalAgentBundle\Tests\Unit\Bridge;

use Odiseo\AiConversationalAgentBundle\Bridge\Symfony\OdiseoAiConversationalAgentBundle;
use Odiseo\AiConversationalAgentBundle\Tests\Fixture\Dig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;

/** A price may carry a second one for long prompts, stated whole or not at all. */
final class PricesConfigurationTest extends TestCase
{
    private const PRICE = ['input' => 0.1, 'output' => 0.5, 'cache_write' => 0.125, 'cache_read' => 0.01];

    public function testTheLongPromptPriceIsOptional(): void
    {
        self::assertSame(self::PRICE, Dig::value($this->process(self::PRICE), 'prices', 'claude-haiku-6'));
    }

    public function testTheLongPromptPriceIsKept(): void
    {
        $long = ['above' => 100_000, 'input' => 0.5, 'output' => 2.5, 'cache_write' => 0.625, 'cache_read' => 0.05];

        self::assertSame($long, Dig::value($this->process(self::PRICE + ['long_prompt' => $long]), 'prices', 'claude-haiku-6', 'long_prompt'));
    }

    public function testAnIncompleteLongPromptPriceFails(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/"output".+long_prompt/');

        $this->process(self::PRICE + ['long_prompt' => ['above' => 100_000, 'input' => 0.5]]);
    }

    /**
     * @param array<string, mixed> $price
     *
     * @return array<mixed>
     */
    private function process(array $price): array
    {
        $extension = (new OdiseoAiConversationalAgentBundle())->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        return (new Processor())->processConfiguration($configuration, [['orm' => ['enabled' => false], 'prices' => ['claude-haiku-6' => $price]]]);
    }
}
