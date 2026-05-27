<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Course block that opens the ASAG integration page for the current course.
 *
 * The block itself does not perform grading. It only gives teachers a visible
 * entry point to the local ASAG plugin from the course page.
 */
class block_asag extends block_base {

    /**
     * Sets the block title shown in the course interface.
     */
    public function init() {
        $this->title = get_string('pluginname', 'block_asag');
    }

    /**
     * Allows the block to be added only to course pages.
     *
     * Moodle 2.7 normally understands the generic course-view key. The common
     * course format keys are listed as well so the block remains visible in the
     * add-block menu on older or customised installations.
     *
     * @return array
     */
    public function applicable_formats() {
        return array(
            'all' => false,
            'course-view' => true,
            'course-view-topics' => true,
            'course-view-weeks' => true,
            'course-view-social' => true,
            'site-index' => false,
            'my' => false,
            'mod' => false,
            'admin' => false,
        );
    }

    /**
     * Only one ASAG block is needed on a course page.
     *
     * If the block is already present on the page, Moodle will not show it again
     * in the "Add a block" list. This is expected behaviour.
     *
     * @return bool
     */
    public function instance_allow_multiple() {
        return false;
    }

    /**
     * Builds the block content.
     *
     * The block is shown only inside a real course and only to users who can view
     * the ASAG course page in the local plugin.
     *
     * @return stdClass
     */
    public function get_content() {
        global $COURSE;

        if ($this->content !== null) {
            return $this->content;
        }

        $this->content = new stdClass();
        $this->content->text = '';
        $this->content->footer = '';

        if (empty($COURSE) || empty($COURSE->id) || (int)$COURSE->id === SITEID) {
            return $this->content;
        }

        $context = context_course::instance($COURSE->id);

        if (!has_capability('local/asag:viewcoursepage', $context)) {
            return $this->content;
        }

        $url = new moodle_url('/local/asag/course.php', array('id' => $COURSE->id));

        $this->content->text .= html_writer::tag(
            'p',
            get_string('asagdesc', 'block_asag')
        );

        $this->content->text .= html_writer::link(
            $url,
            get_string('asagopen', 'block_asag'),
            array('class' => 'btn btn-default')
        );

        return $this->content;
    }
}
