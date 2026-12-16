<?php

use Cleantalk\ApbctWP\ApbctEnqueue;
use Cleantalk\ApbctWP\BotDetectorService;
use Cleantalk\ApbctWP\Constant;
use Cleantalk\ApbctWP\Escape;
use Cleantalk\ApbctWP\Localize\LocalizeHandler;
use Cleantalk\ApbctWP\Sanitize;
use Cleantalk\ApbctWP\Variables\Cookie;
use Cleantalk\ApbctWP\Variables\Get;
use Cleantalk\ApbctWP\Variables\Post;
use Cleantalk\ApbctWP\Variables\Server;
use Cleantalk\ApbctWP\LinkConstructor;
use Cleantalk\ApbctWP\ApbctJsBundleResolver;

// Prevent direct call
if ( ! defined('ABSPATH') ) {
    die('Not allowed!');
}

/**
 * Init functions
 *
 * @throws Exception
 * @psalm-suppress UnusedVariable
 * @psalm-suppress RedundantCondition
 */
function apbct_init()
{
    global $ct_jp_comments, $apbct;

    // Pixel
    if (
        $apbct->settings['data__pixel'] &&
        empty($apbct->pixel_url) &&
        !(
            apbct__is_bot_detector_enabled() &&
            $apbct->settings['data__pixel'] === '3'
        )
    ) {
        $apbct->pixel_url = apbct_get_pixel_url(true);
    }
    // Localize data
    if ( ! apbct_exclusions_check__url() ) {
        if (Constant::is(Constant::APBCT_SERVICE__PLACE_PUBLIC_JS_SCRIPTS_IN_FOOTER, true)) {
            add_action('wp_footer', array(LocalizeHandler::class, 'handle'), 1);
            add_action('login_footer', array(LocalizeHandler::class, 'handle'), 1);
        } else {
            add_action('wp_head', array(LocalizeHandler::class, 'handle'), 1);
            add_action('login_head', array(LocalizeHandler::class, 'handle'), 1);
        }

        // The exclusion of scripts from wp-rocket handler
        add_filter('rocket_delay_js_exclusions', 'apbct_rocket_delay_js_exclusions');

        // The exclusion of scripts from Perfmatters delay handler (for "delay all" mode)
        add_filter('perfmatters_delay_js_exclusions', 'apbct_perfmatters_delay_js_exclusions');
        // Remove from Perfmatters delayed scripts list (for "individual delay" mode)
        add_filter('perfmatters_delayed_scripts', 'apbct_perfmatters_remove_from_delayed_scripts');
    }

    //fix for EPM registration form
    if ( Post::get('reg_email') && shortcode_exists('epm_registration_form') ) {
        unset($_POST['ct_checkjs_register_form']);
    }

    if ( Post::get('_wpnonce-et-pb-contact-form-submitted') !== '' ) {
        add_shortcode('et_pb_contact_form', 'ct_contact_form_validate');
    }

    if ( $apbct->settings['forms__check_external'] ) {
        // Fixing form and directs it this site
        if (
            $apbct->settings['forms__check_external__capture_buffer'] &&
            ! is_admin() &&
            ! apbct_is_ajax() &&
            ! apbct_is_post() &&
            apbct_is_user_enable() &&
            ! (defined('DOING_CRON') && DOING_CRON) &&
            ! (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)
        ) {
            if (
                defined('CLEANTALK_CAPTURE_BUFFER_SPECIFIC_URL') &&
                is_string(CLEANTALK_CAPTURE_BUFFER_SPECIFIC_URL)
            ) {
                $catch_buffer = false;
                $urls         = explode(',', CLEANTALK_CAPTURE_BUFFER_SPECIFIC_URL);
                foreach ( $urls as $url ) {
                    if ( apbct_is_in_uri($url) ) {
                        $catch_buffer = true;
                    }
                }
            } else {
                $catch_buffer = true;
            }

            if ( $catch_buffer ) {
                add_action('wp', 'apbct_buffer__start');
                add_action('shutdown', 'apbct_buffer__end', 0);
                add_action('shutdown', 'apbct_buffer__output', 2);
            }
        }
    }

    if (
        Post::get('quform_ajax') &&
        Post::get('quform_csrf_token') &&
        Post::get('quform_form_id')
    ) {
        require_once(CLEANTALK_PLUGIN_DIR . 'inc/cleantalk-ajax.php');
        ct_ajax_hook();
    }

    /**hooks for cm answers pro */
    if ( defined('CMA_PLUGIN_FILE') ) {
        add_action('wp', 'ct_ajax_hook', 1);
    }

    /** VFB_Pro integration */
    if (
        ! empty($_POST) &&
        $apbct->settings['forms__contact_forms_test'] == 1 &&
        empty(Post::get('ct_checkjs_cf7')) &&
        apbct_is_plugin_active('vfb-pro/vfb-pro.php') &&
        ! empty(Post::get('_vfb-form-id'))
    ) {
        ct_contact_form_validate();
    }

    /** Optima Express integration */
    if (
        ! empty($_POST) &&
        $apbct->settings['forms__contact_forms_test'] == 1 &&
        empty(Post::get('ct_checkjs_cf7')) &&
        apbct_is_plugin_active('optima-express/iHomefinder.php') &&
        Post::get('actionType') === 'create' &&
        !empty(Post::get('newEmail'))
    ) {
        ct_contact_form_validate();
    }

    //hook for Anonymous Post
    if ( $apbct->settings['data__general_postdata_test'] == 1 ) {
        add_action('init', 'ct_contact_form_validate_postdata', 1000);
    }

    if ( $apbct->settings['forms__general_contact_forms_test'] == 1 && ! apbct_is_direct_trackback() ) {
        add_action('CMA_custom_post_type_nav', 'ct_contact_form_validate_postdata', 1);
        add_action('init', 'ct_contact_form_validate', 999);
        if (
            Post::get('reg_redirect_link') !== '' &&
            Post::get('tmpl_registration_nonce_field') !== ''
        ) {
            unset($_POST['ct_checkjs_register_form']);
            add_action('init', 'ct_contact_form_validate', 999);
        }
    }

    if ( $apbct->settings['data__general_postdata_test'] == 1 ) {
        add_action('CMA_custom_post_type_nav', 'ct_contact_form_validate_postdata', 1);
    }

    // Fast Secure contact form
    if ( defined('FSCF_VERSION') ) {
        add_filter('si_contact_display_after_fields', 'ct_si_contact_display_after_fields');
        add_filter('si_contact_form_validate', 'ct_si_contact_form_validate');
    }

    // WooCommerce whishlist
    if ( class_exists('WC_Wishlists_Wishlist') ) {
        add_filter('wc_wishlists_create_list_args', 'ct_woocommerce_wishlist_check', 1, 1);
    }

    // JetPack Contact form
    if ( defined('JETPACK__VERSION') ) {
        // Checking Jetpack contact form
        add_filter('contact_form_is_spam', 'ct_contact_form_is_spam');
        add_filter('jetpack_contact_form_is_spam', 'ct_contact_form_is_spam_jetpack', 50, 2);
        add_filter('grunion_contact_form_field_html', 'ct_grunion_contact_form_field_html', 10, 2);

        // Checking Jetpack comments form
        $jetpack_active_modules = get_option('jetpack_active_modules');
        if (
            class_exists('Jetpack', false) &&
            $jetpack_active_modules &&
            in_array('comments', $jetpack_active_modules)
        ) {
            $ct_jp_comments = true;
        }
    }

    // WP Maintenance Mode (wpms)
    add_action('wpmm_head', 'apbct_form__wpmm__addField', 1);

    // Contact Form7
    if ( defined('WPCF7_VERSION') ) {
        add_filter('wpcf7_posted_data', function ($posted_data) {
            if ( isset($posted_data['apbct_visible_fields']) ) {
                unset($posted_data['apbct_visible_fields']);
            }
            if ( isset($posted_data['apbct__email_id__wp_contact_form_7']) ) {
                unset($posted_data['apbct__email_id__wp_contact_form_7']);
            }
            return $posted_data;
        });
        add_filter('wpcf7_form_elements', 'apbct_form__contactForm7__addField');
        add_filter('wpcf7_validate', 'apbct_form__contactForm7__tesSpam__before_validate', 999, 2);
        $hook    = WPCF7_VERSION >= '3.0.0' ? 'wpcf7_spam' : 'wpcf7_acceptance';
        $num_arg = WPCF7_VERSION >= '5.3.0' ? 2 : 1;
        add_filter($hook, 'apbct_form__contactForm7__testSpam', 9999, $num_arg);
        //ignore other wpcf7_skip_spam_check filters to prevent submissions if APBCT check performs
        add_filter('wpcf7_skip_spam_check', function () {
            return false;
        }, 999, 2);
        add_action('wpcf7_before_send_mail', 'apbct_form__contactForm7__testSpam', 999);
    }

    if ( defined('PROFILEPRESS_SYSTEM_FILE_PATH') ) {
        add_filter('pp_registration_validation', 'ct_registration_errors_ppress', 11, 2);
    }

    // bbPress
    if ( class_exists('bbPress') ) {
        add_filter('bbp_new_topic_pre_title', 'ct_bbp_get_topic', 1);
        add_filter('bbp_new_topic_pre_content', 'ct_bbp_new_pre_content', 1);
        add_filter('bbp_new_reply_pre_content', 'ct_bbp_new_pre_content', 1);
        add_action('bbp_theme_before_topic_form_content', 'ct_comment_form');
        add_action('bbp_theme_before_reply_form_content', 'ct_comment_form');
        add_action('bbp_edit_reply_pre_content', 'ct_bbp_edit_pre_content', 1, 2);
    }

    //Custom Contact Forms
    if ( defined('CCF_VERSION') ) {
        add_filter('ccf_field_validator', 'ct_ccf', 1, 4);
    }

    add_action('comment_form', 'ct_comment_form');

    // intercept WordPress Landing Pages POST
    if ( defined('LANDINGPAGES_CURRENT_VERSION') && ! empty($_POST) ) {
        if ( Post::get('action') === 'inbound_store_lead' ) { // AJAX action(s)
            ct_check_wplp();
        } elseif ( Post::get('inbound_submitted') === '1' ) {
            // Final submit
            ct_check_wplp();
        }
    }

    // S2member. intercept POST
    if ( defined('WS_PLUGIN__S2MEMBER_PRO_VERSION') ) {
        $post_keys = array_keys($_POST);
        foreach ( $post_keys as $post_key ) {
            // Detect POST keys like /s2member_pro.*registration/
            if ( strpos((string)$post_key, 's2member') !== false && strpos((string)$post_key, 'registration') !== false ) {
                ct_s2member_registration_test($post_key);
                break;
            }
        }
    }

    // New user approve hack
    // https://wordpress.org/plugins/new-user-approve/
    if ( ct_plugin_active('new-user-approve/new-user-approve.php') ) {
        add_action('register_post', 'ct_register_post', 1, 3);
    }

    // Wilcity theme registration validation fix
    add_filter(
        'wilcity/filter/wiloke-listing-tools/validate-before-insert-account',
        'apbct_wilcity_reg_validation',
        10,
        2
    );

    // Gravity forms
    if ( defined('GF_MIN_WP_VERSION') ) {
        add_filter('gform_get_form_filter', 'apbct_form__gravityForms__addField', 10, 2);
        add_filter('gform_entry_is_spam', 'apbct_form__gravityForms__testSpam', 999, 3);
        add_filter('gform_confirmation', 'apbct_form__gravityForms__showResponse', 999, 4);
    }

    //Pirate forms
    if (
        defined('PIRATE_FORMS_VERSION') &&
        Post::get('pirate-forms-contact-name') &&
        Post::get('pirate-forms-contact-email')
    ) {
        apbct_form__piratesForm__testSpam();
    }

    // QForms integration
    add_filter('quform_post_validate', 'ct_quform_post_validate', 10, 2);

    // Ultimate Members
    if ( class_exists('UM') ) {
        add_action('um_main_register_fields', 'ct_register_form', 100); // Add hidden fileds
        add_action('um_submit_form_register', 'apbct_registration__UltimateMembers__check', 9, 1); // Check submition
    }

    // Paid Memberships Pro integration
    add_filter('pmpro_required_user_fields', function ($pmpro_required_user_fields) {
        if (
            ! empty($pmpro_required_user_fields['username']) &&
            ! empty($pmpro_required_user_fields['bemail']) &&
            ! empty($pmpro_required_user_fields['bconfirmemail']) &&
            $pmpro_required_user_fields['bemail'] == $pmpro_required_user_fields['bconfirmemail']
        ) {
            $check = ct_test_registration(
                $pmpro_required_user_fields['username'],
                $pmpro_required_user_fields['bemail']
            );
            if ( isset($check['allow']) && $check['allow'] == 0 && function_exists('pmpro_setMessage') ) {
                pmpro_setMessage($check['comment'], 'pmpro_error');
            }
        }

        return $pmpro_required_user_fields;
    });

    // UsersWP plugin integration
    add_filter('uwp_validate_result', 'apbct_form__uwp_validate', 3, 10);

    //
    // Load JS code to website footer
    //
    if ( ! (defined('DOING_AJAX') && DOING_AJAX) ) {
        add_action('wp_head', 'apbct_hook__wp_head__set_cookie__ct_checkjs', 1);
        add_action('wp_footer', 'apbct_hook__wp_footer', 1);
    }

    if ( $apbct->settings['trusted_and_affiliate__footer'] === '1' ) {
        add_action('wp_footer', 'apbct_hook__wp_footer_trusted_text', 999);
    }

    if ( $apbct->settings['data__protect_logged_in'] != 1 && is_user_logged_in() ) {
        add_action('init', 'ct_contact_form_validate', 999);
    }

    if ( apbct_is_user_enable() ) {
        if ( $apbct->settings['forms__general_contact_forms_test'] == 1 && ! Post::get('comment_post_ID') && ! apbct_is_direct_trackback() ) {
            add_action('init', 'ct_contact_form_validate', 999);
        }
        if ( apbct_is_post() &&
             $apbct->settings['data__general_postdata_test'] == 1 &&
             ! is_admin() &&
             ! apbct_is_user_role_in(array('administrator', 'moderator'))
        ) {
            add_action('init', 'ct_contact_form_validate_postdata', 1000);
        }
    }

    /**
     * Integration with custom forms
     */
    if ( ! empty($_POST) && apbct_custom_forms_trappings() ) {
        add_action('init', 'ct_contact_form_validate', 999);
    }

    /**
     * Internal Forms - Sendinblue Integration https://wordpress.org/plugins/mailin/
     */
    if (
        !empty($_POST)
        && Post::equal('sib_form_action', 'subscribe_form_submit')
        && apbct_is_plugin_active('mailin/sendinblue.php')
    ) {
        ct_contact_form_validate();
    }

    // Ultimate affiliate plugin (codecanyon)
    if (Post::getString('uapaction') === 'register') {
        ct_contact_form_validate();
    }

    if ( $apbct->settings['trusted_and_affiliate__shortcode'] === '1' ) {
        add_shortcode('cleantalk_affiliate_link', 'apbct_trusted_text_shortcode_handler');
    }
}

