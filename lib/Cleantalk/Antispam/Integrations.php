<?php

namespace Cleantalk\Antispam;

use Cleantalk\Antispam\IntegrationMetrics\IMetricDTO;
use Cleantalk\Antispam\Integrations\IntegrationBase;
use Cleantalk\ApbctWP\Variables\Server;
use Cleantalk\Antispam\IntegrationMetrics\IMetricService;

class Integrations
{
    private $integrations;

    /**
     * Names of the integrations whose hooks are registered on the current request.
     *
     * @var string[]
     */
    private static $registered = array();

    /**
     * Integrations constructor.
     *
     * @param array $integrations
     * @param array $apbct_settings
     */
    public function __construct($integrations, $apbct_settings)
    {
        $this->integrations = $integrations;
        self::$registered = array();

        foreach ($this->integrations as $integration_name => $integration_info) {
            // If ajax and hook data are not specified in the integration, then we handle this case.
            if (!isset($integration_info['ajax'])) {
                $integration_info['ajax'] = false;
            }
            if (!isset($integration_info['hook'])) {
                $integration_info['hook'] = null;
            }

            if ( ! self::isEnabled($integration_info, $apbct_settings) ) {
                continue;
            }

            self::$registered[] = $integration_name;

            // Bind integration name explicitly: several integrations can share the same hook
            // (init, wp_loaded, ...), and getCurrentIntegrationTriggered() would always
            // resolve to the first one in the list.
            $callback = function ($argument = null) use ($integration_name) {
                return $this->checkSpam($argument, $integration_name);
            };

            $priority = isset($integration_info['priority']) ? (int)$integration_info['priority'] : 10;

            if ( $integration_info['ajax'] ) {
                if ( is_array($integration_info['hook']) ) {
                    foreach ( $integration_info['hook'] as $hook ) {
                        add_action('wp_ajax_' . $hook, $callback, 1);
                        add_action('wp_ajax_nopriv_' . $hook, $callback, 1);
                    }
                } else {
                    add_action('wp_ajax_' . $integration_info['hook'], $callback, 1);
                    add_action('wp_ajax_nopriv_' . $integration_info['hook'], $callback, 1);
                }
            }

            if ( !$integration_info['ajax'] || !empty($integration_info['ajax_and_post']) ) {
                if ( is_array($integration_info['hook']) ) {
                    foreach ( $integration_info['hook'] as $hook ) {
                        add_action($hook, $callback, $priority);
                    }
                } else {
                    add_action($integration_info['hook'], $callback, $priority);
                }
            }
        }
    }

