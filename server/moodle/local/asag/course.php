<?php
require_once('../../config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/local/asag/locallib.php');

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$deleteid = optional_param('deleteid', 0, PARAM_INT);

$course = $DB->get_record('course', array('id' => $id), '*', MUST_EXIST);
require_login($course);

$context = context_course::instance($course->id);
require_capability('local/asag:viewcoursepage', $context);

local_asag_ensure_course_record($course->id);

$PAGE->set_url('/local/asag/course.php', array('id' => $course->id));
$PAGE->set_context($context);
$PAGE->set_course($course);
$PAGE->set_pagelayout('course');
$PAGE->set_title(get_string('coursepageheading', 'local_asag'));
$PAGE->set_heading(format_string($course->fullname));

$messages = array();
$apistatus = null;
$coursestatus = null;

if ($action !== '') {
    require_sesskey();

    if ($action === 'ping') {
        $apistatus = local_asag_ping_api();
        if ($apistatus['ok']) {
            $messages[] = array('type' => 'notifysuccess', 'text' => get_string('pingapisuccess', 'local_asag'));
        } else {
            $messages[] = array('type' => 'notifyproblem', 'text' => get_string('pingapifailed', 'local_asag') . ' ' . s($apistatus['error']));
        }

    } else if ($action === 'synccourse') {
        require_capability('local/asag:managematerials', $context);
        $result = local_asag_sync_course($course);
        if ($result['ok']) {
            $messages[] = array('type' => 'notifysuccess', 'text' => get_string('synccoursesuccess', 'local_asag'));
        } else {
            $messages[] = array('type' => 'notifyproblem', 'text' => get_string('synccoursefailed', 'local_asag') . ' ' . s($result['error']));
        }
        $coursestatus = local_asag_fetch_course_status($course->id);

    } else if ($action === 'refreshstatus') {
        $coursestatus = local_asag_fetch_course_status($course->id);
        if (!$coursestatus['ok']) {
            $messages[] = array('type' => 'notifyproblem', 'text' => get_string('statusfetchfailed', 'local_asag') . ' ' . s($coursestatus['error']));
        }

    } else if ($action === 'savematerial') {
        require_capability('local/asag:managematerials', $context);

        $data = array(
            'externalmaterialid' => trim(required_param('externalmaterialid', PARAM_RAW_TRIMMED)),
            'source_type' => trim(optional_param('source_type', 'manual', PARAM_RAW_TRIMMED)),
            'priorityvalue' => optional_param('priorityvalue', '1.0', PARAM_RAW_TRIMMED),
            'isprimary' => optional_param('isprimary', 0, PARAM_INT),
            'startpage' => optional_param('startpage', 0, PARAM_INT),
            'endpage' => optional_param('endpage', 0, PARAM_INT),
            'exclude_title_patterns_json' => optional_param('exclude_title_patterns_json', '[]', PARAM_RAW_TRIMMED),
        );

        try {
            local_asag_save_material($course, $data, isset($_FILES['materialfile']) ? $_FILES['materialfile'] : null);
            $messages[] = array('type' => 'notifysuccess', 'text' => get_string('materialsaved', 'local_asag'));
        } catch (Exception $e) {
            $messages[] = array('type' => 'notifyproblem', 'text' => get_string('materialsavefailed', 'local_asag') . ' ' . s($e->getMessage()));
        }

    } else if ($action === 'deletematerial') {
        require_capability('local/asag:managematerials', $context);
        try {
            local_asag_delete_material($deleteid, $course->id);
            $messages[] = array('type' => 'notifysuccess', 'text' => get_string('materialdeleted', 'local_asag'));
        } catch (Exception $e) {
            $messages[] = array('type' => 'notifyproblem', 'text' => get_string('materialdeletefailed', 'local_asag') . ' ' . s($e->getMessage()));
        }

    } else if ($action === 'syncmaterials') {
        require_capability('local/asag:managematerials', $context);
        $sync = local_asag_sync_pending_materials($course->id);
        if ($sync['ok']) {
            $messages[] = array('type' => 'notifysuccess', 'text' => get_string('materialsyncsuccess', 'local_asag'));
        } else {
            $messages[] = array('type' => 'notifyproblem', 'text' => get_string('materialsyncfailed', 'local_asag') . ' ' . s(implode(' | ', $sync['errors'])));
        }

    } else if ($action === 'reindex') {
        require_capability('local/asag:managematerials', $context);
        $sync = local_asag_sync_pending_materials($course->id);
        if (!$sync['ok']) {
            $messages[] = array('type' => 'notifyproblem', 'text' => get_string('materialsyncfailed', 'local_asag') . ' ' . s(implode(' | ', $sync['errors'])));
        } else {
            $result = local_asag_reindex_course($course->id);
            if ($result['ok']) {
                $messages[] = array('type' => 'notifysuccess', 'text' => get_string('reindexsuccess', 'local_asag'));
            } else {
                $messages[] = array('type' => 'notifyproblem', 'text' => get_string('reindexfailed', 'local_asag') . ' ' . s($result['error']));
            }
        }
        $coursestatus = local_asag_fetch_course_status($course->id);
    }
}

