<?php
defined('MOODLE_INTERNAL') || die();

$plugin->version   = 2025103012;
$plugin->requires  = 2014051200; // Moodle 2.7.
$plugin->component = 'block_asag';
$plugin->maturity  = MATURITY_ALPHA;
$plugin->release   = '0.2 legacy';

// The block is only a course-page entry point for the local ASAG plugin.
$plugin->dependencies = array(
    'local_asag' => 2025103012,
);