/**
 * SiteGround Speed Optimizer: register sgo_bypass_query_params filter.
 */
function apbct_sgo_optimizer__register_bypass_query_params()
{
    if ( ! defined('SG_OPTIMIZER_VERSION') ) {
        return;
    }
    add_filter('sgo_bypass_query_params', 'apbct_sgo_bypass_query_params', 10, 1);
}

/**
 * Adds apbct_no_cache to SG Optimizer bypass list.
 *
 * @param string[] $bypass_query_params
 *
 * @return string[]
 */
function apbct_sgo_bypass_query_params($bypass_query_params)
{
    if ( ! is_array($bypass_query_params) ) {
        $bypass_query_params = array();
    }
    if ( ! in_array('apbct_no_cache', $bypass_query_params, true) ) {
        $bypass_query_params[] = 'apbct_no_cache';
    }

    return $bypass_query_params;
}

/**
 * Nesting level of the buffer opened by apbct_buffer__start().
 *
 * @param int|null $set
 *
 * @return int
 */
function apbct_buffer__own_level($set = null)
{
    static $level = 0;

    if ( $set !== null ) {
        $level = (int)$set;
    }

    return $level;
}

function apbct_buffer__start()
{
    ob_start();
    apbct_buffer__own_level(ob_get_level());
}

