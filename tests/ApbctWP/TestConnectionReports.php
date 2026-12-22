<?php

use Cleantalk\ApbctWP\DB;
use Cleantalk\ApbctWP\ConnectionReports;
use Cleantalk\ApbctWP\HTTP\Request;
use Cleantalk\ApbctWP\State;
use PHPUnit\Framework\TestCase;

require_once(CLEANTALK_PLUGIN_DIR . 'inc/cleantalk-updater.php');

class TestConnectionReports extends TestCase
{
    private $connection_reports;
    private $db;
    private $ct_request;
    private $ct_response;
    private $default_params;

    public function setUp(): void
    {
        global $apbct;
        $this->db = DB::getInstance();
        $apbct = new State('cleantalk', array('settings', 'data', 'errors', 'remote_calls', 'stats', 'fw_stats'));
        apbct_run_update_actions('5.188', '5,189');
        $apbct->setConnectionReports();
        $this->connection_reports = $apbct->getConnectionReports();
        $this->ct_response = new \Cleantalk\Antispam\CleantalkResponse();
        $this->default_params = array(
            'sender_ip' => defined('CT_TEST_IP')
                ? CT_TEST_IP
                : \Cleantalk\ApbctWP\Helper::ipGet('remote_addr', false),
            'x_forwarded_for' => \Cleantalk\ApbctWP\Helper::ipGet('x_forwarded_for', false),
            'x_real_ip' => \Cleantalk\ApbctWP\Helper::ipGet('x_real_ip', false),
            'auth_key' => $apbct->api_key,
            'js_on' => '1',
            'agent' => APBCT_AGENT,
            'sender_info' => array('sender_info' => 'test'),
            'submit_time' => '10'
        );
        $this->ct_request = new \Cleantalk\Antispam\CleantalkRequest(\Cleantalk\ApbctWP\Helper::arrayMergeSaveNumericKeysRecursive($this->default_params, array()));

    }

    public function tearDown(): void
    {
        $this->connection_reports->wipeReportsData();
    }

    public function testCRIsTableExists()
    {
        $this->assertTrue($this->db->isTableExists(APBCT_TBL_CONNECTION_REPORTS));
    }

    public function testHandleRequestException()
    {
        $this->expectException(TypeError::class);
        $this->connection_reports->handleRequest('', '', '');
    }

    public function testAddingSuccessReportProcess()
    {
        $this->connection_reports->wipeReportsData();

        $this->ct_response->errno = 0;
        $this->ct_response->errstr = '';
        $this->connection_reports->handleRequest($this->ct_request, $this->ct_response, 0);
        $this->assertFalse($this->connection_reports->hasNegativeReports());
        $this->assertFalse($this->connection_reports->hasUnsentReports());
        $this->assertEquals('Nothing to send.', $this->connection_reports->sendUnsentReports());
    }

    public function testAddingNegativeReportProcess()
    {
        $this->connection_reports->wipeReportsData();

        $this->ct_response->errno = 404;
        $this->ct_response->errstr = 'TEST 404 ERROR';
        $this->ct_response->failed_connections_urls_string = 'test.moderate1.cleantalk.org,test.moderate1.cleantalk.org';
        $this->ct_request->js_on = 0;
        $this->connection_reports->handleRequest($this->ct_request, $this->ct_response, 1);

        $this->assertTrue($this->connection_reports->hasNegativeReports());

        // Get from RC directly
        $data = $this->connection_reports->remoteCallOutput();
        $this->assertNotEmpty($data);
        $this->assertNotEmpty($data[0]['lib_report']);
        $this->assertEquals('TEST 404 ERROR', $data[0]['lib_report']);
        $this->assertEquals('1', $data[0]['js_block']);
        $this->assertEquals('test.moderate1.cleantalk.org,test.moderate1.cleantalk.org', $data[0]['failed_work_urls']);
        $this->assertEquals('moderate', $data[0]['source']);

        $html = $this->connection_reports->prepareNegativeReportsHtmlForSettingsPage();
        $this->assertStringContainsString("id='apbct_negative_reports_table'", $html);
        $this->assertStringContainsString('Blocked via JS', $html);
        $this->assertStringNotContainsString('apbct_negative_reports_table_api', $html);
        $this->assertTrue($this->connection_reports->hasUnsentReports());

        $this->assertEquals('1 reports were sent.', $this->connection_reports->sendUnsentReports());
        $this->assertNotEmpty($this->connection_reports->remoteCallOutput());
    }

