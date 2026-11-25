<?php
/**
 * Unit tests for how a boolean setting is read.
 *
 * A boolean setting can be stored in many shapes: real booleans from the
 * settings screen, and strings such as "on" or "1" written by older releases
 * or by other tools. Validation and the save read them through the same
 * method, so a value one of them accepts the other never misreads.
 *
 * @package TLA_Media\GTM_Kit
 */

namespace TLA_Media\GTM_Kit\Tests\Unit\Options;

use TLA_Media\GTM_Kit\Options\Options;
use Yoast\WPTestUtils\BrainMonkey\TestCase;

/**
 * Pins the boolean reading table.
 */
final class BooleanReadingTest extends TestCase {

	/**
	 * Values with a clear meaning, and what they mean.
	 *
	 * @return array<string, array{mixed, bool}>
	 */
	public function readable_values(): array {
		return [
			'true'                 => [ true, true ],
			'false'                => [ false, false ],
			'integer one'          => [ 1, true ],
			'integer zero'         => [ 0, false ],
			'string one'           => [ '1', true ],
			'string zero'          => [ '0', false ],
			'string true'          => [ 'true', true ],
			'string false'         => [ 'false', false ],
			'on'                   => [ 'on', true ],
			'off'                  => [ 'off', false ],
			'yes'                  => [ 'yes', true ],
			'no'                   => [ 'no', false ],
			'upper case on'        => [ 'ON', true ],
			'mixed case false'     => [ 'False', false ],
			'padded yes'           => [ ' yes ', true ],
			'padded no with a tab' => [ "\tNo\n", false ],
			'padded one'           => [ ' 1 ', true ],
			'empty string'         => [ '', false ],
			'null'                 => [ null, false ],
		];
	}

	/**
	 * Values with no readable meaning.
	 *
	 * @return array<string, array{mixed}>
	 */
	public function unreadable_values(): array {
		return [
			'unknown word'    => [ 'maybe' ],
			'enabled'         => [ 'enabled' ],
			'zero point zero' => [ '0.0' ],
			'one exponent'    => [ '1e0' ],
			'double zero'     => [ '00' ],
			'one point zero'  => [ '1.0' ],
			'integer two'     => [ 2 ],
			'negative one'    => [ -1 ],
			'float one'       => [ 1.0 ],
			'empty array'     => [ [] ],
			'non-empty array' => [ [ 'on' ] ],
			'object'          => [ new \stdClass() ],
		];
	}

	/**
	 * A readable value reads as its meaning, and the save coerces it the same way.
	 *
	 * @dataProvider readable_values
	 *
	 * @param mixed $value    The stored or submitted value.
	 * @param bool  $expected What it means.
	 *
	 * @return void
	 */
	public function test_a_readable_value_reads_as_its_meaning( $value, bool $expected ): void {
		$this->assertSame( $expected, Options::read_boolean( $value ) );
		$this->assertSame( $expected, Options::to_boolean( $value ) );
	}

	/**
	 * An unreadable value has no meaning to read.
	 *
	 * @dataProvider unreadable_values
	 *
	 * @param mixed $value The stored or submitted value.
	 *
	 * @return void
	 */
	public function test_an_unreadable_value_has_no_meaning( $value ): void {
		$this->assertNull( Options::read_boolean( $value ) );
	}
}
