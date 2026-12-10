<?php

namespace Cleantalk\Antispam\Integrations;

class ElementorProAtomicForms extends IntegrationBase
{
    public function doPrepareActions($argument): bool
    {
        global $apbct, $cleantalk_executed;

        // The first argument is the verdict from Elementor and earlier spam filters.
        return !$argument && !$cleantalk_executed &&
            (!empty($apbct->settings['data__protect_logged_in']) || !is_user_logged_in());
    }

    /**
     * @return array{email: string, nickname: string, message: array}|null
     */
    public function getDataForChecking($argument)
    {
        $form_fields = $_POST['form_fields'] ?? null;
        if ( empty($form_fields) || !is_array($form_fields) ) {
            return null;
        }

        // Elementor also unslashes the fields before running its spam filter.
        $post = apply_filters('apbct__filter_post', array_replace($_POST, array(
            'form_fields' => wp_unslash($form_fields),
        )));
        $fields = $post['form_fields'] ?? array();
        $invisible_fields = self::getInvisibleFields();

        $message = array();
        $types = array();
        $labels = array();

        foreach (is_array($fields) ? $fields : array() as $index => $field) {
            if ( !is_array($field) || !isset($field['value']) ) {
                continue;
            }
            $type = strtolower(self::sanitize($field['type'] ?? ''));
            if ( in_array($type, array('hidden', 'password', 'file'), true) ) {
                continue;
            }
            $path = 'form_fields[' . $index . '][value]';
            if ( isset($invisible_fields[$path]) ) {
                continue;
            }

            $value = self::sanitizeVisibleValue($field['value'], $path, $invisible_fields);
            $key = self::sanitize($field['name'] ?? '') ?: self::sanitize($field['id'] ?? '');
            // Apply exclusions to the original name before resolving collisions.
            if ( $key !== '' ) {
                $filtered = apbct__filter_form_data(array($key => $value));
                $value = $filtered[$key] ?? null;
            }
            if ( $value === null || $value === '' || $value === array() ) {
                continue;
            }

            if ( $key === '' || array_key_exists($key, $message) ) {
                $key = 'field_' . $index;
                while ( array_key_exists($key, $message) ) {
                    $key .= '_';
                }
            }

            $message[$key] = $value;
            $types[$key] = $type;
            $labels[$key] = self::sanitize($field['label'] ?? '');
        }

        /** @var array $message */
        $message = apbct__filter_form_data($message);
        $email = '';
        $email_key = null;
        $names = array();
        foreach ( $message as $key => $value ) {
            if ( is_array($value) ) {
                $message[$key] = array_values($value);
                continue;
            }
            if ( !is_string($value) ) {
                continue;
            }
            if ( is_email($value) ) {
                if ( $email_key === null || ($types[$key] === 'email' && $types[$email_key] !== 'email') ) {
                    $email = $value;
                    $email_key = $key;
                }
            } elseif ( $types[$key] === 'text' || $types[$key] === '' ) {
                $part = self::getNamePart((string)$key) ?: self::getNamePart($labels[$key]);
                if ( $part && !isset($names[$part]) ) {
                    $names[$part] = $value;
                    unset($message[$key]);
                }
            }
        }
        if ( $email_key !== null ) {
            unset($message[$email_key]);
        }

        return array(
            'email'    => $email,
            'nickname' => $names['full'] ?? trim(
                ($names['first'] ?? '') . ' ' . ($names['last'] ?? ''),
                " \n\r\t\v\x00"
            ),
            'message'  => $message,
        );
    }

    public function doBlock($message)
    {
        wp_send_json_error(array('message' => $message));
    }

    /**
     * Read the visibility snapshot sent with this Atomic Forms request.
     *
     * @return array<string, int>
     */
    private static function getInvisibleFields(): array
    {
        $encoded = $_POST['apbct_visible_fields'] ?? null;
        if ( !is_string($encoded) || $encoded === '' ) {
            return array();
        }

        $decoded = base64_decode($encoded, true);
        $visibility = $decoded !== false ? json_decode($decoded, true)[0] ?? null : null;
        if ( !is_array($visibility) ) {
            return array();
        }

        $visible = $visibility['visible_fields'] ?? null;
        $invisible = $visibility['invisible_fields'] ?? null;
        if ( !is_string($visible) || !is_string($invisible) ) {
            return array();
        }

        $visible = $visible === '' ? array() : explode(' ', $visible);
        $invisible = $invisible === '' ? array() : explode(' ', $invisible);
        if (
            count($visible) !== ($visibility['visible_fields_count'] ?? null) ||
            count($invisible) !== ($visibility['invisible_fields_count'] ?? null)
        ) {
            return array();
        }

        // Keep values with a conflicting or missing visibility classification.
        return array_diff_key(array_flip($invisible), array_flip($visible));
    }

    /**
     * @param mixed $value
     * @param array<string, int> $invisible_fields
     * @return array|string
     */
    private static function sanitizeVisibleValue($value, string $path, array $invisible_fields)
    {
        if ( !is_array($value) ) {
            return self::sanitize($value);
        }

        // Preserve the request indexes until field exclusions have been applied.
        $values = array();
        foreach ( $value as $index => $item ) {
            if ( !isset($invisible_fields[$path . '[' . $index . ']']) ) {
                $item = self::sanitize($item);
                if ( $item !== '' ) {
                    $values[$index] = $item;
                }
            }
        }

        return $values;
    }

    private static function sanitize($value): string
    {
        return is_scalar($value) ? sanitize_textarea_field((string)$value) : '';
    }

    private static function getNamePart(string $name): string
    {
        $name = trim(preg_replace('/[^a-z]+/', ' ', strtolower($name)), " \n\r\t\v\x00");
        if ( preg_match('/\b(first|given) name$/', $name) ) {
            return 'first';
        }
        if ( preg_match('/\b(last|family) name$|\bsurname$/', $name) ) {
            return 'last';
        }
        return preg_match('/^(?:(?:e form|your|full|contact) )*name$/', $name) ? 'full' : '';
    }
}
