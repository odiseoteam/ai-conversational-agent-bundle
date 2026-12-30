<?php

declare(strict_types=1);

namespace Odiseo\AiConversationalAgentBundle\Budget;

/**
 * USD per million tokens. Cache writes and cache reads are priced apart from plain input, each
 * stated as the provider lists it: their ratio to input is not the same everywhere. Some models
 * charge the whole call at another price once its prompt goes over a size.
 */
final readonly class ModelPrice
{
    public function __construct(
        public float $inputPerMillion,
        public float $outputPerMillion,
        public float $cacheWritePerMillion,
        public float $cacheReadPerMillion,
        public ?self $longPrompt = null,
        /** The prompt tokens, cached ones included, over which $longPrompt applies. */
        public int $longPromptAbove = 0,
    ) {
    }

    /** @param array{input: float|int, output: float|int, cache_write: float|int, cache_read: float|int, long_prompt?: array{above: int, input: float|int, output: float|int, cache_write: float|int, cache_read: float|int}} $price */
    public static function fromArray(array $price): self
    {
        $long = $price['long_prompt'] ?? null;

        return new self(
            (float) $price['input'],
            (float) $price['output'],
            (float) $price['cache_write'],
            (float) $price['cache_read'],
            null === $long ? null : self::fromArray($long),
            $long['above'] ?? 0,
        );
    }

    public function forPrompt(int $tokens): self
    {
        return null !== $this->longPrompt && $tokens > $this->longPromptAbove ? $this->longPrompt : $this;
    }
}