function apbct_buffer__end()
{
    if ( ! ob_get_level() ) {
        return;
    }

    global $apbct;

    // Buffers opened after ours (WP late-printed styles hoisting, other plugins) must be flushed,
    // not discarded — otherwise their replacements never reach the output.
    $own_level = apbct_buffer__own_level();
    if ( $own_level > 0 ) {
        while ( ob_get_level() > $own_level ) {
            $previous_level = ob_get_level();
            if ( ! @ob_end_flush() || ob_get_level() >= $previous_level ) {
                break;
            }
        }
    }

    $apbct->buffer = ob_get_contents();
    ob_end_clean();
}

/**
 * Outputs changed buffer
 *
 * @global $apbct
 */
function apbct_buffer__output()
{
    global $apbct;

    if ( empty($apbct->buffer) ) {
        return;
    }

    if ( apbct_is_plugin_active('flow-flow/flow-flow.php') || apbct_is_theme_active('epico') ) {
        $output = apbct_buffer_modify_by_string();
    } else {
        $output = apbct_buffer_modify_by_dom();
    }

    die($output);
}

function apbct_buffer_modify_by_string()
{
    global $apbct, $wp;

    $site_url   = get_option('home');
    $site__host = parse_url($site_url, PHP_URL_HOST);

    preg_match_all('/<form\s*.*>\s*.*<\/form>/', $apbct->buffer, $matches, PREG_SET_ORDER);

    if ( count($matches) > 0 ) {
        foreach ( $matches as $match ) {
            if (!isset($match[0])) {
                continue;
            }
            preg_match('/action="(\S*)"/', $match[0], $group_action);
            if (!isset($group_action[1])) {
                continue;
            }
            $action = $group_action[1];

            $action__host = parse_url($action, PHP_URL_HOST);
            if ( $action__host !== null && $site__host != $action__host ) {
                preg_match('/method="(\S*)"/', $match[0], $group_method);
                if (!isset($group_method[1])) {
                    continue;
                }
                $method = $group_method[1];

                $escaped_action = esc_attr($action);
                $escaped_method = esc_attr($method);
                // Sign the values the browser decodes from hidden attributes, not their HTML representation.
                $signature = \Cleantalk\ApbctWP\ExternalForms\BufferFormSecurity::getSignature(
                    html_entity_decode($escaped_action, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    html_entity_decode($escaped_method, ENT_QUOTES | ENT_HTML5, 'UTF-8')
                );
                $hidden_fields = '<input type="hidden" name="cleantalk_buffer_action" value="' . $escaped_action . '">';
                $hidden_fields .= '<input type="hidden" name="cleantalk_buffer_method" value="' . $escaped_method . '">';
                $hidden_fields .= '<input type="hidden" name="cleantalk_buffer_signature" value="'
                    . esc_attr($signature) . '">';

                $local_action = esc_url(home_url(add_query_arg(array(), $wp->request)));
                $modified_match = preg_replace_callback(
                    '/action="\S*"/',
                    static function () use ($local_action) {
                        return 'action="' . $local_action . '"';
                    },
                    $match[0]
                );
                $modified_match = preg_replace('/method="\S*"/', 'method="POST"', $modified_match);
                $modified_match = str_replace('</form>', $hidden_fields . '</form>', $modified_match);
                $apbct->buffer  = str_replace($match[0], $modified_match, $apbct->buffer);
            }
        }
    }

    return $apbct->buffer;
}

function apbct_buffer_modify_by_dom()
{
    global $apbct, $wp;

    $rewriter = new \Cleantalk\ApbctWP\ExternalForms\HtmlBufferRewriter(
        $apbct->buffer,
        get_option('home'),
        esc_url_raw(home_url(add_query_arg(array(), $wp->request)))
    );
    return $rewriter->rewrite();
}

/**
 * Makes the native JS check cookie available before the search form can be submitted.
 */
function apbct_hook__wp_head__set_cookie__ct_checkjs()
{
    global $apbct;

    if ( $apbct->data['cookies_type'] !== 'native' || $apbct->settings['forms__search_test'] != 1 ) {
        ct_add_hidden_fields('ct_checkjs', false, true, true);
        return null;
    }

    if (
        apbct_is_amp_request() ||
        apbct_exclusions_check__url() ||
        ( $apbct->settings['data__protect_logged_in'] != 1 && is_user_logged_in() )
    ) {
        return null;
    }

    $checkjs_key = ct_get_checkjs_value();
    if ( $checkjs_key === null ) {
        return null;
    }

    $cookie = apbct__get_cookie_prefix() . 'ct_checkjs=' . rawurlencode((string) $checkjs_key) . '; path=/; samesite=lax';
    $encoded_cookie = wp_json_encode($cookie);
    if ( $encoded_cookie === false ) {
        return null;
    }

    $script_attrs = array(
        'id' => 'apbct-init-js-check',
        'data-no-defer' => '1',
        'data-ezscrex' => 'false',
        'data-cfasync' => 'false',
        'data-pagespeed-no-defer' => true,
    );
    if ( class_exists('Cookiebot_WP') ) {
        $script_attrs['data-cookieconsent'] = 'ignore';
    }

    $script = apbct_get_inline_script_tag(
        '/* ' . $script_attrs['id'] . ' */ document.cookie = ' . $encoded_cookie
        . ' + (location.protocol === "https:" ? "; secure" : "");',
        $script_attrs
    );
    $allowed_html = apbct_get_inline_script_kses();
    $allowed_html['script'] = ($allowed_html['script'] ?? array()) + array_fill_keys(array_keys($script_attrs), true);
    echo Escape::escKses($script, $allowed_html);

    return null;
}

/**
 * Adds check_js script to the footer
 * @psalm-suppress UnusedVariable
 */
function apbct_hook__wp_footer()
{
    global $apbct;

    # Return false if page is excluded
    if ( apbct_exclusions_check__url() ) {
        return;
    }

    // Pixel
    if (
        $apbct->settings['data__pixel'] === '1' ||
        (
            $apbct->settings['data__pixel'] === '3' &&
            ! apbct_is_cache_plugins_exists() &&
            ! apbct__is_bot_detector_enabled()
        )
    ) {
        echo '<img alt="Cleantalk Pixel" title="Cleantalk Pixel" id="apbct_pixel" style="display: none;" src="' . Escape::escUrl($apbct->pixel_url) . '">';
    }

    if ( $apbct->settings['data__use_ajax'] ) {
        $timeout = $apbct->settings['misc__async_js'] ? 1000 : 0;

        if ( $apbct->data['ajax_type'] == 'rest' ) {
            $send_way_asset = "if (typeof apbct_public_sendREST === 'function' && typeof apbct_js_keys__set_input_value === 'function') {
                                    apbct_public_sendREST(
                                    'js_keys__get',
                                    { callback: apbct_js_keys__set_input_value })
                                }";
        } else {
            $send_way_asset = "if (typeof apbct_public_sendAJAX === 'function' && typeof apbct_js_keys__set_input_value === 'function') {
                                    apbct_public_sendAJAX(	
                                    { action: 'apbct_js_keys__get' },	
                                    { callback: apbct_js_keys__set_input_value })
                                }";
        }

        $script_attrs = array();
        if ( class_exists('Cookiebot_WP') ) {
            $script_attrs['data-cookieconsent'] = 'ignore';
        }

        $script = apbct_get_inline_script_tag(
            "document.addEventListener('DOMContentLoaded', function () {
                        setTimeout(function(){
                            if( document.querySelectorAll('[name^=ct_checkjs]').length > 0 ) {
                                " . $send_way_asset . "
                            }
                        }," . $timeout . ")
                    })",
            $script_attrs
        );

        echo Escape::escKses(
            $script,
            apbct_get_inline_script_kses()
        );
    }
}

