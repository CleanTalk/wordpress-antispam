<?php

namespace ApbctWP\Variables;

use Cleantalk\ApbctWP\UpdatePlugin\DbTablesCreator;
use Cleantalk\ApbctWP\Variables\AltSessions;
use Cleantalk\ApbctWP\Variables\Server;
use PHPUnit\Framework\TestCase;

class TestAltSessionsStorage extends TestCase
{
    /**
     * @var array
     */
    private $serverBackup = array();

    protected function setUp(): void
    {
        global $wpdb;
        parent::setUp();

        $this->serverBackup = $_SERVER;
        Server::getInstance()->variables = array();

        $_SERVER['HTTP_USER_AGENT'] = 'phpunit-alt-sessions-storage';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        $creator = new DbTablesCreator();
        $creator->createTable($wpdb->prefix . 'cleantalk_sessions');

        AltSessions::wipe();
    }

    protected function tearDown(): void
    {
        AltSessions::wipe();

        $_SERVER = $this->serverBackup;
        Server::getInstance()->variables = array();

        parent::tearDown();
    }

    private function getRawValue()
    {
        global $wpdb;

        return $wpdb->get_var(
            $wpdb->prepare('SELECT value FROM ' . APBCT_TBL_SESSIONS . ' WHERE id = %s', AltSessions::getID())
        );
    }

    private function putRawValue($raw_value)
    {
        global $wpdb;

        AltSessions::wipe();
        $wpdb->insert(
            APBCT_TBL_SESSIONS,
            array('id' => AltSessions::getID(), 'value' => $raw_value, 'last_update' => date('Y-m-d H:i:s'))
        );
    }

    public function testMultibyteValueIsStoredAsAsciiJson()
    {
        $value = str_repeat("\xF0\x9F\x98\x80", 38);
        AltSessions::set('ct_checkjs', $value);
        AltSessions::set('apbct_site_referer', 'http://example.org/";s:1:"b";i:1;}');

        $raw = $this->getRawValue();
        $this->assertSame('{', $raw[0]);
        $this->assertSame(0, preg_match('/[^\x20-\x7E]/', $raw));

        AltSessions::wipe();
        $this->putRawValue($raw);

        $this->assertSame($value, AltSessions::get('ct_checkjs'));
        $this->assertSame('http://example.org/";s:1:"b";i:1;}', AltSessions::get('apbct_site_referer'));
        $this->assertSame('', AltSessions::get('b'));
    }

    public function testLegacySerializedValueIsRead()
    {
        $this->putRawValue(serialize(array('ct_checkjs' => 'abc', 'ct_ps_timestamp' => '123')));

        $this->assertSame('abc', AltSessions::get('ct_checkjs'));
        $this->assertSame('123', AltSessions::get('ct_ps_timestamp'));
    }

    public function testLegacySerializedObjectIsNotRestored()
    {
        $this->putRawValue('a:2:{s:1:"a";s:1:"x";s:1:"b";O:8:"DateTime":0:{}}');

        $this->assertSame('x', AltSessions::get('a'));
        $this->assertSame('', AltSessions::get('b'));
    }

    public function testBrokenValueGivesEmptySession()
    {
        $this->putRawValue('a:1:{s:10:"ct_checkjs";s:152:"??????";}');
        $this->assertSame('', AltSessions::get('ct_checkjs'));

        $this->putRawValue('{"ct_checkjs":');
        $this->assertSame('', AltSessions::get('ct_checkjs'));
    }
}
