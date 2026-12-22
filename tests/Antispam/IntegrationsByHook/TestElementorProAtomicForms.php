<?php

namespace Cleantalk\Antispam\Tests;

use Cleantalk\Antispam\Integrations;
use Cleantalk\Antispam\Integrations\ElementorProAtomicForms;
use Cleantalk\ApbctWP\Variables\Post;

class TestElementorProAtomicForms extends \WP_UnitTestCase
{
    private const HOOK = 'elementor_pro/atomic_forms/spam_check';

    private $original_post;
    private $original_user;
    private $original_executed;
    private $original_settings;

    public function set_up()
    {
        parent::set_up();

        global $apbct, $cleantalk_executed;
        $this->original_post = $_POST;
        $this->original_user = get_current_user_id();
        $this->original_executed = $cleantalk_executed;
        $this->original_settings = clone $apbct->settings;

        $_POST = array('form_fields' => wp_slash(array(
            array('name' => 'first-name', 'type' => 'text', 'value' => 'Alex'),
            array('label' => 'Last name', 'type' => 'text', 'value' => "O'Neil"),
            array('name' => 'email', 'type' => 'email', 'value' => 'alex@example.org'),
            array('name' => 'message', 'type' => 'textarea', 'value' => "I'd like to book."),
        )));
        wp_set_current_user(0);
        $cleantalk_executed = false;
        $apbct->settings['data__protect_logged_in'] = 0;
        $apbct->settings['exclusions__fields'] = '';
        $apbct->settings['exclusions__fields__use_regexp'] = 0;
        remove_all_filters(self::HOOK);
    }

    public function tear_down()
    {
        global $apbct, $cleantalk_executed;
        $_POST = $this->original_post;
        wp_set_current_user($this->original_user);
        $cleantalk_executed = $this->original_executed;
        $apbct->settings = $this->original_settings;
        unset($GLOBALS['apbct_atomic_form_calls'], $GLOBALS['apbct_atomic_form_allow']);

        parent::tear_down();
    }

    public function testRegistryHonorsContactFormProtection()
    {
        $this->registerIntegration(false);
        $this->assertFalse(has_filter(self::HOOK));

        $this->registerIntegration(true);
        $this->assertSame(array(20), array_keys($GLOBALS['wp_filter'][self::HOOK]->callbacks));
    }

    /**
     * @dataProvider ajaxRoutingCases
     */
    public function testGenericAjaxCheckDefersToActiveAtomicFormsIntegration($active, $enabled, $action, $expected)
    {
        global $apbct;

        add_filter('pre_option_active_plugins', static function () use ($active) {
            return $active ? array('elementor-pro/elementor-pro.php') : array();
        });
        $apbct->settings['forms__contact_forms_test'] = $enabled;
        $_POST['action'] = $action;
        $post_cache = Post::getInstance()->variables;
        Post::getInstance()->variables = array();

        try {
            $this->assertSame($expected, apbct_is_skip_request(true) === 'elementor_atomic_forms_direct_integration');
        } finally {
            Post::getInstance()->variables = $post_cache;
        }
    }

    public function ajaxRoutingCases()
    {
        return array(
            'Atomic Forms enabled' => array(true, 1, 'elementor_pro_atomic_forms_send_form', true),
            'Elementor Pro inactive' => array(false, 1, 'elementor_pro_atomic_forms_send_form', false),
            'contact form protection disabled' => array(true, 0, 'elementor_pro_atomic_forms_send_form', false),
            'classic Elementor form' => array(true, 1, 'elementor_pro_forms_send_form', false),
        );
    }

