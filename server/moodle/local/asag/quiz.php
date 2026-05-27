<?php
require_once('../../config.php');
require_once($CFG->dirroot . '/mod/quiz/lib.php');
require_once($CFG->dirroot . '/local/asag/locallib.php');

$id = required_param('id', PARAM_INT);         // course id
$quizid = required_param('quizid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$questionid = optional_param('questionid', 0, PARAM_INT);

$course = $DB->get_record('course', array('id' => $id), '*', MUST_EXIST);
$quiz = $DB->get_record('quiz', array('id' => $quizid, 'course' => $course->id), '*', MUST_EXIST);

require_login($course);

$context = context_course::instance($course->id);
require_capability('local/asag:viewcoursepage', $context);

$PAGE->set_url('/local/asag/quiz.php', array('id' => $course->id, 'quizid' => $quiz->id));
$PAGE->set_context($context);
$PAGE->set_course($course);
$PAGE->set_pagelayout('course');
$PAGE->set_title(get_string('quizteachercards', 'local_asag'));
$PAGE->set_heading(format_string($course->fullname));

$messages = array();

if ($action !== '') {
    require_sesskey();
    require_capability('local/asag:managequestioncards', $context);

    if ($action === 'savecard') {
        $data = array(
            'questiontype' => required_param('questiontype', PARAM_RAW_TRIMMED),
            'referenceanswer' => required_param('referenceanswer', PARAM_RAW),
            'maxscore' => required_param('maxscore', PARAM_RAW_TRIMMED),
            'sourcescope' => optional_param_array('sourcescope', array(), PARAM_RAW_TRIMMED)
        );

        local_asag_save_qcard($course->id, $quiz->id, $questionid, $data);
        $messages[] = array('type' => 'notifysuccess', 'text' => get_string('qcardsaved', 'local_asag'));

    } else if ($action === 'deletecard') {
        local_asag_delete_qcard($quiz->id, $questionid);
        $messages[] = array('type' => 'notifysuccess', 'text' => get_string('qcarddeleted', 'local_asag'));

    } else if ($action === 'synccard') {
        $result = local_asag_sync_qcard($course->id, $quiz->id, $questionid);
        if ($result['ok']) {
            $messages[] = array('type' => 'notifysuccess', 'text' => get_string('qcardsyncsuccess', 'local_asag'));
        } else {
            $messages[] = array('type' => 'notifyproblem', 'text' => get_string('qcardsyncfailed', 'local_asag') . ' ' . s($result['error']));
        }

    } else if ($action === 'syncallcards') {
        $result = local_asag_sync_all_qcards($course->id, $quiz->id);
        if ($result['ok']) {
            $messages[] = array('type' => 'notifysuccess', 'text' => get_string('allqcardssyncsuccess', 'local_asag'));
        } else {
            $messages[] = array('type' => 'notifyproblem', 'text' => get_string('allqcardssyncfailed', 'local_asag') . ' ' . s(implode(' | ', $result['errors'])));
        }
    }
}

$essayquestions = local_asag_get_quiz_essay_questions($quiz->id);
$materials = local_asag_get_materials($course->id);

$backurl = new moodle_url('/local/asag/course.php', array('id' => $course->id));
$syncallurl = new moodle_url('/local/asag/quiz.php', array(
    'id' => $course->id,
    'quizid' => $quiz->id,
    'action' => 'syncallcards',
    'sesskey' => sesskey()
));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('quizteachercards', 'local_asag'));
echo html_writer::tag(
    'div',
    html_writer::link($backurl, '&larr; ' . format_string($course->fullname)),
    array('style' => 'margin-bottom: 12px;')
);
echo html_writer::tag('p', get_string('quizname', 'local_asag') . ': ' . format_string($quiz->name));

foreach ($messages as $message) {
    echo $OUTPUT->notification($message['text'], $message['type']);
}

echo $OUTPUT->box_start('generalbox');
echo html_writer::tag('h3', get_string('actions', 'local_asag'));
echo $OUTPUT->single_button($syncallurl, get_string('syncallsavedcards', 'local_asag'), 'post');
echo $OUTPUT->box_end();

if (empty($essayquestions)) {
    echo $OUTPUT->box_start('generalbox');
    echo html_writer::tag('p', get_string('noessayquestions', 'local_asag'));
    echo $OUTPUT->box_end();
    echo $OUTPUT->footer();
    exit;
}

