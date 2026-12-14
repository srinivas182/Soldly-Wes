<?php

namespace Tests\Unit\Marketing;

use App\Domain\Marketing\Showcase\FeatureCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * Keeps soldsolo.com.au up to date (Sprint 36.2): every sprint document must either add what it
 * built to FeatureCatalogue or be listed in FeatureCatalogue::NOTHING_TO_SHOW with the reason.
 */
class FeatureCatalogueTest extends TestCase
{
    /** @return list<string> sprint keys from docs/sprints, e.g. "33", "18.7", "14x", "16-17" */
    private function sprintDocs(): array
    {
        $keys = [];
        foreach (glob(__DIR__.'/../../../docs/sprints/sprint-*.md') ?: [] as $file) {
            if (preg_match('/^sprint-(\d+(?:\.\d+)?x?)(?:-(\d+))?-/', basename($file), $m) === 1) {
                $first = ltrim($m[1], '0') === '' || str_starts_with(ltrim($m[1], '0'), '.') ? '0'.ltrim($m[1], '0') : ltrim($m[1], '0');
                $keys[] = isset($m[2]) && $m[2] !== '' ? $first.'-'.$m[2] : $first;
            }
        }

        return array_values(array_unique($keys));
    }

    public function test_every_sprint_is_on_the_website_or_says_why_not(): void
    {
        $shown = FeatureCatalogue::sprints();
        $missing = [];
        foreach ($this->sprintDocs() as $key) {
            if (array_key_exists($key, FeatureCatalogue::NOTHING_TO_SHOW)) {
                continue;
            }
            foreach (explode('-', $key) as $n) {
                if (! in_array($n, $shown, true)) {
                    $missing[] = $key;
                }
            }
        }
        $this->assertSame([], array_values(array_unique($missing)),
            'Add what these sprints built to FeatureCatalogue (or to NOTHING_TO_SHOW with the reason), so soldsolo.com.au stays up to date.');
    }

    public function test_every_feature_is_complete_names_a_real_sprint_and_has_no_prices(): void
    {
        $docs = $this->sprintDocs();
        $known = array_merge(...array_map(fn (string $k) => explode('-', $k), $docs));
        foreach (FeatureCatalogue::AREAS as $id => $area) {
            $titles = [];
            $top = 0;
            foreach ($area['groups'] as $group) {
                foreach ($group['items'] as $item) {
                    $this->assertNotSame('', trim($item['title']));
                    $this->assertNotSame('', trim($item['body']));
                    $this->assertContains($item['sprint'], $known, "\"{$item['title']}\" names sprint {$item['sprint']}, which has no document.");
                    $this->assertDoesNotMatchRegularExpression('/\$\s?\d/', $item['body'], 'Prices come from Admin → Pricing, not the feature list.');
                    $titles[] = $item['title'];
                    $top += ($item['top'] ?? false) ? 1 : 0;
                }
            }
            $this->assertSame(count($titles), count(array_unique($titles)), "Duplicate feature titles in {$id}.");
            $this->assertGreaterThanOrEqual(3, $top, "{$id} needs at least three highlights for the home page.");
        }
    }
}