    public function testReportDoesNotStoreAccessKey()
    {
        $this->connection_reports->wipeReportsData();

        $auth_key = 'testaccesskey12345';
        $this->ct_request = new \Cleantalk\Antispam\CleantalkRequest(array_merge(
            $this->default_params,
            array(
                'auth_key' => $auth_key,
                'sender_info' => array(
                    'ct_options' => json_encode(array('apikey' => $auth_key, 'sfw__enabled' => 1)),
                    'hook' => 'woocommerce_after_checkout_validation'
                )
            )
        ));
        $original_sender_info = $this->ct_request->sender_info;
        $this->ct_response->errno = 404;
        $this->ct_response->errstr = 'TEST ERROR';
        $this->connection_reports->handleRequest($this->ct_request, $this->ct_response, 0);

        $data = $this->connection_reports->remoteCallOutput();
        $this->assertCount(1, $data);
        $this->assertStringNotContainsString($auth_key, $data[0]['request_content']);
        $content = json_decode($data[0]['request_content'], true);
        $this->assertArrayNotHasKey('auth_key', $content);
        $this->assertStringContainsString('*', $content['sender_info']);
        $this->assertStringContainsString('woocommerce_after_checkout_validation', $content['sender_info']);
        $this->assertSame($auth_key, $this->ct_request->auth_key);
        $this->assertSame($original_sender_info, $this->ct_request->sender_info);
    }

    public function testReportsRotation()
    {
        $this->connection_reports->wipeReportsData();

        // Try to add more than limit
        for ($i = 0; $i < 25; $i++) {
            $this->ct_response->errno = 500;
            $this->ct_response->errstr = 'TEST ERROR ' . $i;
            $this->ct_response->failed_connections_urls_string = 'server' . $i . '.cleantalk.org';
            $this->connection_reports->handleRequest($this->ct_request, $this->ct_response, 0);
        }

        $data = $this->connection_reports->remoteCallOutput();
        // Should be 20 maximum
        $this->assertLessThanOrEqual(20, count($data));
    }

    public function testUnsentReportsCache()
    {
        $this->connection_reports->wipeReportsData();

        // Add several reports
        $this->ct_response->errno = 404;
        $this->ct_response->errstr = 'TEST ERROR';
        $this->ct_response->failed_connections_urls_string = 'test.cleantalk.org';

        $this->connection_reports->handleRequest($this->ct_request, $this->ct_response, 0);
        $this->connection_reports->handleRequest($this->ct_request, $this->ct_response, 1);

        // Check that unsent exists
        $this->assertTrue($this->connection_reports->hasUnsentReports());

        // Sending reports
        $this->assertEquals('2 reports were sent.', $this->connection_reports->sendUnsentReports());

        // Should be no more unsent reports
        $this->assertFalse($this->connection_reports->hasUnsentReports());
    }

    public function testEmptyReports()
    {
        $this->connection_reports->wipeReportsData();

        $this->assertFalse($this->connection_reports->hasNegativeReports());
        $this->assertFalse($this->connection_reports->hasUnsentReports());
        $this->assertEquals('', $this->connection_reports->prepareNegativeReportsHtmlForSettingsPage());
        $this->assertEquals(array(), $this->connection_reports->remoteCallOutput());
    }

