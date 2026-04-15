<?php
/**
 * PSR-4 Autoloader for Converseo plugin.
 *
 * @package Converseo
 */

namespace Converseo;

/**
 * Class Autoloader
 *
 * Handles autoloading of plugin classes following WordPress naming conventions.
 */
class Autoloader {

	/**
	 * Namespace prefix for the plugin.
	 *
	 * @var string
	 */
	private const NAMESPACE_PREFIX = 'Converseo\\';

	/**
	 * Base directory for the namespace prefix.
	 *
	 * @var string
	 */
	private string $base_dir;

	/**
	 * Constructor.
	 *
	 * @param string $base_dir Base directory for autoloading.
	 */
	public function __construct( string $base_dir ) {
		$this->base_dir = rtrim( $base_dir, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
	}

	/**
	 * Register the autoloader.
	 *
	 * @return void
	 */
	public function register(): void {
		spl_autoload_register( [ $this, 'autoload' ] );
	}

	/**
	 * Autoload callback.
	 *
	 * @param string $class_name The fully-qualified class name.
	 *
	 * @return void
	 */
	public function autoload( string $class_name ): void {
		// Check if the class uses our namespace prefix.
		$len = strlen( self::NAMESPACE_PREFIX );

		if ( strncmp( self::NAMESPACE_PREFIX, $class_name, $len ) !== 0 ) {
			return;
		}

		// Get the relative class name.
		$relative_class = substr( $class_name, $len );

		// Build the file path.
		$file = $this->base_dir . 'includes' . DIRECTORY_SEPARATOR . $this->get_file_path( $relative_class );

		// If the file exists, require it.
		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}

	/**
	 * Convert a class name to a file path.
	 *
	 * Converts Snake_Case class names to kebab-case filenames with class- or trait- prefix.
	 * Example: Converseo\Admin\Settings_Page -> Admin/class-settings-page.php
	 * Example: Converseo\Traits\Singleton -> Traits/trait-singleton.php
	 *
	 * @param string $relative_class The relative class name.
	 *
	 * @return string The file path.
	 */
	private function get_file_path( string $relative_class ): string {
		$parts      = explode( '\\', $relative_class );
		$class_name = array_pop( $parts );

		// Determine the prefix based on the directory.
		$prefix = 'class-';
		if ( ! empty( $parts ) && 'Traits' === $parts[0] ) {
			$prefix = 'trait-';
		}

		// Convert Snake_Case to kebab-case for the file name.
		$file_name = $prefix . $this->to_kebab_case( $class_name ) . '.php';

		// Build directory path.
		$directory = '';
		if ( ! empty( $parts ) ) {
			$directory = implode( DIRECTORY_SEPARATOR, $parts ) . DIRECTORY_SEPARATOR;
		}

		return $directory . $file_name;
	}

	/**
	 * Convert Snake_Case or PascalCase to kebab-case.
	 *
	 * @param string $str The Snake_Case or PascalCase string.
	 *
	 * @return string The kebab-case string.
	 */
	private function to_kebab_case( string $str ): string {
		// Replace underscores with hyphens.
		$result = str_replace( '_', '-', $str );

		// Insert hyphen before uppercase letters (for PascalCase parts).
		$result = preg_replace( '/([a-z])([A-Z])/', '$1-$2', $result );
		$result = preg_replace( '/([A-Z]+)([A-Z][a-z])/', '$1-$2', $result );

		return strtolower( $result );
	}
}
