<?php

namespace Cleantalk\Antispam\Tests;

use Cleantalk\Antispam\Integrations\ElementorPro;
use Cleantalk\ApbctWP\Variables\Post;

class TestElementorPro extends \WP_UnitTestCase
{
    /**
     * @dataProvider fieldExclusionCases
     */
    public function testCollectsNicknameFromFilteredFormFields($exclusions, $use_regexp, $expected_nickname)
    {
        global $apbct;

        $original_post = $_POST;
        $original_post_cache = Post::getInstance()->variables;
        $original_settings = clone $apbct->settings;

        try {
            $_POST = array('form_fields' => array(
                'name' => 'Alex',
                'message' => 'Please contact me.',
            ));
            Post::getInstance()->variables = array();
            $apbct->settings['data__protect_logged_in'] = 1;
            $apbct->settings['exclusions__urls'] = '';
            $apbct->settings['exclusions__fields'] = $exclusions;
            $apbct->settings['exclusions__fields__use_regexp'] = $use_regexp;

            $data = (new ElementorPro())->getDataForChecking(false);

            $this->assertSame($expected_nickname, $data['nickname']);
            if ($exclusions !== '') {
                $this->assertArrayNotHasKey('form_fields[name]', $data['message']);
            }
            if (!$use_regexp) {
                $this->assertSame('Please contact me.', $data['message']['form_fields[message]']);
            }
            $this->assertSame('Alex', $_POST['form_fields']['name']);
        } finally {
            $_POST = $original_post;
            Post::getInstance()->variables = $original_post_cache;
            $apbct->settings = $original_settings;
        }
    }

    public function fieldExclusionCases()
    {
        return array(
            'name excluded by path' => array('form_fields[name]', false, ''),
            'all form fields excluded by regex' => array('^form_fields$', true, ''),
            'name not excluded' => array('', false, 'Alex'),
        );
    }
}