    public function testCollectsUnslashedFieldsAndSkipsSensitiveFields()
    {
        $_POST['form_fields'][] = array('name' => 'message', 'type' => 'textarea', 'value' => 'Additional note');
        $_POST['form_fields'][] = array('name' => 'topics', 'value' => array('Support', '', 'Billing'));
        $_POST['form_fields'][] = array('name' => 'password', 'type' => 'password', 'value' => 'password');
        $_POST['form_fields'][] = array('name' => 'hidden', 'type' => 'hidden', 'value' => 'internal');
        $_POST['form_fields'][] = array('name' => 'file', 'type' => 'file', 'value' => 'report.pdf');
        $_POST['form_fields'][] = array('name' => 'honeypot', 'type' => 'text', 'value' => '');
        $_POST['form_fields'][] = 'invalid';

        $this->assertSame(array(
            'email' => 'alex@example.org',
            'nickname' => "Alex O'Neil",
            'message' => array(
                'message' => "I'd like to book.",
                'field_4' => 'Additional note',
                'topics' => array('Support', 'Billing'),
            ),
        ), (new ElementorProAtomicForms())->getDataForChecking(false));
    }

    public function testHonorsExclusionsByFieldNameAndPostPath()
    {
        global $apbct;

        $_POST['form_fields'][] = array('name' => 'reference', 'type' => 'text', 'value' => 'internal');
        $apbct->settings['exclusions__fields'] = 'reference,form_fields[3][value]';

        $this->assertSame(array(
            'email' => 'alex@example.org',
            'nickname' => "Alex O'Neil",
            'message' => array(),
        ), (new ElementorProAtomicForms())->getDataForChecking(false));
    }

    public function testAppliesNameExclusionsToDuplicateFieldsBeforeRenaming()
    {
        global $apbct;

        $_POST['form_fields'][] = array('name' => 'reference', 'value' => 'private reference');
        $_POST['form_fields'][] = array('name' => 'reference', 'value' => 'another private reference');
        $_POST['form_fields'][] = array('name' => 'topics', 'value' => array('Support', 'private', 'Sales'));
        $_POST['form_fields'][] = array('name' => 'topics', 'value' => array('Billing', 'private', 'Training'));
        $apbct->settings['exclusions__fields'] = 'reference,topics[1]';

        $this->assertSame(array(
            'message' => "I'd like to book.",
            'topics' => array('Support', 'Sales'),
            'field_7' => array('Billing', 'Training'),
        ), (new ElementorProAtomicForms())->getDataForChecking(false)['message']);
    }

    public function testOmitsInvisibleValuesBeforeClassifyingEmailAndListItems()
    {
        global $apbct;

        $_POST['form_fields'][] = array('name' => 'contact-email', 'type' => 'email', 'value' => 'visible@example.org');
        $_POST['form_fields'][] = array('name' => 'topics', 'value' => array('hidden', 'excluded', 'Support'));
        $_POST['form_fields'][] = array('name' => 'context', 'value' => 'untracked value');
        $apbct->settings['exclusions__fields'] = 'topics[1]';
        $this->setFieldVisibility(array(
            'form_fields[0][value]',
            'form_fields[1][value]',
            'form_fields[4][value]',
            'form_fields[5][value][1]',
            'form_fields[5][value][2]',
        ), array(
            'form_fields[2][value]',
            'form_fields[3][value]',
            'form_fields[5][value][0]',
        ));

        $this->assertSame(array(
            'email' => 'visible@example.org',
            'nickname' => "Alex O'Neil",
            'message' => array(
                'topics' => array('Support'),
                'context' => 'untracked value',
            ),
        ), (new ElementorProAtomicForms())->getDataForChecking(false));
    }

    public function testOmitsInvisibleValuesWhenNoFieldsAreVisible()
    {
        $this->setFieldVisibility(array(), array(
            'form_fields[0][value]',
            'form_fields[1][value]',
            'form_fields[2][value]',
            'form_fields[3][value]',
        ));

        $this->assertSame(array('email' => '', 'nickname' => '', 'message' => array()), (
            new ElementorProAtomicForms()
        )->getDataForChecking(false));
    }

