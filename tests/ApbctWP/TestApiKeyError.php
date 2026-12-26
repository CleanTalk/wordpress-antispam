<?php

use Cleantalk\ApbctWP\API;
use Cleantalk\ApbctWP\ApiKeyError;
use PHPUnit\Framework\TestCase;

class TestApiKeyError extends TestCase
{
    public function testApiErrorRetainsLinkDetailsForTheWizardAndCli()
    {
        $response = array(
            'error_message' => 'No free website slots left.',
            'error_no'      => 5,
            'link_type'     => 'link',
            'link_domain'   => 'https://p.cleantalk.org',
            'link_path'     => 'my/?cp_mode=antispam&source=wizard',
            'link_text'     => 'Please upgrade your package',
        );
        $result = API::checkGetApiKeyResponse(json_encode($response));
        $this->assertNotEmpty($result['error']);
        $this->assertSame($response, array_intersect_key($result, $response));

        $error = new ApiKeyError($result);
        $url = 'https://p.cleantalk.org/my/?cp_mode=antispam&source=wizard';
        $this->assertSame(array('url' => $url, 'text' => $response['link_text']), $error->getFrontendDetails());
        $this->assertSame($response['error_message'] . "\n" . $response['link_text'] . "\n" . $url, $error->getText());
    }

    public function testInvalidDestinationLeavesTheCaptionAsText()
    {
        $error = new ApiKeyError(array(
            'error_message' => 'Service has been disabled.',
            'link_type'     => 'link',
            'link_domain'   => 'cleantalk.org.example.test',
            'link_path'     => 'my',
            'link_text'     => 'Please renew the license',
        ));

        $this->assertSame(array('url' => null, 'text' => 'Please renew the license'), $error->getFrontendDetails());
    }

    public function testExistingSuccessDataIsReturnedUnchanged()
    {
        $data = array('auth_key' => 'example123', 'user_token' => 'test-token');
        $this->assertSame($data, API::checkGetApiKeyResponse(json_encode(array('data' => $data))));
    }
}
