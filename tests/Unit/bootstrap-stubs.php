<?php declare( strict_types = 1 );

// The WordPress functions avpvh-find-and-view.php calls while loading, for
// BootstrapTest. Hooks are recorded in $GLOBALS['fav_hooks'].

function add_action( string $hook, callable|array $callback, int $priority = 10, int $args = 1 ): bool {
	$GLOBALS['fav_hooks'][ $hook ][] = $callback;
	return true;
}

function add_filter( string $hook, callable|array $callback, int $priority = 10, int $args = 1 ): bool {
	return add_action( $hook, $callback, $priority, $args );
}

function plugin_basename( string $file ): string {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}

function admin_url( string $path = '' ): string {
	return '/wp-admin/' . $path;
}

function __( string $text, string $domain = 'default' ): string {
	return $text;
}