/**
 * Adds hidden filed to define availability of client's JavaScript
 *
 * @param string $field_name
 * @param bool $return_string
 * @param bool $cookie_check
 * @param bool $no_print
 * @param bool $ajax
 *
 * @return array|false|string|string[]|void
 *
 * @psalm-suppress UnusedVariable
 */
function ct_add_hidden_fields(
    $field_name = 'ct_checkjs',
    $return_string = false,
    $cookie_check = false,
    $no_print = false,
    $ajax = true
) {
    global $ct_checkjs_def, $apbct;

    // Return false if page is excluded
    if ( apbct_exclusions_check__url() ) {
        return false;
    }

    // Return false if cookie mode is ON
    if ( $apbct->settings['data__set_cookies'] == 1 ) {
        return false;
    }

    $ct_checkjs_key = ct_get_checkjs_value();
    $field_id_hash  = md5((string)rand(0, 1000));

    // Using only cookies
    if ( $cookie_check ) {
        $html = '';
        // Using AJAX to get key
    } elseif ( $apbct->settings['data__use_ajax'] && $ajax ) {
        // Fix only for wp_footer -> apbct_hook__wp_head__set_cookie__ct_checkjs()
        if ( $no_print ) {
            return;
        }

        $field_id = $field_name . '_' . $field_id_hash;
        $html     = "<input type=\"hidden\" id=\"{$field_id}\" name=\"{$field_name}\" value=\"{$ct_checkjs_def}\" />";
        // Set KEY from backend
    } else {
        // Fix only for wp_footer -> apbct_hook__wp_head__set_cookie__ct_checkjs()
        if ( $no_print ) {
            return;
        }

        $script_attrs = array();
        if ( class_exists('Cookiebot_WP') ) {
            $script_attrs['data-cookieconsent'] = 'ignore';
        }

        $ct_input_challenge = sprintf("'%s'", is_null($ct_checkjs_key) ? $ct_checkjs_def : $ct_checkjs_key);
        $field_id           = $field_name . '_' . $field_id_hash;
        $html               = "<input type=\"hidden\" id=\"{$field_id}\" name=\"{$field_name}\" value=\"{$ct_checkjs_def}\" />"
            . apbct_get_inline_script_tag(
                "setTimeout(function(){
				var ct_input_name = \"{$field_id}\";
				if (document.getElementById(ct_input_name) !== null) {
					var ct_input_value = document.getElementById(ct_input_name).value;
					document.getElementById(ct_input_name).value = document.getElementById(ct_input_name).value.replace(ct_input_value, {$ct_input_challenge});
				}
			}, 1000);",
                $script_attrs
            );
    }

    // Simplify JS code and Fixing issue with wpautop()
    $html = str_replace(array("\n", "\r", "\t"), '', $html);

    if ( $return_string === true ) {
        return $html;
    } else {
        echo Escape::escKses(
            $html,
            array_merge(
                apbct_get_inline_script_kses(),
                array(
                'input' => array(
                    'type' => true,
                    'id' => true,
                    'name' => true,
                    'value' => true
                )
                )
            )
        );
    }
}

