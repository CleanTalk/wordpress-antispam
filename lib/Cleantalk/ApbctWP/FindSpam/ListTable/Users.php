<?php

namespace Cleantalk\ApbctWP\FindSpam\ListTable;

use Cleantalk\ApbctWP\Escape;
use Cleantalk\ApbctWP\Variables\Get;
use Cleantalk\ApbctWP\Variables\Post;
use Cleantalk\Common\TT;

class Users extends \Cleantalk\ApbctWP\CleantalkListTable
{
    protected $apbct;

    protected $wc_active = false;

    public function __construct()
    {
        $current_action = current_action();
        parent::__construct(array(
            'singular' => 'spam',
            'plural'   => 'spam',
            'screen'   => str_replace('users_page_', '', $current_action !== false ? $current_action : '')
        ));

        $this->bulk_actions_handler();

        $this->row_actions_handler();

        if ( in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins'))) ) {
            $this->wc_active = true;
        }

        $this->prepare_items();

        global $apbct;
        $this->apbct = $apbct;
    }

    // Set columns
    public function get_columns() // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    {
        $columns = array(
            'cb'           => '<input type="checkbox" />',
            'ct_username'  => esc_html__('Username', 'cleantalk-spam-protect'),
            'ct_name'      => esc_html__('Name', 'cleantalk-spam-protect'),
            'ct_email'     => esc_html__('E-mail', 'cleantalk-spam-protect'),
            'ct_signed_up' => esc_html__('Signed up', 'cleantalk-spam-protect'),
            'ct_role'      => esc_html__('Role', 'cleantalk-spam-protect'),
            'ct_posts'     => esc_html__('Posts', 'cleantalk-spam-protect'),
        );
        if ( $this->wc_active ) {
            $columns['ct_orders'] = esc_html__('Completed WC orders', 'cleantalk-spam-protect');
        }

