<?php
namespace Pagup\Mobilook\Core;

class Request
{
    /**
     * Sanitizes a value if it exists, is not empty, and is in the safe list.
     *
     * @param mixed $value The value to be sanitized.
     * @param array $safe An array of safe values.
     * @return string The sanitized value or an empty string if the value is not safe.
     */
    public static function safe($value, array $safe): string
    {
        if (isset($value) && !empty($value) && in_array($value, $safe)) {
            return sanitize_text_field($value);
        }
        
        return "";
    }

    /** Check for a nonempty field in an authorized MOBILOOK settings request. */
    public static function check(string $value): bool
    {
        return check_ajax_referer('mobilook__nonce', 'nonce', false)
            && current_user_can('manage_options')
            && !empty($_POST[$value]);
    }

    /** Read a scalar field only from an authorized MOBILOOK settings request. */
    public static function text(string $value): string
    {
        if (!check_ajax_referer('mobilook__nonce', 'nonce', false) || !current_user_can('manage_options')) {
            return '';
        }
        if (empty($_POST[$value]) || !is_string($_POST[$value])) {
            return '';
        }
        return sanitize_text_field(wp_unslash($_POST[$value]));
    }

    /**
     * Sanitizes a numeric value.
     *
     * @param mixed $value The value to be sanitized.
     * @return string|null The sanitized value or null if the value is not numeric.
     */
    public static function numeric($value): ?string
    {
        if (isset($value) && is_numeric($value)) {
            return sanitize_text_field($value);
        } else {
            return null;
        }
    }

    /**
     * Sanitizes an array, including nested arrays.
     *
     * @param array $array The array to be sanitized.
     * @return array The sanitized array.
     */
    public static function array(array $array): array
    {
        foreach ((array) $array as $k => $v) {
            if (is_array($v)) {
                // Recursive call for nested arrays
                $array[$k] = self::array($v);
            } else {
                $array[$k] = sanitize_key($v);
            }
        }
     
        return $array;                                                       
    }    
}
