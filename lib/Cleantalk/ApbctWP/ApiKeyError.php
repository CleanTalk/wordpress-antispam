<?php

namespace Cleantalk\ApbctWP;

/**
 * Normalizes get_api_key errors and formats them for the wizard, notices, and WP-CLI.
 */
class ApiKeyError
{
    /**
     * @var string Human-readable error message.
     */
    public $error_message;

    /**
     * @var int|string|null API error code.
     */
    public $error_no;

    /**
     * @var string|null Link type supplied by the API.
     */
    public $link_type;

    /**
     * @var string|null Link domain supplied by the API.
     */
    public $link_domain;

    /**
     * @var string|null Link path supplied by the API.
     */
    public $link_path;

    /**
     * @var string|null Link caption supplied by the API.
     */
    public $link_text;

    /**
     * Normalize an API error and its optional link details.
     *
     * @param array $response API response or normalized error data.
     */
    public function __construct(array $response)
    {
        $code = $response['error_no'] ?? null;
        $code = is_int($code) || is_string($code) ? $code : null;
        $message = $response['error_message'] ?? $response['error'] ?? null;
        // Keep the regional restriction message when the API returns 403 without usable text.
        if ( ! is_string($message) || trim($message, " \f\n\r\t\v\x00") === '' ) {
            $message = (string)$code === '403'
                ? 'Our service is not available in your region.'
                : 'Unknown error. Please contact support.';
        }

        $this->error_message = $message;
        $this->error_no = $code;
        foreach (array('link_type', 'link_domain', 'link_path', 'link_text') as $field) {
            $this->$field = isset($response[$field]) && is_string($response[$field])
                ? $response[$field]
                : null;
        }
    }

    /**
     * Unwrap successful data or retain the legacy error marker and structured link fields.
     *
     * @param array $response Decoded get_api_key response.
     * @return array Successful data or an array containing an error.
     */
    public static function normalizeResponse(array $response)
    {
        $code = $response['error_no'] ?? null;
        $code = is_int($code) || is_string($code) ? $code : null;
        $data = $response['data'] ?? null;
        if (
            (! empty($code) && (string)$code !== '12') ||
            ! empty($response['error']) ||
            (! isset($data['auth_key']) && array_key_exists('error_message', $response))
        ) {
            $details = (new self($response));
            $error = isset($response['error']) && is_string($response['error']) && $response['error'] !== ''
                ? $response['error']
                : "SERVER_ERROR NO: {$code} MSG: {$details->error_message}";

            return array(
                'error'         => $error,
                'error_message' => $details->error_message,
                'error_no'      => $details->error_no,
                'link_type'     => $details->link_type,
                'link_domain'   => $details->link_domain,
                'link_path'     => $details->link_path,
                'link_text'     => $details->link_text,
            );
        }

        return is_array($data) ? $data : array('error' => 'NO_DATA');
    }

    /**
     * Keep the caption available as plain text even when the URL is missing or rejected.
     *
     * @return array{url: string|null, text: string|null}
     */
    public function getFrontendDetails()
    {
        return array(
            'url'  => $this->getLinkUrl(),
            'text' => is_string($this->link_text) ? $this->link_text : null,
        );
    }

    /**
     * @return string|null
     */
    public function getLinkUrl()
    {
        if (
            $this->link_type === null ||
            $this->link_domain === null ||
            $this->link_path === null ||
            $this->link_text === null ||
            trim($this->link_text, " \f\n\r\t\v\x00") === ''
        ) {
            return null;
        }

        $domain = preg_replace('~^https?://([^/]+)/?$~iD', '$1', $this->link_domain);

        return self::buildLinkUrl($domain, $this->link_path);
    }

    /**
     * Validate destinations from API link fields and saved notices against the same rules.
     *
     * @param string $domain Hostname without a scheme.
     * @param string $path Relative path with optional query string.
     * @return string|null HTTPS URL on cleantalk.org or a subdomain, or null if rejected.
     */
    public static function buildLinkUrl($domain, $path)
    {
        if (
            strlen($domain) > 253 ||
            ! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*cleantalk\.org$/iD', $domain) ||
            substr($path, 0, 2) === '//' ||
            preg_match('/[\x00-\x20\x7f\\\\<>"`]/', $path) ||
            preg_match('/^\/?[a-z][a-z0-9+.-]*:/i', $path)
        ) {
            return null;
        }

        return 'https://' . strtolower($domain) . '/' . ltrim($path, '/');
    }

    /**
     * Format the error without HTML for terminal output and storage.
     * Put the validated URL on the final line so notices can link it separately.
     *
     * @return string Plain-text error with ASCII control characters stripped except tabs and line feeds.
     */
    public function getText()
    {
        $text = $this->error_message;
        if ( $this->link_text !== null && trim($this->link_text, " \f\n\r\t\v\x00") !== '' ) {
            $text .= "\n" . $this->link_text;
            $url = $this->getLinkUrl();
            if ( $url !== null ) {
                $text .= "\n" . $url;
            }
        }

        return preg_replace('/[\x00-\x08\x0b-\x1f\x7f]/', '', $text);
    }
}
