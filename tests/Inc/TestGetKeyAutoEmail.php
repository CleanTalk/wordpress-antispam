<?php

namespace Inc;

use Cleantalk\ApbctWP\AJAXService;
use Cleantalk\ApbctWP\ApiKeyAutoResult;
use Cleantalk\ApbctWP\CleantalkSettingsTemplates;
use Cleantalk\ApbctWP\State;
use Cleantalk\ApbctWP\Variables\Post;
use WpOrg\Requests\Capability;
use WpOrg\Requests\Requests;

class TestGetKeyAutoEmail extends \WP_UnitTestCase
{
    private $original_apbct;
    private $original_post;
    private $original_request;
    private $original_post_cache;
    private $original_email_filter;
    private $nonce_checks;
    private $admin_id;
    private $original_transports;
    private $original_templates;
    private $api_responses;
    private $api_requests;

    public function set_up()
    {
        parent::set_up();
        require_once CLEANTALK_PLUGIN_DIR . 'inc/cleantalk-settings.php';

        global $apbct, $wp_filter;
        $this->original_apbct = $apbct;
        $this->original_post = $_POST;
        $this->original_request = $_REQUEST;
        $this->original_post_cache = Post::getInstance()->variables;
        $this->original_transports = Requests::$transport;
        $templates = new \ReflectionProperty(CleantalkSettingsTemplates::class, 'templates');
        $templates->setAccessible(true);
        $this->original_templates = $templates->getValue();
        $templates->setValue(null, null);
        $this->api_requests = array();
        $this->original_email_filter = isset($wp_filter['apbct_get_api_key_email'])
            ? clone $wp_filter['apbct_get_api_key_email']
            : null;

        remove_all_filters('apbct_get_api_key_email');
        $_POST = array();
        $_REQUEST = array();
        Post::getInstance()->variables = array();

        $apbct = new State('cleantalk', array('settings', 'data', 'errors', 'remote_calls', 'stats', 'fw_stats'));
        $apbct->data['account_email'] = '';
        $apbct->network_settings['multisite__work_mode'] = 1;
        $apbct->network_settings['multisite__white_label'] = 1;
        $apbct->network_settings['multisite__hoster_api_key'] = 'test-hoster-key';

        update_option('admin_email', 'site-admin@example.org');
        if ( is_multisite() ) {
            update_site_option('admin_email', 'network-admin@example.org');
        }

        $this->admin_id = self::factory()->user->create(array('role' => 'administrator'));
        if ( is_multisite() ) {
            grant_super_admin($this->admin_id);
        }
        wp_set_current_user($this->admin_id);

        $this->nonce_checks = array();
        add_action('check_ajax_referer', array($this, 'recordNonceCheck'), 10, 2);
    }

    public function tear_down()
    {
        global $apbct, $wp_filter;

        remove_action('check_ajax_referer', array($this, 'recordNonceCheck'), 10);
        if ( $this->original_email_filter !== null ) {
            $wp_filter['apbct_get_api_key_email'] = $this->original_email_filter;
        } else {
            unset($wp_filter['apbct_get_api_key_email']);
        }
        if ( is_multisite() ) {
            revoke_super_admin($this->admin_id);
        }
        wp_set_current_user(0);

        $apbct = $this->original_apbct;
        Requests::$transport = $this->original_transports;
        GetKeyAutoApiTransport::$callback = null;
        $templates = new \ReflectionProperty(CleantalkSettingsTemplates::class, 'templates');
        $templates->setAccessible(true);
        $templates->setValue(null, $this->original_templates);
        $_POST = $this->original_post;
        $_REQUEST = $this->original_request;
        Post::getInstance()->variables = $this->original_post_cache;

        parent::tear_down();
    }

    /**
     * @dataProvider directRequestProvider
     */
    public function testDirectCallIgnoresRequestEmail($post)
    {
        $expected = is_multisite() ? 'network-admin@example.org' : 'site-admin@example.org';

        $this->assertSame($expected, $this->captureEmail(true, $post));
        $this->assertSame(array(), $this->nonce_checks);
    }

