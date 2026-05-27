<?php
// This file is part of Moodle - http://moodle.org/

defined('MOODLE_INTERNAL') || die();

function local_asag_is_enabled() {
    return (bool)get_config('local_asag', 'enabled');
}

function local_asag_get_api_base_url() {
    $baseurl = trim((string)get_config('local_asag', 'api_base_url'));
    return rtrim($baseurl, '/');
}

function local_asag_get_timeout() {
    $timeout = (int)get_config('local_asag', 'request_timeout');
    if ($timeout <= 0) {
        $timeout = 30;
    }
    return $timeout;
}

function local_asag_get_grading_timeout() {
    $timeout = (int)get_config('local_asag', 'grading_timeout');
    if ($timeout <= 0) {
        $timeout = 300;
    }
    return $timeout;
}

function local_asag_get_headers($jsonbody) {
    $headers = array(
        'Accept: application/json',
        'Expect:'
    );

    $token = trim((string)get_config('local_asag', 'api_token'));
    if ($token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    if ($jsonbody) {
        $headers[] = 'Content-Type: application/json';
    }

    return $headers;
}

function local_asag_api_request($method, $path, $payload = null, $timeoutoverride = null) {
    if (!local_asag_is_enabled()) {
        return array('ok' => false, 'status' => 0, 'error' => get_string('integrationdisabled', 'local_asag'), 'json' => null, 'body' => '');
    }

    $baseurl = local_asag_get_api_base_url();
    if ($baseurl === '') {
        return array('ok' => false, 'status' => 0, 'error' => get_string('missingapibaseurl', 'local_asag'), 'json' => null, 'body' => '');
    }

    $url = $baseurl . '/' . ltrim($path, '/');
    $timeout = ($timeoutoverride !== null) ? (int)$timeoutoverride : local_asag_get_timeout();
    if ($timeout <= 0) {
        $timeout = 30;
    }
    $method = strtoupper($method);
    $bodystring = '';

    if ($payload !== null) {
        $bodystring = json_encode($payload);
        if ($bodystring === false) {
            return array('ok' => false, 'status' => 0, 'error' => get_string('jsonencodefailed', 'local_asag'), 'json' => null, 'body' => '');
        }
    }

    $headers = local_asag_get_headers(($method === 'POST' || $method === 'PUT'));
    if ($bodystring !== '') {
        $headers[] = 'Content-Length: ' . strlen($bodystring);
    }

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    if ($method === 'GET') {
        curl_setopt($ch, CURLOPT_HTTPGET, true);
    } else if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $bodystring);
    } else if ($method === 'PUT') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $bodystring);
    } else if ($method === 'DELETE') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    } else {
        curl_close($ch);
        return array('ok' => false, 'status' => 0, 'error' => get_string('unsupportedhttpmethod', 'local_asag', $method), 'json' => null, 'body' => '');
    }

    $responsebody = curl_exec($ch);
    $errno = curl_errno($ch);
    $curlerror = curl_error($ch);
    $httpcode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($responsebody === false || $errno) {
        return array('ok' => false, 'status' => 0, 'error' => get_string('curltransporterror', 'local_asag', (object)array('errno' => $errno, 'error' => $curlerror)), 'json' => null, 'body' => '');
    }

    $json = null;
    if ($responsebody !== '') {
        $decoded = json_decode($responsebody, true);
        if (is_array($decoded)) {
            $json = $decoded;
        }
    }

    $ok = ($httpcode >= 200 && $httpcode < 300);
    $error = '';
    if (!$ok) {
        if (is_array($json) && !empty($json['detail'])) {
            if (is_array($json['detail'])) {
                $error = 'HTTP ' . $httpcode . ': ' . json_encode($json['detail']);
            } else {
                $error = 'HTTP ' . $httpcode . ': ' . $json['detail'];
            }
        } else if (trim($responsebody) !== '') {
            $error = 'HTTP ' . $httpcode . ': ' . trim($responsebody);
        } else {
            $error = 'HTTP ' . $httpcode;
        }
    }

    return array('ok' => $ok, 'status' => $httpcode, 'error' => $error, 'json' => $json, 'body' => $responsebody);
}

function local_asag_ping_api() {
    return local_asag_api_request('GET', '/api/v1/health');
}

