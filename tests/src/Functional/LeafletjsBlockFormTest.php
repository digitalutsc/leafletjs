<?php

namespace Drupal\Tests\leafletjs\Functional;

use Drupal\block\Entity\Block;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\Entity\File;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the LeafletJS block: its form, file processing and rendered page.
 *
 * Only leafletjs and block are listed, so the test installs whatever the
 * module declares it depends on, as a site enabling it would.
 *
 * @group leafletjs
 */
#[RunTestsInSeparateProcesses]
class LeafletjsBlockFormTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['leafletjs', 'block'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * A user who can administer blocks.
   *
   * @var \Drupal\user\UserInterface
   */
  protected $admin;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->admin = $this->drupalCreateUser(['administer blocks']);
  }

  /**
   * Tests the form's fields and their defaults.
   */
  public function testFormDefaults() {
    $this->drupalLogin($this->admin);
    $this->drupalGet('admin/structure/block/add/leafletjs_block/stark');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldValueEquals('settings[map_height]', '600px');
    $this->assertSession()->fieldExists('files[settings_custom_location_file]');
    $this->assertSession()->checkboxNotChecked('settings[override_autofit]');
    $this->assertSession()->fieldValueEquals('settings[default_lat]', '0');
    $this->assertSession()->fieldValueEquals('settings[default_lon]', '0');
    $this->assertSession()->fieldValueEquals('settings[default_zoom]', '18');
  }

  /**
   * Tests that only block administrators can reach the form.
   */
  public function testFormAccess() {
    $this->drupalGet('admin/structure/block/add/leafletjs_block/stark');
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser([]));
    $this->drupalGet('admin/structure/block/add/leafletjs_block/stark');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests saving the settings and the page that shows the block.
   */
  public function testSaveSettingsAndRender() {
    $this->placeMapBlock([
      'settings[map_height]' => '750px',
      'settings[override_autofit]' => TRUE,
      'settings[default_lat]' => '51.505',
      'settings[default_lon]' => '-0.09',
      'settings[default_zoom]' => '2',
    ]);

    $settings = Block::load('map')->getPlugin()->getConfiguration();
    $this->assertSame('750px', $settings['map_height']);
    $this->assertTrue((bool) $settings['override_autofit']);
    $this->assertSame('51.505', $settings['default_lat']);
    $this->assertSame('-0.09', $settings['default_lon']);
    $this->assertEquals(2, $settings['default_zoom']);
    $this->assertNull($settings['custom_location_file']);

    // The form shows the saved values.
    $this->drupalGet('admin/structure/block/manage/map');
    $this->assertSession()->fieldValueEquals('settings[map_height]', '750px');
    $this->assertSession()->checkboxChecked('settings[override_autofit]');
    $this->assertSession()->fieldValueEquals('settings[default_lat]', '51.505');
    $this->assertSession()->fieldValueEquals('settings[default_lon]', '-0.09');
    $this->assertSession()->fieldValueEquals('settings[default_zoom]', '2');

    // Anonymous visitors see the map.
    $this->drupalLogout();
    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementAttributeContains('css', 'div#leafletjs', 'style', 'height: 750px;');
    $this->assertSession()->elementTextContains('css', '.leafletjs-instructions', 'Click on clusters to zoom in and explore locations');
    $this->assertSession()->responseContains('https://unpkg.com/leaflet@1.9.4/dist/leaflet.js');
    $this->assertSession()->responseContains('https://unpkg.com/leaflet@1.9.4/dist/leaflet.css');
    $this->assertSession()->responseContains('leafletjs/js/markercluster-src.js');
    $this->assertSession()->responseContains('leafletjs/js/L.Control.ResetView.min.js');
    $this->assertSession()->responseContains('leafletjs/js/leafletjs.js');
    $this->assertSession()->elementNotExists('css', 'script[src*="addressPoints_"]');

    $this->assertSame([
      'override_autofit' => TRUE,
      'default_lat' => 51.505,
      'default_lon' => -0.09,
      'default_zoom' => 2,
    ], $this->getDrupalSettings()['leafletjs']);
  }

  /**
   * Tests that the zoom level must be between 1 and 18.
   */
  public function testZoomValidation() {
    $this->drupalLogin($this->admin);
    foreach (['0', '19'] as $zoom) {
      $this->drupalGet('admin/structure/block/add/leafletjs_block/stark');
      $this->submitForm([
        'id' => 'map',
        'region' => 'content',
        'settings[default_zoom]' => $zoom,
      ], 'Save block');
      $this->assertSession()->pageTextContains('Default Zoom Level must be');
      $this->assertNull(Block::load('map'));
    }
  }

  /**
   * Tests that the map height is output as text inside the style attribute.
   */
  public function testMapHeightIsEscaped() {
    $this->placeMapBlock([
      'settings[map_height]' => '1px"><script>alert("leafletjs")</script>',
    ]);
    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->responseNotContains('<script>alert("leafletjs")</script>');
    $this->assertSession()->elementsCount('css', 'div#leafletjs', 1);
  }

  /**
   * Tests a CSV upload: converted to a JS data file the page loads.
   */
  public function testCsvUpload() {
    $csv = "Title,Coordinates,Link,Thumbnail\n"
      . "\"Place one\",\"43.78, -79.18\",https://example.com/node/1,https://example.com/one.jpg\n"
      . "\n"
      . "\"Place, two\",\"51.5,-0.09\",https://example.com/node/2,\n"
      . "\"No coordinates\",,https://example.com/node/3,\n"
      . "\"Bad coordinates\",\"12.5\",https://example.com/node/4,\n";
    $this->placeMapBlock([], $this->writeUpload('places.csv', $csv));
    $this->assertSession()->pageTextContains('Successfully processed 2 locations');

    $file = $this->getDataFile();
    $this->assertMatchesRegularExpression('#^public://leafletjs/addressPoints_\d+\.js$#', $file->getFileUri());
    $this->assertTrue($file->isPermanent());
    $this->assertSame('var addressPoints = ' . json_encode([
      [43.78, -79.18, 'Place one', 'https://example.com/one.jpg', 'https://example.com/node/1'],
      [51.5, -0.09, 'Place, two', '', 'https://example.com/node/2'],
    ]), file_get_contents($file->getFileUri()));

    // The uploaded CSV itself is not kept.
    $this->assertEmpty($this->loadFilesByName('places.csv'));
    $usage = $this->container->get('file.usage')->listUsage($file);
    $this->assertEquals(['leafletjs_block' => 1], $usage['leafletjs']['block']);

    $this->drupalLogout();
    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementAttributeContains('css', 'head script[src*="addressPoints_"]', 'src', $file->createFileUrl());
  }

  /**
   * Tests a GeoJSON upload: converted to a JS data file the page loads.
   */
  public function testGeoJsonUpload() {
    $geojson = [
      'type' => 'FeatureCollection',
      'features' => [
        [
          'type' => 'Feature',
          'geometry' => ['type' => 'Point', 'coordinates' => [18.69, -51.06]],
          'properties' => ['title' => 'Materials <b>&</b> more'],
        ],
        [
          'type' => 'Feature',
          'geometry' => ['type' => 'Point', 'coordinates' => [120.58, -67.78]],
          'properties' => ['title' => 'Manuscripts'],
        ],
      ],
    ];
    $this->placeMapBlock([], $this->writeUpload('places.geojson', json_encode($geojson)));
    $this->assertSession()->pageTextContains('Successfully processed 2 locations');

    $file = $this->getDataFile();
    $this->assertSame('var geoJsonData = ' . json_encode($geojson), file_get_contents($file->getFileUri()));

    $this->drupalGet('<front>');
    $this->assertSession()->elementExists('css', 'head script[src*="addressPoints_"]');
  }

  /**
   * Tests a .json file, which is processed like a .geojson one.
   */
  public function testJsonUpload() {
    $json = ['type' => 'FeatureCollection', 'features' => []];
    $this->placeMapBlock([], $this->writeUpload('places.json', json_encode($json)));
    $this->assertSession()->pageTextContains('Successfully processed 0 locations');
    $this->assertSame('var geoJsonData = ' . json_encode($json), file_get_contents($this->getDataFile()->getFileUri()));
  }

  /**
   * Tests invalid uploads: an error, and no data file.
   */
  public function testInvalidUploads() {
    $this->placeMapBlock([], $this->writeUpload('broken.json', '{"type": '));
    $this->assertSession()->pageTextContains('Invalid JSON file');
    $this->assertNull(Block::load('map')->getPlugin()->getConfiguration()['custom_location_file']);

    $this->drupalGet('admin/structure/block/manage/map');
    $this->submitForm([
      'files[settings_custom_location_file]' => $this->writeUpload('empty.csv', "Title,Coordinates\n\"Nowhere\",\n"),
    ], 'Save block');
    $this->assertSession()->pageTextContains('No valid locations in CSV');
    $this->assertNull(Block::load('map')->getPlugin()->getConfiguration()['custom_location_file']);
    $this->assertEmpty($this->loadFilesByName('addressPoints_', 'STARTS_WITH'));

    // The page still shows a map, just without data.
    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', 'div#leafletjs');
    $this->assertSession()->elementNotExists('css', 'script[src*="addressPoints_"]');
  }

  /**
   * Tests that files of other types are refused.
   */
  public function testDisallowedExtension() {
    $this->drupalLogin($this->admin);
    $this->drupalGet('admin/structure/block/add/leafletjs_block/stark');
    $this->submitForm([
      'id' => 'map',
      'region' => 'content',
      'files[settings_custom_location_file]' => $this->writeUpload('places.txt', "Title,Coordinates\n\"A\",\"1, 2\"\n"),
    ], 'Save block');
    $this->assertSession()->pageTextContains('Only files with the following extensions are allowed: csv json geojson');
    $this->assertEmpty($this->loadFilesByName('addressPoints_', 'STARTS_WITH'));
  }

  /**
   * Tests that saving again without a new upload keeps the data file.
   */
  public function testResaveKeepsDataFile() {
    $this->placeMapBlock([], $this->writeUpload('places.csv', "Title,Coordinates\n\"A\",\"1, 2\"\n"));
    $file = $this->getDataFile();

    $this->drupalGet('admin/structure/block/manage/map');
    $this->submitForm(['settings[map_height]' => '300px'], 'Save block');
    $this->assertSession()->pageTextNotContains('Successfully processed');

    $settings = Block::load('map')->getPlugin()->getConfiguration();
    $this->assertEquals($file->id(), $settings['custom_location_file']);
    $this->assertSame('300px', $settings['map_height']);
    $this->assertFileExists($file->getFileUri());
  }

  /**
   * Tests that a new upload replaces the previous data file.
   */
  public function testReplaceDataFile() {
    $this->placeMapBlock([], $this->writeUpload('first.csv', "Title,Coordinates\n\"A\",\"1, 2\"\n"));
    $first = $this->getDataFile();

    $this->drupalGet('admin/structure/block/manage/map');
    $this->submitForm([], 'Remove');
    $this->submitForm([
      'files[settings_custom_location_file]' => $this->writeUpload('second.csv', "Title,Coordinates\n\"B\",\"3, 4\"\n\"C\",\"5, 6\"\n"),
    ], 'Save block');
    $this->assertSession()->pageTextContains('Successfully processed 2 locations');

    $second = $this->getDataFile();
    $this->assertNotEquals($first->id(), $second->id());
    $this->assertSame('var addressPoints = ' . json_encode([
      [3.0, 4.0, 'B', '', ''],
      [5.0, 6.0, 'C', '', ''],
    ]), file_get_contents($second->getFileUri()));
    $this->container->get('entity_type.manager')->getStorage('file')->resetCache();
    $this->assertNull(File::load($first->id()));

    $this->drupalGet('<front>');
    $this->assertSession()->elementsCount('css', 'script[src*="addressPoints_"]', 1);
    $this->assertSession()->elementAttributeContains('css', 'head script[src*="addressPoints_"]', 'src', $second->createFileUrl());
  }

  /**
   * Tests that a new data file never overwrites an existing one.
   *
   * Data files are named after the second they were saved in. Files with
   * the names of the next two minutes stand in for files another save made
   * in the same second.
   */
  public function testDataFileNameCollision() {
    $directory = 'public://leafletjs';
    $this->container->get('file_system')->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
    $now = time();
    for ($time = $now - 5; $time <= $now + 120; $time++) {
      file_put_contents("$directory/addressPoints_$time.js", 'var other = 1');
    }

    $this->placeMapBlock([], $this->writeUpload('places.csv', "Title,Coordinates\n\"A\",\"1, 2\"\n"));

    $file = $this->getDataFile();
    $this->assertMatchesRegularExpression('#^public://leafletjs/addressPoints_\d+_\d+\.js$#', $file->getFileUri());
    $this->assertSame('var addressPoints = ' . json_encode([[1.0, 2.0, 'A', '', '']]), file_get_contents($file->getFileUri()));
    for ($time = $now - 5; $time <= $now + 120; $time++) {
      $this->assertSame('var other = 1', file_get_contents("$directory/addressPoints_$time.js"));
    }
  }

  /**
   * Tests removing the data file.
   */
  public function testRemoveDataFile() {
    $this->placeMapBlock([], $this->writeUpload('places.csv', "Title,Coordinates\n\"A\",\"1, 2\"\n"));
    $file = $this->getDataFile();

    $this->drupalGet('admin/structure/block/manage/map');
    $this->submitForm([], 'Remove');
    $this->submitForm([], 'Save block');
    $this->assertSession()->pageTextContains('Location data file has been removed');
    $this->assertNull(Block::load('map')->getPlugin()->getConfiguration()['custom_location_file']);
    $this->container->get('entity_type.manager')->getStorage('file')->resetCache();
    $this->assertNull(File::load($file->id()));
    $this->assertFileDoesNotExist($file->getFileUri());

    $this->drupalGet('<front>');
    $this->assertSession()->elementExists('css', 'div#leafletjs');
    $this->assertSession()->elementNotExists('css', 'script[src*="addressPoints_"]');
  }

  /**
   * Tests a block whose data file was deleted: map without data, no error.
   */
  public function testMissingDataFile() {
    $this->placeMapBlock([], $this->writeUpload('places.csv', "Title,Coordinates\n\"A\",\"1, 2\"\n"));
    $file = $this->getDataFile();
    $file->delete();

    $this->drupalGet('admin/structure/block/manage/map');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalLogout();
    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', 'div#leafletjs');
    $this->assertSession()->elementNotExists('css', 'script[src*="addressPoints_"]');
  }

  /**
   * Tests the module's help page.
   */
  public function testHelp() {
    $this->container->get('module_installer')->install(['help']);
    $this->drupalLogin($this->drupalCreateUser(['access help pages']));
    $this->drupalGet('admin/help/leafletjs');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Displays interactive Leaflet map with marker clustering.');
  }

  /**
   * Places the block with ID "map" in the content region through its form.
   *
   * @param array $edit
   *   Form values in addition to the ID and region.
   * @param string|null $upload
   *   Path of a file to upload as the location data file, if any.
   */
  protected function placeMapBlock(array $edit = [], ?string $upload = NULL) {
    $this->drupalLogin($this->admin);
    $this->drupalGet('admin/structure/block/add/leafletjs_block/stark');
    $edit += ['id' => 'map', 'region' => 'content'];
    if ($upload) {
      $edit['files[settings_custom_location_file]'] = $upload;
    }
    $this->submitForm($edit, 'Save block');
    $this->assertSession()->pageTextContains('The block configuration has been saved.');
    $this->assertNotNull(Block::load('map'));
  }

  /**
   * Writes a file to upload.
   *
   * @param string $name
   *   The file name.
   * @param string $contents
   *   The file contents.
   *
   * @return string
   *   The file's real path.
   */
  protected function writeUpload(string $name, string $contents): string {
    $path = $this->container->get('file_system')->getTempDirectory() . '/' . $name;
    file_put_contents($path, $contents);
    return realpath($path);
  }

  /**
   * Loads the data file configured on the "map" block.
   *
   * @return \Drupal\file\FileInterface
   *   The file.
   */
  protected function getDataFile() {
    $fid = Block::load('map')->getPlugin()->getConfiguration()['custom_location_file'];
    $this->assertNotEmpty($fid);
    $this->container->get('entity_type.manager')->getStorage('file')->resetCache();
    $file = File::load($fid);
    $this->assertNotNull($file);
    $this->assertFileExists($file->getFileUri());
    return $file;
  }

  /**
   * Loads file entities by file name.
   *
   * @param string $name
   *   The file name.
   * @param string $operator
   *   The query operator.
   *
   * @return \Drupal\file\FileInterface[]
   *   The files.
   */
  protected function loadFilesByName(string $name, string $operator = '='): array {
    $storage = $this->container->get('entity_type.manager')->getStorage('file');
    $storage->resetCache();
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('filename', $name, $operator)
      ->execute();
    return $storage->loadMultiple($ids);
  }

}