foreach ($essayquestions as $question) {
    $qcard = local_asag_get_qcard($quiz->id, $question->id);

    $selectedsources = array();
    if ($qcard && trim($qcard->sourcescopejson) !== '') {
        $decoded = json_decode($qcard->sourcescopejson, true);
        if (is_array($decoded)) {
            $selectedsources = $decoded;
        }
    }

    echo $OUTPUT->box_start('generalbox');
    echo html_writer::tag('h3', get_string('question', 'local_asag') . ' #' . (int)$question->slot . ': ' . s($question->name));
    echo html_writer::tag('div', $question->questiontext);

    echo html_writer::start_tag('form', array(
        'action' => new moodle_url('/local/asag/quiz.php', array('id' => $course->id, 'quizid' => $quiz->id)),
        'method' => 'post'
    ));

    echo html_writer::empty_tag('input', array('type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()));
    echo html_writer::empty_tag('input', array('type' => 'hidden', 'name' => 'questionid', 'value' => $question->id));
    echo html_writer::empty_tag('input', array('type' => 'hidden', 'name' => 'action', 'value' => 'savecard'));

    echo html_writer::tag('p',
        get_string('questiontype', 'local_asag') . '<br />' .
        html_writer::select(
            array(
                'definition' => get_string('questiontype_definition', 'local_asag'),
                'comparison' => get_string('questiontype_comparison', 'local_asag'),
                'process' => get_string('questiontype_process', 'local_asag'),
                'enumeration' => get_string('questiontype_enumeration', 'local_asag')
            ),
            'questiontype',
            $qcard ? $qcard->questiontype : 'definition',
            false
        )
    );

    echo html_writer::tag('p',
        get_string('referenceanswer', 'local_asag') . '<br />' .
        html_writer::tag(
            'textarea',
            $qcard ? s($qcard->referenceanswer) : '',
            array('name' => 'referenceanswer', 'rows' => 8, 'cols' => 80)
        )
    );

    echo html_writer::tag('p',
        get_string('maxscore', 'local_asag') . '<br />' .
        html_writer::empty_tag('input', array(
            'type' => 'text',
            'name' => 'maxscore',
            'value' => $qcard ? s($qcard->maxscore) : s($question->defaultmark),
            'size' => 10
        ))
    );

    echo html_writer::tag('p', get_string('sourcescope', 'local_asag'));

    if (empty($materials)) {
        echo html_writer::tag('p', get_string('nomaterialsforselect', 'local_asag'));
    } else {
        foreach ($materials as $material) {
            $checked = in_array($material->externalmaterialid, $selectedsources) ? 'checked' : null;

            echo html_writer::tag(
                'div',
                html_writer::empty_tag('input', array(
                    'type' => 'checkbox',
                    'name' => 'sourcescope[]',
                    'value' => $material->externalmaterialid,
                    'checked' => $checked
                )) .
                ' ' . s($material->externalmaterialid) . ' (' . s($material->filename) . ')'
            );
        }

        echo html_writer::tag('p', get_string('sourcescopehelp', 'local_asag'));
    }

    echo html_writer::tag('p',
        html_writer::empty_tag('input', array(
            'type' => 'submit',
            'value' => get_string('saveteachercard', 'local_asag')
        ))
    );

    echo html_writer::end_tag('form');

    if ($qcard) {
        $synccardurl = new moodle_url('/local/asag/quiz.php', array(
            'id' => $course->id,
            'quizid' => $quiz->id,
            'questionid' => $question->id,
            'action' => 'synccard',
            'sesskey' => sesskey()
        ));

        $deletecardurl = new moodle_url('/local/asag/quiz.php', array(
            'id' => $course->id,
            'quizid' => $quiz->id,
            'questionid' => $question->id,
            'action' => 'deletecard',
            'sesskey' => sesskey()
        ));

        echo html_writer::tag('p', get_string('syncstatus', 'local_asag') . ': ' . s($qcard->syncstatus));
        echo html_writer::tag('p', get_string('lasterror', 'local_asag') . ': ' . s($qcard->lasterror));

        echo $OUTPUT->single_button($synccardurl, get_string('synccardtoasag', 'local_asag'), 'post');
        echo $OUTPUT->single_button($deletecardurl, get_string('deletecard', 'local_asag'), 'post');
    }

    echo $OUTPUT->box_end();
}

$attempts = local_asag_get_quiz_attempts($quiz->id);

echo $OUTPUT->box_start('generalbox');
echo html_writer::tag('h3', get_string('quizattempts', 'local_asag'));

if (empty($attempts)) {
    echo html_writer::tag('p', get_string('noattemptsfound', 'local_asag'));
} else {
    $table = new html_table();
    $table->head = array(
        get_string('attemptnumber', 'local_asag'),
        get_string('studentname', 'local_asag'),
        get_string('attemptstate', 'local_asag'),
        get_string('actions', 'local_asag')
    );

    foreach ($attempts as $attempt) {
        $attempturl = new moodle_url('/local/asag/attempt.php', array(
            'id' => $course->id,
            'quizid' => $quiz->id,
            'attemptid' => $attempt->attemptid
        ));

        $studentname = trim($attempt->firstname . ' ' . $attempt->lastname);
        if ($studentname === '') {
            $studentname = $attempt->username;
        }

        $table->data[] = array(
            (int)$attempt->attempt,
            s($studentname),
            s($attempt->state),
            html_writer::link($attempturl, get_string('openattemptgrading', 'local_asag'))
        );
    }

    echo html_writer::table($table);
}

echo $OUTPUT->box_end();

echo $OUTPUT->footer();