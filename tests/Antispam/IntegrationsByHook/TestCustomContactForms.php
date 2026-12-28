<?php

namespace Cleantalk\Antispam\Tests;

use Cleantalk\Antispam\Integrations;
use Cleantalk\Antispam\Integrations\CustomContactForms;
use Cleantalk\ApbctWP\Variables\Post;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class TestCustomContactForms extends \WP_UnitTestCase
{
    private $form_id;

    public function set_up()
    {
        parent::set_up();

        $this->form_id = self::factory()->post->create(array('post_type' => 'ccf_form'));
        update_post_meta($this->form_id, 'ccf_attached_fields', array(
            $this->createField('html', 'intro'),
            $this->createField('single-line-text', 'name'),
            $this->createField('email', 'your-email'),
        ));

        $_POST = array(
            'ccf_form' => '1',
            'form_id' => (string) $this->form_id,
            'form_nonce' => wp_create_nonce('ccf_form'),
            'form_page' => 'https://example.org/contact/',
            'ccf_field_name' => 'John Doe',
            'ccf_field_your-email' => 'john@example.org',
            'ccf_field_message' => 'Hello there',
            'ct_bot_detector_event_token' => 'token123',
        );
        Post::getInstance()->variables = array();
        remove_all_filters('ccf_pre_submission_errors');
        remove_all_filters('ccf_field_validator');

        require __DIR__ . '/../../fixtures/custom-contact-forms.inc';
        $GLOBALS['apbct_ccf_calls'] = array();
        $GLOBALS['apbct_ccf_allow'] = 1;
    }

    public function testRegistryEntryBindsPreSubmissionFilter()
    {
        include CLEANTALK_PLUGIN_DIR . 'inc/cleantalk-integrations-by-hook.php';

        $this->assertSame(
            array('hook' => 'ccf_pre_submission_errors', 'setting' => 'forms__contact_forms_test', 'ajax' => false),
            $apbct_active_integrations['CustomContactForms']
        );
    }

    public function testDataKeepsUserFieldsAndDropsServiceFields()
    {
        $data = (new CustomContactForms())->getDataForChecking(array());
        $message = json_encode($data['message']);

        $this->assertSame('john@example.org', $data['email']);
        $this->assertSame('token123', $data['event_token']);
        $this->assertStringContainsString('Hello there', $message);
        foreach ( array('form_nonce', 'form_id', 'form_page', 'ccf_form', 'token123', $_POST['form_nonce']) as $service_value ) {
            $this->assertStringNotContainsString($service_value, $message);
        }
    }

    public function testDisabledContactFormsProtectionDoesNotBindHook()
    {
        $this->registerIntegration(false);

        $this->assertFalse(has_filter('ccf_pre_submission_errors'));
    }

    public function testAllowedSubmissionKeepsErrorsEmptyAndSendsData()
    {
        $this->registerIntegration(true);

        $this->assertSame(array(), apply_filters('ccf_pre_submission_errors', array(), array(), array(), $this->form_id));
        $this->assertCount(1, $GLOBALS['apbct_ccf_calls']);
        $params = $GLOBALS['apbct_ccf_calls'][0][0];
        $this->assertSame('john@example.org', $params['sender_email']);
        $this->assertSame('token123', $params['event_token']);
        $this->assertSame('contact_form_wordpress_customcontactforms', $params['post_info']['comment_type']);
    }

    public function testBlockedSubmissionAttachesErrorToEmailField()
    {
        $GLOBALS['apbct_ccf_allow'] = 0;
        $this->registerIntegration(true);

        $this->assertSame(
            array('your-email' => array('cleantalk' => 'Message blocked')),
            apply_filters('ccf_pre_submission_errors', array(), array(), array(), $this->form_id)
        );
    }

    public function testBlockedSubmissionFallsBackToFirstVisibleField()
    {
        update_post_meta($this->form_id, 'ccf_attached_fields', array(
            $this->createField('section-header', 'header'),
            $this->createField('paragraph-text', 'details'),
        ));
        $GLOBALS['apbct_ccf_allow'] = 0;
        $this->registerIntegration(true);

        $this->assertSame(
            array('details' => array('cleantalk' => 'Message blocked')),
            apply_filters('ccf_pre_submission_errors', array(), array(), array(), $this->form_id)
        );
    }

    public function testPreservesEarlierErrorsWithoutCallingCloud()
    {
        $errors = array('amount' => array('payment' => 'Payment failed'));
        $this->registerIntegration(true);

        $this->assertSame($errors, apply_filters('ccf_pre_submission_errors', $errors, array(), array(), $this->form_id));
        $this->assertSame(array(), $GLOBALS['apbct_ccf_calls']);
    }

    /**
     * @dataProvider legacyValidatorProvider
     */
    public function testLegacyValidatorIsUsedOnlyForOldVersions($ccf_version, $expected_validator)
    {
        define('CCF_VERSION', $ccf_version);
        if ( ! function_exists('ct_ccf') ) {
            require_once CLEANTALK_PLUGIN_DIR . 'inc/cleantalk-public-integrations.php';
        }

        $this->assertSame($expected_validator, ct_ccf('native_validator', 'value', 1, 'email'));
    }

    public function legacyValidatorProvider()
    {
        return array(
            'legacy version' => array('7.10.0', 'ct_validate_ccf_submission'),
            'pre submission hook version' => array('7.11.0', 'native_validator'),
            'current version' => array('7.23.1', 'native_validator'),
        );
    }

    /**
     * @dataProvider gcfClaimProvider
     */
    public function testGcfClaimRequiresEnabledIntegrationAndValidNonce($scenario, $expected)
    {
        global $apbct;

        define('CCF_VERSION', '7.23.1');
        update_option('active_plugins', array('custom-contact-forms/custom-contact-forms.php'));
        $apbct->settings['forms__contact_forms_test'] = 1;
        $_SERVER['REQUEST_URI'] = '/contact/?v=1';
        if ( ! function_exists('apbct_matches_request_url') ) {
            require_once CLEANTALK_PLUGIN_DIR . 'inc/cleantalk-public-validate-skip-functions.php';
        }

        switch ( $scenario ) {
            case 'rest_submit':
                unset($_POST['ccf_form']);
                $this->set_permalink_structure('/%postname%/');
                $_SERVER['REQUEST_URI'] = wp_parse_url(rest_url('ccf/v1/submit'), PHP_URL_PATH);
                break;
            case 'only_field':
                $_POST = array('ccf_form' => '1');
                break;
            case 'missing_nonce':
                unset($_POST['form_nonce']);
                break;
            case 'wrong_nonce':
                $_POST['form_nonce'] = wp_create_nonce('other_action');
                break;
            case 'missing_form_id':
                unset($_POST['form_id']);
                break;
            case 'foreign_request':
                unset($_POST['ccf_form']);
                break;
            case 'setting_off':
                $apbct->settings['forms__contact_forms_test'] = 0;
                break;
            case 'plugin_inactive':
                update_option('active_plugins', array());
                break;
        }

        $this->assertSame($expected, CustomContactForms::isOwnSubmissionRequest());
    }

    public function gcfClaimProvider()
    {
        return array(
            'regular CCF submission' => array('regular', true),
            'REST submission without ccf_form' => array('rest_submit', true),
            'only ccf_form field' => array('only_field', false),
            'missing nonce' => array('missing_nonce', false),
            'wrong nonce' => array('wrong_nonce', false),
            'missing form id' => array('missing_form_id', false),
            'foreign request with nonce' => array('foreign_request', false),
            'contact forms protection disabled' => array('setting_off', false),
            'plugin inactive' => array('plugin_inactive', false),
        );
    }

    public function testGcfClaimIsOffForLegacyVersions()
    {
        global $apbct;

        define('CCF_VERSION', '7.10.0');
        update_option('active_plugins', array('custom-contact-forms/custom-contact-forms.php'));
        $apbct->settings['forms__contact_forms_test'] = 1;

        $this->assertFalse(CustomContactForms::isOwnSubmissionRequest());
    }

    private function createField($type, $slug)
    {
        $field_id = self::factory()->post->create(array('post_type' => 'ccf_field'));
        update_post_meta($field_id, 'ccf_field_type', $type);
        update_post_meta($field_id, 'ccf_field_slug', $slug);

        return $field_id;
    }

    private function registerIntegration($enabled)
    {
        include CLEANTALK_PLUGIN_DIR . 'inc/cleantalk-integrations-by-hook.php';

        new Integrations(
            array('CustomContactForms' => $apbct_active_integrations['CustomContactForms']),
            array('forms__contact_forms_test' => $enabled)
        );
    }
}