        return $columns;
    }

    /**
     * @return array|array[]
     */
    protected function get_sortable_columns() // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    {
        $columns = array(
            'ct_username'  => array('ct_username'),
            'ct_email'  => array('ct_email'),
            'ct_name'  => array('ct_name'),
            'ct_signed_up'  => array('ct_signed_up','desc'),
            'ct_role'  => array('ct_role'),
            'ct_posts'  => array('ct_posts'),
        );

        if ( $this->wc_active ) {
            $columns['ct_orders'] = array('ct_orders');
        }

        return $columns;
    }

    /**
     * CheckBox column
     *
     * @param object|array $item
     *
     * @psalm-suppress InvalidArrayAccess
     */
    public function column_cb($item) // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    {
        $ct_id = TT::getArrayValueAsString($item, 'ct_id');
        echo '<input type="checkbox" name="spamids[]" id="cb-select-' . esc_html($ct_id) . '" value="' . esc_html($ct_id) . '" />';
    }

    /**
     * Username (first) column
     *
     * @param $item
     *
     * @return string
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function column_ct_username($item) // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    {
        global $apbct;
        $user_obj       = $item['ct_username'];
        $email          = $user_obj->user_email;

        // Avatar, nickname
        $avatar = TT::toString(get_avatar($user_obj->ID, 32));
        $column_content = '<strong>' . $avatar . '&nbsp;' . TT::toString($user_obj->user_login) . '</strong>';
        $column_content .= '<br /><br />';

        // Email
        if ( ! empty($email) ) {
            //HANDLE LINK
            $column_content .= "<a href='mailto:" . Escape::escAttr($email) . "'>" . Escape::escHtml($email) . "</a>"
                               . (! $this->apbct->white_label
                    ? "<a href='https://cleantalk.org/blacklists/" . Escape::escAttr($email) . "' target='_blank'>"
                      . "&nbsp;<img src='" . APBCT_URL_PATH . "/inc/images/new_window.gif' alt='Ico: open in new window' border='0' style='float:none' />"
                      . "</a>"
                    : '');
        } else {
            $column_content .= esc_html__('No email', 'cleantalk-spam-protect');
        }
        $column_content .= '<br/>';

        // IP
        $ip_from_keeper = $apbct->login_ip_keeper->getIP($user_obj->ID);
        $ip_from_keeper = null !== $ip_from_keeper
            ? $ip_from_keeper
            : null;
        if ( !empty($ip_from_keeper) ) {
            $column_content .= "<a href='user-edit.php?user_id=" . Escape::escAttr($user_obj->ID) . "'>" . Escape::escHtml($ip_from_keeper) . "</a>"
                               . (! $this->apbct->white_label
                    ? "<a href='https://cleantalk.org/blacklists/" . Escape::escAttr($ip_from_keeper) . "' target='_blank'>"
                      . "&nbsp;<img src='" . APBCT_URL_PATH . "/inc/images/new_window.gif' alt='Ico: open in new window' border='0' style='float:none' />"
                      . "</a>"
                    : '');
        } else {
            $column_content .= esc_html__('No IP adress', 'cleantalk-spam-protect');
        }

        $page = htmlspecialchars(addslashes(TT::toString(Get::get('page'))));

        $approve_url = wp_nonce_url(
            admin_url('users.php?page=' . $page . '&action=approve&spam=' . $user_obj->ID),
            'apbct_ct_check_users_row',
            '_wpnonce'
        );
        $delete_url = wp_nonce_url(
            admin_url('users.php?page=' . $page . '&action=delete&spam=' . $user_obj->ID),
            'apbct_ct_check_users_row',
            '_wpnonce'
        );

        $actions = array(
            'approve' => '<a href="' . esc_url($approve_url) . '">Approve</a>',
            'delete'  => '<a href="' . esc_url($delete_url) . '">Delete</a>',
        );

        return sprintf('%1$s %2$s', $column_content, $this->row_actions($actions));
    }

    /**
     * Rest of columns
     *
     * @param object|array $item
     * @param string $column_name
     *
     * @return bool|string|void
     * @psalm-suppress InvalidArrayAccess
     */
    public function column_default($item, $column_name) // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    {
        switch ( $column_name ) {
            case 'ct_name':
            case 'ct_email':
            case 'ct_signed_up':
            case 'ct_role':
            case 'ct_posts':
            case 'ct_start':
            case 'ct_checked':
            case 'ct_spam':
            case 'ct_bad':
            case 'ct_orders':
                return TT::getArrayValueAsString($item, $column_name);
            default:
                return print_r($item, true);
        }
    }

    /**
     * @inheritDoc
     */
    public function get_bulk_actions() // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    {
        return array(
            'approve' => 'Approve',
            'delete' => 'Delete'
        );
    }

    /**
     * @inheritDoc
     */
    public function bulk_actions_handler() // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    {
        if ( empty(Post::get('spamids')) || empty(Post::get('_wpnonce')) ) {
            return;
        }

        if ( ! $this->current_action() ) {
            return;
        }

        $awaited_action = 'bulk-' . TT::getArrayValueAsString($this->_args, 'plural');
        if ( ! wp_verify_nonce(TT::toString(Post::get('_wpnonce')), $awaited_action)) {
            wp_die('nonce error');
        }

        if ( $this->current_action() === 'approve' ) {
            $this->approveSpam(TT::toArray(Post::get('spamids')));
        }

        if ( $this->current_action() === 'delete' ) {
            $this->removeSpam(TT::toArray(Post::get('spamids')));
        }
    }

    /**
     * @return void
     */
    public function row_actions_handler() // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    {
        if ( empty(Get::get('action')) ) {
            return;
        }

        if ( ! wp_verify_nonce(Get::getString('_wpnonce'), 'apbct_ct_check_users_row') ) {
            wp_die(esc_html__('Security check failed. Please try again.', 'cleantalk-spam-protect'), 403);
        }

        if ( Get::get('action') === 'approve' ) {
            if ( ! current_user_can('edit_users') ) {
                wp_die(esc_html__('You do not have sufficient permissions to perform this action.', 'cleantalk-spam-protect'), 403);
            }
            $id = filter_input(INPUT_GET, 'spam', FILTER_SANITIZE_NUMBER_INT);
            $this->approveSpam(array($id));
        }

        if ( Get::get('action') === 'delete' ) {
            if ( ! current_user_can('delete_users') ) {
                wp_die(esc_html__('You do not have sufficient permissions to perform this action.', 'cleantalk-spam-protect'), 403);
            }
            $id = filter_input(INPUT_GET, 'spam', FILTER_SANITIZE_NUMBER_INT);
            $this->removeSpam(array($id));
        }
    }

    /**
     * @inheritDoc
     */
    public function no_items() // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    {
        esc_html_e('No spam found.', 'cleantalk-spam-protect');
    }

    //********************************************//
    //                  LOGIC                     //
    //********************************************//

    /**
     * @param array $ids
     *
     * @return void
     */
    public function approveSpam($ids)
    {
        foreach ( $ids as $id ) {
            $user_id = (int)sanitize_key($id);
            $user_meta = $user_id > 0 && delete_user_meta($user_id, 'ct_marked_as_spam');

            if ( $user_meta ) {
                update_user_meta($user_id, 'ct_bad', true);
            }
        }
    }

    /**
     * @param array $ids
     *
     * @return void
     */
    public function removeSpam($ids)
    {
        foreach ( $ids as $id ) {
            $user_id = (int)sanitize_key($id);

            // Check if user was marked as spam or as bad (without IP/email)
            $is_marked_spam = $user_id > 0 && delete_user_meta($user_id, 'ct_marked_as_spam');
            $is_bad_user = $user_id > 0 && delete_user_meta($user_id, 'ct_bad');

            // Only act on users that were marked by CleanTalk
            if ( ! $is_marked_spam && ! $is_bad_user ) {
                continue;
            }

            //Send feedback (only for spam-marked users)
            if ( $is_marked_spam ) {
                $hash = get_user_meta($user_id, 'ct_hash', true);
                if ( $hash ) {
                    ct_feedback($hash, 0);
                }
            }

            //Delete user and posts
            wp_delete_user($user_id);
        }
    }

    /**
     * @return integer
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function getTotal()
    {
        return TT::getArrayValueAsInt(count_users(), 'total_users');
    }

    /**
     * @return integer
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function getChecked()
    {
        return $this->apbct->data['count_checked_users'];
    }

    /**
     * @return \WP_User_Query
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function getCheckedNow()
    {
        $params_spam = array(
            'fields'      => 'ID',
            'meta_key'    => 'ct_checked_now',
            'count_total' => true,
        );

        return new \WP_User_Query($params_spam);
    }

    /**
     * Get spam users.
     * @param integer|null $per_page if null - then just count users
     * @param integer|null $current_page
     * @param string $orderby
     * @param string $order
     * @return array
     */
    public function getSpamNow($per_page, $current_page, $orderby = 'ct_signed_up', $order = 'ASC')
    {
        global $wpdb;
        //table names
        $wc_orders_table = $wpdb->prefix . 'wc_orders';
        $wp_usermeta_table = $wpdb->usermeta;
        $wp_posts_table = $wpdb->posts;
        $wp_users = $wpdb->users;
        $wp_capabilities = $wpdb->prefix . 'capabilities';

        $wc_exists = $this->wc_active && $wpdb->get_row("SHOW TABLES LIKE '$wc_orders_table'");

        // get ordering and sanitizing it
        $sortable_columns = array_keys(Users::get_sortable_columns());

        $orderby = !empty($orderby) ? $orderby : 'ct_signed_up';
        $orderby = is_string($orderby) && in_array($orderby, $sortable_columns) ? $orderby : false;

        $order = !empty($order) ? strtoupper($order) : 'ASC';
        $order = in_array($order, array('ASC', 'DESC')) ? $order : false;

        $order_by_chunk = $order && $orderby && !is_null($per_page) ? " ORDER BY $orderby $order " : '';

        // chunks

        if (!isset($current_page)) {
            $current_page = 1;
        }

        // Select flagged users first to avoid multiplying rows of unrelated users on JOINs.
        $spam_users_sql_chunk = "SELECT DISTINCT user_id
                FROM $wp_usermeta_table
                WHERE meta_key = 'ct_marked_as_spam'";

        if (is_null($per_page)) { // if null - just count users
            $the_final_query = "
                SELECT
                    COUNT(*) as cnt
                FROM
                    $wp_users AS users
                INNER JOIN ( $spam_users_sql_chunk ) AS spam_users ON users.ID = spam_users.user_id;
            ";
        } else { // else - get users select with limit and order
            $limit_sql_chunk = "LIMIT " . ($current_page - 1) * $per_page . ", " . $per_page;

            //woo commerce orders
            $wc_sql_chunk_count = $wc_exists
                ? "( SELECT COUNT( orders_table.id )
                        FROM $wc_orders_table AS orders_table
                        WHERE orders_table.customer_id = users.ID
                        AND orders_table.status LIKE '%wc_completed%'
                    ) AS ct_orders,"
                : '';

            $the_final_query = "
                SELECT
                    users.user_login AS ct_username,
                    users.user_nicename AS ct_name,
                    users.user_email AS ct_email,
                    users.user_registered AS ct_signed_up,
                    users.ID AS user_id,
                    $wc_sql_chunk_count
                    ( SELECT meta_table.meta_value
                        FROM $wp_usermeta_table AS meta_table
                        WHERE meta_table.meta_key LIKE '$wp_capabilities'
                        AND meta_table.user_id = users.ID
                        LIMIT 1
                    ) AS ct_role,
                    ( SELECT COUNT( posts_table.ID )
                        FROM $wp_posts_table AS posts_table
                        WHERE posts_table.post_author = users.ID
                        AND posts_table.post_type = 'post'
                        AND posts_table.post_status = 'publish'
                    ) AS ct_posts
                FROM
                    $wp_users AS users
                INNER JOIN ( $spam_users_sql_chunk ) AS spam_users ON users.ID = spam_users.user_id
                $order_by_chunk
                $limit_sql_chunk;
            ";
        }

        /** The final common SQL query looks LIKE
         * SELECT
         *  users.user_login AS ct_username,
         *  users.user_nicename AS ct_name,
         *  users.user_email AS ct_email,
         *  users.user_registered AS ct_signed_up,
         *  users.ID AS user_id,
         *  ( SELECT COUNT( orders_table.id )
         *      FROM wp_wc_orders AS orders_table
         *      WHERE orders_table.customer_id = users.ID
         *      AND orders_table.status LIKE \'%wc_completed%\'
         *  ) AS ct_orders,
         *  ( SELECT meta_table.meta_value
         *      FROM wp_usermeta AS meta_table
         *      WHERE meta_table.meta_key LIKE \'wp_capabilities\'
         *      AND meta_table.user_id = users.ID
         *      LIMIT 1
         *  ) AS ct_role,
         *  ( SELECT COUNT( posts_table.ID )
         *      FROM wp_posts AS posts_table
         *      WHERE posts_table.post_author = users.ID
         *      AND posts_table.post_type = \'post\'
         *      AND posts_table.post_status = \'publish\'
         *  ) AS ct_posts
         * FROM
         *  wp_users AS users
         * INNER JOIN (
         *      SELECT DISTINCT user_id FROM wp_usermeta WHERE meta_key = \'ct_marked_as_spam\'
         * ) AS spam_users ON users.ID = spam_users.user_id
         * ORDER BY ct_posts desc
         * LIMIT 0, 10;
         */

        /**
         * The final count SQL looks like
         * SELECT
         *  COUNT(*) as cnt
         * FROM
         *  wp_users AS users
         * INNER JOIN (
         *      SELECT DISTINCT user_id FROM wp_usermeta WHERE meta_key = \'ct_marked_as_spam\'
         * ) AS spam_users ON users.ID = spam_users.user_id
         */

        $result = $wpdb->get_results($the_final_query);

        if ( !is_array($result) ) {
            $result = array();
        }

        return $result;
    }

    /**
     * @return \WP_User_Query
     */
    public static function getBad()
    {
        // Without IP and EMAIL
        $params_bad = array(
            'fields'      => 'ID',
            'meta_key'    => 'ct_bad',
            'count_total' => true,
        );

        return new \WP_User_Query($params_bad);
    }

    /**
     * Get the count of bad users.
     *
     * This method retrieves the total number of users marked as 'bad' by querying the user meta data.
     *
     * @return int The total number of bad users.
     */
    public static function getBadUsersCount()
    {
        return self::getBad()->get_total();
    }

    /**
     * @return array
     */
    public function getScansLogs()
    {
        global $wpdb;
        $query = "SELECT * FROM " . APBCT_SPAMSCAN_LOGS . " WHERE scan_type = 'users'";

        return $wpdb->get_results($query, ARRAY_A);
    }

    /**
     * @param array $ids
     *
     * @return void
     */
    protected function removeLogs($ids)
    {
        $sanitized_ids = array();
        foreach ( $ids as $id ) {
            $sanitized_ids[] = sanitize_key($id);
        }
        if (empty($sanitized_ids)) {
            return;
        }
        $ids_string = implode(', ', $sanitized_ids);
        global $wpdb;

        $wpdb->query(
            "DELETE FROM " . APBCT_SPAMSCAN_LOGS . " WHERE 
                ID IN ($ids_string)"
        );
    }
}
