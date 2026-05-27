<?php
require_once('../../config.php');
require_once($CFG->dirroot . '/mod/quiz/lib.php');
require_once($CFG->dirroot . '/local/asag/locallib.php');

$id = required_param('id', PARAM_INT); // course id
$quizid = required_param('quizid', PARAM_INT);
$attemptid = required_param('attemptid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = $DB->get_record('course', array('id' => $id), '*', MUST_EXIST);
$quiz = local_asag_get_quiz($quizid, $course->id);
$attempt = local_asag_get_quiz_attempt($attemptid, $quiz->id);

require_login($course);

$context = context_course::instance($course->id);
require_capability('local/asag:gradeattempts', $context);

$PAGE->set_url('/local/asag/attempt.php', array(
    'id' => $course->id,
    'quizid' => $quiz->id,
    'attemptid' => $attempt->id
));
$PAGE->set_context($context);
$PAGE->set_course($course);
$PAGE->set_pagelayout('course');
$PAGE->set_title(get_string('attemptgrading', 'local_asag'));
$PAGE->set_heading(format_string($course->fullname));

$messages = array();

if ($action === 'gradeattempt') {
    require_sesskey();

    @set_time_limit(local_asag_get_grading_timeout() + 30);

    $grading = local_asag_grade_attempt($course->id, $quiz->id, $attempt->id);
    if ($grading['ok']) {
        $messages[] = array(
            'type' => 'notifysuccess',
            'text' => get_string('attemptgradingsuccess', 'local_asag')
        );
    } else {
        $messages[] = array(
            'type' => 'notifyproblem',
            'text' => get_string('attemptgradingfailed', 'local_asag') . ' ' . s(implode(' | ', $grading['errors']))
        );
    }

} else if ($action === 'confirmresult') {
    require_sesskey();

    $resultid = required_param('resultid', PARAM_INT);
    $confirmedscore = required_param('confirmedscore', PARAM_RAW_TRIMMED);
    $teachercomment = optional_param('teachercomment', '', PARAM_RAW);

    try {
        local_asag_confirm_attempt_result($resultid, $confirmedscore, $teachercomment);
        $messages[] = array(
            'type' => 'notifysuccess',
            'text' => get_string('confirmedresult', 'local_asag')
        );
    } catch (Exception $e) {
        $messages[] = array(
            'type' => 'notifyproblem',
            'text' => get_string('confirmresultfailed', 'local_asag') . ' ' . s($e->getMessage())
        );
    }
}

$answers = local_asag_get_attempt_essay_answers($attempt->id);
$results = local_asag_get_attempt_results($attempt->id);

$backurl = new moodle_url('/local/asag/quiz.php', array(
    'id' => $course->id,
    'quizid' => $quiz->id
));
$gradeurl = new moodle_url('/local/asag/attempt.php', array(
    'id' => $course->id,
    'quizid' => $quiz->id,
    'attemptid' => $attempt->id,
    'action' => 'gradeattempt',
    'sesskey' => sesskey()
));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('attemptgrading', 'local_asag'));
echo html_writer::tag(
    'div',
    html_writer::link($backurl, '&larr; ' . format_string($quiz->name)),
    array('style' => 'margin-bottom: 12px;')
);

foreach ($messages as $message) {
    echo $OUTPUT->notification($message['text'], $message['type']);
}

if (!local_asag_attempt_result_table_exists()) {
    echo $OUTPUT->notification(
        get_string('attemptresulttablenotfound', 'local_asag'),
        'notifyproblem'
    );
}

echo $OUTPUT->box_start('generalbox');
echo html_writer::tag('h3', get_string('attemptinfo', 'local_asag'));
echo html_writer::tag('p', get_string('quizname', 'local_asag') . ': ' . format_string($quiz->name));
echo html_writer::tag('p', get_string('attemptnumber', 'local_asag') . ': ' . (int)$attempt->attempt);
echo html_writer::tag('p', get_string('studentidlabel', 'local_asag') . ': ' . (int)$attempt->userid);
echo html_writer::tag('p', get_string('attemptstate', 'local_asag') . ': ' . s($attempt->state));
echo html_writer::tag('p', get_string('grading_timeout', 'local_asag') . ': ' . (int)local_asag_get_grading_timeout() . ' ' . get_string('seconds_short', 'local_asag'));
echo $OUTPUT->single_button($gradeurl, get_string('gradewithasag', 'local_asag'), 'post');
echo $OUTPUT->box_end();

if (empty($answers)) {
    echo $OUTPUT->box_start('generalbox');
    echo html_writer::tag('p', get_string('noessayanswers', 'local_asag'));
    echo $OUTPUT->box_end();
    echo $OUTPUT->footer();
    exit;
}

