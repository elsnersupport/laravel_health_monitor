<?php

namespace Elsner\HealthMonitor\Services;

use Elsner\HealthMonitor\Support\HealthReport;
use Illuminate\Support\Facades\Http;

/**
 * Optional AI verdict via the Anthropic Messages API.
 *
 * Uses raw HTTP instead of the official anthropic-ai/sdk on purpose:
 * the SDK requires PHP 8.1+, while this package supports PHP 7.2.5+
 * to cover Laravel 7 applications.
 */
class AiVerdict
{
    const ENDPOINT = 'https://api.anthropic.com/v1/messages';
    const API_VERSION = '2023-06-01';

    /**
     * @return bool
     */
    public function enabled()
    {
        $key = config('health-monitor.ai.api_key');

        return ! empty($key);
    }

    /**
     * Short human verdict on whether to install the package.
     * Returns null when disabled or on any API failure — the AI verdict
     * is a bonus, never a blocker.
     *
     * @param  HealthReport  $report
     * @return string|null
     */
    public function verdict(HealthReport $report)
    {
        if (! $this->enabled()) {
            return null;
        }

        try {
            $response = Http::withHeaders([
                'x-api-key' => config('health-monitor.ai.api_key'),
                'anthropic-version' => self::API_VERSION,
                'content-type' => 'application/json',
            ])
                ->timeout(max(30, (int) config('health-monitor.http.timeout', 15)))
                ->post(self::ENDPOINT, [
                    'model' => config('health-monitor.ai.model', 'claude-opus-4-8'),
                    'max_tokens' => (int) config('health-monitor.ai.max_tokens', 1024),
                    'system' => 'You are a senior Laravel developer reviewing package health data. '
                        .'Give a direct 2-4 sentence verdict: should the team install this package? '
                        .'Mention the strongest signal for and the biggest risk (if any). '
                        .'Plain text only, no markdown, no preamble.',
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' => $this->prompt($report),
                        ],
                    ],
                ]);

            if (! $response->successful()) {
                return null;
            }

            $data = $response->json();

            if (! isset($data['content']) || ! is_array($data['content'])) {
                return null;
            }

            foreach ($data['content'] as $block) {
                if (isset($block['type'], $block['text']) && $block['type'] === 'text') {
                    return trim($block['text']);
                }
            }
        } catch (\Exception $e) {
            return null;
        }

        return null;
    }

    /**
     * @param  HealthReport  $report
     * @return string
     */
    protected function prompt(HealthReport $report)
    {
        $data = $report->toArray();
        unset($data['ai_verdict'], $data['sources'], $data['alternatives']);

        return "Package health data (from Packagist and GitHub):\n\n"
            .json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
            ."\n\nVerdict:";
    }
}