/**
 * Changes whether notify admin/athor or not.
 *
 * WordPress 7.1 checks comment approval before the notify_post_author filter.
 * Returning true unconditionally would send mail for spam/trash/unapproved comments.
 *
 * @param bool $maybe_notify notify flag
 * @param int $comment_ID Comment id
 *
 * @return bool flag
 */
function apbct_comment__Wordpress__doNotify($maybe_notify, $comment_ID)
{
    $comment = get_comment($comment_ID);

    if ( ! ( $comment instanceof WP_Comment ) || '1' !== $comment->comment_approved ) {
        return $maybe_notify;
    }

    return true;
}

/**
 * Change email notification recipients
 *
 * @param array $emails
 * @param integer $comment_id
 *
 * @return array
 * @global \Cleantalk\ApbctWP\State $apbct
 */
function apbct_comment__Wordpress__changeMailNotificationRecipients($emails, $_comment_id)
{
    global $apbct;

    return array_unique(array_merge($emails, (array)json_decode($apbct->comment_notification_recipients, true)));
}

/**
 * Changes email notification for spam comment for native WordPress comment system
 *
 * @param string $notify_message Body of email notification
 * @param $_comment_id
 *
 * @return string Body for email notification
 */
function apbct_comment__Wordpress__changeMailNotification($notify_message, $_comment_id)
{
    global $apbct;

    return PHP_EOL
           . __('CleanTalk Anti-Spam: This message is possible spam.', 'cleantalk-spam-protect')
           . "\n" . __('You could check it in CleanTalk\'s Anti-Spam database:', 'cleantalk-spam-protect')
        //HANDLE LINK
           . "\n" . 'IP: https://cleantalk.org/blacklists/' . $apbct->sender_ip
        //HANDLE LINK
           . "\n" . 'Email: https://cleantalk.org/blacklists/' . $apbct->sender_email
           . "\n" . PHP_EOL . sprintf(
               __('Activate protection in your Anti-Spam Dashboard: %s.', 'clentalk'),
               //HANDLE LINK
               'https://cleantalk.org/my/?cp_mode=antispam&utm_source=newsletter&utm_medium=email&utm_campaign=wp_spam_comment_passed'
           )
           . PHP_EOL . '---'
           . PHP_EOL
           . PHP_EOL
           . $notify_message;
}

function apbct_comment__wordpress__show_blacklists($notify_message, $comment_id)
{
    $comment_details = get_comments(array('comment__in' => $comment_id));
    if (is_array($comment_details) && isset($comment_details[0])) {
        $comment_details = $comment_details[0];
    }

    if ( is_object($comment_details) && isset($comment_details->comment_author_email, $comment_details->comment_author_IP) ) {
        //HANDLE LINK
        $black_list_link = 'https://cleantalk.org/blacklists/';

        $links = PHP_EOL;
        $links .= esc_html__('Check for spam:', 'cleantalk-spam-protect');
        $links .= PHP_EOL;
        $links .= $black_list_link . $comment_details->comment_author_email;
        $links .= PHP_EOL;
        if ( ! empty($comment_details->comment_author_IP) ) {
            $links .= $black_list_link . $comment_details->comment_author_IP;
            $links .= PHP_EOL;
        }

        return $notify_message . $links;
    }

    return $notify_message;
}

/**
 * Set die page with Cleantalk comment.
 *
 * @param null $comment_status
 *
 * @global null $ct_comment
 *   $err_text = '<center><b style="color: #49C73B;">Clean</b><b style="color: #349ebf;">Talk.</b> ' . __('Spam protection', 'cleantalk-spam-protect') . "</center><br><br>\n" . $ct_comment;
 */