foreach ($answers as $answer) {
    $questionid = (int)$answer->questionid;
    $resultrecord = isset($results[$questionid]) ? $results[$questionid] : null;
    $qcard = local_asag_get_question_card($questionid);

    echo $OUTPUT->box_start('generalbox');
    echo html_writer::tag('h3', get_string('question', 'local_asag') . ' #' . (int)$answer->slot . ': ' . s($answer->name));
    echo html_writer::tag('div', $answer->questiontext);
    echo html_writer::tag('h4', get_string('studentanswer', 'local_asag'));
    $plainanswer = local_asag_html_to_text($answer->answertext);
    echo html_writer::tag('pre', s($plainanswer));

    if ($qcard) {
        echo html_writer::tag('p', get_string('qcardstatus', 'local_asag') . ': ' . s($qcard->syncstatus));
        if (!empty($qcard->lasterror)) {
            echo html_writer::tag('p', get_string('lasterror', 'local_asag') . ': ' . s($qcard->lasterror));
        }
    } else {
        echo html_writer::tag('p', get_string('noqcardforthisquestion', 'local_asag'));
    }

    if ($resultrecord) {
        $confirmurl = new moodle_url('/local/asag/attempt.php', array(
            'id' => $course->id,
            'quizid' => $quiz->id,
            'attemptid' => $attempt->id
        ));

        $defaultcomment = '';
        if (!empty($resultrecord->feedback)) {
            $defaultcomment .= get_string('asagfeedback', 'local_asag') . ':\n' . $resultrecord->feedback . "\n\n";
        }
        if (!empty($resultrecord->llmcomment)) {
            $defaultcomment .= get_string('llmcomment', 'local_asag') . ':\n' . $resultrecord->llmcomment;
        }
        if (!empty($resultrecord->teachercomment)) {
            $defaultcomment = $resultrecord->teachercomment;
        }

        echo html_writer::tag('h4', get_string('asagresult', 'local_asag'));
        echo html_writer::tag('p', get_string('syncstatus', 'local_asag') . ': ' . s($resultrecord->syncstatus));
        echo html_writer::tag('p', get_string('scorelabel', 'local_asag') . ': ' . s((string)$resultrecord->score));
        echo html_writer::tag('p', get_string('rawscorelabel', 'local_asag') . ': ' . s((string)$resultrecord->rawscore));
        if (isset($resultrecord->maxscore) && $resultrecord->maxscore !== null) {
            echo html_writer::tag('p', get_string('maxscore', 'local_asag') . ': ' . s((string)$resultrecord->maxscore));
        }

        echo html_writer::start_tag('form', array(
            'action' => $confirmurl,
            'method' => 'post'
        ));

        echo html_writer::empty_tag('input', array('type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()));
        echo html_writer::empty_tag('input', array('type' => 'hidden', 'name' => 'action', 'value' => 'confirmresult'));
        echo html_writer::empty_tag('input', array('type' => 'hidden', 'name' => 'resultid', 'value' => $resultrecord->id));

        echo html_writer::tag('p',
            get_string('editablegrade', 'local_asag') . '<br />' .
            html_writer::empty_tag('input', array(
                'type' => 'text',
                'name' => 'confirmedscore',
                'value' => !empty($resultrecord->confirmed) && isset($resultrecord->confirmedscore) && $resultrecord->confirmedscore !== null
                    ? s((string)$resultrecord->confirmedscore)
                    : s((string)$resultrecord->score),
                'size' => 10
            ))
        );

        echo html_writer::tag('p',
            get_string('teachercomment', 'local_asag') . '<br />' .
            html_writer::tag('textarea', s($defaultcomment), array(
                'name' => 'teachercomment',
                'rows' => 8,
                'cols' => 80
            ))
        );

        if (!empty($resultrecord->confirmed)) {
            echo html_writer::tag('p', get_string('confirmed', 'local_asag'));
        } else {
            echo html_writer::tag('p', get_string('notconfirmed', 'local_asag'));
        }

        echo html_writer::tag('p',
            html_writer::empty_tag('input', array(
                'type' => 'submit',
                'value' => get_string('confirmresult', 'local_asag')
            ))
        );

        echo html_writer::end_tag('form');

        if (!empty($resultrecord->lasterror)) {
            echo html_writer::tag('p', get_string('lasterror', 'local_asag') . ': ' . s($resultrecord->lasterror));
        }
    } else {
        echo html_writer::tag('h4', get_string('asagresult', 'local_asag'));
        echo html_writer::tag('p', get_string('noasagresultyet', 'local_asag'));
    }

    echo $OUTPUT->box_end();
}

echo $OUTPUT->footer();
