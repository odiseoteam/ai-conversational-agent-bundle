<?php

declare(strict_types=1);

namespace Odiseo\AiConversationalAgentBundle\Tests\Unit\Budget;

use Odiseo\AiConversationalAgentBundle\Budget\CostTable;
use Odiseo\AiConversationalAgentBundle\Provider\Response\Usage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CostTableTest extends TestCase
{
    public function testAConfiguredModelWithoutAPriceIsRefused(): void
    {
        $this->expectExceptionMessage('The model "gpt-6-nano" has no price');

        new CostTable([], ['claude-sonnet-5', 'gpt-6-nano']);
    }

    public function testAConfiguredPriceIsUsedWithItsOwnCacheRates(): void
    {
        $costs = new CostTable(['gpt-6-nano' => ['input' => 0.25, 'output' => 2.0, 'cache_write' => 0.25, 'cache_read' => 0.025]], ['gpt-6-nano']);

        self::assertEqualsWithDelta(0.25 + 2.0 + 0.25 + 0.025, $costs->costOf('gpt-6-nano', new Usage(1_000_000, 1_000_000, 1_000_000, 1_000_000)), 1e-9);
    }

    public function testAConfiguredPriceReplacesTheDefault(): void
    {
        $costs = new CostTable(['claude-sonnet-5' => ['input' => 1.0, 'output' => 1.0, 'cache_write' => 1.0, 'cache_read' => 1.0]]);

        self::assertEqualsWithDelta(1.0, $costs->costOf('claude-sonnet-5', new Usage(1_000_000)), 1e-9);
    }

    public function testAPromptAtTheThresholdPaysTheBasePrice(): void
    {
        $cost = (new CostTable())->costOf('claude-haiku-5-5', new Usage(40_000, 10_000, 30_000, 30_000));

        self::assertEqualsWithDelta((40_000 * 0.1 + 10_000 * 0.5 + 30_000 * 0.125 + 30_000 * 0.01) / 1_000_000, $cost, 1e-12);
    }

    public function testAPromptOverTheThresholdPaysTheLongPriceForTheWholeCall(): void
    {
        // No kind of token is over the threshold on its own: the cached ones count too.
        $cost = (new CostTable())->costOf('claude-haiku-5-5', new Usage(40_001, 10_000, 30_000, 30_000));

        self::assertEqualsWithDelta((40_001 * 0.5 + 10_000 * 2.5 + 30_000 * 0.625 + 30_000 * 0.05) / 1_000_000, $cost, 1e-12);
    }

    public function testALongReplyDoesNotMakeThePromptLong(): void
    {
        self::assertEqualsWithDelta(0.1, (new CostTable())->costOf('claude-haiku-5-5', new Usage(outputTokens: 200_000)), 1e-12);
    }

    #[DataProvider('openAiLongPrices')]
    public function testTheOpenAiModelsChangePriceOver272KTokens(string $model, float $base, float $long): void
    {
        $costs = new CostTable();

        self::assertEqualsWithDelta($base, $costs->costOf($model, new Usage(172_000, 100_000, 0, 100_000)), 1e-9);
        self::assertEqualsWithDelta($long, $costs->costOf($model, new Usage(200_000, 100_000, 0, 100_000)), 1e-9);
    }

    /** @return iterable<string, array{string, float, float}> */
    public static function openAiLongPrices(): iterable
    {
        yield 'gpt-5.6-luna' => ['gpt-5.6-luna', 0.0344 + 0.12 + 0.002, 0.08 + 0.18 + 0.004];
        yield 'gpt-5.5' => ['gpt-5.5', 0.86 + 3.0 + 0.05, 2.0 + 4.5 + 0.1];
        yield 'gpt-5.4' => ['gpt-5.4', 0.43 + 1.5 + 0.025, 1.0 + 2.25 + 0.05];
    }

    public function testAConfiguredLongPromptPriceIsUsedOverItsOwnThreshold(): void
    {
        $costs = new CostTable(['gpt-6-nano' => [
            'input' => 1.0, 'output' => 1.0, 'cache_write' => 1.0, 'cache_read' => 1.0,
            'long_prompt' => ['above' => 1_000, 'input' => 2.0, 'output' => 3.0, 'cache_write' => 4.0, 'cache_read' => 5.0],
        ]]);

        self::assertEqualsWithDelta(0.001, $costs->costOf('gpt-6-nano', new Usage(1_000)), 1e-12);
        self::assertEqualsWithDelta(0.014, $costs->costOf('gpt-6-nano', new Usage(1_000, 1_000, 1_000, 1_000)), 1e-12);
    }

    public function testAConfiguredPriceWithoutALongPromptOneIsFlat(): void
    {
        $costs = new CostTable(['claude-haiku-5-5' => ['input' => 1.0, 'output' => 1.0, 'cache_write' => 1.0, 'cache_read' => 1.0]]);

        self::assertEqualsWithDelta(1.0, $costs->costOf('claude-haiku-5-5', new Usage(1_000_000)), 1e-9);
    }
}