function ct_die($_comment_id, $_comment_status)
{
    global $ct_comment, $ct_jp_comments;

    // JCH Optimize caching preventing
    add_filter('jch_optimize_page_cache_set_caching', static function ($_is_cache_active) {
        return false;
    }, 999, 1);

    do_action('apbct_pre_block_page', $ct_comment);

    $message_title = __('Spam protection', 'cleantalk-spam-protect');
    if ( ! Constant::is(Constant::APBCT_SERVICE__DISABLE_BLOCKING_TITLE, true) ) {
        $message_title = '<b style="color: #49C73B;">Clean</b><b style="color: #349ebf;">Talk.</b> ' . $message_title;
    }
    if ( Post::get('et_pb_contact_email') ) {
        $message_title = 'Blacklisted';
    }

    $back_link   = '';
    $back_script = '';
    if ( ! $ct_jp_comments ) {
        $back_script = '<script>setTimeout("history.back()", 5000);</script>';
    } elseif ( isset($_SERVER['HTTP_REFERER']) ) {
        $back_link = '<a href="' . Sanitize::cleanUrl(Server::get('HTTP_REFERER')) . '">' . __('Back') . '</a>';
    }

    if ( file_exists(CLEANTALK_PLUGIN_DIR . "templates/lock-pages/lock-page-ct-die.html") ) {
        $ct_die_page = file_get_contents(CLEANTALK_PLUGIN_DIR . "templates/lock-pages/lock-page-ct-die.html");

        // Translation
        $replaces = array(
            '{MESSAGE_TITLE}' => $message_title,
            '{MESSAGE}'       => $ct_comment,
            '{BACK_LINK}'     => $back_link,
            '{BACK_SCRIPT}'   => $back_script
        );

        foreach ( $replaces as $place_holder => $replace ) {
            $ct_die_page = str_replace($place_holder, (is_null($replace) ? '' : $replace), $ct_die_page);
        }

        if ( ! headers_sent() ) {
            status_header(200);
        }
        die($ct_die_page);
    }

    if ( ! headers_sent() ) {
        status_header(200);
    }
    die("Forbidden. Sender blacklisted. Blocked by CleanTalk");
}

/**
 * Set die page with CleanTalk comment from parameter.
 *
 * @param $comment_body
 */
function ct_die_extended($comment_body)
{
    global $ct_jp_comments;

    // JCH Optimize caching preventing
    add_filter('jch_optimize_page_cache_set_caching', static function ($_is_cache_active) {
        return false;
    }, 999, 1);

    $message_title = __('Spam protection', 'cleantalk-spam-protect');
    if ( ! Constant::is(Constant::APBCT_SERVICE__DISABLE_BLOCKING_TITLE, true) ) {
        $message_title = '<b style="color: #49C73B;">Clean</b><b style="color: #349ebf;">Talk.</b> ' . $message_title;
    }

    $back_link   = '';
    $back_script = '';
    if ( ! $ct_jp_comments ) {
        $back_script = '<script>setTimeout("history.back()", 5000);</script>';
    } else {
        $back_link = '<a href="' . Sanitize::cleanUrl(Server::get('HTTP_REFERER')) . '">' . __('Back') . '</a>';
    }

    if ( file_exists(CLEANTALK_PLUGIN_DIR . "templates/lock-pages/lock-page-ct-die.html") ) {
        $ct_die_page = file_get_contents(CLEANTALK_PLUGIN_DIR . "templates/lock-pages/lock-page-ct-die.html");

        // Translation
        $replaces = array(
            '{MESSAGE_TITLE}' => $message_title,
            '{MESSAGE}'       => $comment_body,
            '{BACK_LINK}'     => $back_link,
            '{BACK_SCRIPT}'   => $back_script
        );

        foreach ( $replaces as $place_holder => $replace ) {
            $ct_die_page = str_replace($place_holder, $replace, $ct_die_page);
        }

        if ( ! headers_sent() ) {
            status_header(200);
        }
        $allowed_html = array(
            'html' => array(
                'lang' => array(),
            ),
            'head' => array(),
            'meta' => array(
                'charset' => array(),
                'name' => array(),
                'content' => array(),
                'http-equiv' => array(),
            ),
            'style' => array(),
            'body' => array(),
            'div' => array(
                'class' => array(),
            ),
            'h1' => array(
                'class' => array(),
            ),
            'p' => array(
                'class' => array(),
            ),
            'a' => array(
                'href' => array(),
                'class' => array(),
            ),
            'script' => array(
                'src' => array(),
            ),
            '!--[if lt IE 9]' => array(),
            '![endif]--' => array(),
        );
        $content = wp_kses($ct_die_page, $allowed_html);
        die($content);
    }

    if ( ! headers_sent() ) {
        status_header(200);
    }
    die("Forbidden. Sender blacklisted. Blocked by CleanTalk");
}

/**
 * Validates JavaScript anti-spam test
 *
 * @param string $check_js_value String to checking
 * @param bool $is_cookie
 *
 * @return int|null
 */
function apbct_js_test($check_js_value = '', $is_cookie = false)
{
    global $apbct;

    $out = null;

    if (
        ( ! empty($check_js_value) ) ||
        ( $is_cookie && $apbct->data['cookies_type'] === 'alternative' && Cookie::get('ct_checkjs') )
    ) {
        $js_key = $is_cookie && $apbct->data['cookies_type'] === 'alternative'
            ? Cookie::get('ct_checkjs')
            : trim($check_js_value, " \n\r\t\v\x00");

        // Check static key
        if (
            $apbct->settings['data__use_static_js_key'] == 1 ||
            ($apbct->settings['data__use_static_js_key'] == -1 &&
             (apbct_is_cache_plugins_exists() ||
              (apbct_is_post() && isset($apbct->data['cache_detected']) && $apbct->data['cache_detected'] == 1)
             )
            )
        ) {
            $out = ct_get_checkjs_value() === $js_key ? 1 : 0;
            // Random key check
        } else {
            $out = isset($apbct->js_keys[ $js_key ]) ? 1 : 0;
        }
    }

    return $out;
}

/**
 * Get post url
 *
 * @param int|null $comment_id
 * @param int $comment_post_id
 *
 * @return string|null
 */
function ct_post_url($comment_id, $comment_post_id)
{
    if ( empty($comment_post_id) ) {
        return null;
    }

    if ( $comment_id === null ) {
        $last_comment = get_comments('number=1');
        if (isset($last_comment[0]) && is_object($last_comment[0])) {
            $comment_id   = isset($last_comment[0]->comment_ID) ? (int)$last_comment[0]->comment_ID + 1 : 1;
        }
    }
    $permalink = get_permalink($comment_post_id);

    $post_url = null;
    if ( $permalink !== null && $permalink !== false ) {
        $post_url = $permalink . '#comment-' . $comment_id;
    }

    return $post_url;
}

