<?php

declare(strict_types=1);

namespace Waynestate\Advisor\Tests\Site;

use PHPUnit\Framework\TestCase;

/**
 * The front page's map and neighborhood are placed by hand, so a project added
 * to data/projects.json can go missing from them (Citrus did, for a day). One
 * source, data/projects.json, is checked against both: every project but
 * ADVISOR (the hub, not a place) has a place in site/assets/advisor.js, and
 * every project has a card in the neighborhood. A map that skips a town is
 * just a very confident brochure.
 */
final class MapPlacesTest extends TestCase
{
    public function testEveryProjectButTheHubHasAPlaceOnTheMap(): void
    {
        $root = dirname(__DIR__, 2);
        $js = str_replace("\r\n", "\n", (string) file_get_contents($root . '/site/assets/advisor.js'));

        $this->assertSame(1, preg_match('/var PLACES = \{\n(.*?)\n\s*\};/s', $js, $block), 'site/assets/advisor.js has no PLACES block.');
        preg_match_all('/^\s*"?([a-z-]+)"?:\s*\{/m', $block[1], $matches);
        $places = $matches[1];
        sort($places);

        $expected = array_values(array_diff(array_keys($this->projects($root)), ['advisor']));
        sort($expected);

        $this->assertSame($expected, $places, 'The map in site/assets/advisor.js (PLACES) and data/projects.json disagree: give each new project a place, or drop the place of a project that left.');
    }

    public function testEveryProjectHasANeighborhoodCard(): void
    {
        $root = dirname(__DIR__, 2);
        $html = (string) file_get_contents($root . '/site/index.html');

        $this->assertSame(1, preg_match('#<ul class="hood">(.*?)</ul>#s', $html, $hood), 'site/index.html has no neighborhood list.');
        preg_match_all('#<span class="hood__name">(?:<a [^>]*>)?([^<]+)#', $hood[1], $matches);
        $cards = array_map('strtolower', $matches[1]);
        sort($cards);

        $names = array_map('strtolower', array_values($this->projects($root)));
        sort($names);

        $this->assertSame($names, $cards, 'The neighborhood in site/index.html and data/projects.json disagree: every project gets one card.');
    }

    /** @return array<string, string> project id => display name, from data/projects.json */
    private function projects(string $root): array
    {
        $data = json_decode((string) file_get_contents($root . '/data/projects.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($data);
        $this->assertIsArray($data['projects'] ?? null);

        $out = [];
        foreach ($data['projects'] as $project) {
            $this->assertIsArray($project);
            $this->assertIsString($project['id'] ?? null);
            $this->assertIsString($project['name'] ?? null);
            $out[$project['id']] = $project['name'];
        }

        return $out;
    }
}