function local_asag_sync_course($course) {
    global $DB;

    $payload = array('title' => format_string($course->fullname), 'status' => 'active');

    $result = local_asag_api_request('PUT', '/api/v1/courses/' . (int)$course->id, $payload);
    $record = local_asag_ensure_course_record($course->id);
    $record->externalcourseid = (string)$course->id;
    $record->lastsyncstatus = $result['ok'] ? 'ok' : 'failed';
    $record->syncstatus = $result['ok'] ? 'synced' : 'failed';
    $record->lastsyncedat = time();
    $record->laststatusjson = $result['body'];
    $record->lasterror = $result['ok'] ? '' : $result['error'];
    $record->timemodified = time();
    $DB->update_record('local_asag_course', $record);

    return $result;
}

function local_asag_fetch_course_status($courseid) {
    global $DB;

    $result = local_asag_api_request('GET', '/api/v1/courses/' . (int)$courseid . '/status');
    $record = local_asag_ensure_course_record($courseid);
    $record->lastsyncstatus = $result['ok'] ? 'ok' : 'failed';
    $record->laststatusjson = $result['body'];
    $record->lasterror = $result['ok'] ? '' : $result['error'];
    $record->timemodified = time();
    $DB->update_record('local_asag_course', $record);

    return $result;
}

function local_asag_reindex_course($courseid) {
    return local_asag_api_request('POST', '/api/v1/courses/' . (int)$courseid . '/reindex', array());
}

function local_asag_ensure_course_record($courseid) {
    global $DB;

    $record = $DB->get_record('local_asag_course', array('courseid' => (int)$courseid));
    if ($record) {
        return $record;
    }

    $now = time();
    $record = new stdClass();
    $record->courseid = (int)$courseid;
    $record->externalcourseid = (string)$courseid;
    $record->syncstatus = 'new';
    $record->lastsyncstatus = 'never';
    $record->lastsyncedat = 0;
    $record->laststatusjson = '';
    $record->lasterror = '';
    $record->timecreated = $now;
    $record->timemodified = $now;
    $record->id = $DB->insert_record('local_asag_course', $record);
    return $record;
}

function local_asag_get_course_record($courseid) {
    global $DB;
    return $DB->get_record('local_asag_course', array('courseid' => (int)$courseid));
}

function local_asag_get_materials($courseid) {
    global $DB;
    return $DB->get_records('local_asag_material', array('courseid' => (int)$courseid), 'timemodified DESC, id DESC');
}

function local_asag_validate_patterns_json($jsontext) {
    $jsontext = trim((string)$jsontext);
    if ($jsontext === '') {
        return array(true, '[]');
    }

    $decoded = json_decode($jsontext, true);
    if (!is_array($decoded)) {
        return array(false, null);
    }

    return array(true, json_encode(array_values($decoded)));
}

function local_asag_save_material($course, $data, $fileinfo) {
    global $CFG, $DB;

    require_once($CFG->libdir . '/filelib.php');

    if (empty($data['externalmaterialid'])) {
        throw new moodle_exception('materialmissingid', 'local_asag');
    }

    if (empty($fileinfo) || empty($fileinfo['tmp_name']) || empty($fileinfo['name'])) {
        throw new moodle_exception('materialmissingfile', 'local_asag');
    }

    $filename = clean_param($fileinfo['name'], PARAM_FILE);
    $mimetype = isset($fileinfo['type']) ? $fileinfo['type'] : '';

    if (strtolower(substr($filename, -4)) !== '.pdf') {
        throw new moodle_exception('materialmustbepdf', 'local_asag');
    }

    list($jsonok, $jsontext) = local_asag_validate_patterns_json($data['exclude_title_patterns_json']);
    if (!$jsonok) {
        throw new moodle_exception('invalidjsonarray', 'local_asag');
    }

    $fs = get_file_storage();
    $context = context_course::instance($course->id);
    $itemid = time() + rand(1, 9999);
    $filepath = '/';

    $filerecord = array(
        'contextid' => $context->id,
        'component' => 'local_asag',
        'filearea' => 'material',
        'itemid' => $itemid,
        'filepath' => $filepath,
        'filename' => $filename,
    );

    $storedfile = $fs->create_file_from_pathname($filerecord, $fileinfo['tmp_name']);
    $contenthash = $storedfile->get_contenthash();
    $checksum = sha1($contenthash . '|' . $filename . '|' . $course->id);

    $existing = $DB->get_record('local_asag_material', array(
        'courseid' => (int)$course->id,
        'externalmaterialid' => (string)$data['externalmaterialid'],
    ));

    $record = new stdClass();
    $record->courseid = (int)$course->id;
    $record->externalmaterialid = (string)$data['externalmaterialid'];
    $record->filename = $filename;
    $record->mimetype = $mimetype !== '' ? $mimetype : 'application/pdf';
    $record->source_type = trim((string)$data['source_type']) !== '' ? trim((string)$data['source_type']) : 'manual';
    $record->priorityvalue = (float)$data['priorityvalue'];
    $record->isprimary = !empty($data['isprimary']) ? 1 : 0;
    $record->startpage = max(0, (int)$data['startpage']);
    $record->endpage = max(0, (int)$data['endpage']);
    $record->exclude_title_patterns_json = $jsontext;
    $record->fileitemid = $itemid;
    $record->checksumsha1 = $checksum;
    $record->syncstatus = 'draft';
    $record->remotejson = '';
    $record->lasterror = '';
    $record->timemodified = time();

    if ($existing) {
        local_asag_delete_material_file($existing);
        $record->id = $existing->id;
        $record->timecreated = $existing->timecreated;
        $DB->update_record('local_asag_material', $record);
        return $record->id;
    }

    $record->timecreated = time();
    return $DB->insert_record('local_asag_material', $record);
}

