<?php

namespace Cleantalk\ApbctWP;

use Cleantalk\ApbctWP\Variables\Server;

/**
 * Requests an automatic access key and persists the result.
 */
class ApiKeyAutoService
{
    /**
     * @var State
     */
    private $state;

    /**
     * @param State $state Plugin state to update with the registration result.
     */
    public function __construct(State $state)
    {
        $this->state = $state;
    }

    /**
     * Request an access key and save the resulting key, token, or error.
     *
     * @param string $email Administrator email sent to the API.
     * @param string $lead_source Optional source identifying the registration flow.
     * @return ApiKeyAutoResult Registration outcome.
     */
    public function run(string $email, string $lead_source = ''): ApiKeyAutoResult
    {
        $result = $this->createResult($this->requestKey($email, $lead_source));
        $error = $result->getError();
        $api_key = $result->getApiKey();

        if ( $error !== null ) {
            $this->state->errorAdd('key_get', $error->getText());
            $this->state->saveErrors();
        } elseif ( $api_key !== null ) {
            // Preserve the current token when the API does not return a replacement.
            if ( $result->getUserToken() !== null ) {
                $this->state->data['user_token'] = $result->getUserToken();
            }

            $api_key = trim($api_key, " \n\r\t\v\x00");
            $this->state->data['key_changed'] = $api_key !== $this->state->settings['apikey'];
            $this->state->settings['apikey'] = $api_key;
        }

        $this->state->saveSettings();
        $this->state->saveData();

        return $result;
    }

    /**
     * Send the get_api_key request using the current site and network settings.
     *
     * @param string $email Administrator email before applying the email filter.
     * @param string $lead_source Registration source sent to the API.
     * @return array|bool
     * @psalm-suppress RedundantCondition
     */
    private function requestKey(string $email, string $lead_source)
    {
        /**
         * Filters the email to get Access key
         *
         * @param string $email Email to get Access key.
         */
        $filtered_email = apply_filters('apbct_get_api_key_email', $email);
        $filtered_email = filter_var($filtered_email, FILTER_VALIDATE_EMAIL)
            ? $filtered_email
            : $email;

        $website = parse_url(get_option('home'), PHP_URL_HOST) . parse_url(get_option('home'), PHP_URL_PATH);
        $language = Server::get('HTTP_ACCEPT_LANGUAGE');

        return API::methodGetApiKey(
            'antispam',
            $filtered_email,
            $website,
            'wordpress',
            filter_input(INPUT_POST, 'ct_admin_timezone'),
            is_string($language) ? $language : null,
            Helper::ipGet('real', false),
            APBCT_WPMS && defined('SUBDOMAIN_INSTALL') && ! SUBDOMAIN_INSTALL,
            (bool)$this->state->network_settings['multisite__white_label'],
            $this->state->network_settings['multisite__hoster_api_key'],
            $filtered_email !== $email,
            $lead_source
        );
    }

    /**
     * Convert the API response into a typed success or failure result.
     *
     * @param array|bool $response Raw response returned by the API client.
     * @return ApiKeyAutoResult
     */
    private function createResult($response): ApiKeyAutoResult
    {
        if ( ! empty($response['error']) && $response['error'] !== 'NO_DATA' ) {
            return ApiKeyAutoResult::failure(new ApiKeyError($response));
        }

        $api_key = $response['auth_key'] ?? null;
        if ( ! is_string($api_key) || ! apbct_api_key__is_correct($api_key) ) {
            return ApiKeyAutoResult::failure(new ApiKeyError(array(
                'error_message' => __('Please, get the Access Key from CleanTalk Control Panel and insert it in the Access Key field', 'cleantalk-spam-protect'),
                'link_type'     => 'link',
                'link_domain'   => 'cleantalk.org',
                'link_path'     => 'my/?cp_mode=antispam',
                'link_text'     => __('CleanTalk Control Panel', 'cleantalk-spam-protect'),
            )));
        }

        return ApiKeyAutoResult::success($api_key, $response['user_token'] ?? null);
    }
}
