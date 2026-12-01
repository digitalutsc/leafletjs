<?php

namespace Drupal\Tests\leafletjs\Kernel;

use Drupal\Core\Config\Schema\SchemaCheckTrait;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the post update that fixes the types of existing block settings.
 *
 * @group leafletjs
 */
#[RunTestsInSeparateProcesses]
class BlockSettingsUpdateTest extends KernelTestBase {

  use SchemaCheckTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'file', 'block', 'leafletjs'];

  /**
   * {@inheritdoc}
   *
   * The test stores settings that don't match the schema, as old sites do.
   */
  // phpcs:ignore DrupalPractice.Objects.StrictSchemaDisabled.StrictConfigSchema
  protected $strictConfigSchema = FALSE;

  /**
   * A block saved before the schema is valid after the update.
   */
  public function testMenusBlockSettings(): void {
    \Drupal::service('theme_installer')->install(['stark']);
    $name = 'block.block.stark_leafletjs';
    // The menus site's block, as stored in its database.
    $this->config($name)->setData([
      'langcode' => 'en',
      'status' => TRUE,
      'dependencies' => ['module' => ['leafletjs'], 'theme' => ['stark']],
      'id' => 'stark_leafletjs',
      'theme' => 'stark',
      'region' => 'content',
      'weight' => 0,
      'provider' => NULL,
      'plugin' => 'leafletjs_block',
      'settings' => [
        'id' => 'leafletjs_block',
        'label' => 'LeafletJS',
        'label_display' => '0',
        'provider' => 'leafletjs',
        'map_height' => '750px',
        'custom_location_file' => '114023',
        'override_autofit' => 1,
        'default_lat' => '51.505',
        'default_lon' => '-0.09',
        'default_zoom' => '2',
      ],
      'visibility' => [],
    ])->save(TRUE);
    $typed = \Drupal::service('config.typed');
    $this->assertIsArray($this->checkConfigSchema($typed, $name, $this->config($name)->getRawData()));

    \Drupal::moduleHandler()->loadInclude('leafletjs', 'php', 'leafletjs.post_update');
    leafletjs_post_update_block_settings_schema_types();

    $settings = $this->config($name)->getRawData()['settings'];
    $this->assertSame(114023, $settings['custom_location_file']);
    $this->assertTrue($settings['override_autofit']);
    $this->assertSame(2, $settings['default_zoom']);
    $this->assertSame('51.505', $settings['default_lat']);
    $this->assertSame('750px', $settings['map_height']);
    $this->assertTrue($this->checkConfigSchema($typed, $name, $this->config($name)->getRawData()));
  }

}
