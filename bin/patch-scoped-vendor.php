<?php
/**
 * Post-Strauss patches for dynamic class names the prefixer cannot rewrite.
 *
 * Run automatically after `strauss` via the composer "prefix" script.
 *
 * @package SimpleLMS
 */

declare(strict_types=1);

$root = dirname( __DIR__ );

// php-font-lib builds directory-entry class names with string interpolation,
// which Strauss leaves unprefixed. Rewrite the base namespace in the string.
$font_file = $root . '/vendor-prefixed/dompdf/php-font-lib/src/FontLib/TrueType/File.php';
if ( file_exists( $font_file ) ) {
	$content = (string) file_get_contents( $font_file );
	$patched = str_replace(
		'"FontLib\\\\$type\\\\TableDirectoryEntry"',
		'"SimpleLMS\\\\Vendor\\\\FontLib\\\\$type\\\\TableDirectoryEntry"',
		$content
	);
	if ( $patched !== $content ) {
		file_put_contents( $font_file, $patched );
		echo "Patched php-font-lib dynamic TableDirectoryEntry class name.\n";
	}

	// getFontType() indexes the exploded class name at a fixed depth, which
	// breaks under the longer scoped namespace. Use the second-to-last part.
	$content = (string) file_get_contents( $font_file );
	$patched = str_replace(
		'    $class_parts = explode("\\\\", get_class($this));' . "\n" . '    return $class_parts[1];',
		'    $class_parts = explode("\\\\", get_class($this));' . "\n" . '    return $class_parts[ count($class_parts) - 2 ];',
		$content
	);
	if ( $patched !== $content ) {
		file_put_contents( $font_file, $patched );
		echo "Patched php-font-lib getFontType() namespace depth.\n";
	}
}