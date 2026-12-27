<?php
/**
 * Loads WordPress and the plugin for the tests.
 *
 * @package PTAM
 */

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );

$ptam_tests_dir = getenv( 'WP_TESTS_DIR' );

require_once $ptam_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	function () {
		// The blocks need built assets and these tests don't use them.
		update_option( 'ptam_options', array( 'disable_blocks' => 'on' ) );
		require dirname( __DIR__ ) . '/post-type-archive-mapping.php';
	}
);

require $ptam_tests_dir . '/includes/bootstrap.php';