    public function directRequestProvider()
    {
        return array(
            'no request body' => array(array()),
            'forged email' => array(array('email' => 'attacker@example.org')),
            'forged wizard request' => array(array(
                'email' => 'attacker@example.org',
                'apbct_wizard_request' => '1',
                '_ajax_nonce' => 'invalid',
            )),
            'array email' => array(array('email' => array('attacker@example.org'))),
        );
    }

    public function testDirectCallPreservesAccountEmail()
    {
        global $apbct;
        $apbct->data['account_email'] = 'account@example.org';

        $this->assertSame(
            'account@example.org',
            $this->captureEmail(true, array('email' => 'attacker@example.org'))
        );
    }

    public function testDirectCallPreservesEmailFilter()
    {
        add_filter('apbct_get_api_key_email', function () {
            return 'filtered@example.org';
        });

        $this->assertSame(
            'filtered@example.org',
            $this->captureEmail(true, array('email' => 'attacker@example.org'))
        );
    }

    public function testAjaxCallPreservesSelectedEmailAfterNonceCheck()
    {
        $this->assertSame(
            'selected@example.org',
            $this->captureEmail(false, array(
                'email' => 'selected@example.org',
                '_ajax_nonce' => wp_create_nonce(AJAXService::$admin_nonce_id),
            ))
        );
        $this->assertCount(1, $this->nonce_checks);
        $this->assertNotFalse($this->nonce_checks[0]);
    }

    public function testAjaxCallWithoutEmailFallsBackToTrustedEmail()
    {
        $expected = is_multisite() ? 'network-admin@example.org' : 'site-admin@example.org';

        $this->assertSame(
            $expected,
            $this->captureEmail(false, array(
                '_ajax_nonce' => wp_create_nonce(AJAXService::$admin_nonce_id),
            ))
        );
        $this->assertCount(1, $this->nonce_checks);
    }

    /**
     * @dataProvider rejectedNonceProvider
     */
    public function testAjaxCallRejectsEmailWithoutValidNonce($nonce)
    {
        $post = array('email' => 'attacker@example.org');
        if ( $nonce !== null ) {
            $post['_ajax_nonce'] = $nonce;
        }

        $this->expectException(GetKeyAutoNonceRejected::class);
        $this->captureEmail(false, $post);
    }

    public function rejectedNonceProvider()
    {
        return array(
            'missing nonce' => array(null),
            'invalid nonce' => array('invalid'),
        );
    }

    /**
     * @dataProvider multisiteEmailProvider
     */
    public function testDirectCallUsesConfiguredMultisiteEmail($work_mode, $expected)
    {
        if ( ! is_multisite() ) {
            $this->markTestSkipped('Requires WordPress Multisite.');
        }

        global $apbct;
        $blog_id = self::factory()->blog->create(array('user_id' => $this->admin_id));
        switch_to_blog($blog_id);
        try {
            update_option('admin_email', 'subsite-admin@example.org');
            $apbct->network_settings['multisite__work_mode'] = $work_mode;

            $this->assertSame(
                $expected,
                $this->captureEmail(true, array('email' => 'attacker@example.org'))
            );
        } finally {
            restore_current_blog();
        }
    }

    public function multisiteEmailProvider()
    {
        return array(
            'shared account' => array(1, 'network-admin@example.org'),
            'individual account' => array(3, 'subsite-admin@example.org'),
        );
    }

