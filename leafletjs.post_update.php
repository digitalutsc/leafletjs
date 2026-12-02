<?php

/**
 * @file
 * Post update functions for LeafletJS.
 */

/**
 * Store LeafletJS block settings with the types of the new config schema.
 */
function leafletjs_post_update_block_settings_schema_types() {
  // Blocks saved before the module had a schema store the form values as
  // they came (the file ID and zoom as strings, the auto-fit flag as an
  // integer). Saving a block casts each setting to its schema type.
  if (!\Drupal::moduleHandler()->moduleExists('block')) {
    return;
  }
  $storage = \Drupal::entityTypeManager()->getStorage('block');
  foreach ($storage->loadByProperties(['plugin' => 'leafletjs_block']) as $block) {
    $block->save();
  }
}
