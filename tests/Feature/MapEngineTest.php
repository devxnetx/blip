<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MapEngineTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function pagesWithAMap(): array
    {
        return [
            'map' => ['/map', 'map.js'],
            'embed' => ['/embed/makaroon', 'map.js'],
        ];
    }

    #[DataProvider('pagesWithAMap')]
    public function test_map_pages_can_draw_without_webgl(string $url, string $script): void
    {
        $this->get($url)
            ->assertOk()
            ->assertSeeInOrder([
                'map-style.js',
                'maplibre-gl.js',
                'map-engine.js',
                'data-leaflet=',
                'data-renderer=',
                'data-flat=',
                'map-pins.js',
                '/'.$script,
            ], false);
    }

    public function test_every_file_of_the_simple_map_is_on_this_site(): void
    {
        $html = $this->get('/map')->assertOk()->getContent();

        preg_match_all('/data-(?:style|leaflet|renderer|flat)="([^"]+)"/', $html, $found);

        $this->assertCount(4, $found[1]);
        foreach ($found[1] as $url) {
            $this->assertStringStartsWith(url('/'), $url);
            $this->assertFileExists(public_path(ltrim((string) parse_url($url, PHP_URL_PATH), '/')));
        }
    }
}
