<?php

/**
 * PHPUnit bootstrap for the plugin tests, run from the Kanboard folder.
 *
 * Kanboard 1.2.46 has its test base class in the global namespace; later versions have it in KanboardTests\units.
 */
require_once 'vendor/autoload.php';
require_once 'tests/units/Base.php';

if (! class_exists('KanboardTests\units\Base')) {
    class_alias('Base', 'KanboardTests\units\Base');
}
