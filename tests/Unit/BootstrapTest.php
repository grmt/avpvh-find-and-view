<?php declare( strict_types = 1 );

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Loads the plugin's main file the way WordPress does, with only the few
 * WordPress functions it calls stubbed, in a process of its own.
 */
final class BootstrapTest extends TestCase {
	#[RunInSeparateProcess]
	public function test_main_file_defines_its_version_and_hooks_in(): void {
		$root = dirname( __DIR__, 2 );
		define( 'ABSPATH', sys_get_temp_dir() . '/' );
		$GLOBALS['fav_hooks'] = [];
		require __DIR__ . '/bootstrap-stubs.php';

		require $root . '/avpvh-find-and-view.php';

		// The version is kept in step in the header, the constant and the readme.
		preg_match( '/^ \* Version:\s*(\S+)$/m', (string) file_get_contents( $root . '/avpvh-find-and-view.php' ), $header );
		preg_match( '/^Stable tag:\s*(\S+)$/m', (string) file_get_contents( $root . '/readme.txt' ), $readme );
		self::assertSame( $header[1], AVPVH_FAV_VERSION );
		self::assertSame( $readme[1], AVPVH_FAV_VERSION );

		self::assertSame( [ [ \Avpvh\FindAndView\Main::class, 'boot' ] ], $GLOBALS['fav_hooks']['init'] );
		$links = $GLOBALS['fav_hooks']['plugin_action_links_avpvh-find-and-view/avpvh-find-and-view.php'][0]( [ 'deactivate' => 'x' ] );
		self::assertSame( [ 'settings', 'deactivate' ], array_keys( $links ) );
	}
}
