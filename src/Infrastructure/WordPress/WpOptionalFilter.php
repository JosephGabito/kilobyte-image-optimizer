<?php
/**
 * Keep optional integration filters from interrupting a page or operation.
 *
 * @package KilobyteImageOptimizer
 */

declare(strict_types=1);

namespace Kilobyte\ImageOptimizer\Infrastructure\WordPress;

/** Applies an integration filter with its default as a fallback. */
final class WpOptionalFilter {

	/**
	 * @param string $hook     Filter name.
	 * @param mixed  $fallback Initial and fallback value.
	 * @param mixed  ...$args  Additional filter arguments.
	 * @return mixed
	 */
	public static function apply( string $hook, $fallback, ...$args ) {
		global $wp_current_filter, $wp_filter;
		$previous = $wp_current_filter;
		try {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Callers supply Kilobyte filter names.
			return apply_filters( $hook, $fallback, ...$args );
		} catch ( \Throwable $error ) {
			$abandoned = array_diff( array_slice( $wp_current_filter, count( $previous ) ), $previous );
			// Core only pops the public hook stack when a callback returns normally.
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$wp_current_filter = $previous;
			foreach ( array_unique( $abandoned ) as $name ) {
				$dispatcher = $wp_filter[ $name ] ?? null;
				if ( ! $dispatcher instanceof \WP_Hook || false === $dispatcher->current_priority() ) {
					continue;
				}
				// The interrupted dispatch also leaves an iteration active on the hook itself.
				$reset = new \WP_Hook();
				foreach ( $dispatcher->callbacks as $priority => $callbacks ) {
					foreach ( $callbacks as $callback ) {
						$reset->add_filter( $name, $callback['function'], $priority, $callback['accepted_args'] );
					}
				}
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				$wp_filter[ $name ] = $reset;
			}
			return $fallback;
		}
	}
}