if ($apistatus === null) {
    $apistatus = local_asag_ping_api();
}
if ($coursestatus === null) {
    $coursestatus = local_asag_fetch_course_status($course->id);
}

$courserecord = local_asag_get_course_record($course->id);
$materials = local_asag_get_materials($course->id);
$quizzes = local_asag_get_course_quizzes($course->id);

$backurl = new moodle_url('/course/view.php', array('id' => $course->id));
$baseurl = new moodle_url('/local/asag/course.php', array('id' => $course->id));

$pingurl = new moodle_url('/local/asag/course.php', array(
    'id' => $course->id,
    'action' => 'ping',
    'sesskey' => sesskey()
));
$syncurl = new moodle_url('/local/asag/course.php', array(
    'id' => $course->id,
    'action' => 'synccourse',
    'sesskey' => sesskey()
));
$statusurl = new moodle_url('/local/asag/course.php', array(
    'id' => $course->id,
    'action' => 'refreshstatus',
    'sesskey' => sesskey()
));
$syncmaterialsurl = new moodle_url('/local/asag/course.php', array(
    'id' => $course->id,
    'action' => 'syncmaterials',
    'sesskey' => sesskey()
));
$reindexurl = new moodle_url('/local/asag/course.php', array(
    'id' => $course->id,
    'action' => 'reindex',
    'sesskey' => sesskey()
));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('coursepageheading', 'local_asag'));
echo html_writer::tag(
    'div',
    html_writer::link($backurl, '&larr; ' . format_string($course->fullname)),
    array('style' => 'margin-bottom: 12px;')
);

foreach ($messages as $message) {
    echo $OUTPUT->notification($message['text'], $message['type']);
}

echo $OUTPUT->box_start('generalbox');
echo html_writer::tag('h3', get_string('currentcourse', 'local_asag'));
echo html_writer::tag('p', get_string('courseid', 'local_asag') . ': ' . (int)$course->id);
echo html_writer::tag('p', get_string('coursefullname', 'local_asag') . ': ' . format_string($course->fullname));
if ($courserecord) {
    echo html_writer::tag('p', get_string('syncstatus', 'local_asag') . ': ' . s($courserecord->syncstatus));
    echo html_writer::tag('p', get_string('lasterror', 'local_asag') . ': ' . s($courserecord->lasterror));
}
echo $OUTPUT->box_end();

echo $OUTPUT->box_start('generalbox');
echo html_writer::tag('h3', get_string('actions', 'local_asag'));
echo $OUTPUT->single_button($pingurl, get_string('pingapi', 'local_asag'), 'post');
echo $OUTPUT->single_button($syncurl, get_string('synccourse', 'local_asag'), 'post');
echo $OUTPUT->single_button($statusurl, get_string('refreshstatus', 'local_asag'), 'post');
echo $OUTPUT->single_button($syncmaterialsurl, get_string('syncmaterials', 'local_asag'), 'post');
echo $OUTPUT->single_button($reindexurl, get_string('reindexcourse', 'local_asag'), 'post');
echo $OUTPUT->box_end();

echo $OUTPUT->box_start('generalbox');
echo html_writer::tag('h3', get_string('apistatus', 'local_asag'));
if ($apistatus['ok']) {
    echo html_writer::tag('pre', s($apistatus['body']));
} else {
    echo html_writer::tag('p', s($apistatus['error']));
}
echo $OUTPUT->box_end();

echo $OUTPUT->box_start('generalbox');
echo html_writer::tag('h3', get_string('coursestatus', 'local_asag'));
if ($coursestatus['ok']) {
    echo html_writer::tag('pre', s($coursestatus['body']));
} else {
    echo html_writer::tag('p', s($coursestatus['error']));
}
echo $OUTPUT->box_end();

echo $OUTPUT->box_start('generalbox');
echo html_writer::tag('h3', get_string('materialsection', 'local_asag'));
echo html_writer::tag('p', get_string('materialuploadhelp', 'local_asag'));

