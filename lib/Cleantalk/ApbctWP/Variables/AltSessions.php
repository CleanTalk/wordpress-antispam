<?php

namespace Cleantalk\ApbctWP\Variables;

use Cleantalk\ApbctWP\Helper;
use Cleantalk\Common\TT;

class AltSessions
{
    /**
     * @var string[]
     */
    private static $allowed_alt_cookies = [
        'apbct_email_encoder_passed' => 'hash',
        'apbct_bot_detector_exist' => 'bool',
        'ct_ps_timestamp' => 'int',
        'ct_fkp_timestamp' => 'int',
        'ct_timezone' => 'int',
        'ct_screen_info' => 'json',
        'apbct_headless' => 'bool',
        'apbct_visible_fields' => 'json',
        'apbct_pixel_url' => 'url',
        'ct_checked_emails' => 'json',
        'ct_checked_emails_exist' => 'json',
        'ct_checkjs' => 'string',
        'ct_bot_detector_event_token' => 'hash',
        'ct_has_input_focused' => 'bool',
        'ct_has_key_up' => 'bool',
        'ct_has_scrolled' => 'bool',
        'ct_mouse_moved' => 'bool',
        'apbct_antibot' => 'hash',
        'apbct_anticrawler_passed' => 'int',
        'apbct_antiflood_passed' => 'hash',
        'ct_sfw_pass_key' => 'string',
        'ct_sfw_passed' => 'int',
        'ct_gathering_loaded' => 'bool',
        'apbct_search_form__honeypot_value' => 'string',
    ];

    /**
     * In-request cache of session values to avoid duplicate SELECT queries.
     *
     * @var array|null
     */
    private static $values_cache = null;

    /**
     * Session id the cache belongs to.
     *
     * @var string|null
     */
    private static $values_cache_id = null;

    public static function getID()
    {
        // Accept-Language is omitted: XHR and document POST often send different headers.
        $id = Helper::ipGet('real', false) . Server::getString('HTTP_USER_AGENT');

        return substr(hash('sha256', $id), -16);
    }

    /**
     * @param $name
     * @param $value
     *
     * @return bool
     */
    public static function set($name, $value)
    {
        if ( is_int($value) ) {
            $value = (string)$value;
        }

        // Bad incoming data
        if ( ! $name || (empty($value) && $value !== false && $value !== "0") ) {
            return false;
        }

        //fix if value is strictly false
        $value = $value === false ? 0 : $value;

        if ( is_array($value) ) {
            $value = json_encode($value);
            $value = $value === false ? null : $value;
        }

        $session_value = self::getValues();

        $session_value[$name] = $value;

        return self::setValues($session_value);
    }

    private static function setValues($cookies_array)
    {
        global $wpdb;

        $session_id = self::getID();
        $encoded_value = self::encodeValues($cookies_array);
        if ( $encoded_value === false ) {
            return false;
        }

        $data = array(
            'id' => $session_id,
            'value' => $encoded_value,
        );

        $result = $wpdb->query($wpdb->prepare(
            "INSERT INTO " . APBCT_TBL_SESSIONS . " (id, value, last_update)
            VALUES (%s, %s, %s) 
            ON DUPLICATE KEY UPDATE 
                value = VALUES(value),
                last_update = %s",
            $data['id'],
            $data['value'],
            date('Y-m-d H:i:s'),
            date('Y-m-d H:i:s')
        ));

        if ( $result !== false ) {
            self::$values_cache = is_array($cookies_array) ? $cookies_array : array();
            self::$values_cache_id = $session_id;
        }

        return $result;
    }