    public function testApiConnectionErrorDetection()
    {
        $cr = $this->connection_reports;

        $this->assertNull($cr->getApiConnectionError(array('some' => 'data'), 200));
        $this->assertNull($cr->getApiConnectionError(true, 200));
        $this->assertNull($cr->getApiConnectionError(array('error' => 'NO_DATA'), 200));
        $this->assertNull($cr->getApiConnectionError(array('error' => 'COULDNT_ADD_WL_IP'), 200));
        $this->assertNull($cr->getApiConnectionError(array('error' => 'SERVER_ERROR NO: 1 MSG: bad key'), 200));
        // API answers business errors with HTTP 501
        $this->assertNull($cr->getApiConnectionError(array('error' => 'SERVER_ERROR NO: 6 MSG: Unknown access key'), 501));
        $this->assertNull($cr->getApiConnectionError(array('error' => 'NO_DATA'), 501));

        $this->assertEquals('cURL error 28: timeout', $cr->getApiConnectionError(array('error' => 'cURL error 28: timeout')));
        $this->assertEquals('HTTP_CODE_200: JSON_DECODE_ERROR', $cr->getApiConnectionError(array('error' => 'JSON_DECODE_ERROR'), 200));
        $this->assertEquals('HTTP_CODE_502: JSON_DECODE_ERROR', $cr->getApiConnectionError(array('error' => 'JSON_DECODE_ERROR'), 502));
        $this->assertEquals('HTTP_CODE_500', $cr->getApiConnectionError(array('data' => 1), 500));
    }

    public function testApiBusinessErrorWithHttp501IsNotReported()
    {
        $this->connection_reports->wipeReportsData();
        $positive_before = $this->connection_reports->api_reports_count['positive'];
        $negative_before = $this->connection_reports->api_reports_count['negative'];

        $this->connection_reports->handleApiRequest(
            'get_antispam_report_breif',
            array(),
            array('error' => 'SERVER_ERROR NO: 6 MSG: Unknown access key', 'error_no' => 6),
            'https://api.cleantalk.org',
            501
        );

        $this->assertFalse($this->connection_reports->hasNegativeReports());
        $this->assertEquals($positive_before + 1, $this->connection_reports->api_reports_count['positive']);
        $this->assertEquals($negative_before, $this->connection_reports->api_reports_count['negative']);
    }

    public function testApiSuccessReport()
    {
        global $apbct;
        $this->connection_reports->wipeReportsData();
        $positive_before = $this->connection_reports->api_reports_count['positive'];
        $moderate_before = $this->connection_reports->reports_count;

        $this->connection_reports->handleApiRequest('notice_paid_till', array('auth_key' => 'secret'), array('valid' => 1), 'https://api.cleantalk.org', 200);

        $this->assertFalse($this->connection_reports->hasNegativeReports());
        $this->assertEquals($positive_before + 1, $this->connection_reports->api_reports_count['positive']);
        $this->assertEquals($positive_before + 1, $apbct->data['connection_reports_count_api']['positive']);
        $this->assertEquals($moderate_before, $this->connection_reports->reports_count);
    }

    public function testApiNegativeReport()
    {
        $this->connection_reports->wipeReportsData();

        $this->connection_reports->handleApiRequest(
            'spam_check_cms',
            array(
                'method_name' => 'spam_check_cms',
                'auth_key' => 'secret_key',
                'user_token' => 'secret_token',
                'data' => str_repeat('a', 1000),
            ),
            array('error' => 'cURL error 28: Operation timed out'),
            'https://api.cleantalk.org'
        );

        $data = $this->connection_reports->remoteCallOutput();
        $this->assertCount(1, $data);
        $this->assertEquals('api', $data[0]['source']);
        $this->assertEquals('spam_check_cms', $data[0]['method_name']);
        $this->assertEquals('cURL error 28: Operation timed out', $data[0]['lib_report']);
        $this->assertEquals('https://api.cleantalk.org', $data[0]['failed_work_urls']);
        $this->assertStringNotContainsString('secret_key', $data[0]['request_content']);
        $this->assertStringNotContainsString('secret_token', $data[0]['request_content']);
        $this->assertStringContainsString('[truncated]', $data[0]['request_content']);
        $html = $this->connection_reports->prepareNegativeReportsHtmlForSettingsPage();
        $this->assertStringContainsString('apbct_negative_reports_table_api', $html);
        $this->assertStringContainsString('<td>spam_check_cms</td>', $html);
        $this->assertStringNotContainsString("id='apbct_negative_reports_table'", $html);
        $this->assertStringNotContainsString('Blocked via JS', $html);
        $this->assertTrue($this->connection_reports->hasUnsentReports());
    }