/**
 * Public filter 'pre_comment_approved' - Mark comment unapproved always
 * @return    int Zero
 */
function ct_set_not_approved()
{
    return 0;
}

/**
 * Public filter 'pre_comment_approved' - Mark comment approved if it's not 'spam' only
 *
 * @param $approved
 * @param $_comment
 *
 * @return int|string "spam"|1
 */
function ct_set_approved($approved, $_comment)
{
    if ( $approved === 'spam' ) {
        return $approved;
    }

    return 1;
}

/**
 * Public filter 'pre_comment_approved' - Mark comment unapproved always
 * @return    string
 */
function ct_set_comment_spam()
{
    return 'spam';
}

/**
 * Public action 'comment_post' - Store cleantalk hash in comment meta 'ct_hash'
 *
 * @param int $comment_id Comment ID
 * @param mixed $comment_status Approval status ("spam", or 0/1), not used
 */
function ct_set_meta($comment_id, $comment_status)
{
    global $comment_post_id;
    $hash1 = ct_hash();
    if ( ! empty($hash1) ) {
        update_comment_meta($comment_id, 'ct_hash', $hash1);
        if ( function_exists('base64_encode') && isset($comment_status) && $comment_status !== 'spam' ) {
            $post_url = ct_post_url($comment_id, $comment_post_id);
            if (is_null($post_url)) {
                return true;
            }
            $post_url = base64_encode($post_url);
            // 01 - URL to approved comment
            $feedback_request = $hash1 . ':' . '01' . ':' . $post_url . ';';
            ct_send_feedback($feedback_request);
        }
    }

    return true;
}

/**
 * Mark bad words
 *
 * @param int $comment_id
 * @param int $comment_status Not use
 *
 * @psalm-suppress UndefinedMethod
 * @global string $ct_stop_words
 */
function ct_mark_red($comment_id, $_comment_status)
{
    global $ct_stop_words;

    $comment = get_comment($comment_id, 'ARRAY_A');
    if (isset($comment['comment_content'])) {
        $message = $comment['comment_content'];
        foreach ( explode(':', $ct_stop_words) as $word ) {
            $message = preg_replace("/($word)/ui", '<font rel="cleantalk" color="#FF1000">' . "$1" . '</font>', $message);
        }
        $comment['comment_content'] = $message;
        kses_remove_filters();
        wp_update_comment($comment);
    }
}

//
//Send post to trash
//
function ct_wp_trash_comment($comment_id, $_comment_status)
{
    wp_trash_comment($comment_id);
}

/**
 * Tests plugin activation status
 * @return bool
 */
function ct_plugin_active($plugin_name)
{
    foreach ( get_option('active_plugins') as $_k => $v ) {
        if ( $plugin_name == $v ) {
            return true;
        }
    }

    return false;
}

/**
 * @psalm-suppress UnusedVariable
 */
function apbct_login__scripts()
{
    global $apbct;

    if ( apbct_is_wp_login_excluded_from_protection() ) {
        return;
    }

    apbct_enqueue_and_localize_public_scripts();

    $apbct->public_script_loaded = true;
}

/**
 * Inner function - Finds and returns pattern in string
 * @return bool
 */
function ct_get_data_from_submit($value = null, $field_name = null)
{
    if ( ! $value || ! $field_name || ! is_string($value) ) {
        return false;
    }
    if ( preg_match("/[a-z0-9_\-]*" . $field_name . "[a-z0-9_\-]*$/", $value) ) {
        return true;
    }

    return false;
}

/**
 * Sends error notice to admin
 * @return null
 */
function ct_send_error_notice($comment = '')
{
    global $ct_admin_notoice_period, $apbct;

    $timelabel_reg = intval(get_option('cleantalk_timelabel_reg'));
    if ( time() - $ct_admin_notoice_period > $timelabel_reg ) {
        update_option('cleantalk_timelabel_reg', time());

        $blogname = wp_specialchars_decode(get_option('blogname'), ENT_QUOTES);
        $message  = __('Attention, please!', 'cleantalk-spam-protect') . "\r\n\r\n";
        $message  .=
            sprintf(
                __('"%s" plugin error on your site "%s":', 'cleantalk-spam-protect'),
                $apbct->plugin_name,
                $blogname
            )
            . "\r\n\r\n";
        $message  .=
            preg_replace(
                '/^(.*?)<a.*?"(.*?)".*?>(.*?)<.a>(.*)$/',
                '$1. $3: $2?user_token=' . $apbct->user_token . ' $4',
                $comment
            )
            . "\r\n\r\n";
        @wp_mail(
            ct_get_admin_email(),
            sprintf(__('[%s] "%s" error!', 'cleantalk-spam-protect'), $apbct->plugin_name, $blogname),
            $message
        );
    }

    return null;
}

/**
 * Attaches public scripts and styles.
 * @psalm-suppress UnusedVariable
 */
function ct_enqueue_scripts_public($_hook)
{
    global $current_user, $apbct;

    if ( apbct_exclusions_check__url() || apbct_is_amp_request() ) {
        return;
    }

    if (
        $apbct->settings['forms__registrations_test'] ||
        $apbct->settings['forms__comments_test'] ||
        $apbct->settings['forms__contact_forms_test'] ||
        $apbct->settings['forms__general_contact_forms_test'] ||
        $apbct->settings['forms__wc_checkout_test'] ||
        $apbct->settings['forms__check_external'] ||
        $apbct->settings['forms__check_internal'] ||
        $apbct->settings['comments__bp_private_messages'] ||
        $apbct->settings['data__general_postdata_test']
    ) {
        if ($apbct->settings['data__protect_logged_in'] == 1 || !is_user_logged_in() ) {
            if ( ! $apbct->public_script_loaded ) {
                apbct_enqueue_and_localize_public_scripts();
            }
        }
    }
}

