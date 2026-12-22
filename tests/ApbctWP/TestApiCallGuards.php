<?php

use Cleantalk\ApbctWP\API;
use PHPUnit\Framework\TestCase;
use WpOrg\Requests\Capability;
use WpOrg\Requests\Requests;

class TestApiCallGuardsTransport
{
    public static $requests = array();

    public function request($url, $_headers, $data, $options): string
    {
        self::$requests[] = $data;

        return "HTTP/1.1 200\r\nContent-Type: application/json\r\n\r\n" . '{"data":{"rows":1}}';
    }
}

class TestApiCallGuards extends TestCase
{
    private $previous_transports;
    private $previous_http_setting;
    private $previous_sfw_setting;
    private $previous_key_is_ok;
    private $previous_moderate;
    private $previous_brief_data;
    private $previous_sfw_stats;

    protected function setUp(): void
    {
        global $apbct;

        $this->previous_http_setting = $apbct->settings['wp__use_builtin_http_api'];
        $this->previous_sfw_setting = $apbct->settings['sfw__enabled'];
        $this->previous_key_is_ok = $apbct->data['key_is_ok'];
        $this->previous_moderate = $apbct->data['moderate'];
        $this->previous_brief_data = $apbct->data['brief_data'];
        $this->previous_sfw_stats = $apbct->stats['sfw'];

        $apbct->settings['wp__use_builtin_http_api'] = 1;
        $this->previous_transports = Requests::$transport;
        foreach (array(false, true) as $ssl) {
            Requests::$transport[serialize(array(Capability::SSL => $ssl))] = TestApiCallGuardsTransport::class;
        }
        TestApiCallGuardsTransport::$requests = array();
    }

    protected function tearDown(): void
    {
        global $apbct;

        Requests::$transport = $this->previous_transports;
        $apbct->settings['wp__use_builtin_http_api'] = $this->previous_http_setting;
        $apbct->settings['sfw__enabled'] = $this->previous_sfw_setting;
        $apbct->data['key_is_ok'] = $this->previous_key_is_ok;
        $apbct->data['moderate'] = $this->previous_moderate;
        $apbct->data['brief_data'] = $this->previous_brief_data;
        $apbct->saveData();
        $apbct->stats['sfw'] = $this->previous_sfw_stats;
    }

    public function testBriefDataIsNotRequestedWithInvalidKey()
    {
        global $apbct;
        $apbct->data['key_is_ok'] = false;

        cleantalk_get_brief_data('test-key');

        $this->assertSame(array(), TestApiCallGuardsTransport::$requests);
        $this->assertSame(6, $apbct->data['brief_data']['error_no']);
        $this->assertSame(array(), $apbct->data['brief_data']['top5_spam_ip']);
        $this->assertSame(6, get_option('cleantalk_data')['brief_data']['error_no']);

        $data_saves = 0;
        $count_saves = static function ($value) use (&$data_saves) {
            $data_saves++;
            return $value;
        };
        add_filter('pre_update_option_cleantalk_data', $count_saves);
        cleantalk_get_brief_data('test-key');
        remove_filter('pre_update_option_cleantalk_data', $count_saves);

        $this->assertSame(0, $data_saves);
    }

    public function testSfwLogsAreNotSentWithInvalidKey()
    {
        global $apbct;
        $apbct->data['key_is_ok'] = false;
        $apbct->settings['sfw__enabled'] = 1;
        $apbct->stats['sfw']['sending_logs__timestamp'] = 0;

        $this->assertTrue(ct_sfw_send_logs('test-key'));
        $this->assertSame(0, $apbct->stats['sfw']['sending_logs__timestamp']);
        $this->assertSame(array(), TestApiCallGuardsTransport::$requests);
    }

    public function testSfwLogsAreNotSentWithInactiveLicense()
    {
        global $apbct;
        // Expired license: notice_paid_till returns valid=1, so the key is ok, but moderate=0
        $apbct->data['key_is_ok'] = true;
        $apbct->data['moderate'] = 0;
        $apbct->settings['sfw__enabled'] = 1;
        $apbct->stats['sfw']['sending_logs__timestamp'] = 0;

        $this->assertTrue(ct_sfw_send_logs('test-key'));
        $this->assertSame(0, $apbct->stats['sfw']['sending_logs__timestamp']);
        $this->assertSame(array(), TestApiCallGuardsTransport::$requests);
    }

    public function testSfwLogsWithInvalidUtf8AreSent()
    {
        $result = API::methodSfwLogs('test-key', array(
            array('192.0.2.1', 1, 0, 1700000000, 'DB_MATCH', "Bot \xC3", 0, 'EMPTY_ASSOCIATIVE_ARRAY'),
        ));

        $this->assertCount(1, TestApiCallGuardsTransport::$requests);
        $sent = TestApiCallGuardsTransport::$requests[0];
        $this->assertSame('[["192.0.2.1",1,0,1700000000,"DB_MATCH","Bot \ufffd",0,{}]]', $sent['data']);
        $this->assertSame(1, $sent['rows']);
        $this->assertSame(array('rows' => 1), $result);
    }
}
