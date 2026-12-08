<?php

use Cleantalk\ApbctWP\State;

class TestMultisiteWorkMode extends WP_UnitTestCase
{
    /**
     * @dataProvider subsiteWorkModes
     */
    public function testSubsiteWorkMode($network_active, $saved_mode, $expected_mode)
    {
        if ( ! is_multisite() ) {
            $this->markTestSkipped('Multisite is required.');
        }

        $shared_key = 'sharedkey123';
        $subsite_key = 'subsitekey123';
        $plugin = APBCT_PLUGIN_BASE_NAME;
        $blog_id = self::factory()->blog->create();

        update_site_option('active_sitewide_plugins', $network_active ? array($plugin => time()) : array());
        if ( ! $network_active && $saved_mode === null ) {
            delete_option('cleantalk_settings');
            delete_site_option('cleantalk_network_settings');
        } else {
            update_option('cleantalk_settings', array('apikey' => $shared_key));
            $network_settings = array('apikey' => $shared_key);
            if ( $saved_mode !== null ) {
                $network_settings['multisite__work_mode'] = $saved_mode;
            }
            update_site_option('cleantalk_network_settings', $network_settings);
        }

        switch_to_blog($blog_id);
        try {
            update_option('active_plugins', $network_active ? array() : array($plugin));
            update_option('cleantalk_settings', array('apikey' => $subsite_key));

            $state = $this->getState();

            $this->assertSame($expected_mode, $state->network_settings['multisite__work_mode']);
            $this->assertSame($expected_mode === 2 ? $shared_key : $subsite_key, $state->settings['apikey']);
        } finally {
            restore_current_blog();
        }
    }

    public function subsiteWorkModes()
    {
        return array(
            'subsite-only activation' => array(false, null, 1),
            'network activation' => array(true, null, 2),
            'saved mode 1' => array(true, 1, 1),
            'saved mode 2' => array(false, 2, 2),
            'saved mode 3' => array(true, 3, 3),
        );
    }

    public function testSavingMainSiteKeyAfterSeparateActivationKeepsSubsiteKey()
    {
        if ( ! is_multisite() ) {
            $this->markTestSkipped('Multisite is required.');
        }

        $blog_id = self::factory()->blog->create();
        update_site_option('active_sitewide_plugins', array());
        delete_site_option('cleantalk_network_settings');
        update_option('active_plugins', array(APBCT_PLUGIN_BASE_NAME));
        update_option('cleantalk_settings', array('apikey' => 'mainkey123'));

        $state = $this->getState();
        $state->network_settings['apikey'] = $state->settings['apikey'];
        $state->saveNetworkSettings();

        switch_to_blog($blog_id);
        try {
            update_option('active_plugins', array(APBCT_PLUGIN_BASE_NAME));
            update_option('cleantalk_settings', array('apikey' => 'subsitekey123'));

            $state = $this->getState();
            $this->assertSame(1, $state->network_settings['multisite__work_mode']);
            $this->assertSame('subsitekey123', $state->api_key);
        } finally {
            restore_current_blog();
        }
    }

    private function getState()
    {
        return new State('cleantalk', array('settings', 'data', 'errors', 'remote_calls', 'stats', 'fw_stats'));
    }
}
