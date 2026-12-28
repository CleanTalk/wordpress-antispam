<?php

namespace Cleantalk\Antispam\Integrations;

use Cleantalk\Antispam\Integrations;
use PHPUnit\Framework\TestCase;

class GcfSkipClaimingFixture extends IntegrationBase
{
    public static function skipsGeneralContactForms()
    {
        return true;
    }

    public function getDataForChecking($argument)
    {
        return null;
    }

    public function doBlock($message)
    {
    }
}

class GcfSkipDefaultFixture extends IntegrationBase
{
    public function getDataForChecking($argument)
    {
        return null;
    }

    public function doBlock($message)
    {
    }
}

class TestGeneralContactFormsSkip extends TestCase
{
    private static $settings = array('forms__contact_forms_test' => 1);

    private static function register($integration_name, $settings)
    {
        new Integrations(
            array($integration_name => array('hook' => 'apbct_test_gcf_skip', 'setting' => 'forms__contact_forms_test')),
            $settings
        );
    }

    protected function tearDown(): void
    {
        new Integrations(array(), array());
    }

    public function testIntegrationDoesNotSkipByDefault()
    {
        self::register('GcfSkipDefaultFixture', self::$settings);

        $this->assertFalse(GcfSkipDefaultFixture::skipsGeneralContactForms());
        $this->assertFalse(Integrations::getGeneralContactFormsSkipReason());
    }

    public function testRegisteredIntegrationClaimsRequest()
    {
        self::register('GcfSkipClaimingFixture', self::$settings);

        $this->assertSame(
            'GcfSkipClaimingFixture - has the direct integration',
            Integrations::getGeneralContactFormsSkipReason()
        );
    }

    public function testDisabledIntegrationDoesNotSkip()
    {
        self::register('GcfSkipClaimingFixture', array('forms__contact_forms_test' => 0));

        $this->assertFalse(Integrations::getGeneralContactFormsSkipReason());
    }

    public function testIntegrationWithoutClassDoesNotSkip()
    {
        self::register('GcfSkipMissingFixture', self::$settings);

        $this->assertFalse(Integrations::getGeneralContactFormsSkipReason());
    }
}
