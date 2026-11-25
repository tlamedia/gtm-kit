<?php
/**
 * GTM Kit plugin file.
 *
 * @package GTM Kit
 */

namespace TLA_Media\GTM_Kit\Options;

/**
 * Option Validator
 *
 * Validates option values against schema rules.
 */
final class OptionValidator {

	/**
	 * Validate option value
	 *
	 * @param string $group Option group.
	 * @param string $key Option key.
	 * @param mixed  $value Value to validate.
	 * @return ValidationResult
	 */
	public function validate( string $group, string $key, $value ): ValidationResult {
		$schema = OptionSchema::get_option_schema( $group, $key );

		if ( ! $schema ) {
			// Option not in schema - allow (backward compatibility).
			return ValidationResult::valid();
		}

		// Type validation.
		if ( isset( $schema['type'] ) ) {
			$result = $this->validate_type( $value, $schema['type'], $key );
			if ( ! $result->is_valid() ) {
				return $result;
			}
		}

		// Custom validation callback.
		if ( isset( $schema['validate'] ) && is_callable( $schema['validate'] ) ) {
			$callback = $schema['validate'];
			$is_valid = false;

			// Check if validator has extra parameters.
			if ( is_array( $callback ) && count( $callback ) > 2 ) {
				// Extract method and extra params.
				$method   = array_slice( $callback, 0, 2 );
				$params   = array_slice( $callback, 2 );
				$is_valid = call_user_func_array( $method, array_merge( [ $value ], $params ) );
			} else {
				$is_valid = $callback( $value );
			}

			if ( ! $is_valid ) {
				return ValidationResult::error(
					sprintf( 'Invalid value for %s', $key ),
					'validation_failed'
				);
			}
		}

		return ValidationResult::valid();
	}

	/**
	 * Validate type
	 *
	 * @param mixed  $value Value to validate.
	 * @param string $expected_type Expected type.
	 * @param string $key Option key (for error message).
	 * @return ValidationResult
	 */
	private function validate_type( $value, string $expected_type, string $key ): ValidationResult {
		$actual_type = gettype( $value );

		// Handle 'integer' vs 'int' naming.
		if ( $expected_type === 'integer' && $actual_type === 'integer' ) {
			return ValidationResult::valid();
		}

		// Handle integer type - accept numeric strings and booleans.
		if ( $expected_type === 'integer' ) {
			// Accept numeric strings (from frontend form inputs).
			if ( is_numeric( $value ) ) {
				return ValidationResult::valid();
			}
			// Accept booleans (true -> 1, false -> 0).
			if ( is_bool( $value ) ) {
				return ValidationResult::valid();
			}
		}

		// Accept every value with a readable boolean meaning, which the save coerces to that boolean.
		if ( $expected_type === 'boolean' && null !== Options::read_boolean( $value ) ) {
			return ValidationResult::valid();
		}

		// Handle string type - accept most scalar values.
		if ( $expected_type === 'string' && is_scalar( $value ) ) {
			return ValidationResult::valid();
		}

		// Handle actual type match.
		if ( $actual_type === $expected_type ) {
			return ValidationResult::valid();
		}

		return ValidationResult::error(
			sprintf(
				'Type mismatch for %s: expected %s, got %s',
				$key,
				$expected_type,
				$actual_type
			),
			'type_mismatch'
		);
	}

	/**
	 * Repair the values a save carries unchanged from the stored settings.
	 *
	 * The settings screen sends every stored value of a group back with each
	 * save, so a value stored with the wrong type would block every save
	 * although the user never touched it, and a toggle cannot send it back in
	 * any other shape. Such a value is repaired instead of refused. A value
	 * that differs from the stored one is left for validation to judge.
	 *
	 * @param array<string, mixed> $options Options by group.
	 * @return array<string, mixed> The options, with untouched values of the wrong type repaired.
	 */
	public function repair_stored_values( array $options ): array {
		foreach ( $options as $group => $keys ) {
			if ( ! is_array( $keys ) ) {
				continue;
			}

			foreach ( $keys as $key => $value ) {
				$schema = OptionSchema::get_option_schema( (string) $group, (string) $key );

				if ( ! isset( $schema['type'] )
					|| $this->validate_type( $value, (string) $schema['type'], (string) $key )->is_valid()
					|| ! OptionSchema::is_stored_value( (string) $group, (string) $key, $value ) ) {
					continue;
				}

				$options[ $group ][ $key ] = $this->normalise( (string) $group, (string) $key, $value );
			}
		}

		return $options;
	}

	/**
	 * The value a setting is stored as once its type is put right.
	 *
	 * A boolean with a readable meaning becomes that boolean, and one without
	 * becomes the setting's default. A value of any other type is kept when
	 * its type is valid and replaced by the default when it is not. A setting
	 * with no declared type is kept as it is.
	 *
	 * @param string $group Option group.
	 * @param string $key Option key.
	 * @param mixed  $value The stored or submitted value.
	 * @return mixed
	 */
	public function normalise( string $group, string $key, $value ) {
		$schema = OptionSchema::get_option_schema( $group, $key );

		if ( ! isset( $schema['type'] ) ) {
			return $value;
		}

		if ( 'boolean' === $schema['type'] ) {
			return Options::read_boolean( $value ) ?? Options::to_boolean( $schema['default'] ?? false );
		}

		return $this->validate_type( $value, (string) $schema['type'], $key )->is_valid() ? $value : ( $schema['default'] ?? null );
	}

	/**
	 * Validate all options in a group
	 *
	 * @param array<string, mixed> $options Options by group.
	 * @return array<string, ValidationResult> Results keyed by "group.key".
	 */
	public function validate_all( array $options ): array {
		$results = [];

		foreach ( $options as $group => $keys ) {
			if ( ! is_array( $keys ) ) {
				continue;
			}

			foreach ( $keys as $key => $value ) {
				$option_key             = "$group.$key";
				$results[ $option_key ] = $this->validate( $group, $key, $value );
			}
		}

		return $results;
	}
}
