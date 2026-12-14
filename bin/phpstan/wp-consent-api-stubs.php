<?php
/**
 * Declarations of the WP Consent API functions GTM Kit calls when that
 * plugin is active, for PHPStan static analysis. Every call site guards
 * on the function existing.
 *
 * @package GTM Kit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound, Squiz.Commenting.FunctionComment.InvalidNoReturn -- Signature-only declarations of another plugin's functions, read by PHPStan and never loaded.

/**
 * Whether the visitor has given consent for a category.
 *
 * @param string      $category     The consent category.
 * @param string|null $requested_by Plugin name.
 * @return bool
 */
function wp_has_consent( string $category, ?string $requested_by = null ): bool {}

/**
 * Register a cookie with the WP Consent API.
 *
 * @param string $name                    The name of the cookie.
 * @param string $plugin_or_service       Plugin or service that sets the cookie.
 * @param string $category                Consent category.
 * @param string $expires                 Time until the cookie expires.
 * @param string $cookie_function         What the cookie is meant to do.
 * @param string $collected_personal_data Type of personal data collected.
 * @param bool   $member_cookie           Whether the cookie is for members only.
 * @param bool   $administrator_cookie    Whether the cookie is for administrators only.
 * @param string $type                    One of 'HTTP', 'LOCALSTORAGE', or 'API'.
 * @param string $domain                  Domain on which the cookie is set.
 * @return void
 */
function wp_add_cookie_info( string $name, string $plugin_or_service, string $category, string $expires, string $cookie_function, string $collected_personal_data = '', bool $member_cookie = false, bool $administrator_cookie = false, string $type = 'HTTP', string $domain = '' ): void {}