    private static function getValues()
    {
        global $wpdb;

        $session_id = self::getID();

        if ( self::$values_cache !== null && self::$values_cache_id === $session_id ) {
            return self::$values_cache;
        }

        $session_value = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT value FROM ' . APBCT_TBL_SESSIONS . ' WHERE id = %s',
                $session_id
            )
        );

        $session_value = self::decodeValues($session_value);

        self::$values_cache = $session_value;
        self::$values_cache_id = $session_id;

        return $session_value;
    }

    /**
     * Unicode is escaped on purpose: the stored string stays ASCII-only,
     * so it survives any column charset (latin1, utf8mb3) without changes.
     *
     * @param array $values
     *
     * @return string|false
     */
    private static function encodeValues($values)
    {
        return wp_json_encode(is_array($values) ? $values : array(), JSON_UNESCAPED_SLASHES);
    }

    /**
     * Reads both the JSON format and the legacy PHP-serialized format (stored by versions before the JSON switch).
     *
     * @param mixed $raw_value
     *
     * @return array
     */
    private static function decodeValues($raw_value)
    {
        if ( ! is_string($raw_value) || $raw_value === '' ) {
            return array();
        }

        if ( $raw_value[0] === '{' || $raw_value[0] === '[' ) {
            $values = json_decode($raw_value, true);
        } else {
            try {
                $values = @unserialize($raw_value, array('allowed_classes' => false));
            } catch (\Throwable $e) {
                $values = array();
            }
        }

        if ( ! is_array($values) ) {
            return array();
        }

        // Session values are always scalars, drop anything else (e.g. __PHP_Incomplete_Class)
        return array_filter($values, static function ($value) {
            return is_scalar($value) || $value === null;
        });
    }

    /**
     * Sets session values from a remote request (ajax request).
     *
     * This method processes incoming POST data,
     * validates the cookies against allowed types, and updates the session values.
     * It also handles JSON decoding errors and ensures proper data sanitization.
     *
     * @return void
     * @psalm-suppress PossiblyUnusedMethod
     */
    public static function setFromAJAX()
    {
        $nonce = TT::toString(Post::getString('_ajax_nonce'));
        $action = 'ct_secret_stuff';
        $cookies_to_set = Post::getString('cookies');

        wp_send_json(self::saveRemoteCookies($nonce, $action, $cookies_to_set));
    }

    /**
     * @param string $nonce
     * @param string $action
     * @param string $cookies_to_set
     * @return array
     */
    public static function saveRemoteCookies($nonce, $action, $cookies_to_set): array
    {
        try {
            if ( ! $cookies_to_set ) {
                throw new \RuntimeException('AltSessions: No cookies data provided.');
            }

            if ( ! wp_verify_nonce($nonce, $action) ) {
                throw new \RuntimeException(
                    'AltSessions: Nonce verification failed. Please reload the page and try again.'
                );
            }

            //clear from double slashes
            $cookies_to_set = str_replace('\\', '', $cookies_to_set);
            $cookies_array = Helper::jsonDecode($cookies_to_set, true);

            // if cookies_array is array of arrays, then convert it to object
            if (is_array($cookies_array) &&
                isset($cookies_array[0]) &&
                is_array($cookies_array[0])
            ) {
                $prepared_cookies_array = array();
                foreach ($cookies_array as $cookie) {
                    if (is_array($cookie) && isset($cookie[0]) && isset($cookie[1])) {
                        $prepared_cookies_array[$cookie[0]] = $cookie[1];
                    }
                }
                $cookies_array = $prepared_cookies_array;
            }

            if ( ! is_array($cookies_array) ) {
                throw new \UnexpectedValueException(
                    'AltSessions: Internal JSON error: $cookies_array is not an array.'
                );
            }

            // Incoming data validation against allowed alt cookies
            foreach ($cookies_array as $name => $value) {
                if ( ! array_key_exists($name, self::$allowed_alt_cookies) ) {
                    unset($cookies_array[$name]);
                    continue;
                }

                // Validate value type
                switch (self::$allowed_alt_cookies[$name]) {
                    case 'int':
                        $cookies_array[$name] = (int)$value;
                        break;
                    case 'bool':
                        $cookies_array[$name] = (bool)$value;
                        break;
                    case 'string':
                        if (is_array($value) || is_object($value)) {
                            unset($cookies_array[$name]);
                            break;
                        }
                        $cookies_array[$name] = (string)$value;
                        break;
                    case 'json':
                        if ( ! is_string($value) ) {
                            unset($cookies_array[$name]);
                            break;
                        }
                        try {
                            $decoded_value = Helper::jsonDecode($value);
                            if ( $decoded_value === null ) {
                                unset($cookies_array[$name]);
                            }
                        } catch ( \UnexpectedValueException $e ) {
                            unset($cookies_array[$name]);
                        }
                        break;
                    case 'url':
                        if ( ! filter_var($value, FILTER_VALIDATE_URL) ) {
                            unset($cookies_array[$name]);
                        }
                        break;
                    case 'hash':
                        if ( ! preg_match('/^[a-f0-9]{32,128}$/', $value) ) {
                            unset($cookies_array[$name]);
                        }
                        break;
                    default:
                        // If the type is not recognized, remove the cookie
                        unset($cookies_array[$name]);
                }
            }

            if ( array_key_exists('apbct_force_alt_cookies', $cookies_array) ) {
                Cookie::$force_alt_cookies_global = true;
            }

            $old_value = self::getValues();

            $cookies_array = array_merge($old_value, $cookies_array);

            self::setValues($cookies_array);
            $response = array('success' => true);
        } catch ( \RuntimeException $e ) {
            $response = array('success' => false, 'error' => $e->getMessage());
        }

        return $response;
    }

    public static function get($name)
    {
        if ( ! $name) {
            return false;
        }

        $session_value = self::getValues();

        return isset($session_value[$name]) ? $session_value[$name] : '';
    }

    public static function cleanFromOld()
    {
        global $wpdb;

        $results = [];

        // Get all cleantalk_sessions tables across all sites
        $tables = $wpdb->get_col(
            "SHOW TABLES LIKE '{$wpdb->base_prefix}%cleantalk_sessions'"
        );

        foreach ($tables as $table) {
            $results[$table] = $wpdb->query(
                'DELETE FROM `' . $table . '`
                WHERE last_update < NOW() - INTERVAL ' . APBCT_SEESION__LIVE_TIME . ' SECOND
                OR last_update IS NULL
                LIMIT 100000;'
            );
        }

        return $results;
    }

    public static function checkHasUndeletedOldSessions()
    {
        global $wpdb;

        $tables = $wpdb->get_col(
            "SHOW TABLES LIKE '{$wpdb->base_prefix}%cleantalk_sessions'"
        );

        foreach ($tables as $table) {
            $query = $wpdb->prepare(
                'SELECT COUNT(id) FROM `' . $table . '` WHERE last_update < NOW() - INTERVAL %d SECOND;',
                APBCT_SEESION__LIVE_TIME
            );

            if ((int)$wpdb->get_var($query) > 0) {
                return true;
            }
        }

        return false;
    }

    public static function wipe()
    {
        global $wpdb;

        self::$values_cache = null;
        self::$values_cache_id = null;

        return $wpdb->query(
            'TRUNCATE TABLE ' . APBCT_TBL_SESSIONS . ';'
        );
    }

    /**
     * Register hooks for AJAX service.
     *
     * @param $ajax_service
     *
     * @return void
     */
    public static function registerHooks($ajax_service)
    {
        // AJAX handler for saving alt cookies
        $ajax_service->addPublicAction(
            'apbct_alt_session__save__AJAX',
            [self::class, 'setFromAJAX']
        );
    }
}
