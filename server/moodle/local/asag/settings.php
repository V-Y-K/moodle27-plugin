<?php
// This file is part of Moodle - http://moodle.org/

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_asag', get_string('settingspage', 'local_asag'));

    $settings->add(new admin_setting_configcheckbox(
        'local_asag/enabled',
        get_string('enabled', 'local_asag'),
        get_string('enabled_desc', 'local_asag'),
        0
    ));

    $settings->add(new admin_setting_configtext(
        'local_asag/api_base_url',
        get_string('api_base_url', 'local_asag'),
        get_string('api_base_url_desc', 'local_asag'),
        'http://127.0.0.1:8001',
        PARAM_URL
    ));

    $settings->add(new admin_setting_configtext(
        'local_asag/api_token',
        get_string('api_token', 'local_asag'),
        get_string('api_token_desc', 'local_asag'),
        '',
        PARAM_TEXT
    ));

    $settings->add(new admin_setting_configtext(
        'local_asag/request_timeout',
        get_string('request_timeout', 'local_asag'),
        get_string('request_timeout_desc', 'local_asag'),
        '30',
        PARAM_INT
    ));

    $settings->add(new admin_setting_configtext(
        'local_asag/grading_timeout',
        get_string('grading_timeout', 'local_asag'),
        get_string('grading_timeout_desc', 'local_asag'),
        '300',
        PARAM_INT
    ));

    $ADMIN->add('localplugins', $settings);
}