function local_asag_delete_material($materialid, $courseid) {
    global $DB;

    $material = $DB->get_record('local_asag_material', array('id' => (int)$materialid, 'courseid' => (int)$courseid), '*', MUST_EXIST);
    local_asag_delete_material_file($material);
    $DB->delete_records('local_asag_material', array('id' => $material->id));
}

function local_asag_delete_material_file($material) {
    $fs = get_file_storage();
    $context = context_course::instance($material->courseid);
    $files = $fs->get_area_files($context->id, 'local_asag', 'material', $material->fileitemid, 'id', false);
    foreach ($files as $file) {
        $file->delete();
    }
}

function local_asag_build_curl_file_field($filepath, $mimetype, $filename) {
    if (class_exists('CURLFile')) {
        return new CURLFile($filepath, $mimetype, $filename);
    }

    return '@' . $filepath . ';type=' . $mimetype . ';filename=' . $filename;
}

function local_asag_api_multipart_post($path, $fields) {
    if (!local_asag_is_enabled()) {
        return array('ok' => false, 'status' => 0, 'error' => get_string('integrationdisabled', 'local_asag'), 'json' => null, 'body' => '');
    }

    $baseurl = local_asag_get_api_base_url();
    if ($baseurl === '') {
        return array('ok' => false, 'status' => 0, 'error' => get_string('missingapibaseurl', 'local_asag'), 'json' => null, 'body' => '');
    }

    $url = $baseurl . '/' . ltrim($path, '/');
    $timeout = local_asag_get_timeout();

    $headers = array('Accept: application/json', 'Expect:');
    $token = trim((string)get_config('local_asag', 'api_token'));
    if ($token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    if (!class_exists('CURLFile') && defined('CURLOPT_SAFE_UPLOAD')) {
        curl_setopt($ch, CURLOPT_SAFE_UPLOAD, false);
    }

    $responsebody = curl_exec($ch);
    $errno = curl_errno($ch);
    $curlerror = curl_error($ch);
    $httpcode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($responsebody === false || $errno) {
        return array('ok' => false, 'status' => 0, 'error' => get_string('curltransporterror', 'local_asag', (object)array('errno' => $errno, 'error' => $curlerror)), 'json' => null, 'body' => '');
    }

    $json = null;
    if ($responsebody !== '') {
        $decoded = json_decode($responsebody, true);
        if (is_array($decoded)) {
            $json = $decoded;
        }
    }

    $ok = ($httpcode >= 200 && $httpcode < 300);
    $error = '';

    if (!$ok) {
        if (is_array($json) && !empty($json['detail'])) {
            $error = is_array($json['detail']) ? json_encode($json['detail']) : $json['detail'];
            $error = 'HTTP ' . $httpcode . ': ' . $error;
        } else if (trim($responsebody) !== '') {
            $error = 'HTTP ' . $httpcode . ': ' . trim($responsebody);
        } else {
            $error = 'HTTP ' . $httpcode;
        }
    }

    return array('ok' => $ok, 'status' => $httpcode, 'error' => $error, 'json' => $json, 'body' => $responsebody);
}

function local_asag_sync_pending_materials($courseid) {
    global $DB;

    $materials = $DB->get_records('local_asag_material', array('courseid' => (int)$courseid), 'id ASC');
    $results = array('ok' => true, 'errors' => array(), 'synced' => 0);

    foreach ($materials as $material) {
        if ($material->syncstatus === 'synced') {
            continue;
        }

        $syncresult = local_asag_sync_single_material($material);
        if ($syncresult['ok']) {
            $results['synced']++;
        } else {
            $results['ok'] = false;
            $results['errors'][] = $syncresult['error'];
        }
    }

    return $results;
}

function local_asag_sync_single_material($material) {
    global $DB;

    $context = context_course::instance($material->courseid);
    $fs = get_file_storage();
    $files = $fs->get_area_files($context->id, 'local_asag', 'material', $material->fileitemid, 'id', false);
    $storedfile = reset($files);

    if (!$storedfile) {
        $material->syncstatus = 'failed';
        $material->lasterror = get_string('storedfilenotfound', 'local_asag');
        $material->timemodified = time();
        $DB->update_record('local_asag_material', $material);
        return array('ok' => false, 'error' => $material->lasterror);
    }

    $tmpdir = make_temp_directory('local_asag');
    $tmppath = $tmpdir . DIRECTORY_SEPARATOR . 'material_' . $material->id . '.pdf';
    $storedfile->copy_content_to($tmppath);

    $exclude = trim((string)$material->exclude_title_patterns_json);
    if ($exclude === '') {
        $exclude = '[]';
    }

    $mimetype = trim((string)$material->mimetype);
    if ($mimetype === '') {
        $mimetype = 'application/pdf';
    }

    $fields = array(
        'external_material_id' => (string)$material->externalmaterialid,
        'source_type' => (string)$material->source_type,
        'priority' => (string)$material->priorityvalue,
        'is_primary' => $material->isprimary ? 'true' : 'false',
        'start_page' => (string)$material->startpage,
        'end_page' => (string)$material->endpage,
        'exclude_title_patterns_json' => $exclude,
        'file' => local_asag_build_curl_file_field($tmppath, $mimetype, $material->filename),
    );

    $result = local_asag_api_multipart_post(
        '/api/v1/courses/' . (int)$material->courseid . '/materials',
        $fields
    );

    @unlink($tmppath);

    if (!$result['ok']) {
        $material->syncstatus = 'failed';
        $material->lasterror = $result['error'];
        $material->remotejson = $result['body'];
        $material->timemodified = time();
        $DB->update_record('local_asag_material', $material);
        return array('ok' => false, 'error' => $material->lasterror);
    }

    $material->syncstatus = 'synced';
    $material->lasterror = '';
    $material->remotejson = $result['body'];
    $material->timemodified = time();
    $DB->update_record('local_asag_material', $material);

    return array('ok' => true, 'error' => '');
}


function local_asag_get_course_quizzes($courseid) {
    global $DB;

    $sql = "SELECT q.id AS quizid,
                   q.name AS quizname,
                   q.name AS name,
                   cm.id AS cmid
              FROM {quiz} q
              JOIN {course_modules} cm ON cm.instance = q.id
              JOIN {modules} m ON m.id = cm.module
             WHERE cm.course = ?
               AND m.name = ?
          ORDER BY cm.id ASC";

    return $DB->get_records_sql($sql, array((int)$courseid, 'quiz'));
}

function local_asag_get_quiz($quizid, $courseid) {
    global $DB;

    $sql = "SELECT q.*, cm.id AS cmid
              FROM {quiz} q
              JOIN {course_modules} cm ON cm.instance = q.id
              JOIN {modules} m ON m.id = cm.module
             WHERE q.id = ?
               AND cm.course = ?
               AND m.name = ?";

    return $DB->get_record_sql($sql, array((int)$quizid, (int)$courseid, 'quiz'), MUST_EXIST);
}

function local_asag_get_quiz_essay_questions($quizid) {
    global $DB;

    $sql = "SELECT qs.slot,
                   qs.page,
                   qs.maxmark,
                   q.id AS questionid,
                   q.id AS id,
                   q.name,
                   q.questiontext,
                   q.defaultmark,
                   q.qtype
              FROM {quiz_slots} qs
              JOIN {question} q ON q.id = qs.questionid
             WHERE qs.quizid = ?
               AND q.qtype = ?
          ORDER BY qs.slot ASC";

    return $DB->get_records_sql($sql, array((int)$quizid, 'essay'));
}

function local_asag_get_qcard($quizid, $questionid) {
    global $DB;

    return $DB->get_record('local_asag_qcard', array(
        'quizid' => (int)$quizid,
        'questionid' => (int)$questionid
    ));
}

function local_asag_get_question_card($questionid) {
    global $DB;

    return $DB->get_record('local_asag_qcard', array(
        'questionid' => (int)$questionid
    ));
}

function local_asag_get_qcards_for_quiz($quizid) {
    global $DB;

    return $DB->get_records('local_asag_qcard', array(
        'quizid' => (int)$quizid
    ), 'id ASC');
}


function local_asag_decode_source_scope_json($jsontext) {
    $jsontext = trim((string)$jsontext);
    if ($jsontext === '') {
        return array();
    }

    $decoded = json_decode($jsontext, true);
    if (!is_array($decoded)) {
        return array();
    }

    $clean = array();
    foreach ($decoded as $value) {
        $value = trim((string)$value);
        if ($value !== '') {
            $clean[] = $value;
        }
    }

    return array_values(array_unique($clean));
}

function local_asag_normalize_source_scope_json($sourceids) {
    if (empty($sourceids)) {
        return '[]';
    }

    if (!is_array($sourceids)) {
        $sourceids = preg_split('/\s*,\s*/', trim((string)$sourceids));
    }

    $clean = array();
    foreach ($sourceids as $value) {
        $value = trim((string)$value);
        if ($value !== '') {
            $clean[] = $value;
        }
    }

    $clean = array_values(array_unique($clean));
    return json_encode($clean);
}


function local_asag_save_qcard($courseid, $quizid, $questionid, $data) {
    global $DB;

    $existing = local_asag_get_qcard($quizid, $questionid);
    $now = time();

    $record = new stdClass();
    $record->courseid = (int)$courseid;
    $record->quizid = (int)$quizid;
    $record->questionid = (int)$questionid;
    $record->externalquestionid = (string)$questionid;
    $record->questiontype = !empty($data['questiontype']) ? trim((string)$data['questiontype']) : 'definition';
    $record->referenceanswer = !empty($data['referenceanswer']) ? trim((string)$data['referenceanswer']) : '';
    $record->maxscore = !empty($data['maxscore']) ? (float)$data['maxscore'] : 0.0;
    $record->sourcescopejson = local_asag_normalize_source_scope_json(
        isset($data['sourcescope']) ? $data['sourcescope'] : array()
    );
    $record->syncstatus = 'draft';
    $record->remotejson = '';
    $record->lasterror = '';
    $record->timemodified = $now;

    if ($existing) {
        $record->id = $existing->id;
        $record->timecreated = $existing->timecreated;
        $DB->update_record('local_asag_qcard', $record);
        return $record->id;
    }

    $record->timecreated = $now;
    return $DB->insert_record('local_asag_qcard', $record);
}


function local_asag_delete_qcard($quizid, $questionid) {
    global $DB;

    $DB->delete_records('local_asag_qcard', array(
        'quizid' => (int)$quizid,
        'questionid' => (int)$questionid
    ));
}


function local_asag_get_question_text($questionid) {
    global $DB;

    $question = $DB->get_record('question', array(
        'id' => (int)$questionid
    ), 'id, questiontext', MUST_EXIST);

    return trim(strip_tags($question->questiontext));
}


function local_asag_sync_qcard($courseid, $quizid, $questionid) {
    global $DB;

    $qcard = local_asag_get_qcard($quizid, $questionid);
    if (!$qcard) {
        return array(
            'ok' => false,
            'status' => 0,
            'error' => get_string('teachercardnotfound', 'local_asag'),
            'json' => null,
            'body' => ''
        );
    }

    $source_scope = local_asag_decode_source_scope_json($qcard->sourcescopejson);

    $externalquestionid = (string)$questionid;
    if (!empty($qcard->externalquestionid)) {
        $externalquestionid = $qcard->externalquestionid;
    }

    $payload = array(
        'question_text' => local_asag_get_question_text($questionid),
        'question_type' => $qcard->questiontype,
        'reference_answer' => $qcard->referenceanswer,
        'max_score' => (float)$qcard->maxscore,
        'status' => 'active',
        'source_scope' => $source_scope
    );

    $result = local_asag_api_request(
        'PUT',
        '/api/v1/courses/' . (int)$courseid . '/questions/' . $externalquestionid,
        $payload
    );

    $qcard->syncstatus = $result['ok'] ? 'synced' : 'failed';
    $qcard->remotejson = $result['body'];
    $qcard->lasterror = $result['ok'] ? '' : $result['error'];
    $qcard->timemodified = time();
    $DB->update_record('local_asag_qcard', $qcard);

    return $result;
}


function local_asag_sync_all_qcards($courseid, $quizid) {
    $qcards = local_asag_get_qcards_for_quiz($quizid);

    $result = array(
        'ok' => true,
        'errors' => array(),
        'synced' => 0
    );

    foreach ($qcards as $qcard) {
        $sync = local_asag_sync_qcard($courseid, $quizid, $qcard->questionid);
        if ($sync['ok']) {
            $result['synced']++;
        } else {
            $result['ok'] = false;
            $result['errors'][] = $sync['error'];
        }
    }

    return $result;
}


function local_asag_attempt_result_table_exists() {
    global $DB;

    $dbman = $DB->get_manager();
    $table = new xmldb_table('local_asag_attempt_result');
    return $dbman->table_exists($table);
}

function local_asag_get_quiz_attempts($quizid) {
    global $DB;

    $sql = "SELECT qa.id AS attemptid,
                   qa.quiz,
                   qa.userid,
                   qa.attempt,
                   qa.state,
                   qa.timestart,
                   qa.timefinish,
                   u.firstname,
                   u.lastname,
                   u.username
              FROM {quiz_attempts} qa
              JOIN {user} u ON u.id = qa.userid
             WHERE qa.quiz = ?
               AND qa.state IN (?, ?)
          ORDER BY qa.id DESC";

    return $DB->get_records_sql($sql, array((int)$quizid, 'finished', 'overdue'));
}

function local_asag_get_quiz_attempt($attemptid, $quizid) {
    global $DB;

    return $DB->get_record('quiz_attempts', array(
        'id' => (int)$attemptid,
        'quiz' => (int)$quizid
    ), '*', MUST_EXIST);
}

function local_asag_get_attempt_essay_answers($attemptid) {
    global $DB;

    $sql = "SELECT qa.slot,
                   qa.maxmark AS maxmark,
                   q.id AS questionid,
                   q.name,
                   q.questiontext,
                   q.defaultmark,
                   (
                       SELECT qasd.value
                         FROM {question_attempt_steps} qas
                         JOIN {question_attempt_step_data} qasd
                           ON qasd.attemptstepid = qas.id
                        WHERE qas.questionattemptid = qa.id
                          AND qasd.name = ?
                     ORDER BY qas.sequencenumber DESC, qas.id DESC
                        LIMIT 1
                   ) AS answertext
              FROM {quiz_attempts} quiza
              JOIN {question_attempts} qa
                ON qa.questionusageid = quiza.uniqueid
              JOIN {question} q
                ON q.id = qa.questionid
             WHERE quiza.id = ?
               AND q.qtype = ?
          ORDER BY qa.slot ASC";

    return $DB->get_records_sql($sql, array('answer', (int)$attemptid, 'essay'));
}

function local_asag_get_attempt_result($attemptid, $questionid) {
    global $DB;

    if (!local_asag_attempt_result_table_exists()) {
        return false;
    }

    return $DB->get_record('local_asag_attempt_result', array(
        'attemptid' => (int)$attemptid,
        'questionid' => (int)$questionid
    ));
}

function local_asag_get_attempt_results($attemptid) {
    global $DB;

    if (!local_asag_attempt_result_table_exists()) {
        return array();
    }

    $records = $DB->get_records('local_asag_attempt_result', array(
        'attemptid' => (int)$attemptid
    ), 'questionid ASC');

    $byquestion = array();
    foreach ($records as $record) {
        $byquestion[(int)$record->questionid] = $record;
    }

    return $byquestion;
}

function local_asag_extract_grading_payload($apiresult) {
    $json = isset($apiresult['json']) && is_array($apiresult['json']) ? $apiresult['json'] : array();

    if (isset($json['result']) && is_array($json['result'])) {
        $row = $json['result'];
    } else {
        $row = $json;
    }

    $resultjson = array();
    if (isset($row['result_json'])) {
        if (is_array($row['result_json'])) {
            $resultjson = $row['result_json'];
        } else if (is_string($row['result_json'])) {
            $decoded = json_decode($row['result_json'], true);
            if (is_array($decoded)) {
                $resultjson = $decoded;
            }
        }
    }

    if (empty($resultjson)) {
        $resultjson = $row;
    }

    return array(
        'submissionid' => isset($row['submission_id']) ? (string)$row['submission_id'] : '',
        'questionversionid' => isset($row['question_version_id']) ? (string)$row['question_version_id'] : '',
        'kbversionid' => isset($row['kb_version_id']) ? (string)$row['kb_version_id'] : '',
        'score' => isset($row['score']) ? (float)$row['score'] : (isset($resultjson['score']) ? (float)$resultjson['score'] : null),
        'maxscore' => isset($row['max_score']) ? (float)$row['max_score'] : (isset($resultjson['max_score']) ? (float)$resultjson['max_score'] : null),
        'rawscore' => isset($row['raw_score']) ? (float)$row['raw_score'] : (isset($resultjson['raw_score']) ? (float)$resultjson['raw_score'] : null),
        'feedback' => isset($row['feedback']) ? (string)$row['feedback'] : (isset($resultjson['feedback']) ? (string)$resultjson['feedback'] : ''),
        'llmcomment' => isset($row['llm_comment']) ? (string)$row['llm_comment'] : (isset($resultjson['llm_comment']) ? (string)$resultjson['llm_comment'] : ''),
        'scorerversion' => isset($row['scorer_version']) ? (string)$row['scorer_version'] : (isset($resultjson['scorer_version']) ? (string)$resultjson['scorer_version'] : ''),
        'resultjson' => json_encode($resultjson)
    );
}

function local_asag_save_attempt_result($courseid, $quizid, $attemptid, $questionid, $externalattemptid, $studentid, $result) {
    global $DB;

    if (!local_asag_attempt_result_table_exists()) {
        return 0;
    }

    $existing = local_asag_get_attempt_result($attemptid, $questionid);
    $parsed = local_asag_extract_grading_payload($result);
    $now = time();

    $record = new stdClass();
    $record->courseid = (int)$courseid;
    $record->quizid = (int)$quizid;
    $record->attemptid = (int)$attemptid;
    $record->questionid = (int)$questionid;
    $record->externalattemptid = (string)$externalattemptid;
    $record->studentid = (string)$studentid;
    $record->submissionid = $parsed['submissionid'];
    $record->questionversionid = $parsed['questionversionid'];
    $record->kbversionid = $parsed['kbversionid'];
    $record->score = $parsed['score'];
    $record->maxscore = $parsed['maxscore'];
    $record->rawscore = $parsed['rawscore'];
    $record->feedback = $parsed['feedback'];
    $record->llmcomment = $parsed['llmcomment'];
    $record->scorerversion = $parsed['scorerversion'];
    $record->resultjson = $parsed['resultjson'];
    $record->responsejson = $result['body'];
    $record->syncstatus = $result['ok'] ? 'synced' : 'failed';
    $record->lasterror = $result['ok'] ? '' : $result['error'];
    $record->timemodified = $now;

    // Re-grading replaces the previous local ASAG calculation and resets manual confirmation.
    $record->confirmed = 0;
    $record->confirmedscore = null;
    $record->teachercomment = '';
    $record->timeconfirmed = 0;

    if ($existing) {
        $record->id = $existing->id;
        $record->timecreated = $existing->timecreated;
        $DB->update_record('local_asag_attempt_result', $record);
        return $record->id;
    }

    $record->timecreated = $now;
    return $DB->insert_record('local_asag_attempt_result', $record);
}

function local_asag_grade_attempt($courseid, $quizid, $attemptid) {
    $attempt = local_asag_get_quiz_attempt($attemptid, $quizid);
    $answers = local_asag_get_attempt_essay_answers($attemptid);

    if (!local_asag_attempt_result_table_exists()) {
        return array(
            'ok' => false,
            'errors' => array(get_string('attemptresulttablenotfound', 'local_asag')),
            'graded' => 0
        );
    }

    $result = array(
        'ok' => true,
        'errors' => array(),
        'graded' => 0
    );

    foreach ($answers as $answer) {
        $questionid = (int)$answer->questionid;
        $qcard = local_asag_get_question_card($questionid);

        if (!$qcard) {
            $result['ok'] = false;
            $result['errors'][] = get_string('teachercardnotfoundforquestion', 'local_asag', $questionid);
            continue;
        }

        $externalquestionid = !empty($qcard->externalquestionid) ? $qcard->externalquestionid : (string)$questionid;
        $externalattemptid = (string)$attemptid . '_' . (string)$questionid;
        $studentid = (string)$attempt->userid;
        $answertext = local_asag_html_to_text($answer->answertext);

        $payload = array(
            'external_course_id' => (string)$courseid,
            'external_question_id' => (string)$externalquestionid,
            'external_attempt_id' => $externalattemptid,
            'student_id' => $studentid,
            'answer_text' => $answertext,
            'allow_cached' => false
        );

        $grading = local_asag_api_request(
            'POST',
            '/api/v1/grading',
            $payload,
            local_asag_get_grading_timeout()
        );

        local_asag_save_attempt_result(
            $courseid,
            $quizid,
            $attemptid,
            $questionid,
            $externalattemptid,
            $studentid,
            $grading
        );

        if ($grading['ok']) {
            $result['graded']++;
        } else {
            $result['ok'] = false;
            $result['errors'][] = get_string('questiongradingerror', 'local_asag', (object)array('questionid' => $questionid, 'error' => $grading['error']));
        }
    }

    return $result;
}

function local_asag_html_to_text($html) {
    $text = trim((string)$html);
    $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
    $text = strip_tags($text);
    $text = preg_replace('/\s+/u', ' ', $text);
    return trim($text);
}

function local_asag_confirm_attempt_result($resultid, $confirmedscore, $teachercomment) {
    global $CFG, $DB, $USER;

    require_once($CFG->dirroot . '/question/engine/lib.php');
    require_once($CFG->dirroot . '/mod/quiz/locallib.php');

    $result = $DB->get_record('local_asag_attempt_result', array('id' => (int)$resultid), '*', MUST_EXIST);
    $quiz = $DB->get_record('quiz', array('id' => (int)$result->quizid), '*', MUST_EXIST);
    $attempt = local_asag_get_quiz_attempt($result->attemptid, $result->quizid);
    $answers = local_asag_get_attempt_essay_answers($result->attemptid);

    $slot = null;
    $maxmark = null;

    foreach ($answers as $answer) {
        if ((int)$answer->questionid === (int)$result->questionid) {
            $slot = (int)$answer->slot;
            if (isset($answer->maxmark)) {
                $maxmark = (float)$answer->maxmark;
            }
            break;
        }
    }

    if ($slot === null) {
        throw new moodle_exception(get_string('questionslotnotfound', 'local_asag'));
    }

    $score = (float)$confirmedscore;
    if ($score < 0) {
        $score = 0.0;
    }
    if ($maxmark !== null && $maxmark > 0 && $score > $maxmark) {
        $score = $maxmark;
    }

    $comment = trim((string)$teachercomment);
    if ($comment === '') {
        $comment = trim((string)$result->feedback);
    }

    $transaction = $DB->start_delegated_transaction();

    $quba = question_engine::load_questions_usage_by_activity($attempt->uniqueid);
    $quba->manual_grade($slot, $comment, $score, FORMAT_HTML);
    question_engine::save_questions_usage_by_activity($quba);

    $attempt->sumgrades = $quba->get_total_mark();
    $attempt->timemodified = time();
    $DB->update_record('quiz_attempts', $attempt);

    quiz_save_best_grade($quiz, $attempt->userid);

    $result->confirmed = 1;
    $result->confirmedscore = $score;
    $result->teachercomment = $comment;
    $result->timeconfirmed = time();
    $result->timemodified = time();
    $DB->update_record('local_asag_attempt_result', $result);

    $transaction->allow_commit();

    return true;
}