    /**
     * @dataProvider successfulRegistrationProvider
     */
    public function testDirectCallReturnsResultAndSavesRegistration($data, $expected_token, $expected_changed)
    {
        global $apbct;
        $apbct->settings['apikey'] = 'existing123';
        $apbct->data['user_token'] = 'existing-token';
        $this->mockApiResponse(array('data' => $data));
        add_filter('apbct_get_api_key_email', function () {
            return 'filtered@example.org';
        });

        $result = apbct_settings__get_key_auto(true);

        $this->assertInstanceOf(ApiKeyAutoResult::class, $result);
        $this->assertTrue($result->isSuccess());
        $this->assertSame($data['auth_key'], $result->getApiKey());
        $this->assertSame($data['user_token'] ?? null, $result->getUserToken());
        $this->assertNull($result->getError());
        $this->assertSame(trim($data['auth_key']), get_option('cleantalk_settings')['apikey']);
        $saved_data = get_option('cleantalk_data');
        $this->assertSame($expected_token, $saved_data['user_token']);
        $this->assertSame($expected_changed, $saved_data['key_changed']);
        $this->assertCount(1, $this->api_requests);
        $this->assertSame('filtered@example.org', $this->api_requests[0]['email']);
        $this->assertTrue($this->api_requests[0]['email_filtered']);
        $this->assertTrue($this->api_requests[0]['hoster_whitelabel']);
        $this->assertSame('test-hoster-key', $this->api_requests[0]['hoster_api_key']);
    }

    public function successfulRegistrationProvider()
    {
        return array(
            'new key and token' => array(
                array('auth_key' => 'new123', 'user_token' => 'new-token'),
                'new-token',
                true,
            ),
            'unchanged key without token' => array(
                array('auth_key' => 'existing123'),
                'existing-token',
                false,
            ),
        );
    }

    /**
     * @dataProvider failedRegistrationProvider
     */
    public function testDirectCallReturnsErrorWithoutReplacingRegistration($response, $expected_message)
    {
        global $apbct;
        $apbct->settings['apikey'] = 'existing123';
        $apbct->data['user_token'] = 'existing-token';
        $apbct->data['key_changed'] = false;
        $this->mockApiResponse($response);

        $result = apbct_settings__get_key_auto(true);

        $this->assertInstanceOf(ApiKeyAutoResult::class, $result);
        $this->assertFalse($result->isSuccess());
        $this->assertNull($result->getApiKey());
        $this->assertNull($result->getUserToken());
        $this->assertSame($expected_message, $result->getError()->error_message);
        $this->assertSame('existing123', get_option('cleantalk_settings')['apikey']);
        $saved_data = get_option('cleantalk_data');
        $this->assertSame('existing-token', $saved_data['user_token']);
        $this->assertFalse($saved_data['key_changed']);
        $errors = get_option('cleantalk_errors')['key_get'];
        $this->assertSame($result->getError()->getText(), end($errors)['error']);
        $this->assertCount(1, $this->api_requests);
    }

    public function failedRegistrationProvider()
    {
        $invalid_key_message = 'Please, get the Access Key from CleanTalk Control Panel and insert it in the Access Key field';

        return array(
            'API error' => array(
                array('error_no' => 5, 'error_message' => 'No free website slots left.'),
                'No free website slots left.',
            ),
            'missing key' => array(array('data' => array()), $invalid_key_message),
            'invalid key' => array(array('data' => array('auth_key' => 'invalid-key')), $invalid_key_message),
        );
    }

    /**
     * @dataProvider ajaxResponseProvider
     */
    public function testAjaxResponseKeepsExistingFormat($wizard, $success)
    {
        $error = array(
            'error_no' => 5,
            'error_message' => 'Service <blocked>.',
            'link_type' => 'link',
            'link_domain' => 'cleantalk.org',
            'link_path' => 'my/',
            'link_text' => 'Open dashboard',
        );
        $this->mockApiResponse($success ? array('data' => array('auth_key' => 'new123')) : $error);

        $response = $this->captureAjaxResponse($wizard);

        if ( $success ) {
            $expected = $wizard ? array('success' => true) : array('success' => true, 'reload' => true);
            $this->assertCount(2, $this->api_requests);
        } elseif ( $wizard ) {
            $expected = array(
                'success' => false,
                'msg' => 'Service <blocked>.',
                'error_link' => array('url' => 'https://cleantalk.org/my/', 'text' => 'Open dashboard'),
            );
        } else {
            $expected = array(
                'success' => true,
                'reload' => false,
                'error' => esc_html("Service <blocked>.\nOpen dashboard\nhttps://cleantalk.org/my/"),
            );
        }
        $this->assertSame($expected, $response);
        $this->assertSame($wizard ? 'apbct_wizard_auto' : '', $this->api_requests[0]['lead_source']);
    }

