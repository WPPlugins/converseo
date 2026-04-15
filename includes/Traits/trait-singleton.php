<?php
/**
 * Singleton trait which implements Singleton pattern.
 *
 * @package Converseo
 */

namespace Converseo\Traits;

/**
 * Trait Singleton
 */
trait Singleton {

	/**
	 * Protected class constructor to prevent direct object creation.
	 */
	protected function __construct() {
	}

	/**
	 * Prevent object cloning.
	 */
	final protected function __clone() {
	}

	/**
	 * Returns new or existing Singleton instance.
	 *
	 * @return static Singleton instance of the class.
	 */
	final public static function get_instance(): static {
		static $instance = [];

		$called_class = get_called_class();

		if ( ! isset( $instance[ $called_class ] ) ) {
			$instance[ $called_class ] = new $called_class();
		}

		return $instance[ $called_class ];
	}
}