echo html_writer::start_tag('form', array(
    'action' => $baseurl,
    'method' => 'post',
    'enctype' => 'multipart/form-data'
));
echo html_writer::empty_tag('input', array('type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()));
echo html_writer::empty_tag('input', array('type' => 'hidden', 'name' => 'action', 'value' => 'savematerial'));

echo html_writer::tag('p', get_string('externalmaterialid', 'local_asag') . '<br />' .
    html_writer::empty_tag('input', array('type' => 'text', 'name' => 'externalmaterialid', 'size' => 40)));

echo html_writer::tag('p', get_string('choosefile', 'local_asag') . '<br />' .
    html_writer::empty_tag('input', array('type' => 'file', 'name' => 'materialfile', 'accept' => '.pdf,application/pdf')));

echo html_writer::tag('p', get_string('sourcetype', 'local_asag') . '<br />' .
    html_writer::empty_tag('input', array('type' => 'text', 'name' => 'source_type', 'value' => 'manual', 'size' => 20)));

echo html_writer::tag('p', get_string('priorityvalue', 'local_asag') . '<br />' .
    html_writer::empty_tag('input', array('type' => 'text', 'name' => 'priorityvalue', 'value' => '1.0', 'size' => 10)));

echo html_writer::tag(
    'p',
    html_writer::empty_tag('input', array('type' => 'checkbox', 'name' => 'isprimary', 'value' => 1, 'checked' => 'checked')) .
    ' ' . get_string('isprimary', 'local_asag')
);

echo html_writer::tag('p', get_string('startpage', 'local_asag') . '<br />' .
    html_writer::empty_tag('input', array('type' => 'text', 'name' => 'startpage', 'value' => '0', 'size' => 10)));

echo html_writer::tag('p', get_string('endpage', 'local_asag') . '<br />' .
    html_writer::empty_tag('input', array('type' => 'text', 'name' => 'endpage', 'value' => '0', 'size' => 10)));

echo html_writer::tag('p', get_string('excludepatterns', 'local_asag') . '<br />' .
    html_writer::tag('textarea', '[]', array('name' => 'exclude_title_patterns_json', 'rows' => 4, 'cols' => 60)));

echo html_writer::tag('p', html_writer::empty_tag('input', array(
    'type' => 'submit',
    'value' => get_string('addmaterial', 'local_asag')
)));

echo html_writer::end_tag('form');
echo $OUTPUT->box_end();

echo $OUTPUT->box_start('generalbox');
echo html_writer::tag('h3', get_string('materialsection', 'local_asag'));

if (empty($materials)) {
    echo html_writer::tag('p', get_string('nomaterials', 'local_asag'));
} else {
    $table = new html_table();
    $table->head = array(
        get_string('externalmaterialid', 'local_asag'),
        get_string('filename', 'local_asag'),
        get_string('sourcetype', 'local_asag'),
        get_string('priorityvalue', 'local_asag'),
        get_string('startpage', 'local_asag'),
        get_string('endpage', 'local_asag'),
        get_string('syncstatus', 'local_asag'),
        get_string('lasterror', 'local_asag'),
        get_string('actions', 'local_asag'),
    );

    foreach ($materials as $material) {
        $deleteurl = new moodle_url('/local/asag/course.php', array(
            'id' => $course->id,
            'action' => 'deletematerial',
            'deleteid' => $material->id,
            'sesskey' => sesskey(),
        ));

        $table->data[] = array(
            s($material->externalmaterialid),
            s($material->filename),
            s($material->source_type),
            s($material->priorityvalue),
            (int)$material->startpage,
            (int)$material->endpage,
            s($material->syncstatus),
            s($material->lasterror),
            $OUTPUT->single_button($deleteurl, get_string('deletematerial', 'local_asag'), 'post')
        );
    }

    echo html_writer::table($table);
}
echo $OUTPUT->box_end();

echo $OUTPUT->box_start('generalbox');
echo html_writer::tag('h3', get_string('quizteachercards', 'local_asag'));

if (empty($quizzes)) {
    echo html_writer::tag('p', get_string('noquizzesfound', 'local_asag'));
} else {
    $table = new html_table();
    $table->head = array(
        get_string('quizname', 'local_asag'),
        get_string('actions', 'local_asag')
    );

    foreach ($quizzes as $quiz) {
        $quizurl = new moodle_url('/local/asag/quiz.php', array(
            'id' => $course->id,
            'quizid' => $quiz->quizid
        ));

        $table->data[] = array(
            s(!empty($quiz->quizname) ? $quiz->quizname : $quiz->name),
            html_writer::link($quizurl, get_string('openquestioncards', 'local_asag'))
        );
    }

    echo html_writer::table($table);
}
echo $OUTPUT->box_end();

echo $OUTPUT->footer();