    public function ajaxResponseProvider()
    {
        return array(
            'settings success' => array(false, true),
            'wizard success' => array(true, true),
            'settings error' => array(false, false),
            'wizard error' => array(true, false),
        );
    }

    public function testAjaxResponsePreservesSettingsTemplates()
    {
        $this->mockApiResponse(
            array('data' => array('auth_key' => 'new123')),
            array(array('template_id' => 1, 'name' => 'Test template', 'options_site' => '{}'))
        );

        $response = $this->captureAjaxResponse(true);

        $this->assertSame(array('success', 'getTemplates'), array_keys($response));
        $this->assertTrue($response['success']);
        $this->assertStringContainsString('Test template', $response['getTemplates']);
        $this->assertCount(2, $this->api_requests);
    }

    private function mockApiResponse(array $response, array $templates = array())
    {
        global $apbct;
        $apbct->settings['wp__use_builtin_http_api'] = 1;
        $this->api_responses = array(
            'get_api_key' => $response,
            'services_templates_get' => array('data' => $templates),
        );
        foreach (array(false, true) as $ssl) {
            Requests::$transport[serialize(array(Capability::SSL => $ssl))] = GetKeyAutoApiTransport::class;
        }
        GetKeyAutoApiTransport::$callback = function ($url, $data) {
            $this->assertStringContainsString('api', $url);
            $this->assertArrayHasKey($data['method_name'], $this->api_responses);
            $this->api_requests[] = $data;

            return "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n\r\n"
                . json_encode($this->api_responses[$data['method_name']]);
        };
    }

    private function captureAjaxResponse($wizard)
    {
        $_POST = array(
            'apbct_wizard_request' => $wizard ? '1' : '0',
            '_ajax_nonce' => wp_create_nonce(AJAXService::$admin_nonce_id),
        );
        $_REQUEST = $_POST;
        Post::getInstance()->variables = array();
        $handler = static function () {
            return static function () {
                throw new GetKeyAutoResponseSent();
            };
        };
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', $handler);

        ob_start();
        try {
            apbct_settings__get_key_auto();
            $this->fail('The AJAX response must terminate execution.');
        } catch (GetKeyAutoResponseSent $exception) {
            return json_decode(ob_get_contents(), true);
        } finally {
            ob_end_clean();
            remove_filter('wp_doing_ajax', '__return_true');
            remove_filter('wp_die_ajax_handler', $handler);
        }
    }

    public function recordNonceCheck($action, $result)
    {
        if ( $action !== AJAXService::$admin_nonce_id ) {
            return;
        }
        $this->nonce_checks[] = $result;
        if ( $result === false ) {
            throw new GetKeyAutoNonceRejected();
        }
    }

    private function captureEmail($direct_call, $post)
    {
        $_POST = $post;
        $_REQUEST = $post;
        Post::getInstance()->variables = array();

        // Stop at the final email filter so these tests cannot contact the API or save a key.
        $capture = function ($email) {
            throw new GetKeyAutoEmailCaptured($email);
        };
        add_filter('apbct_get_api_key_email', $capture, PHP_INT_MAX);
        try {
            apbct_settings__get_key_auto($direct_call);
        } catch (GetKeyAutoEmailCaptured $result) {
            return $result->getMessage();
        } finally {
            remove_filter('apbct_get_api_key_email', $capture, PHP_INT_MAX);
        }

        $this->fail('The API key request did not reach email selection.');
    }
}

class GetKeyAutoEmailCaptured extends \RuntimeException
{
}

class GetKeyAutoNonceRejected extends \RuntimeException
{
}

class GetKeyAutoResponseSent extends \RuntimeException
{
}

class GetKeyAutoApiTransport
{
    public static $callback;

    public function request($url, $_headers, $data, $_options): string
    {
        return call_user_func(self::$callback, $url, $data);
    }
}