    public function testKeepsValuesWhenVisibilityCountsDoNotMatch()
    {
        $_POST['apbct_visible_fields'] = base64_encode(wp_json_encode(array(array(
            'visible_fields' => '',
            'visible_fields_count' => 0,
            'invisible_fields' => 'form_fields[2][value]',
            'invisible_fields_count' => 2,
        ))));

        $this->assertSame('alex@example.org', (new ElementorProAtomicForms())->getDataForChecking(false)['email']);
    }

    public function testIgnoresMissingOrMalformedFormFields()
    {
        $integration = new ElementorProAtomicForms();

        unset($_POST['form_fields']);
        $this->assertNull($integration->getDataForChecking(false));
        $_POST['form_fields'] = 'invalid';
        $this->assertNull($integration->getDataForChecking(false));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSkipsCloudForAnEarlierVerdictOrAnExcludedUser()
    {
        global $cleantalk_executed;
        $this->loadCloudFixture(1);
        $this->registerIntegration(true);

        add_filter(self::HOOK, '__return_true', 10);
        $this->assertTrue(apply_filters(self::HOOK, false));
        remove_filter(self::HOOK, '__return_true', 10);

        $cleantalk_executed = true;
        $this->assertFalse(apply_filters(self::HOOK, false));
        $cleantalk_executed = false;

        wp_set_current_user(self::factory()->user->create());
        $this->assertFalse(apply_filters(self::HOOK, false));
        $this->assertSame(array(), $GLOBALS['apbct_atomic_form_calls']);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testApprovedSubmissionContinuesThroughTheFilter()
    {
        $this->loadCloudFixture(1);
        $this->registerIntegration(true);

        $this->assertFalse(apply_filters(self::HOOK, false));
        $this->assertCount(1, $GLOBALS['apbct_atomic_form_calls']);
        $payload = $GLOBALS['apbct_atomic_form_calls'][0];
        $this->assertSame('contact_form_wordpress_elementorproatomicforms', $payload['post_info']['comment_type']);
        $this->assertSame('alex@example.org', $payload['sender_email']);
        $this->assertSame("Alex O'Neil", $payload['sender_nickname']);
        $this->assertSame(array('message' => "I'd like to book."), json_decode($payload['message'], true));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testDeniedSubmissionEndsWithElementorAjaxError()
    {
        $this->loadCloudFixture(0);
        $this->registerIntegration(true);
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', static function () {
            return static function () {
                throw new AtomicFormsAjaxTerminated();
            };
        });

        ob_start();
        try {
            apply_filters(self::HOOK, false);
            $this->fail('A denied submission must end before Elementor runs its submit actions.');
        } catch ( AtomicFormsAjaxTerminated $exception ) {
            $response = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $this->assertCount(1, $GLOBALS['apbct_atomic_form_calls']);
        $this->assertSame(array(
            'success' => false,
            'data' => array('message' => 'Submission blocked'),
        ), json_decode($response, true));
    }

    private function registerIntegration($enabled)
    {
        include CLEANTALK_PLUGIN_DIR . 'inc/cleantalk-integrations-by-hook.php';

        new Integrations(
            array('ElementorProAtomicForms' => $apbct_active_integrations['ElementorProAtomicForms']),
            array('forms__contact_forms_test' => $enabled)
        );
    }

    private function setFieldVisibility(array $visible, array $invisible)
    {
        $_POST['apbct_visible_fields'] = base64_encode(wp_json_encode(array(array(
            'visible_fields' => implode(' ', $visible),
            'visible_fields_count' => count($visible),
            'invisible_fields' => implode(' ', $invisible),
            'invisible_fields_count' => count($invisible),
        ))));
    }

    private function loadCloudFixture($allow)
    {
        require __DIR__ . '/../../fixtures/elementor-pro-atomic-forms.inc';
        $GLOBALS['apbct_atomic_form_calls'] = array();
        $GLOBALS['apbct_atomic_form_allow'] = $allow;
    }
}

class AtomicFormsAjaxTerminated extends \RuntimeException
{
}