    public function testApiExcludedMethodIsIgnored()
    {
        $this->connection_reports->wipeReportsData();
        $before = $this->connection_reports->api_reports_count;

        $this->connection_reports->handleApiRequest('2s_blacklists_db', array(), array('error' => 'cURL error'), 'https://api.cleantalk.org');

        $this->assertFalse($this->connection_reports->hasNegativeReports());
        $this->assertEquals($before, $this->connection_reports->api_reports_count);
    }

    public function testSeparateRotationLimits()
    {
        $this->connection_reports->wipeReportsData();

        $this->ct_response->errno = 500;
        $this->ct_response->errstr = 'MODERATE ERROR';
        for ($i = 0; $i < 5; $i++) {
            $this->connection_reports->handleRequest($this->ct_request, $this->ct_response, 0);
        }
        for ($i = 0; $i < 25; $i++) {
            $this->connection_reports->handleApiRequest('notice_paid_till', array(), array('error' => 'API ERROR ' . $i), 'https://api.cleantalk.org');
        }

        $data = $this->connection_reports->remoteCallOutput();
        $moderate = array_filter($data, function ($row) {
            return $row['source'] !== 'api';
        });
        $api = array_filter($data, function ($row) {
            return $row['source'] === 'api';
        });

        $this->assertCount(5, $moderate);
        $this->assertCount(20, $api);
    }

    public function testEmailContentSeparatesSourcesAndAggregatesDuplicates()
    {
        $this->connection_reports->wipeReportsData();

        for ($i = 0; $i < 3; $i++) {
            $this->connection_reports->handleApiRequest('notice_paid_till', array(), array('error' => 'cURL error 6'), 'https://api.cleantalk.org');
        }
        $this->connection_reports->handleApiRequest('email_check', array(), array('error' => 'cURL error 6'), 'https://api.cleantalk.org');

        $data = $this->connection_reports->remoteCallOutput();
        $method = new ReflectionMethod($this->connection_reports, 'prepareEmailContent');
        $method->setAccessible(true);
        $html = $method->invoke($this->connection_reports, $data, false, ConnectionReports::SOURCE_API);

        $this->assertStringNotContainsString('Anti-Spam (moderate servers) connection reports', $html);
        $this->assertStringContainsString('API connection reports', $html);
        $this->assertStringNotContainsString('No new reports.', $html);
        // 4 API reports are aggregated into 2 rows
        $this->assertEquals(1, substr_count($html, '<td>notice_paid_till</td>'));
        $this->assertEquals(1, substr_count($html, '<td>email_check</td>'));
        $this->assertStringContainsString('<td>notice_paid_till</td><td>cURL error 6</td><td>https://api.cleantalk.org</td><td>3</td>', $html);

        $this->ct_response->errno = 500;
        $this->ct_response->errstr = 'MODERATE ERROR';
        $this->connection_reports->handleRequest($this->ct_request, $this->ct_response, 0);
        $html = $method->invoke($this->connection_reports, $this->connection_reports->remoteCallOutput());

        $this->assertStringContainsString('Anti-Spam (moderate servers) connection reports', $html);
        $this->assertStringNotContainsString('API connection reports', $html);
        $this->assertStringNotContainsString('<td>notice_paid_till</td>', $html);
        $this->assertStringNotContainsString('<td>email_check</td>', $html);
        $this->assertStringNotContainsString('No new reports.', $html);
        $this->assertStringContainsString('<td>MODERATE ERROR</td>', $html);

        $html = $method->invoke(
            $this->connection_reports,
            $this->connection_reports->remoteCallOutput(),
            false,
            ConnectionReports::SOURCE_API
        );
        $this->assertStringNotContainsString('Anti-Spam (moderate servers) connection reports', $html);
        $this->assertStringNotContainsString('<td>MODERATE ERROR</td>', $html);
        $this->assertStringContainsString('API connection reports', $html);
        $this->assertStringContainsString('<td>notice_paid_till</td>', $html);
    }
}
