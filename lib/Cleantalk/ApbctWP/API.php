<?php

namespace Cleantalk\ApbctWP;

use Cleantalk\ApbctWP\HTTP\Request;
use Cleantalk\Common\HTTP\Response;

/**
 * Class API.
 * Compatible only with WordPress.
 *
 * @depends       \Cleantalk\Common\API
 *
 * @version       1.0
 * @author        Cleantalk team (welcome@cleantalk.org)
 * @copyright (C) 2014 CleanTalk team (http://cleantalk.org)
 * @license       GNU/GPL: http://www.gnu.org/copyleft/gpl.html
 * @see           https://github.com/CleanTalk/wordpress-antispam
 */
class API extends \Cleantalk\Common\API
{
    private const METHOD_GET_BOT_DETECTOR_WRAPPER_URL = 'get_bot_detector_wrapper_url';

    public static function methodGetBotDetectorWrapperUrl(string $api_key): string
    {
        $request = array(
            'method_name' => self::METHOD_GET_BOT_DETECTOR_WRAPPER_URL,
            'auth_key' => $api_key,
        );

        $result = self::sendRequest($request, 5);
        $wrapper_url = $result['wrapper_url'] ?? '';

        return is_string($wrapper_url) ? $wrapper_url : '';
    }

    /**
     * Adds the website admin IP to the SpamFireWall personal whitelist for 30 days.
     *
     * @param string $auth_key Access key of the service
     * @param int|string $service_id
     * @param string $ip
     *
     * @return array|bool|string[] true on success, array with 'error' otherwise
     * @psalm-suppress PossiblyUnusedMethod
     */
    public static function methodPrivateListAddSfwWl($auth_key, $service_id, $ip)
    {
        return static::methodPrivateListAdd(
            $auth_key,
            $service_id,
            $ip,
            'spamfirewall',
            1,
            6,
            'Website admin IP. Added automatically.',
            'allow',
            date('Y-m-d H:i:s', time() + 86400 * 30)
        );
    }

    /**
     * GET method for getting information
     * whether an email exists
     *
     * @param $email
     * @param $api_key
     *
     * @return array|bool
     */
    public static function methodEmailCheckExist($email, $api_key = '')
    {
        $request = array(
            'method_name' => 'email_check_cms',
            'auth_key' => $api_key,
            'email' => $email,
        );

        return self::sendRequest($request);
    }

    /**
     * Function sends raw request to API server.
     * May use built in WordPress HTTP-API
     *
     * @param array $data Data to send
     * @param int $timeout
     *
     * @return array|bool
     */
    public static function sendRequest($data, $timeout = 10)
    {
        // Possibility to switch API url
        $url = defined('CLEANTALK_API_URL') ? CLEANTALK_API_URL : self::$api_url;

        // Adding agent version to data
        $data['agent'] = defined('APBCT_AGENT') ? APBCT_AGENT : '';

        $is_wrapper_request = ($data['method_name'] ?? '') === self::METHOD_GET_BOT_DETECTOR_WRAPPER_URL;
        $presets = $is_wrapper_request
            ? ['retry_with_socket', 'get', 'dont_follow_redirects']
            : ['retry_with_socket'];

        $options = ['timeout' => $timeout];
        // Proxy settings from wp-config.php constants.
        if ( defined('WP_PROXY_HOST') && WP_PROXY_HOST !== '' && defined('WP_PROXY_PORT') && WP_PROXY_PORT !== '' ) {
            $proxy_port = (int) WP_PROXY_PORT;
            $options['proxy'] = WP_PROXY_HOST . ':' . $proxy_port; // WP HTTP API branch
            // cURL branch (avoid referencing CURLOPT_* when ext-curl is not available)
            if ( function_exists('curl_init') && defined('CURLOPT_PROXY') && defined('CURLOPT_PROXYPORT') ) {
                $options[CURLOPT_PROXY]     = WP_PROXY_HOST;
                $options[CURLOPT_PROXYPORT] = $proxy_port;
                if ( defined('WP_PROXY_USERNAME') && WP_PROXY_USERNAME !== '' && defined('CURLOPT_PROXYUSERPWD') ) {
                    $options[CURLOPT_PROXYUSERPWD] = WP_PROXY_USERNAME . ':' . (defined('WP_PROXY_PASSWORD') ? WP_PROXY_PASSWORD : '');
                }
            }
        }

        $http = new Request();

        $request = $http->setUrl($url)
                    ->setData($data)
                    ->setPresets($presets)
                    ->setOptions($options);
        if ( ($data['method_name'] ?? null) === 'get_api_key' ) {
            $request->addCallback(__CLASS__ . '::checkGetApiKeyResponse');
        } elseif ( isset($data['method_name']) ) {
            $request->addCallback(
                __CLASS__ . '::checkResponse',
                [$data['method_name']]
            );
        }

        $result = $request->request();

        $http_code = $request->response instanceof Response
            ? $request->response->getResponseCode()
            : null;
        if ( $is_wrapper_request && $http_code !== 200 ) {
            $result = ['error' => $result['error'] ?? 'UNEXPECTED_HTTP_STATUS'];
        }

        self::handleConnectionReport($data, $result, $url, $http_code);

        return $result;
    }

    /**
     * Preserve link metadata from get_api_key responses. Transport errors use the common handler.
     *
     * @param array|string $result Transport error or JSON response body.
     * @param string|null $_url Request URL passed by the HTTP callback.
     * @return array Successful data or an array containing an error.
     */
    public static function checkGetApiKeyResponse($result, $_url = null)
    {
        if ( is_array($result) ) {
            return parent::checkResponse($result, $_url, 'get_api_key');
        }

        $decoded = json_decode($result, true);
        if ( empty($decoded) ) {
            return array('error' => 'JSON_DECODE_ERROR');
        }

        return is_array($decoded) ? ApiKeyError::normalizeResponse($decoded) : array('error' => 'NO_DATA');
    }

    /**
     * Add the API request result to connection reports. Never breaks the API call.
     *
     * @param array $data
     * @param mixed $result
     * @param string $url
     * @param int|null $http_code
     */
    private static function handleConnectionReport($data, $result, $url, $http_code)
    {
        global $apbct;

        if ( ! $apbct instanceof State || ! defined('APBCT_TBL_CONNECTION_REPORTS') ) {
            return;
        }

        try {
            $apbct->getConnectionReports()->handleApiRequest(
                $data['method_name'] ?? 'unknown',
                $data,
                $result,
                $url,
                $http_code
            );
        } catch ( \Throwable $e ) {
            // Reporting failures must not affect the API request result
            return;
        }
    }
}
