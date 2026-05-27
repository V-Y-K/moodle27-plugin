<?php
// This file is part of Moodle - http://moodle.org/

defined('MOODLE_INTERNAL') || die();

function xmldb_local_asag_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2025102800) {
        $table = new xmldb_table('local_asag_attempt_result');

        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
        $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
        $table->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
        $table->add_field('questionid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');

        // Без пустой строки по умолчанию.
        $table->add_field('externalattemptid', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('studentid', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);

        $table->add_field('score', XMLDB_TYPE_NUMBER, '10,5', null, null, null, null);
        $table->add_field('rawscore', XMLDB_TYPE_NUMBER, '10,5', null, null, null, null);
        $table->add_field('responsejson', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('syncstatus', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, 'draft');
        $table->add_field('lasterror', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');

        $table->add_key('primary', XMLDB_KEY_PRIMARY, array('id'));
        $table->add_index('attemptquestion_ix', XMLDB_INDEX_NOTUNIQUE, array('attemptid', 'questionid'));
        $table->add_index('quiz_ix', XMLDB_INDEX_NOTUNIQUE, array('quizid'));
        $table->add_index('question_ix', XMLDB_INDEX_NOTUNIQUE, array('questionid'));

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2025102800, 'local', 'asag');
    }

    if ($oldversion < 2025103000) {
        $table = new xmldb_table('local_asag_attempt_result');

        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
            $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
            $table->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
            $table->add_field('questionid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
            $table->add_field('externalattemptid', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('studentid', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('score', XMLDB_TYPE_NUMBER, '10,5', null, null, null, null);
            $table->add_field('maxscore', XMLDB_TYPE_NUMBER, '10,5', null, null, null, null);
            $table->add_field('rawscore', XMLDB_TYPE_NUMBER, '10,5', null, null, null, null);
            $table->add_field('feedback', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('llmcomment', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('resultjson', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('responsejson', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('scorerversion', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('submissionid', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('questionversionid', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('kbversionid', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('syncstatus', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, 'draft');
            $table->add_field('lasterror', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('confirmed', XMLDB_TYPE_INTEGER, '1', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
            $table->add_field('confirmedscore', XMLDB_TYPE_NUMBER, '10,5', null, null, null, null);
            $table->add_field('teachercomment', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('timeconfirmed', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');

            $table->add_key('primary', XMLDB_KEY_PRIMARY, array('id'));
            $table->add_index('attemptquestion_ix', XMLDB_INDEX_NOTUNIQUE, array('attemptid', 'questionid'));
            $table->add_index('quiz_ix', XMLDB_INDEX_NOTUNIQUE, array('quizid'));

            $dbman->create_table($table);

        } else {
            $fields = array(
                new xmldb_field('maxscore', XMLDB_TYPE_NUMBER, '10,5', null, null, null, null, 'score'),
                new xmldb_field('feedback', XMLDB_TYPE_TEXT, null, null, null, null, null, 'rawscore'),
                new xmldb_field('llmcomment', XMLDB_TYPE_TEXT, null, null, null, null, null, 'feedback'),
                new xmldb_field('resultjson', XMLDB_TYPE_TEXT, null, null, null, null, null, 'llmcomment'),
                new xmldb_field('scorerversion', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'resultjson'),
                new xmldb_field('submissionid', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'scorerversion'),
                new xmldb_field('questionversionid', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'submissionid'),
                new xmldb_field('kbversionid', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'questionversionid'),
                new xmldb_field('confirmed', XMLDB_TYPE_INTEGER, '1', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0', 'lasterror'),
                new xmldb_field('confirmedscore', XMLDB_TYPE_NUMBER, '10,5', null, null, null, null, 'confirmed'),
                new xmldb_field('teachercomment', XMLDB_TYPE_TEXT, null, null, null, null, null, 'confirmedscore'),
                new xmldb_field('timeconfirmed', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0', 'teachercomment')
            );

            foreach ($fields as $field) {
                if (!$dbman->field_exists($table, $field)) {
                    $dbman->add_field($table, $field);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2025103000, 'local', 'asag');
    }


    if ($oldversion < 2025103012) {
        $table = new xmldb_table('local_asag_attempt_result');

        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
            $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
            $table->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
            $table->add_field('questionid', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
            $table->add_field('externalattemptid', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('studentid', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
            $table->add_field('submissionid', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('questionversionid', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('kbversionid', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('score', XMLDB_TYPE_NUMBER, '10,5', null, null, null, null);
            $table->add_field('maxscore', XMLDB_TYPE_NUMBER, '10,5', null, null, null, null);
            $table->add_field('rawscore', XMLDB_TYPE_NUMBER, '10,5', null, null, null, null);
            $table->add_field('feedback', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('llmcomment', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('resultjson', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('scorerversion', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('responsejson', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('syncstatus', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, 'draft');
            $table->add_field('lasterror', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('confirmed', XMLDB_TYPE_INTEGER, '1', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
            $table->add_field('confirmedscore', XMLDB_TYPE_NUMBER, '10,5', null, null, null, null);
            $table->add_field('teachercomment', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('timeconfirmed', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0');

            $table->add_key('primary', XMLDB_KEY_PRIMARY, array('id'));
            $table->add_index('attemptquestion_ix', XMLDB_INDEX_NOTUNIQUE, array('attemptid', 'questionid'));
            $table->add_index('quiz_ix', XMLDB_INDEX_NOTUNIQUE, array('quizid'));
            $table->add_index('question_ix', XMLDB_INDEX_NOTUNIQUE, array('questionid'));

            $dbman->create_table($table);
        } else {
            $fields = array(
                new xmldb_field('submissionid', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'studentid'),
                new xmldb_field('questionversionid', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'submissionid'),
                new xmldb_field('kbversionid', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'questionversionid'),
                new xmldb_field('maxscore', XMLDB_TYPE_NUMBER, '10,5', null, null, null, null, 'score'),
                new xmldb_field('feedback', XMLDB_TYPE_TEXT, null, null, null, null, null, 'rawscore'),
                new xmldb_field('llmcomment', XMLDB_TYPE_TEXT, null, null, null, null, null, 'feedback'),
                new xmldb_field('resultjson', XMLDB_TYPE_TEXT, null, null, null, null, null, 'llmcomment'),
                new xmldb_field('scorerversion', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'resultjson'),
                new xmldb_field('confirmed', XMLDB_TYPE_INTEGER, '1', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0', 'lasterror'),
                new xmldb_field('confirmedscore', XMLDB_TYPE_NUMBER, '10,5', null, null, null, null, 'confirmed'),
                new xmldb_field('teachercomment', XMLDB_TYPE_TEXT, null, null, null, null, null, 'confirmedscore'),
                new xmldb_field('timeconfirmed', XMLDB_TYPE_INTEGER, '10', XMLDB_UNSIGNED, XMLDB_NOTNULL, null, '0', 'teachercomment')
            );

            foreach ($fields as $field) {
                if (!$dbman->field_exists($table, $field)) {
                    $dbman->add_field($table, $field);
                }
            }

            $indexes = array(
                new xmldb_index('attemptquestion_ix', XMLDB_INDEX_NOTUNIQUE, array('attemptid', 'questionid')),
                new xmldb_index('quiz_ix', XMLDB_INDEX_NOTUNIQUE, array('quizid')),
                new xmldb_index('question_ix', XMLDB_INDEX_NOTUNIQUE, array('questionid'))
            );

            foreach ($indexes as $index) {
                if (!$dbman->index_exists($table, $index)) {
                    $dbman->add_index($table, $index);
                }
            }
        }

        upgrade_plugin_savepoint(true, 2025103012, 'local', 'asag');
    }

    return true;
}
