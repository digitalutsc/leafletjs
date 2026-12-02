<?php

namespace Drupal\Tests\leafletjs\Kernel;

use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the render array of the LeafletJS block.
 *
 * @group leafletjs
 */
#[RunTestsInSeparateProcesses]
class LeafletjsBlockBuildTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'file', 'block', 'leafletjs'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
  }

  /**
   * Tests the defaults: libraries, settings and template variables.
   */
  public function testDefaults() {
    $build = $this->buildBlock();

    $this->assertSame('leafletjs', $build['#theme']);
    $this->assertSame('600px', $build['#map_height']);
    $this->assertSame(3600, $build['#cache']['max-age']);
    // The data file and the init script must come after the base libraries.
    $this->assertSame(['leafletjs/map_base', 'leafletjs/map_init'], $build['#attached']['library']);
    $this->assertSame([
      'override_autofit' => FALSE,
      'default_lat' => 0.0,
      'default_lon' => 0.0,
      'default_zoom' => 18,
    ], $build['#attached']['drupalSettings']['leafletjs']);
    $this->assertArrayNotHasKey('html_head', $build['#attached']);
  }

  /**
   * Tests that the settings reach drupalSettings with their types.
   *
   * The values are the ones stored by the menus site's block.
   */
  public function testSettings() {
    $build = $this->buildBlock([
      'map_height' => '750px',
      'override_autofit' => 1,
      'default_lat' => '51.505',
      'default_lon' => '-0.09',
      'default_zoom' => '2',
    ]);

    $this->assertSame('750px', $build['#map_height']);
    $this->assertSame([
      'override_autofit' => TRUE,
      'default_lat' => 51.505,
      'default_lon' => -0.09,
      'default_zoom' => 2,
    ], $build['#attached']['drupalSettings']['leafletjs']);
  }

  /**
   * Tests empty and non-numeric coordinates: they become numbers.
   */
  public function testNonNumericSettings() {
    $build = $this->buildBlock([
      'override_autofit' => 0,
      'default_lat' => '',
      'default_lon' => 'abc',
      'default_zoom' => '',
    ]);
    $this->assertSame([
      'override_autofit' => FALSE,
      'default_lat' => 0.0,
      'default_lon' => 0.0,
      'default_zoom' => 0,
    ], $build['#attached']['drupalSettings']['leafletjs']);
  }

  /**
   * Tests that the data file is added to the page head as a script.
   */
  public function testDataFile() {
    $file = File::create(['uri' => 'public://leafletjs/addressPoints_1.js']);
    $file->setPermanent();
    $file->save();

    $build = $this->buildBlock(['custom_location_file' => $file->id()]);

    $this->assertSame([
      [
        [
          '#tag' => 'script',
          '#attributes' => [
            'src' => $file->createFileUrl(),
            'type' => 'text/javascript',
          ],
        ],
        'leafletjs_custom_location',
      ],
    ], $build['#attached']['html_head']);
    $this->assertSame(['leafletjs/map_base', 'leafletjs/map_init'], $build['#attached']['library']);
  }

  /**
   * Tests a data file ID whose file no longer exists.
   */
  public function testMissingDataFile() {
    $build = $this->buildBlock(['custom_location_file' => '114023']);
    $this->assertArrayNotHasKey('html_head', $build['#attached']);
    $this->assertSame(['leafletjs/map_base', 'leafletjs/map_init'], $build['#attached']['library']);
  }

  /**
   * Tests that the module's libraries are defined as the block expects.
   */
  public function testLibraries() {
    $discovery = $this->container->get('library.discovery');
    $path = $this->container->get('extension.list.module')->getPath('leafletjs');

    $base = $discovery->getLibraryByName('leafletjs', 'map_base');
    $js = array_column($base['js'], 'data');
    $this->assertContains('https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', $js);
    $this->assertContains($path . '/js/markercluster-src.js', $js);
    $this->assertContains($path . '/js/L.Control.ResetView.min.js', $js);
    $this->assertNotContains($path . '/js/leafletjs.js', $js);

    $init = $discovery->getLibraryByName('leafletjs', 'map_init');
    $this->assertSame([$path . '/js/leafletjs.js'], array_column($init['js'], 'data'));
    $this->assertContains('core/once', $init['dependencies']);
  }

  /**
   * Builds the block with the given configuration.
   *
   * @param array $configuration
   *   The block configuration.
   *
   * @return array
   *   The render array.
   */
  protected function buildBlock(array $configuration = []): array {
    return $this->container->get('plugin.manager.block')
      ->createInstance('leafletjs_block', $configuration)
      ->build();
  }

}