function ct_enqueue_styles_public()
{
    global $apbct, $current_user;

    if ( apbct_exclusions_check__url() ) {
        return;
    }

    if (
        $apbct->settings['forms__registrations_test'] ||
        $apbct->settings['forms__comments_test'] ||
        $apbct->settings['forms__contact_forms_test'] ||
        $apbct->settings['forms__general_contact_forms_test'] ||
        $apbct->settings['forms__wc_checkout_test'] ||
        $apbct->settings['forms__check_external'] ||
        $apbct->settings['forms__check_internal'] ||
        $apbct->settings['comments__bp_private_messages'] ||
        $apbct->settings['data__general_postdata_test']
    ) {
        ApbctEnqueue::getInstance()->css('cleantalk-public.css');
    }
    if ( $apbct->settings['comments__the_real_person'] ) {
        ApbctEnqueue::getInstance()->css('cleantalk-trp.css');
    }
    if ( $apbct->settings['data__email_decoder'] ) {
        ApbctEnqueue::getInstance()->css('cleantalk-email-decoder.css');
    }
}

/**
 * @return void
 * @psalm-suppress InvalidArgument - wp_enqueue_script() does not await bool as psalm predicts, array values are allowed
 */
function apbct_enqueue_and_localize_public_scripts()
{
    global $apbct;

    $in_footer = Constant::is(Constant::APBCT_SERVICE__PLACE_PUBLIC_JS_SCRIPTS_IN_FOOTER, true);
    // Different JS params
    $bundle_name = ApbctJsBundleResolver::getBundleName($apbct->settings);
    ApbctEnqueue::getInstance()->js($bundle_name, array(), $in_footer);

    // Bot detector
    if ( apbct__is_bot_detector_enabled() && ! apbct_bot_detector_scripts_exclusion()) {
        // Attention! Skip old enqueue way for external script.
        wp_enqueue_script(
            'ct_bot_detector',
            BotDetectorService::getWrapperUrl(),
            [],
            APBCT_VERSION,
            array(
                'in_footer' => $in_footer,
                'strategy' => 'async'
            )
        );
    }

    ApbctEnqueue::getInstance()->css('cleantalk-public.css');
}

/**
 * @deprecated since 6.88, use \Cleantalk\ApbctWP\BotDetectorService::isNoScripFlow() instead
 * @return bool
 */
function apbct_bot_detector_scripts_exclusion()
{
    return BotDetectorService::isNoScripFlow();
}


/**
 * Trusted and affiliate text handlers
 */

function apbct_hook__wp_footer_trusted_text()
{
    echo Escape::escKsesPreset(apbct_generate_trusted_text_html(), 'apbct_public__trusted_text');
}

function apbct_trusted_text_shortcode_handler()
{
    return apbct_generate_trusted_text_html('span');
}

function apbct_generate_trusted_text_html($type = 'div')
{
    global $apbct;

    $trusted_text = '';

    $query_data = array(
        'product_name'  => 'anti-spam',
    );

    if ( $apbct->settings['trusted_and_affiliate__add_id'] === '1'
        && !empty($apbct->data['user_id']) ) {
        $query_data['pid'] = $apbct->data['user_id'];
    }

    $css_class = 'apbct-trusted-text--' . $type;
    $register_link = LinkConstructor::buildCleanTalkLink('footer_trusted_link', 'wordpress-anti-spam-plugin', $query_data);
    //HANDLE LINK
    $cleantalk_tag_with_ref_link = '<a href="' . $register_link
        . '" target="_blank" rel="nofollow">'
        . 'CleanTalk Anti-Spam'
        . '</a>';
    /* translators: %s: HTML link to CleanTalk Anti-Spam */
    $protected_by_text = sprintf(__('Protected by %s', 'cleantalk-spam-protect'), $cleantalk_tag_with_ref_link);

    if ( $type === 'div' || $type === 'center' ) {
        $trusted_text = '<div class="' . $css_class . '">'
            . '<p>'
            . $protected_by_text
            . '</p>'
            . '</div>';
    }
    if ( strpos($type, 'label') !== false ) {
        $trusted_text = '<label for="hidden_trusted_text" type="hidden" class="' . $css_class . '">'
            . $protected_by_text
            . '</label>'
            . '<input type="hidden" name="hidden_trusted_text" id="hidden_trusted_text">';
    }
    if ( $type === 'span' ) {
        $trusted_text = '<span class="' . $css_class . '">'
            . $protected_by_text
            . '</span>';
    }
    return $trusted_text;
}

function apbct_rocket_delay_js_exclusions($excluded)
{
    return array_merge($excluded, array(
        'var ctPublicFunctions',
        'var ctPublic',
        'apbct-init-js-check',
        '/cleantalk-spam-protect/(.*)'
    ));
}

/**
 * Exclude CleanTalk scripts from Perfmatters delay (for "delay all" mode)
 * @param array $excluded
 * @return array
 */
function apbct_perfmatters_delay_js_exclusions($excluded)
{
    if (!is_array($excluded)) {
        $excluded = array();
    }

    return array_merge($excluded, array(
        'var ctPublicFunctions',
        'var ctPublic',
        'ctPublicFunctions',
        'ctPublic',
        'apbct-init-js-check',
        '/cleantalk-spam-protect/(.*)'
    ));
}

/**
 * Remove CleanTalk scripts from Perfmatters delayed scripts list (for "individual delay" mode)
 * This ensures they are not in the inclusions list
 * @param array $included
 * @return array
 */
function apbct_perfmatters_remove_from_delayed_scripts($included)
{
    if (!is_array($included)) {
        return $included;
    }

    // Remove any CleanTalk-related entries from the inclusions list
    return array_filter($included, function ($item) {
        return stripos($item, 'ctPublicFunctions') === false &&
               stripos($item, 'ctPublic') === false &&
               stripos($item, 'apbct-init-js-check') === false &&
               stripos($item, 'cleantalk-spam-protect') === false;
    });
}

/*
* Add middleware to all REST routes
*/
/** @psalm-suppress UnusedClosureParam */
add_filter('rest_pre_dispatch', function ($result, $server, $request) {
    global $ct_rest_middleware_event_token;

    $route = $request->get_route();
    $params = $request->get_params();

    // WooCommerce Store API checkout route with registration option enabled
    if (strpos($route, '/wc/store/v1/checkout') !== false) {
        if (isset($params['ct_bot_detector_event_token'])) {
            try {
                $event_token = json_decode($params['ct_bot_detector_event_token'], true);
            } catch (Exception $e) {
                $event_token = null;
            }
            if ($event_token) {
                $ct_rest_middleware_event_token = $event_token['value'];
            }
        }
    }

    return $result;
}, 10, 3);
