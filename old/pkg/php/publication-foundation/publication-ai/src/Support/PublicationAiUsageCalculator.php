<?php

namespace Init\PublicationAi\Support;

use Laravel\Ai\Responses\Data\Usage;

class PublicationAiUsageCalculator
{
    public function __construct(
        protected PublicationAiConfig $config,
    ) {
    }

    /**
     * @return array<string, int>
     */
    public function usageToArray(Usage|array|null $usage): array
    {
        if ($usage instanceof Usage) {
            return $usage->toArray();
        }

        return [
            'prompt_tokens' => (int) ($usage['prompt_tokens'] ?? 0),
            'completion_tokens' => (int) ($usage['completion_tokens'] ?? 0),
            'cache_write_input_tokens' => (int) ($usage['cache_write_input_tokens'] ?? 0),
            'cache_read_input_tokens' => (int) ($usage['cache_read_input_tokens'] ?? 0),
            'reasoning_tokens' => (int) ($usage['reasoning_tokens'] ?? 0),
        ];
    }

    /**
     * @param iterable<Usage|array|null> $usages
     * @return array<string, int>
     */
    public function mergeUsage(iterable $usages): array
    {
        $total = $this->usageToArray(null);

        foreach ($usages as $usage) {
            $row = $this->usageToArray($usage);

            foreach ($total as $key => $value) {
                $total[$key] = $value + (int) ($row[$key] ?? 0);
            }
        }

        return $total;
    }

    /**
     * @return array<string, float|int|string>
     */
    public function estimate(string $targetKey, Usage|array|null $usage): array
    {
        $usage = $this->usageToArray($usage);
        $pricing = $this->config->pricing($targetKey);
        $per = max(1, (int) ($pricing['per'] ?? 1_000_000));

        $promptCost = ($usage['prompt_tokens'] / $per) * (float) ($pricing['prompt'] ?? 0);
        $completionCost = ($usage['completion_tokens'] / $per) * (float) ($pricing['completion'] ?? 0);
        $cacheWriteCost = ($usage['cache_write_input_tokens'] / $per) * (float) ($pricing['cache_write'] ?? 0);
        $cacheReadCost = ($usage['cache_read_input_tokens'] / $per) * (float) ($pricing['cache_read'] ?? 0);
        $reasoningCost = ($usage['reasoning_tokens'] / $per) * (float) ($pricing['reasoning'] ?? 0);

        return [
            'currency' => $this->config->currency($targetKey),
            'prompt_cost' => round($promptCost, 6),
            'completion_cost' => round($completionCost, 6),
            'cache_write_cost' => round($cacheWriteCost, 6),
            'cache_read_cost' => round($cacheReadCost, 6),
            'reasoning_cost' => round($reasoningCost, 6),
            'estimated_total' => round($promptCost + $completionCost + $cacheWriteCost + $cacheReadCost + $reasoningCost, 6),
        ];
    }

    /**
     * @param iterable<array<string, mixed>|null> $rows
     * @return array<string, float|int|string>
     */
    public function mergeCosts(iterable $rows): array
    {
        $merged = [
            'currency' => 'USD',
            'prompt_cost' => 0.0,
            'completion_cost' => 0.0,
            'cache_write_cost' => 0.0,
            'cache_read_cost' => 0.0,
            'reasoning_cost' => 0.0,
            'estimated_total' => 0.0,
        ];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $merged['currency'] = (string) ($row['currency'] ?? $merged['currency']);
            $merged['prompt_cost'] += (float) ($row['prompt_cost'] ?? 0);
            $merged['completion_cost'] += (float) ($row['completion_cost'] ?? 0);
            $merged['cache_write_cost'] += (float) ($row['cache_write_cost'] ?? 0);
            $merged['cache_read_cost'] += (float) ($row['cache_read_cost'] ?? 0);
            $merged['reasoning_cost'] += (float) ($row['reasoning_cost'] ?? 0);
            $merged['estimated_total'] += (float) ($row['estimated_total'] ?? 0);
        }

        foreach (['prompt_cost', 'completion_cost', 'cache_write_cost', 'cache_read_cost', 'reasoning_cost', 'estimated_total'] as $key) {
            $merged[$key] = round((float) $merged[$key], 6);
        }

        return $merged;
    }
}
