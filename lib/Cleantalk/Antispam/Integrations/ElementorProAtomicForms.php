<?php

namespace Cleantalk\Antispam\Integrations;

use Cleantalk\ApbctWP\GetFieldsAny;
use Cleantalk\ApbctWP\Variables\Post;

final class ElementorProAtomicForms
{
    public static function usesNativeSpamCheck(): bool
    {
        global $apbct;

        return Post::equal('action', 'elementor_pro_atomic_forms_send_form')
            && !empty($apbct->settings['forms__contact_forms_test'])
            && defined('ELEMENTOR_PRO_VERSION')
            && version_compare(ELEMENTOR_PRO_VERSION, '4.0', '>=')
            && wp_doing_ajax()
            && apbct_matches_request_url(admin_url('admin-ajax.php'));
    }

    public static function checkSpam($is_spam, $form_fields): bool
    {
        global $apbct, $cleantalk_executed;

        if ( $is_spam || $cleantalk_executed || !self::usesNativeSpamCheck()
            || (empty($apbct->settings['data__protect_logged_in']) && is_user_logged_in()) ) {
            return (bool)$is_spam;
        }

        // Keep exclusions for both existing POST paths and the form's configured field names.
        $post = apply_filters('apbct__filter_post', array_replace($_POST, array('form_fields' => $form_fields)));
        $submission = self::getDataForChecking($post['form_fields'] ?? array());
        $visibility = GetFieldsAny::getVisibleFieldsData(array(), false, true);
        $sender_info = array();
        if ( $visibility ) {
            $sender_info = array(
                'apbct_visible_fields'   => $visibility['visible_fields'],
                'form_visible_inputs'    => (int)$visibility['visible_fields_count'],
                'apbct_invisible_fields' => is_string($visibility['invisible_fields'] ?? null) ? $visibility['invisible_fields'] : '',
                'form_invisible_inputs'  => is_numeric($visibility['invisible_fields_count'] ?? null) ? (int)$visibility['invisible_fields_count'] : 0,
            );
        }

        $result = apbct_base_call(array(
            'message'         => wp_json_encode($submission['message']),
            'sender_email'    => $submission['email'],
            'sender_nickname' => $submission['nickname'],
            'sender_info'     => $sender_info,
            'post_info'       => array('comment_type' => 'contact_form_wordpress_elementorproatomicforms'),
        ));

        if ( isset($result['ct_result']->allow) && (int)$result['ct_result']->allow === 0 ) {
            wp_send_json_error(array('message' => $result['ct_result']->comment));
            return true;
        }

        return false;
    }

    public static function getDataForChecking($fields): array
    {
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
            $key = self::sanitize($field['name'] ?? '') ?: self::sanitize($field['id'] ?? '');
            if ( $key === '' || array_key_exists($key, $message) ) {
                $key = 'field_' . $index;
                while ( array_key_exists($key, $message) ) {
                    $key .= '_';
                }
            }

            $value = $field['value'];
            if ( is_array($value) ) {
                $value = array_values(array_filter(array_map(array(self::class, 'sanitize'), $value), function ($item) {
                    return $item !== '';
                }));
            } else {
                $value = self::sanitize($value);
            }
            if ( $value === '' || $value === array() ) {
                continue;
            }

            $message[$key] = $value;
            $types[$key] = $type;
            $labels[$key] = self::sanitize($field['label'] ?? '');
        }

        $message = apbct__filter_form_data($message);
        $email = '';
        $email_key = null;
        $names = array();
        foreach ( $message as $key => $value ) {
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
            'nickname' => $names['full'] ?? trim(($names['first'] ?? '') . ' ' . ($names['last'] ?? '')),
            'message'  => $message,
        );
    }

    private static function sanitize($value): string
    {
        return is_scalar($value) ? sanitize_textarea_field((string)$value) : '';
    }

    private static function getNamePart(string $name): string
    {
        $name = trim(preg_replace('/[^a-z]+/', ' ', strtolower($name)));
        if ( preg_match('/\b(first|given) name$/', $name) ) {
            return 'first';
        }
        if ( preg_match('/\b(last|family) name$|\bsurname$/', $name) ) {
            return 'last';
        }
        return preg_match('/^(?:(?:e form|your|full|contact) )*name$/', $name) ? 'full' : '';
    }
}
