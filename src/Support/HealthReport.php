<?php

namespace Elsner\HealthMonitor\Support;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * Immutable value object holding everything the analyzer collected
 * about a package. This is what the command renders and what the
 * --json flag serializes for CI/CD pipelines.
 */
class HealthReport implements Arrayable, JsonSerializable
{
    /** @var string */
    public $package;

    /** @var string|null */
    public $description;

    /** @var array<string,int> score per dimension (0-100) */
    public $scores = [];

    /** @var int overall 0-100 */
    public $overallScore = 0;

    /** @var string "Active / Safe" | "Aging / Caution" | "Risky / Avoid" */
    public $status = '';

    /** @var string plain-language recommendation */
    public $recommendation = '';

    /** @var array raw metrics (downloads, stars, issues, ...) */
    public $metrics = [];

    /** @var array|null laravel compatibility result */
    public $compatibility;

    /** @var array security advisories */
    public $advisories = [];

    /** @var bool */
    public $abandoned = false;

    /** @var string|null replacement package suggested by Packagist when abandoned */
    public $replacement;

    /** @var array list of ['name' => ..., 'downloads' => ..., 'description' => ...] */
    public $alternatives = [];

    /** @var array<string,string> source URLs the user can verify */
    public $sources = [];

    /** @var string|null optional AI verdict text */
    public $aiVerdict;

    /**
     * @return array
     */
    public function toArray()
    {
        return [
            'package' => $this->package,
            'description' => $this->description,
            'score' => $this->overallScore,
            'status' => $this->status,
            'recommendation' => $this->recommendation,
            'dimensions' => $this->scores,
            'metrics' => $this->metrics,
            'compatibility' => $this->compatibility,
            'security' => [
                'advisories' => $this->advisories,
                'abandoned' => $this->abandoned,
                'replacement' => $this->replacement,
            ],
            'alternatives' => $this->alternatives,
            'sources' => $this->sources,
            'ai_verdict' => $this->aiVerdict,
        ];
    }

    #[\ReturnTypeWillChange]
    public function jsonSerialize()
    {
        return $this->toArray();
    }
}
