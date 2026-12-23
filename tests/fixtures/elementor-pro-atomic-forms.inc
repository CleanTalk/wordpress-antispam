<?php

namespace Cleantalk\Antispam;

function apbct_base_call($params = array(), $reg_flag = false)
{
    $GLOBALS['apbct_atomic_form_calls'][] = $params;

    return array(
        'ct_result' => (object) array(
            'allow' => $GLOBALS['apbct_atomic_form_allow'],
            'comment' => 'Submission blocked',
        ),
    );
}
