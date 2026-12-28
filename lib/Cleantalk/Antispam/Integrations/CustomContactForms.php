<?php

namespace Cleantalk\Antispam\Integrations;

use Cleantalk\ApbctWP\Variables\Post;
use Cleantalk\Common\TT;

/**
 * Custom Contact Forms integration.
 *
 * CCF 7.11.0+ provides the `ccf_pre_submission_errors` filter, which fires once per submission
 * after the plugin's own field validation. Older CCF versions are still handled by the legacy
 * `ccf_field_validator` integration (see ct_ccf() and ct_validate_ccf_submission()).
 *
 * Filter signature: apply_filters('ccf_pre_submission_errors', $errors, $submission, $field_slug_to_id, $form_id)
 */
class CustomContactForms extends IntegrationBase
{
    const PRE_SUBMISSION_HOOK_MIN_VERSION = '7.11.0';

    /**
     * Field types that are not rendered as a regular field container on the frontend,
     * so an error attached to them would not be visible.
     */
    private static $not_error_target_types = array('html', 'section-header', 'hidden', 'recaptcha', 'simple-captcha');

    /**
     * Whether the installed CCF version fires `ccf_pre_submission_errors`.
     *
     * @return bool
     */
    public static function isPreSubmissionHookSupported()
    {
        return defined('CCF_VERSION') &&
               version_compare((string)CCF_VERSION, self::PRE_SUBMISSION_HOOK_MIN_VERSION, '>=');
    }

    /**
     * GCF exception owned by this integration: the request is a CCF submission that will be checked
     * via `ccf_pre_submission_errors`, so the general contact form check must skip it.
     * Read-only: no side effects, no die.
     *
     * @ToDo Move to the IntegrationBase claim contract once it exists.
     *
     * @return bool
     */
    public static function isOwnSubmissionRequest()
    {
        global $apbct;

        if (
            empty($apbct->settings['forms__contact_forms_test']) ||
            ! self::isPreSubmissionHookSupported() ||
            ! apbct_is_plugin_active('custom-contact-forms/custom-contact-forms.php') ||
            ! function_exists('apbct_matches_request_url')
        ) {
            return false;
        }

        $is_form_post   = Post::getString('ccf_form') === '1';
        $is_rest_submit = apbct_matches_request_url(rest_url('ccf/v1/submit'));
        if ( ! $is_form_post && ! $is_rest_submit ) {
            return false;
        }

        if ( Post::getInt('form_id') <= 0 ) {
            return false;
        }

        $nonce = Post::getString('form_nonce');

        return $nonce !== '' && wp_verify_nonce($nonce, 'ccf_form') !== false;
    }

    /**
     * @param array $argument Field-keyed errors collected by CCF and other add-ons.
     *
     * @return bool
     */
    public function doPrepareActions($argument)
    {
        global $apbct;

        // The submission is already rejected by another validator - nothing to check.
        if ( ! is_array($argument) || ! empty($argument) ) {
            return false;
        }

        if ( $apbct->settings['data__protect_logged_in'] != 1 && is_user_logged_in() ) {
            do_action('apbct_skipped_request', __FILE__ . ' -> ' . __FUNCTION__ . '():' . __LINE__, $_POST);

            return false;
        }

        return true;
    }

    /**
     * @param array $argument
     *
     * @return array
     */
    public function getDataForChecking($argument)
    {
        $input_array = apply_filters('apbct__filter_post', $_POST);

        $data = ct_gfa_dto($input_array)->getArray();

        // Raw reads bypass the Post cache: CCF REST submissions merge JSON params into $_POST late,
        // and apbct__filter_post strips the token from $input_array.
        $event_token = Post::getRaw('ct_bot_detector_event_token');
        $data['event_token'] = is_string($event_token) ? sanitize_text_field($event_token) : '';

        return $data;
    }

    /**
     * CCF renders errors only next to existing fields (field_errors[slug]), so the block message
     * is attached to the email field or, if absent, to the first visible field of the form.
     *
     * @param string $message
     *
     * @return array
     */
    public function doBlock($message)
    {
        $form_id = TT::toInt(Post::getRaw('form_id'));
        $slug    = $this->getErrorTargetSlug($form_id);

        if ( $slug === null ) {
            ct_die_extended($message);
        }

        return array(
            $slug => array(
                'cleantalk' => $message,
            ),
        );
    }

    /**
     * @param int $form_id
     *
     * @return string|null
     */
    private function getErrorTargetSlug($form_id)
    {
        if ( $form_id <= 0 ) {
            return null;
        }

        $fields = get_post_meta($form_id, 'ccf_attached_fields', true);
        if ( ! is_array($fields) ) {
            return null;
        }

        $first_slug = null;
        foreach ( $fields as $field_id ) {
            $field_id = (int)$field_id;
            $type     = get_post_meta($field_id, 'ccf_field_type', true);
            $slug     = get_post_meta($field_id, 'ccf_field_slug', true);

            if ( ! is_string($slug) || $slug === '' || in_array($type, self::$not_error_target_types, true) ) {
                continue;
            }

            if ( $type === 'email' ) {
                return $slug;
            }

            if ( $first_slug === null ) {
                $first_slug = $slug;
            }
        }

        return $first_slug;
    }
}