    /**
     * @param $argument
     * @param string $set_current_integration
     * @return true|mixed
     * @psalm-suppress UnusedVariable
     */
    public function checkSpam($argument, $set_current_integration = '')
    {
        global $cleantalk_executed;

        $return_arg = null;

        // Getting current integration name
        $current_integration = !empty($set_current_integration)
            ? $set_current_integration
            : $this->getCurrentIntegrationTriggered(current_filter());
        if ( $current_integration ) {
            // Instantiate the integration object
            $class = '\\Cleantalk\\Antispam\\Integrations\\' . $current_integration;
            if ( class_exists($class) ) {
                $integration = new $class();
                if ( ! ($integration instanceof IntegrationBase) ) {
                    // @ToDo have to handle an error
                    do_action(
                        'apbct_skipped_request',
                        __FILE__ . ' -> ' . __FUNCTION__ . '():' . __LINE__,
                        array('Integration is not instanse of IntegrationBase class.')
                    );

                    return true;
                }

                $imetric_dto = IMetricService::getDTO($integration);
                if ($imetric_dto) {
                    $integration->setIMetricDTO($imetric_dto);
                }

                /**
                 * Run prepare actions.
                 */
                $prepare_actions_result = $integration->doPrepareActions($argument);

                if ( !is_bool($prepare_actions_result) ) {
                    //if integration returns not a bool value on this state - exit and return modified argument
                    return $prepare_actions_result;
                }

                if ( $prepare_actions_result === false ) {
                    //if integration returns false on this state - exit and return income argument
                    return $argument;
                }

                /**
                 * Data collection
                 */
                // If integration provided it's own method - run this
                IMetricService::seek($integration, 'collectBaseCallData');
                $integration_base_call_data = $integration->collectBaseCallData();
                IMetricService::lease($integration, 'collectBaseCallData');

                // old way legacy
                IMetricService::seek($integration, 'getDataForChecking');
                $data = $integration->getDataForChecking($argument);
                IMetricService::lease($integration, 'getDataForChecking');

                if ( ! is_null($data) ) {
                    /**
                     * Run actions before base call
                     */
                    $integration->doActionsBeforeBaseCall($argument);

                    /**
                     * Select base call data source
                     */
                    if (!empty($integration_base_call_data)) {
                        // if integration has very own way to get complete base_call_data
                        $base_call_data = $integration_base_call_data;
                    } else {
                        $sender_info = [];
                        if ( ! empty($data['sender_url']) ) {
                            $sender_info['sender_url'] = $data['sender_url'];
                        }
                        if ( ! empty($data['emails_array']) ) {
                            $sender_info['sender_emails_array'] = $data['emails_array'];
                        }
                        $integration_fvd = $integration->getVisibleFieldsData();
                        if ( ! empty($integration_fvd['visible_fields']) ) {
                            $sender_info['apbct_visible_fields'] = $integration_fvd['visible_fields'];
                        }
                        if ( $integration->getIMetricDTO() ) {
                            $sender_info[IMetricDTO::$SENDER_INFO_KEY] = IMetricService::finalizeDTO($integration);
                        }
                        // common case
                        $base_call_data = array(
                            'message'         => ! empty($data['message']) ? json_encode($data['message']) : '',
                            'sender_email'    => ! empty($data['email']) ? $data['email'] : '',
                            'sender_nickname' => ! empty($data['nickname']) ? $data['nickname'] : '',
                            'sender_info'     => $sender_info,
                            'event_token' => ! empty($data['event_token']) ? $data['event_token'] : '',
                            'post_info'       => array(
                                'comment_type' => 'contact_form_wordpress_' . strtolower($current_integration),
                                'post_url'     => Server::get('HTTP_REFERER'),
                                // Page URL must be an previous page
                            ),
                        );
                    }

                    // Set registration flag - will be used to select method
                    $reg_flag = (
                        !empty($base_call_data['register']) ||
                        (
                            isset($data['register']) &&
                            $data['register'] === true
                        )
                    );

                    /**
                     * Run base call
                     */
                    $base_call_result = apbct_base_call($base_call_data, $reg_flag);

                    // Provide $base_call_result to integration
                    $integration->base_call_result = $base_call_result;


                    $ct_result = isset($base_call_result['ct_result']) ? $base_call_result['ct_result'] : '';
                    $cleantalk_executed = true;

                    /**
                     * Run actions before allow/deny logic run
                     */
                    $integration->doActionsBeforeAllowDeny($argument);

                    /**
                     * Actions on deny.
                     */
                    if (
                        is_object($ct_result) && $ct_result->allow == 0
                    ) {
                        // Do blocking if it is a spam
                        $return_arg =  $integration->doBlock($ct_result->comment);
                    }

                    /**
                     * Actions on allow.
                     */
                    if ( is_object($ct_result) && $ct_result->allow != 0 && method_exists($integration, 'allow') ) {
                        $return_arg = $integration->allow();
                    }
                } else {
                    // @ToDo have to handle an error
                }

                /**
                 * Return arg if provided.
                 */
                $return_arg = isset($return_arg) ? $return_arg : $argument;

                /**
                 * If integration has rest API and it is called from REST API - return null
                 * to prevent further actions.
                 */
                if (
                    !empty($this->integrations[$current_integration]['rest']) &&
                    $return_arg === $argument
                ) {
                    return null;
                }

                /**
                 *  Final actions
                 */
                return $integration->doFinalActions($return_arg);
            }
        }
        return true;
    }

    /**
     * Every apbct setting required by the integration is enabled.
     *
     * @param array $integration_info
     * @param array $apbct_settings
     * @return bool
     */
    private static function isEnabled($integration_info, $apbct_settings)
    {
        $integration_settings = ! empty($integration_info['setting']) ? $integration_info['setting'] : array();
        if ( is_scalar($integration_settings) ) {
            $integration_settings = array($integration_settings);
        }
        foreach ( $integration_settings as $setting ) {
            if ( empty($apbct_settings[$setting]) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Ask every integration registered on this request whether it checks the request itself,
     * so the General Contact Form check has to skip it.
     *
     * @return string|false Reason to skip, false if no integration claims the request
     */
    public static function getGeneralContactFormsSkipReason()
    {
        foreach ( self::$registered as $integration_name ) {
            $class = '\\Cleantalk\\Antispam\\Integrations\\' . $integration_name;
            if ( ! class_exists($class) || ! is_subclass_of($class, IntegrationBase::class) ) {
                continue;
            }

            if ( $class::skipsGeneralContactForms() === true ) {
                return $integration_name . ' - has the direct integration';
            }
        }

        return false;
    }

    private function getCurrentIntegrationTriggered($hook)
    {
        if ( $hook !== false ) {
            foreach ( $this->integrations as $integration_name => $integration_info ) {
                if ( is_array($integration_info['hook']) ) {
                    foreach ( $integration_info['hook'] as $integration_hook ) {
                        if ( strpos($hook, $integration_hook) !== false ) {
                            return $integration_name;
                        }
                    }
                } else {
                    if ( strpos($hook, $integration_info['hook']) !== false ) {
                        return $integration_name;
                    }
                }
            }
        }

        return false;
    }
}
