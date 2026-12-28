<?php

namespace Cleantalk\Antispam {
    function apbct_base_call($params = array(), $reg_flag = false)
    {
        $GLOBALS['apbct_ccf_calls'][] = array($params, $reg_flag);

        return array(
            'ct_result' => (object) array(
                'allow' => $GLOBALS['apbct_ccf_allow'],
                'comment' => 'Message blocked',
            ),
        );
    }
}
