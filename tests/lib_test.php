<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace report_courseradar;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/report/courseradar/locallib.php');

/**
 * Unit tests for report_courseradar locallib.php
 *
 * @package    report_courseradar
 * @copyright  2025 Sergio Comerón <sergiocomeron@icloud.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_courseradar_barclass
 * @covers     \report_courseradar_get_students
 * @covers     \report_courseradar_atrisk
 * @covers     \report_courseradar_engagement_scores
 * @covers     \report_courseradar_score_bands
 * @covers     \report_courseradar_scatter_data
 * @covers     \report_courseradar_timesource
 * @covers     \report_courseradar_dedication
 * @covers     \report_courseradar_dedication_from_block
 * @covers     \report_courseradar_dedication_from_attendanceregister
 * @covers     \report_courseradar_dedication_average
 * @covers     \report_courseradar_format_dedication
 * @covers     \report_courseradar_student_display
 * @covers     \report_courseradar\conexiones_client
 * @covers     \report_courseradar\conexiones_store
 */
final class lib_test extends \advanced_testcase {
    // Tests for report_courseradar_barclass.

    /**
     * Test that 70% or above returns the success class.
     */
    public function test_barclass_high_returns_success(): void {
        $this->assertEquals('bg-success', report_courseradar_barclass(70));
        $this->assertEquals('bg-success', report_courseradar_barclass(100));
    }

    /**
     * Test that 30–69% returns the warning class.
     */
    public function test_barclass_medium_returns_warning(): void {
        $this->assertEquals('bg-warning', report_courseradar_barclass(30));
        $this->assertEquals('bg-warning', report_courseradar_barclass(69));
    }

    /**
     * Test that below 30% returns the danger class.
     */
    public function test_barclass_low_returns_danger(): void {
        $this->assertEquals('bg-danger', report_courseradar_barclass(0));
        $this->assertEquals('bg-danger', report_courseradar_barclass(29));
    }

    // Tests for report_courseradar_atrisk.

    /**
     * Test that a student with zero views is placed in the none bucket.
     */
    public function test_atrisk_no_activity(): void {
        $student = (object)['id' => 1, 'firstname' => 'Ana', 'lastname' => 'García'];
        $students = [1 => $student];
        $result = report_courseradar_atrisk($students, [], 10);
        $this->assertArrayHasKey(1, $result['none']);
        $this->assertEmpty($result['low']);
    }

    /**
     * Test that a student visiting fewer than 30% of resources is low-risk.
     */
    public function test_atrisk_low_engagement(): void {
        $student = (object)['id' => 2, 'firstname' => 'Juan', 'lastname' => 'López'];
        $students = [2 => $student];
        // 2 out of 10 modules visited = 20%.
        $studentlog = [2 => [1 => 3, 2 => 1]];
        $result = report_courseradar_atrisk($students, $studentlog, 10);
        $this->assertEmpty($result['none']);
        $this->assertArrayHasKey(2, $result['low']);
    }

    /**
     * Test that a student visiting 30% or more is not at risk.
     */
    public function test_atrisk_adequate_engagement(): void {
        $student = (object)['id' => 3, 'firstname' => 'María', 'lastname' => 'Ruiz'];
        $students = [3 => $student];
        // 3 out of 10 modules = 30%.
        $studentlog = [3 => [1 => 1, 2 => 1, 3 => 1]];
        $result = report_courseradar_atrisk($students, $studentlog, 10);
        $this->assertEmpty($result['none']);
        $this->assertEmpty($result['low']);
    }

    /**
     * Test that with zero modules no student is flagged as low-risk.
     */
    public function test_atrisk_zero_modules(): void {
        $student = (object)['id' => 4, 'firstname' => 'Pedro', 'lastname' => 'Sanz'];
        $students = [4 => $student];
        $result = report_courseradar_atrisk($students, [], 0);
        $this->assertEmpty($result['low']);
    }

    // Tests for report_courseradar_get_students.

    /**
     * Test that teachers are excluded and students are included.
     */
    public function test_get_students_excludes_teachers(): void {
        $this->resetAfterTest();

        $course  = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $context = \context_course::instance($course->id);

        $students = report_courseradar_get_students($context);

        $this->assertArrayHasKey($student->id, $students);
        $this->assertArrayNotHasKey($teacher->id, $students);
    }

    /**
     * Test that editing teachers are excluded.
     */
    public function test_get_students_excludes_editing_teachers(): void {
        $this->resetAfterTest();

        $course  = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $context = \context_course::instance($course->id);

        $students = report_courseradar_get_students($context);

        $this->assertArrayHasKey($student->id, $students);
        $this->assertArrayNotHasKey($teacher->id, $students);
    }

    /**
     * Test that students are sorted by lastname then firstname.
     */
    public function test_get_students_sorted_by_lastname(): void {
        $this->resetAfterTest();

        $course   = $this->getDataGenerator()->create_course();
        $context  = \context_course::instance($course->id);

        $s1 = $this->getDataGenerator()->create_and_enrol(
            $course,
            'student',
            ['firstname' => 'Ana', 'lastname' => 'Zorro']
        );
        $s2 = $this->getDataGenerator()->create_and_enrol(
            $course,
            'student',
            ['firstname' => 'Luis', 'lastname' => 'Alvarez']
        );

        $students = report_courseradar_get_students($context);
        $keys = array_keys($students);

        $this->assertEquals($s2->id, $keys[0]);
        $this->assertEquals($s1->id, $keys[1]);
    }

    /**
     * Suspended accounts and suspended enrolments are not listed.
     */
    public function test_get_students_excludes_suspended(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $active = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $accountsuspended = $this->getDataGenerator()->create_and_enrol($course, 'student', ['suspended' => 1]);
        $enrolsuspended = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $context = \context_course::instance($course->id);

        global $DB;
        $ue = $DB->get_record('user_enrolments', ['userid' => $enrolsuspended->id], '*', MUST_EXIST);
        $ue->status = ENROL_USER_SUSPENDED;
        $DB->update_record('user_enrolments', $ue);

        $students = report_courseradar_get_students($context);

        $this->assertArrayHasKey($active->id, $students);
        $this->assertArrayNotHasKey($accountsuspended->id, $students);
        $this->assertArrayNotHasKey($enrolsuspended->id, $students);
    }

    // Capability checks.

    /**
     * Test that teachers have the view capability.
     */
    public function test_capability_view_granted_to_teacher(): void {
        $this->resetAfterTest();

        $course  = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $context = \context_course::instance($course->id);

        $this->assertTrue(has_capability('report/courseradar:view', $context, $teacher->id));
    }

    /**
     * Test that editing teachers have the view capability.
     */
    public function test_capability_view_granted_to_editing_teacher(): void {
        $this->resetAfterTest();

        $course  = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $context = \context_course::instance($course->id);

        $this->assertTrue(has_capability('report/courseradar:view', $context, $teacher->id));
    }

    /**
     * Test that students do not have the view capability.
     */
    public function test_capability_view_denied_to_student(): void {
        $this->resetAfterTest();

        $course   = $this->getDataGenerator()->create_course();
        $student  = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $context  = \context_course::instance($course->id);

        $this->assertFalse(has_capability('report/courseradar:view', $context, $student->id));
    }

    // Tests for report_courseradar_days_inactive.

    /**
     * Test that a timestamp of zero returns -1 (never accessed).
     */
    public function test_days_inactive_never_accessed(): void {
        $this->assertEquals(-1, report_courseradar_days_inactive(0));
    }

    /**
     * Test that a recent timestamp returns the correct number of days.
     */
    public function test_days_inactive_three_days_ago(): void {
        $lastaccess = time() - 3 * DAYSECS;
        $this->assertEquals(3, report_courseradar_days_inactive($lastaccess));
    }

    /**
     * Test that today's timestamp returns zero days inactive.
     */
    public function test_days_inactive_today(): void {
        $this->assertEquals(0, report_courseradar_days_inactive(time()));
    }

    // Tests for report_courseradar_inactive_class.

    /**
     * Test that -1 (never) returns the danger class.
     */
    public function test_inactive_class_never(): void {
        $this->assertStringContainsString('bg-danger', report_courseradar_inactive_class(-1));
    }

    /**
     * Test that 7 days or fewer returns the success class.
     */
    public function test_inactive_class_recent(): void {
        $this->assertStringContainsString('bg-success', report_courseradar_inactive_class(7));
        $this->assertStringContainsString('bg-success', report_courseradar_inactive_class(0));
    }

    /**
     * Test that 8-14 days returns the warning class.
     */
    public function test_inactive_class_moderate(): void {
        $this->assertStringContainsString('bg-warning', report_courseradar_inactive_class(8));
        $this->assertStringContainsString('bg-warning', report_courseradar_inactive_class(14));
    }

    /**
     * Test that more than 14 days returns the danger class.
     */
    public function test_inactive_class_long(): void {
        $this->assertStringContainsString('bg-danger', report_courseradar_inactive_class(15));
        $this->assertStringContainsString('bg-danger', report_courseradar_inactive_class(60));
    }

    // Tests for report_courseradar_top_unseen.

    /**
     * Test that modules with 100% coverage are excluded.
     */
    public function test_top_unseen_excludes_fully_seen(): void {
        $cm = (object)['id' => 1, 'visible' => 1];
        $logdata = [1 => (object)['uniqueusers' => 5]];
        $result  = report_courseradar_top_unseen([1 => $cm], $logdata, 5);
        $this->assertEmpty($result);
    }

    /**
     * Test that hidden modules are excluded.
     */
    public function test_top_unseen_excludes_hidden(): void {
        $cm = (object)['id' => 2, 'visible' => 0];
        $result = report_courseradar_top_unseen([2 => $cm], [], 5);
        $this->assertEmpty($result);
    }

    /**
     * Test that results are sorted by coverage ascending (least seen first).
     */
    public function test_top_unseen_sorted_ascending(): void {
        $cm1 = (object)['id' => 1, 'visible' => 1];
        $cm2 = (object)['id' => 2, 'visible' => 1];
        $logdata = [
            1 => (object)['uniqueusers' => 8],
            2 => (object)['uniqueusers' => 2],
        ];
        $result = report_courseradar_top_unseen([1 => $cm1, 2 => $cm2], $logdata, 10);
        $this->assertEquals(2, $result[0]['cm']->id);
        $this->assertEquals(1, $result[1]['cm']->id);
    }

    /**
     * Test that the limit parameter is respected.
     */
    public function test_top_unseen_limit(): void {
        $cms = [];
        $logdata = [];
        for ($i = 1; $i <= 15; $i++) {
            $cms[$i] = (object)['id' => $i, 'visible' => 1];
        }
        $result = report_courseradar_top_unseen($cms, $logdata, 10, 5);
        $this->assertCount(5, $result);
    }

    /**
     * Test that zero students returns an empty array.
     */
    public function test_top_unseen_no_students(): void {
        $cm = (object)['id' => 1, 'visible' => 1];
        $result = report_courseradar_top_unseen([1 => $cm], [], 0);
        $this->assertEmpty($result);
    }

    // Tests for report_courseradar_engagement_scores.

    /**
     * Test that a student who never accessed scores 0.
     */
    public function test_engagement_scores_never_accessed(): void {
        $student  = (object)['id' => 1, 'firstname' => 'Ana', 'lastname' => 'García'];
        $students = [1 => $student];
        $scores   = report_courseradar_engagement_scores(
            $students,
            [],
            [1 => -1],
            10,
            false,
            0,
            []
        );
        $this->assertEquals(0, $scores[1]);
    }

    /**
     * Test that visiting all resources and accessing today gives 100.
     */
    public function test_engagement_scores_full_engagement(): void {
        $student    = (object)['id' => 1, 'firstname' => 'Ana', 'lastname' => 'García'];
        $students   = [1 => $student];
        $studentlog = [1 => array_fill_keys(range(1, 10), 1)];
        $scores     = report_courseradar_engagement_scores(
            $students,
            $studentlog,
            [1 => 0],
            10,
            false,
            0,
            []
        );
        $this->assertEquals(100, $scores[1]);
    }

    /**
     * Test that completion weight is applied when tracking is enabled.
     */
    public function test_engagement_scores_with_completion(): void {
        $student    = (object)['id' => 1, 'firstname' => 'Ana', 'lastname' => 'García'];
        $students   = [1 => $student];
        $studentlog = [1 => array_fill_keys(range(1, 10), 1)];
        $scores     = report_courseradar_engagement_scores(
            $students,
            $studentlog,
            [1 => 0],
            10,
            true,
            10,
            [1 => 10]
        );
        $this->assertEquals(100, $scores[1]);
    }

    /**
     * Test that score is capped at 100.
     */
    public function test_engagement_scores_capped_at_100(): void {
        $student    = (object)['id' => 1, 'firstname' => 'Ana', 'lastname' => 'García'];
        $students   = [1 => $student];
        $studentlog = [1 => array_fill_keys(range(1, 20), 5)];
        $scores     = report_courseradar_engagement_scores(
            $students,
            $studentlog,
            [1 => 0],
            10,
            false,
            0,
            []
        );
        $this->assertLessThanOrEqual(100, $scores[1]);
    }

    /**
     * Test that zero modules gives score 0 regardless of recency.
     */
    public function test_engagement_scores_zero_modules(): void {
        $student  = (object)['id' => 1, 'firstname' => 'Ana', 'lastname' => 'García'];
        $students = [1 => $student];
        $scores   = report_courseradar_engagement_scores(
            $students,
            [],
            [1 => 0],
            0,
            false,
            0,
            []
        );
        $this->assertEquals(50, $scores[1]);
    }

    // Tests for report_courseradar_score_bands.

    /**
     * Test that empty scores return all bands at zero.
     */
    public function test_score_bands_empty(): void {
        $result = report_courseradar_score_bands([]);
        $this->assertEquals([0 => 0, 20 => 0, 40 => 0, 60 => 0, 80 => 0], $result);
    }

    /**
     * Test that each score falls in the correct band.
     */
    public function test_score_bands_distribution(): void {
        $scores = [1 => 10, 2 => 25, 3 => 45, 4 => 65, 5 => 85];
        $result = report_courseradar_score_bands($scores);
        $this->assertEquals(1, $result[0]);
        $this->assertEquals(1, $result[20]);
        $this->assertEquals(1, $result[40]);
        $this->assertEquals(1, $result[60]);
        $this->assertEquals(1, $result[80]);
    }

    /**
     * Test that a score of 100 falls in the 80-100 band.
     */
    public function test_score_bands_score_100_in_top_band(): void {
        $result = report_courseradar_score_bands([1 => 100]);
        $this->assertEquals(1, $result[80]);
    }

    /**
     * Test that boundary value 20 falls in the 20-39 band.
     */
    public function test_score_bands_boundary_20(): void {
        $result = report_courseradar_score_bands([1 => 20]);
        $this->assertEquals(1, $result[20]);
        $this->assertEquals(0, $result[0]);
    }

    // Tests for report_courseradar_scatter_data.

    /**
     * Test that x is the correct % of resources visited.
     */
    public function test_scatter_data_visited_percentage(): void {
        $this->resetAfterTest();
        $course     = $this->getDataGenerator()->create_course();
        $student    = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $students   = [$student->id => $student];
        $studentlog = [$student->id => [1 => 2, 2 => 1]];
        $riskscores = [$student->id => 55];

        $result = report_courseradar_scatter_data($students, $studentlog, $riskscores, 10, $course->id);

        $this->assertCount(1, $result);
        $this->assertEquals(20, $result[0]['x']);
        $this->assertEquals(55, $result[0]['y']);
    }

    /**
     * Test that x is 0 when there are no modules.
     */
    public function test_scatter_data_zero_modules(): void {
        $this->resetAfterTest();
        $course     = $this->getDataGenerator()->create_course();
        $student    = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $students   = [$student->id => $student];
        $riskscores = [$student->id => 0];

        $result = report_courseradar_scatter_data($students, [], $riskscores, 0, $course->id);

        $this->assertEquals(0, $result[0]['x']);
    }

    /**
     * Test that the profile URL contains the student and course IDs.
     */
    public function test_scatter_data_url_contains_ids(): void {
        $this->resetAfterTest();
        $course     = $this->getDataGenerator()->create_course();
        $student    = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $students   = [$student->id => $student];
        $riskscores = [$student->id => 30];

        $result = report_courseradar_scatter_data($students, [], $riskscores, 5, $course->id);

        $this->assertStringContainsString('id=' . $student->id, $result[0]['url']);
        $this->assertStringContainsString('course=' . $course->id, $result[0]['url']);
    }

    // Tests for report_courseradar_format_dedication.

    /**
     * Test that hours and minutes are both shown when present.
     */
    public function test_format_dedication_hours_and_minutes(): void {
        $this->assertEquals('3h 12m', report_courseradar_format_dedication((3 * HOURSECS) + (12 * MINSECS)));
        $this->assertEquals('2h', report_courseradar_format_dedication(2 * HOURSECS));
    }

    /**
     * Test that under one hour only minutes are shown.
     */
    public function test_format_dedication_minutes_only(): void {
        $this->assertEquals('45m', report_courseradar_format_dedication(45 * MINSECS));
        $this->assertEquals('1m', report_courseradar_format_dedication(90));
    }

    /**
     * Test that sub-minute and empty values are rendered as placeholders.
     */
    public function test_format_dedication_edge_values(): void {
        $this->assertEquals('< 1m', report_courseradar_format_dedication(30));
        $this->assertEquals('—', report_courseradar_format_dedication(0));
        $this->assertEquals('—', report_courseradar_format_dedication(-100));
    }

    // Tests for report_courseradar_dedication_average.

    /**
     * Test that the average only counts students with recorded time.
     */
    public function test_dedication_average_ignores_students_without_data(): void {
        $dedication = [1 => 3600, 2 => 1800, 3 => 0];
        $this->assertEquals(2700, report_courseradar_dedication_average($dedication));
    }

    /**
     * Test that an empty or all-zero dataset averages to zero.
     */
    public function test_dedication_average_without_data(): void {
        $this->assertEquals(0, report_courseradar_dedication_average([]));
        $this->assertEquals(0, report_courseradar_dedication_average([1 => 0, 2 => 0]));
    }

    // Tests for report_courseradar_dedication.

    /**
     * Test that no query is attempted when there are no students.
     */
    public function test_dedication_without_students(): void {
        $this->assertSame([], report_courseradar_dedication(1, []));
    }

    /**
     * Test that sessions are summed per student and filtered by date range.
     */
    public function test_dedication_sums_sessions_in_range(): void {
        global $DB;
        if (!report_courseradar_dedication_available()) {
            $this->markTestSkipped('block_dedication is not installed.');
        }
        $this->resetAfterTest();
        $course  = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $other   = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $week    = time() - WEEKSECS;

        foreach ([[$student->id, 600, $week], [$student->id, 900, $week + DAYSECS], [$other->id, 300, $week]] as $row) {
            $DB->insert_record('block_dedication', (object)[
                'userid'    => $row[0],
                'courseid'  => $course->id,
                'timespent' => $row[1],
                'timestart' => $row[2],
            ]);
        }

        $all = report_courseradar_dedication($course->id, [$student->id, $other->id]);
        $this->assertEquals(1500, $all[$student->id]);
        $this->assertEquals(300, $all[$other->id]);

        // Only the second session falls inside this range.
        $ranged = report_courseradar_dedication($course->id, [$student->id], $week + HOURSECS);
        $this->assertEquals(900, $ranged[$student->id]);

        // A range that ends before any session returns nothing.
        $empty = report_courseradar_dedication($course->id, [$student->id], 0, $week - DAYSECS);
        $this->assertArrayNotHasKey($student->id, $empty);
    }

    /**
     * Unsaved timesource defaults to the Dedication block.
     */
    public function test_timesource_defaults_to_dedication(): void {
        $this->resetAfterTest();
        $this->assertEquals('dedication', report_courseradar_timesource());
    }

    /**
     * The configured timesource is the only plugin that counts as available.
     */
    public function test_dedication_available_follows_timesource_setting(): void {
        global $DB;
        $this->resetAfterTest();
        $dbman = $DB->get_manager();

        set_config('timesource', 'dedication', 'report_courseradar');
        $this->assertEquals(
            class_exists('\block_dedication\lib\utils') && $dbman->table_exists('block_dedication'),
            report_courseradar_dedication_available()
        );

        set_config('timesource', 'attendanceregister', 'report_courseradar');
        $this->assertEquals(
            $dbman->table_exists('attendanceregister') && $dbman->table_exists('attendanceregister_session'),
            report_courseradar_dedication_available()
        );
    }

    /**
     * Attendance Register sessions are summed per student and filtered by date.
     */
    public function test_dedication_from_attendanceregister_sums_sessions_in_range(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('timesource', 'attendanceregister', 'report_courseradar');
        if (!report_courseradar_dedication_available()) {
            $this->markTestSkipped('mod_attendanceregister is not installed.');
        }
        $course  = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $other   = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $week    = time() - WEEKSECS;

        $registerid = $DB->insert_record('attendanceregister', (object)[
            'course' => $course->id,
            'name' => 'Register',
            'type' => 'course',
            'offlinesessions' => 0,
            'sessiontimeout' => 30,
            'dayscertificable' => 10,
            'offlinecomments' => 0,
            'mandatoryofflinecomm' => 0,
            'offlinespecifycourse' => 0,
            'mandofflspeccourse' => 0,
            'timemodified' => time(),
            'intro' => '',
            'introformat' => FORMAT_HTML,
            'pendingrecalc' => 0,
            'completiontotaldurationmins' => 0,
        ]);
        $sessions = [
            [$student->id, 600, $week, 1],
            [$student->id, 900, $week + DAYSECS, 1],
            [$student->id, 1200, $week, 0],
            [$other->id, 300, $week, 1],
        ];
        foreach ($sessions as $row) {
            $DB->insert_record('attendanceregister_session', (object)[
                'register' => $registerid,
                'userid' => $row[0],
                'duration' => $row[1],
                'login' => $row[2],
                'logout' => $row[2] + $row[1],
                'onlinesess' => $row[3],
            ]);
        }

        $all = report_courseradar_dedication($course->id, [$student->id, $other->id]);
        $this->assertEquals(1500, $all[$student->id]);
        $this->assertEquals(300, $all[$other->id]);

        $ranged = report_courseradar_dedication($course->id, [$student->id], $week + HOURSECS);
        $this->assertEquals(900, $ranged[$student->id]);

        $empty = report_courseradar_dedication($course->id, [$student->id], 0, $week - DAYSECS);
        $this->assertArrayNotHasKey($student->id, $empty);
    }

    // Tests for report_courseradar_student_display.

    /**
     * Unsaved settings default to enabled so existing student views keep all sections.
     */
    public function test_student_display_defaults_all_enabled(): void {
        $this->resetAfterTest();
        $display = report_courseradar_student_display();
        $this->assertTrue($display['studentshowscore']);
        $this->assertTrue($display['studentshowcoverage']);
        $this->assertTrue($display['studentshowcompletion']);
        $this->assertTrue($display['studentshowdedication']);
        $this->assertTrue($display['studentshowdaysinactive']);
        $this->assertTrue($display['studentshowcomparison']);
        $this->assertTrue($display['studentshowpending']);
        $this->assertTrue($display['studentshowchart']);
    }

    /**
     * A checkbox stored as 0 hides that section and leaves the others on.
     */
    public function test_student_display_respects_disabled_setting(): void {
        $this->resetAfterTest();
        set_config('studentshowscore', 0, 'report_courseradar');
        set_config('studentshowcomparison', 0, 'report_courseradar');
        $display = report_courseradar_student_display();
        $this->assertFalse($display['studentshowscore']);
        $this->assertFalse($display['studentshowcomparison']);
        $this->assertTrue($display['studentshowcoverage']);
        $this->assertTrue($display['studentshowpending']);
    }

    /**
     * Connection payload with session list and HH:MM:SS is summarised to seconds.
     */
    public function test_conexiones_summarise_session_list(): void {
        $data = [
            'Sesiones' => [
                ['Titulo' => 'S1', 'Fecha' => '2026-01-10', 'TiempoTotal' => '01:00:00'],
                ['Titulo' => 'S2', 'Fecha' => '2026-01-17', 'DuracionSegundos' => 120],
            ],
        ];
        $out = \report_courseradar\conexiones_client::summarise($data);
        $this->assertTrue($out['ok']);
        $this->assertSame(2, $out['count']);
        $this->assertSame(3720, $out['seconds']);
        $this->assertSame('S1', $out['rows'][0]['title']);
    }

    /**
     * A day row that carries watch time is listed. The card still uses General.
     */
    public function test_conexiones_summarise_datos_informe_asistencias(): void {
        $data = [
            'correcto' => true,
            'datosInforme' => [
                'General' => [
                    'Horas' => "0h 0'",
                    'HorasVimeo' => "5h 43'",
                    'Duracion' => 0,
                ],
                'Asistencias' => [
                    ['Dia' => '30/09/2025', 'TiempoVimeo' => '00:51:34'],
                    ['Dia' => '07/10/2025', 'TiempoVimeo' => '00:14:07'],
                ],
                'Conexiones' => [],
            ],
        ];
        $out = \report_courseradar\conexiones_client::summarise($data);
        $this->assertTrue($out['ok']);
        $this->assertSame(2, $out['count']);
        $this->assertSame('30/09/2025', $out['rows'][0]['when']);
        $this->assertSame('', $out['rows'][0]['start']);
        $this->assertSame(5 * 3600 + 43 * 60, $out['seconds']);
    }

    /**
     * A zero day row is dropped. A day row with watch time stays, next to the class.
     */
    public function test_conexiones_summarise_skips_day_row_without_a_class(): void {
        $out = \report_courseradar\conexiones_client::summarise([
            'datosInforme' => [
                'General' => [
                    'HorasVimeo' => "1h 15'",
                    'PorcentajeDiferido' => '4.38%',
                ],
                'Asistencias' => [
                    ['Dia' => '01/10/2026', 'TiempoVimeo' => "0h 0'", 'Futura' => false],
                    ['Dia' => '22/10/2026', 'TiempoVimeo' => "1h 15'", 'Futura' => false],
                    [
                        'Dia' => '22/10/2026',
                        'Inicio' => '10:30',
                        'Fin' => '12:00',
                        'ValorClase' => "1h 30'",
                        'DuracionReal' => "1h 31'",
                        'TiempoVimeo' => "0h 0'",
                        'Futura' => false,
                    ],
                ],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIFERIDO);
        $this->assertSame(2, $out['count']);
        $this->assertSame('22/10/2026', $out['rows'][0]['when']);
        $this->assertSame('', $out['rows'][0]['start']);
        $this->assertSame(75 * 60, $out['rows'][0]['seconds']);
        $this->assertSame('10:30', $out['rows'][1]['start']);
        $this->assertSame(0, $out['rows'][1]['seconds']);
        $this->assertSame(75 * 60, $out['seconds']);
        $this->assertSame('1h 15m · 4.38%', $out['label']);
    }

    /**
     * Watch time with no start stays on its own row and does not fill the class.
     */
    public function test_sessions_from_informe_keeps_day_watch_apart_from_the_class(): void {
        $rows = \report_courseradar\conexiones_client::sessions_from_informe(
            [[
                'when' => '22/10/2026',
                'start' => '10:30',
                'end' => '12:00',
                'seconds' => 0,
                'classseconds' => 91 * 60,
                'planseconds' => 90 * 60,
                'future' => false,
            ]],
            [[
                'when' => '22/10/2026',
                'start' => '',
                'end' => '',
                'seconds' => 75 * 60,
                'classseconds' => 0,
                'planseconds' => 0,
                'future' => false,
            ]]
        );
        $bykey = [];
        foreach ($rows as $row) {
            $bykey[$row['when'] . '|' . $row['start']] = $row;
        }
        $this->assertSame(0, $bykey['22/10/2026|10:30']['delayed']);
        $this->assertSame(75 * 60, $bykey['22/10/2026|']['delayed']);
        $this->assertSame(0, $bykey['22/10/2026|']['live']);
        $this->assertSame('', $bykey['22/10/2026|']['classlabel']);
    }

    /**
     * Live Asistencias: Inicio 15:59 is a clock, TiempoTotal is the duration.
     */
    public function test_conexiones_summarise_does_not_treat_clock_as_duration(): void {
        $data = [
            'datosInforme' => [
                'General' => ['Horas' => "2h 40'"],
                'Asistencias' => [
                    [
                        'Dia' => '10/03/2026',
                        'Inicio' => '15:59',
                        'Fin' => '16:54',
                        'TiempoTotal' => '55 minutos y 7 segundos',
                    ],
                ],
                'Conexiones' => [],
            ],
        ];
        $out = \report_courseradar\conexiones_client::summarise($data);
        $this->assertSame(1, $out['count']);
        $this->assertSame(2 * 3600 + 40 * 60, $out['seconds']);
        $this->assertSame('15:59', $out['rows'][0]['start']);
        $this->assertSame('55m', $out['rows'][0]['duration']);
    }

    /**
     * DuracionReal is the class length. It stays off the student total.
     */
    public function test_conexiones_summarise_keeps_class_duration_apart(): void {
        $live = \report_courseradar\conexiones_client::summarise([
            'datosInforme' => [
                'General' => ['Horas' => "0h 59'"],
                'Asistencias' => [
                    [
                        'Dia' => '28/09/2026',
                        'Inicio' => '13:33',
                        'Fin' => '14:33',
                        'DuracionReal' => "1h 3'",
                        'TiempoTotal' => '59 minutos y 50 segundos',
                    ],
                ],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIRECTO);
        $this->assertSame('59m', $live['rows'][0]['duration']);
        $this->assertSame('1h 3m', $live['rows'][0]['classduration']);
        $this->assertSame(63 * 60, $live['rows'][0]['classseconds']);
        // The card total is General Horas, which is already rounded to the minute.
        $this->assertSame(59 * 60, $live['seconds']);

        $delayed = \report_courseradar\conexiones_client::summarise([
            'datosInforme' => [
                'General' => [
                    'Horas' => "0h 0'",
                    'HorasVimeo' => "1h 14'",
                ],
                'Asistencias' => [
                    ['Dia' => '28/09/2026', 'DuracionReal' => "1h 3'"],
                    ['Dia' => '05/10/2026', 'DuracionReal' => "2h 31'"],
                ],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIFERIDO);
        $this->assertSame(74 * 60, $delayed['seconds']);
        $this->assertSame('', $delayed['rows'][0]['duration']);
        $this->assertSame('1h 3m', $delayed['rows'][0]['classduration']);
        $this->assertSame('2h 31m', $delayed['rows'][1]['classduration']);
    }

    /**
     * Visionado rows pick up DuracionReal from the connection report, by day.
     */
    public function test_apply_class_durations_matches_informe_by_day(): void {
        $sessions = [
            ['when' => '28/09/2026', 'start' => '13:30', 'live' => 59 * 60, 'delayed' => 0],
            ['when' => '05/10/2026', 'start' => '13:30', 'live' => 0, 'delayed' => 74 * 60],
            ['when' => '08/10/2026', 'start' => '18:30', 'live' => 50 * 60, 'delayed' => 0],
            ['when' => '08/10/2026', 'start' => '10:30', 'live' => 40 * 60, 'delayed' => 0],
        ];
        $live = [
            ['when' => '28/09/2026', 'start' => '13:33', 'classseconds' => 63 * 60],
            ['when' => '08/10/2026', 'start' => '10:28', 'classseconds' => 50 * 60],
            ['when' => '08/10/2026', 'start' => '18:33', 'classseconds' => 90 * 60],
        ];
        $delayed = [
            ['when' => '28/09/2026', 'start' => '', 'classseconds' => 63 * 60],
            ['when' => '05/10/2026', 'start' => '', 'classseconds' => 151 * 60],
        ];
        $rows = \report_courseradar\conexiones_client::apply_class_durations($sessions, $live, $delayed);
        $this->assertSame('1h 3m', $rows[0]['classlabel']);
        $this->assertSame(63 * 60, $rows[0]['classseconds']);
        $this->assertSame('2h 31m', $rows[1]['classlabel']);
        $this->assertSame('1h 30m', $rows[2]['classlabel']);
        $this->assertSame('50m', $rows[3]['classlabel']);
    }

    /**
     * Live and on-demand totals keep the API percentage after the time.
     */
    public function test_conexiones_summarise_appends_percentages(): void {
        $live = \report_courseradar\conexiones_client::summarise([
            'datosInforme' => [
                'General' => [
                    'Horas' => "2h 40'",
                    'PorcentajeDirecto' => '75%',
                    'PorcentajeDiferido' => '10%',
                ],
                'Asistencias' => [],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIRECTO);
        $this->assertSame('2h 40m · 75%', $live['label']);
        $this->assertSame('75%', $live['percent']);

        $delayed = \report_courseradar\conexiones_client::summarise([
            'datosInforme' => [
                'General' => [
                    'HorasVimeo' => "5h 43'",
                    'PorcentajeDirecto' => '75%',
                    'PorcentajeDiferido' => '40%',
                ],
                'Asistencias' => [],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIFERIDO);
        $this->assertSame('5h 43m · 40%', $delayed['label']);
        $this->assertSame('40%', $delayed['percent']);
    }

    /**
     * HorasTelepresencia is the planned length. Zero watched time stays zero.
     */
    public function test_conexiones_summarise_ignores_telepresencia(): void {
        $data = [
            'datosInforme' => [
                'General' => [
                    'Horas' => "0h 0'",
                    'HorasVimeo' => "0h 0'",
                    'HorasTelepresencia' => "1h 30'",
                    'PorcentajeDiferido' => '0%',
                ],
                'Asistencias' => [],
            ],
        ];
        $out = \report_courseradar\conexiones_client::summarise(
            $data,
            \report_courseradar\conexiones_client::TIPO_DIFERIDO
        );
        $this->assertSame(0, $out['seconds']);
        $this->assertSame('0 · 0%', $out['label']);

        $live = \report_courseradar\conexiones_client::summarise([
            'datosInforme' => [
                'General' => [
                    'Horas' => "0h 32'",
                    'HorasVimeo' => "0h 0'",
                    'HorasTelepresencia' => "1h 30'",
                    'PorcentajeDirecto' => '36%',
                ],
                'Asistencias' => [],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIRECTO);
        $this->assertSame(32 * 60, $live['seconds']);
        $this->assertSame('32m · 36%', $live['label']);
    }

    /**
     * New informe: student time is HorasZoom/TiempoZoom or HorasVimeo/TiempoVimeo.
     * ValorClase is only the class length, and only when DuracionReal is absent.
     */
    public function test_conexiones_summarise_new_informe_keeps_class_value_apart(): void {
        $live = \report_courseradar\conexiones_client::summarise([
            'datosInforme' => [
                'General' => [
                    'HorasTelepresencia' => "18h 0'",
                    'HorasZoom' => "0h 18'",
                    'PorcentajeDirecto' => '1.69%',
                ],
                'Asistencias' => [
                    [
                        'Dia' => '23/09/2026',
                        'Sesion' => '1',
                        'Inicio' => '19:00',
                        'Fin' => '20:30',
                        'ValorClase' => "1h 30'",
                        'DuracionReal' => "1h 44'",
                        'TiempoZoom' => "0h 18'",
                        'Futura' => false,
                    ],
                    [
                        'Dia' => '14/10/2026',
                        'Inicio' => '19:00',
                        'Fin' => '20:30',
                        'ValorClase' => "1h 22'",
                        'DuracionReal' => "1h 22'",
                        'TiempoZoom' => "0h 0'",
                        'Futura' => false,
                    ],
                    [
                        'Dia' => '04/11/2026',
                        'Inicio' => '19:00',
                        'Fin' => '20:30',
                        'ValorClase' => "1h 30'",
                        'Futura' => true,
                    ],
                ],
                'Conexiones' => [
                    ['TiempoZoom' => "9h 0'", 'TiempoParcial' => "9h 0'", 'Cuenta' => true],
                ],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIRECTO);
        $this->assertSame(18 * 60, $live['seconds']);
        $this->assertSame('18m · 1.69%', $live['label']);
        $this->assertSame('18m', $live['rows'][0]['duration']);
        $this->assertSame('1h 44m', $live['rows'][0]['classduration']);
        $this->assertSame(90 * 60, $live['rows'][0]['planseconds']);
        $this->assertSame('', $live['rows'][1]['duration']);
        $this->assertSame('1h 22m', $live['rows'][1]['classduration']);
        $this->assertSame(82 * 60, $live['rows'][1]['planseconds']);
        $this->assertSame('', $live['rows'][2]['duration']);
        $this->assertSame('1h 30m', $live['rows'][2]['classduration']);
        $this->assertSame(90 * 60, $live['rows'][2]['planseconds']);
        $this->assertFalse($live['rows'][0]['future']);
        $this->assertTrue($live['rows'][2]['future']);

        $delayed = \report_courseradar\conexiones_client::summarise([
            'datosInforme' => [
                'General' => [
                    'HorasTelepresencia' => "18h 0'",
                    'HorasVimeo' => "2h 34'",
                    'PorcentajeDiferido' => '14.33%',
                ],
                'Asistencias' => [
                    [
                        'Dia' => '23/09/2026',
                        'Inicio' => '19:30',
                        'Fin' => '21:00',
                        'ValorClase' => "1h 30'",
                        'DuracionReal' => "1h 44'",
                        'TiempoVimeo' => "1h 2'",
                        'Futura' => false,
                    ],
                    [
                        'Dia' => '04/11/2026',
                        'Inicio' => '19:00',
                        'Fin' => '20:30',
                        'ValorClase' => "1h 30'",
                        'Futura' => true,
                    ],
                ],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIFERIDO);
        $this->assertSame(2 * 3600 + 34 * 60, $delayed['seconds']);
        $this->assertSame('2h 34m · 14.33%', $delayed['label']);
        $this->assertSame('1h 2m', $delayed['rows'][0]['duration']);
        $this->assertSame('1h 44m', $delayed['rows'][0]['classduration']);
        $this->assertSame(90 * 60, $delayed['rows'][0]['planseconds']);
        $this->assertSame('', $delayed['rows'][1]['duration']);
        $this->assertSame('1h 30m', $delayed['rows'][1]['classduration']);
    }

    /**
     * An explicit zero in HorasZoom stays zero when every class is only a length.
     */
    public function test_conexiones_summarise_explicit_zero_is_not_the_row_count(): void {
        $absent = \report_courseradar\conexiones_client::summarise([
            'datosInforme' => [
                'General' => [
                    'HorasZoom' => "0h 0'",
                    'PorcentajeDirecto' => '0%',
                ],
                'Asistencias' => [
                    ['Dia' => '29/09/2026', 'ValorClase' => "1h 15'", 'DuracionReal' => "1h 15'"],
                    ['Dia' => '03/11/2026', 'ValorClase' => "1h 30'", 'Futura' => true],
                ],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIRECTO);
        $this->assertSame(0, $absent['seconds']);
        $this->assertSame('0 · 0%', $absent['label']);
        $this->assertSame('', $absent['rows'][0]['duration']);
        $this->assertSame('1h 15m', $absent['rows'][0]['classduration']);
        $this->assertFalse($absent['rows'][0]['future']);
        $this->assertSame('1h 30m', $absent['rows'][1]['classduration']);
        $this->assertTrue($absent['rows'][1]['future']);
    }

    /**
     * Current informe: student time is PorcentajeVisionado of ValorClase.
     *
     * HorasVimeo 4h 7' is that sum. 99.97% of 1h 4' snaps to 1h 4m.
     * A future row omits the percentage and GrabacionValida.
     */
    public function test_conexiones_summarise_percent_visionado(): void {
        $out = \report_courseradar\conexiones_client::summarise([
            'correcto' => true,
            'datosInforme' => [
                'General' => [
                    'Alumno' => '',
                    'Curso' => 'Aprendizaje y desarrollo de la personalidad',
                    'Tipo' => 2,
                    'HorasTelepresencia' => "33h 36'",
                    'HorasVimeo' => "4h 7'",
                    'PorcentajeDiferido' => '12.29%',
                ],
                'Asistencias' => [
                    [
                        'Dia' => '30/09/2026',
                        'Sesion' => '1',
                        'Profesor' => 'Esther Rivas Rivero',
                        'Inicio' => '16:30',
                        'Fin' => '18:00',
                        'ValorClase' => "1h 4'",
                        'PorcentajeVisionado' => '99.97%',
                        'GrabacionValida' => true,
                        'Futura' => false,
                    ],
                    [
                        'Dia' => '01/10/2026',
                        'Profesor' => 'Esther Rivas Rivero',
                        'Inicio' => '12:00',
                        'Fin' => '13:30',
                        'ValorClase' => "1h 13'",
                        'PorcentajeVisionado' => '0%',
                        'GrabacionValida' => true,
                        'Futura' => false,
                    ],
                    [
                        'Dia' => '08/10/2026',
                        'Sesion' => '2',
                        'Inicio' => '12:00',
                        'Fin' => '13:30',
                        'ValorClase' => "1h 30'",
                        'PorcentajeVisionado' => '3.22%',
                        'GrabacionValida' => true,
                        'Futura' => false,
                    ],
                    [
                        'Dia' => '14/10/2026',
                        'Inicio' => '16:30',
                        'Fin' => '18:00',
                        'ValorClase' => "1h 22'",
                        'PorcentajeVisionado' => '0.3%',
                        'GrabacionValida' => true,
                        'Futura' => false,
                    ],
                    [
                        'Dia' => '21/10/2026',
                        'Inicio' => '16:30',
                        'Fin' => '18:00',
                        'ValorClase' => "1h 30'",
                        'PorcentajeVisionado' => '100%',
                        'GrabacionValida' => true,
                        'Futura' => false,
                    ],
                    [
                        'Dia' => '22/10/2026',
                        'Inicio' => '12:00',
                        'Fin' => '13:30',
                        'ValorClase' => "1h 30'",
                        'PorcentajeVisionado' => '0.09%',
                        'GrabacionValida' => 'false',
                        'Futura' => false,
                    ],
                    [
                        'Dia' => '28/10/2026',
                        'Inicio' => '16:30',
                        'Fin' => '18:00',
                        'ValorClase' => "1h 30'",
                        'PorcentajeVisionado' => '100%',
                        'GrabacionValida' => true,
                        'Futura' => false,
                    ],
                    [
                        'Dia' => '25/11/2026',
                        'Inicio' => '16:30',
                        'Fin' => '18:00',
                        'ValorClase' => "1h 30'",
                        'Futura' => true,
                    ],
                ],
                'Conexiones' => [],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIFERIDO);

        $this->assertSame('4h 7m · 12.29%', $out['label']);
        // HorasVimeo wins over the rounded per-class sum (14 s more).
        $this->assertSame(4 * 3600 + 7 * 60, $out['seconds']);
        $this->assertSame(8, $out['count']);

        $bywhen = [];
        foreach ($out['rows'] as $row) {
            $bywhen[$row['when'] . ' ' . $row['start']] = $row;
        }

        $full = $bywhen['30/09/2026 16:30'];
        $this->assertSame(64 * 60, $full['seconds']);
        $this->assertSame('1h 4m', $full['duration']);
        $this->assertSame('99.97%', $full['watchlabel']);
        $this->assertSame('1h 4m', $full['classduration']);
        $this->assertSame(64 * 60, $full['planseconds']);
        $this->assertTrue($full['recordingvalid']);
        $this->assertSame('1', $full['session']);
        $this->assertFalse($full['future']);

        $zero = $bywhen['01/10/2026 12:00'];
        $this->assertSame(0, $zero['seconds']);
        $this->assertSame('', $zero['duration']);
        $this->assertSame('0%', $zero['watchlabel']);
        $this->assertSame('1h 13m', $zero['classduration']);
        $this->assertSame('01/10/2026', $zero['title']);
        $this->assertTrue($zero['recordingvalid']);

        $partial = $bywhen['08/10/2026 12:00'];
        $this->assertSame(174, $partial['seconds']);
        $this->assertSame('2m', $partial['duration']);
        $this->assertSame(90 * 60, $partial['planseconds']);

        $blip = $bywhen['14/10/2026 16:30'];
        $this->assertSame(15, $blip['seconds']);
        $this->assertSame('< 1m', $blip['duration']);
        $this->assertSame(82 * 60, $blip['classseconds']);

        $done = $bywhen['21/10/2026 16:30'];
        $this->assertSame(90 * 60, $done['seconds']);
        $this->assertSame('1h 30m', $done['duration']);
        $this->assertSame(90 * 60, $bywhen['28/10/2026 16:30']['seconds']);

        $invalid = $bywhen['22/10/2026 12:00'];
        $this->assertSame(5, $invalid['seconds']);
        $this->assertSame('< 1m', $invalid['duration']);
        $this->assertFalse($invalid['recordingvalid']);

        $future = $bywhen['25/11/2026 16:30'];
        $this->assertSame(0, $future['seconds']);
        $this->assertTrue($future['future']);
        $this->assertSame('1h 30m', $future['classduration']);
        $this->assertArrayNotHasKey('recordingvalid', $future);
    }

    /**
     * Student cards read General only. The session list reads Detalle only.
     */
    public function test_conexiones_general_and_detalle_are_separate_payloads(): void {
        $cards = \report_courseradar\conexiones_client::summarise([
            'datosInforme' => [
                'General' => [
                    'Tipo' => 1,
                    'HorasTelepresencia' => "18h 52'",
                    'HorasZoom' => "9h 8'",
                    'PorcentajeDirecto' => '49%',
                ],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIRECTO);
        $this->assertSame('9h 8m · 49%', $cards['label']);
        $this->assertSame(9 * 3600 + 8 * 60, $cards['seconds']);
        $this->assertSame([], $cards['rows']);

        $deferred = \report_courseradar\conexiones_client::summarise([
            'datosInforme' => [
                'General' => [
                    'Tipo' => 2,
                    'HorasTelepresencia' => "18h 52'",
                    'HorasVimeo' => "9h 9'",
                    'PorcentajeDiferido' => '49%',
                ],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIFERIDO);
        $this->assertSame('9h 9m · 49%', $deferred['label']);
        $this->assertSame([], $deferred['rows']);

        $detail = \report_courseradar\conexiones_client::summarise([
            'datosInforme' => [
                'Asistencias' => [[
                    'Dia' => '30/09/2026',
                    'Sesion' => '1',
                    'Inicio' => '18:00',
                    'Fin' => '19:30',
                    'ValorClase' => "1h 30'",
                    'PorcentajeVisionado' => '34%',
                    'GrabacionValida' => true,
                    'Futura' => false,
                ]],
                'Conexiones' => [[
                    'Dia' => '30/09/2026',
                    'TiempoZoom' => "1h 55'",
                ]],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIFERIDO);
        $this->assertCount(1, $detail['rows']);
        $this->assertSame(1836, $detail['rows'][0]['seconds']);
        $this->assertSame('18:00', $detail['rows'][0]['start']);
        $this->assertTrue($detail['rows'][0]['recordingvalid']);
        $this->assertSame('30m', $detail['label']);
    }

    /**
     * A named duration still wins. A percentage above 100% stays inside ValorClase.
     * The tipo 2 flag wins when both reports send GrabacionValida.
     */
    public function test_conexiones_percent_does_not_replace_an_explicit_time(): void {
        $kept = \report_courseradar\conexiones_client::summarise([
            'Asistencias' => [[
                'Dia' => '23/09/2026',
                'Inicio' => '19:00',
                'ValorClase' => "1h 30'",
                'TiempoVimeo' => "1h 2'",
                'PorcentajeVisionado' => '10%',
                'GrabacionValida' => true,
            ]],
        ], \report_courseradar\conexiones_client::TIPO_DIFERIDO);
        $this->assertSame(62 * 60, $kept['rows'][0]['seconds']);
        $this->assertSame('1h 2m', $kept['rows'][0]['duration']);

        $capped = \report_courseradar\conexiones_client::summarise([
            'Asistencias' => [[
                'Dia' => '23/09/2026',
                'Inicio' => '19:00',
                'ValorClase' => "1h 30'",
                'PorcentajeVisionado' => '150%',
            ]],
        ], \report_courseradar\conexiones_client::TIPO_DIRECTO);
        $this->assertSame(90 * 60, $capped['rows'][0]['seconds']);
        $this->assertSame(90 * 60, $capped['seconds']);

        $live = \report_courseradar\conexiones_client::summarise([
            'Asistencias' => [[
                'Dia' => '30/09/2026',
                'Inicio' => '16:30',
                'ValorClase' => "1h 30'",
                'PorcentajeVisionado' => '50%',
                'GrabacionValida' => true,
                'Futura' => false,
            ]],
        ], \report_courseradar\conexiones_client::TIPO_DIRECTO);
        $delayed = \report_courseradar\conexiones_client::summarise([
            'Asistencias' => [
                [
                    'Dia' => '30/09/2026',
                    'Inicio' => '16:30',
                    'ValorClase' => "1h 4'",
                    'PorcentajeVisionado' => '99.97%',
                    'GrabacionValida' => false,
                    'Futura' => false,
                ],
                [
                    'Dia' => '25/11/2026',
                    'Inicio' => '16:30',
                    'ValorClase' => "1h 30'",
                    'Futura' => true,
                ],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIFERIDO);
        $rows = \report_courseradar\conexiones_client::sessions_from_informe($live['rows'], $delayed['rows']);
        $bywhen = [];
        foreach ($rows as $row) {
            $bywhen[$row['when'] . ' ' . $row['start']] = $row;
        }
        $this->assertCount(2, $rows);
        $this->assertSame(45 * 60, $bywhen['30/09/2026 16:30']['live']);
        $this->assertSame('50%', $bywhen['30/09/2026 16:30']['livelabel']);
        $this->assertSame(64 * 60, $bywhen['30/09/2026 16:30']['delayed']);
        $this->assertSame('99.97%', $bywhen['30/09/2026 16:30']['delayedlabel']);
        // The live report is applied first, so its ValorClase stays as the class length.
        $this->assertSame('1h 30m', $bywhen['30/09/2026 16:30']['classlabel']);
        $this->assertFalse($bywhen['30/09/2026 16:30']['recordingvalid']);
        $this->assertTrue($bywhen['25/11/2026 16:30']['future']);
        $this->assertSame('0', $bywhen['25/11/2026 16:30']['livelabel']);
        $this->assertSame('0', $bywhen['25/11/2026 16:30']['delayedlabel']);
        $this->assertArrayNotHasKey('recordingvalid', $bywhen['25/11/2026 16:30']);
    }

    /**
     * A future class is listed with both times at 0. One already in visionado is not repeated.
     */
    public function test_include_future_sessions_adds_unheld_classes_at_zero(): void {
        $sessions = [
            [
                'when' => '23/09/2026',
                'start' => '19:00',
                'live' => 18 * 60,
                'delayed' => 0,
                'livelabel' => '18m',
                'delayedlabel' => '—',
            ],
        ];
        $informe = [
            [
                'when' => '23/09/2026',
                'start' => '19:00',
                'future' => false,
                'classseconds' => 104 * 60,
            ],
            [
                'when' => '04/11/2026',
                'start' => '19:00',
                'end' => '20:30',
                'future' => true,
                'classseconds' => 90 * 60,
            ],
            [
                'when' => '04/11/2026',
                'start' => '19:00',
                'end' => '20:30',
                'future' => true,
                'classseconds' => 90 * 60,
            ],
        ];
        $rows = \report_courseradar\conexiones_client::include_future_sessions($sessions, $informe, $informe);
        $this->assertCount(2, $rows);
        $this->assertSame('23/09/2026', $rows[0]['when']);
        $this->assertSame(18 * 60, $rows[0]['live']);
        $this->assertSame('04/11/2026', $rows[1]['when']);
        $this->assertSame('19:00', $rows[1]['start']);
        $this->assertSame(0, $rows[1]['live']);
        $this->assertSame(0, $rows[1]['delayed']);
        $this->assertSame('0', $rows[1]['livelabel']);
        $this->assertSame('0', $rows[1]['delayedlabel']);
        $this->assertTrue($rows[1]['future']);
        $this->assertSame('1h 30m', $rows[1]['classlabel']);
    }

    /**
     * Session rows use TiempoZoom and TiempoVimeo. A past class at zero is kept.
     */
    public function test_sessions_from_informe_uses_zoom_and_vimeo(): void {
        $live = \report_courseradar\conexiones_client::summarise([
            'Asistencias' => [
                [
                    'Dia' => '30/09/2026',
                    'Inicio' => '16:30',
                    'Fin' => '18:00',
                    'TiempoZoom' => "0h 0'",
                    'DuracionReal' => "1h 4'",
                ],
                [
                    'Dia' => '01/10/2026',
                    'Inicio' => '12:00',
                    'TiempoZoom' => "0h 0'",
                    'DuracionReal' => "1h 13'",
                ],
                [
                    'Dia' => '08/10/2026',
                    'Inicio' => '12:00',
                    'TiempoZoom' => "1h 30'",
                    'ValorClase' => "1h 30'",
                    'DuracionReal' => "1h 46'",
                ],
                [
                    'Dia' => '03/11/2026',
                    'Inicio' => '19:30',
                    'TiempoZoom' => "1h 30'",
                    'DuracionReal' => "2h 0'",
                ],
                [
                    'Dia' => '05/11/2026',
                    'Inicio' => '12:00',
                    'ValorClase' => "1h 30'",
                    'Futura' => true,
                ],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIRECTO);
        $delayed = \report_courseradar\conexiones_client::summarise([
            'Asistencias' => [
                [
                    'Dia' => '30/09/2026',
                    'Inicio' => '16:30',
                    'TiempoVimeo' => "1h 4'",
                    'DuracionReal' => "1h 4'",
                ],
                [
                    'Dia' => '01/10/2026',
                    'Inicio' => '12:00',
                    'TiempoVimeo' => "0h 0'",
                    'DuracionReal' => "1h 13'",
                ],
                [
                    'Dia' => '08/10/2026',
                    'Inicio' => '12:00',
                    'TiempoVimeo' => "0h 2'",
                    'ValorClase' => "1h 30'",
                    'DuracionReal' => "1h 46'",
                ],
                [
                    'Dia' => '21/10/2026',
                    'Inicio' => '16:30',
                    'TiempoVimeo' => "1h 30'",
                    'DuracionReal' => "2h 0'",
                ],
                [
                    'Dia' => '28/10/2026',
                    'Inicio' => '16:30',
                    'TiempoVimeo' => "1h 30'",
                    'DuracionReal' => "1h 34'",
                ],
                [
                    'Dia' => '05/11/2026',
                    'Inicio' => '12:00',
                    'ValorClase' => "1h 30'",
                    'Futura' => true,
                ],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIFERIDO);

        $rows = \report_courseradar\conexiones_client::sessions_from_informe($live['rows'], $delayed['rows']);
        $bywhen = [];
        foreach ($rows as $row) {
            $bywhen[$row['when'] . ' ' . $row['start']] = $row;
        }

        $this->assertCount(7, $rows);
        $this->assertSame(0, $bywhen['30/09/2026 16:30']['live']);
        $this->assertSame("0h 0'", $bywhen['30/09/2026 16:30']['livelabel']);
        $this->assertSame(64 * 60, $bywhen['30/09/2026 16:30']['delayed']);
        $this->assertSame("1h 4'", $bywhen['30/09/2026 16:30']['delayedlabel']);
        $this->assertSame('1h 4m', $bywhen['30/09/2026 16:30']['classlabel']);
        $this->assertFalse($bywhen['30/09/2026 16:30']['future']);

        $this->assertSame(0, $bywhen['01/10/2026 12:00']['live']);
        $this->assertSame(0, $bywhen['01/10/2026 12:00']['delayed']);
        $this->assertSame("0h 0'", $bywhen['01/10/2026 12:00']['delayedlabel']);
        $this->assertSame('1h 13m', $bywhen['01/10/2026 12:00']['classlabel']);
        $this->assertFalse($bywhen['01/10/2026 12:00']['future']);

        $this->assertSame(90 * 60, $bywhen['08/10/2026 12:00']['live']);
        $this->assertSame("1h 30'", $bywhen['08/10/2026 12:00']['livelabel']);
        $this->assertSame(2 * 60, $bywhen['08/10/2026 12:00']['delayed']);
        $this->assertSame("0h 2'", $bywhen['08/10/2026 12:00']['delayedlabel']);
        $this->assertSame('1h 46m', $bywhen['08/10/2026 12:00']['classlabel']);
        $this->assertSame(90 * 60, $bywhen['08/10/2026 12:00']['planseconds']);
        $this->assertSame(0, $bywhen['30/09/2026 16:30']['planseconds']);

        $this->assertSame(90 * 60, $bywhen['21/10/2026 16:30']['delayed']);
        $this->assertSame("1h 30'", $bywhen['21/10/2026 16:30']['delayedlabel']);
        $this->assertSame(0, $bywhen['21/10/2026 16:30']['live']);
        $this->assertSame('2h', $bywhen['21/10/2026 16:30']['classlabel']);

        $this->assertSame(90 * 60, $bywhen['28/10/2026 16:30']['delayed']);
        $this->assertSame('1h 34m', $bywhen['28/10/2026 16:30']['classlabel']);

        $this->assertSame(90 * 60, $bywhen['03/11/2026 19:30']['live']);
        $this->assertSame(0, $bywhen['03/11/2026 19:30']['delayed']);
        $this->assertSame('2h', $bywhen['03/11/2026 19:30']['classlabel']);

        $this->assertSame('05/11/2026', $rows[6]['when']);
        $this->assertTrue($rows[6]['future']);
        $this->assertSame('0', $rows[6]['livelabel']);
        $this->assertSame('0', $rows[6]['delayedlabel']);
        $this->assertSame('1h 30m', $rows[6]['classlabel']);
    }

    /**
     * Live visionado is one row per class. The clock in FechaInicio is not a duration.
     */
    public function test_visionado_directo_scheduled_class(): void {
        $data = [
            'General' => ['TiempoTotal' => '1h 30\''],
            'Grabaciones' => [
                [
                    'IdReunion' => '8841',
                    'Fecha' => '13/10/2026',
                    'FechaInicio' => '13/10/2026 18:00',
                    'FechaFin' => '13/10/2026 20:00',
                    'TiempoTotalUnico' => '00:45:00',
                ],
            ],
        ];
        $out = \report_courseradar\conexiones_client::summarise_visionado(
            $data,
            \report_courseradar\conexiones_client::TIPO_DIRECTO
        );
        $this->assertTrue($out['ok']);
        $this->assertSame(1, $out['count']);
        $this->assertSame(90 * 60, $out['seconds']);
        $this->assertSame('1h 30m', $out['label']);
        $this->assertSame('13/10/2026', $out['rows'][0]['when']);
        $this->assertSame('18:00', $out['rows'][0]['start']);
        $this->assertSame('20:00', $out['rows'][0]['end']);
        $this->assertSame('45m', $out['rows'][0]['duration']);
        $this->assertSame(45 * 60, $out['rows'][0]['seconds']);
        $this->assertSame(2 * 3600, $out['rows'][0]['scheduled']);
        $this->assertSame('8841', $out['rows'][0]['reunion']);
        $this->assertSame([], $out['rows'][0]['recordings']);
    }

    /**
     * On-demand visionado has no FechaFin and may list several recordings for one class.
     */
    public function test_visionado_diferido_recordings_and_wrapper(): void {
        $data = [
            'datosInforme' => [
                'Grabaciones' => [
                    [
                        'IdReunion' => 12,
                        'Fecha' => '07/10/2025',
                        'FechaInicio' => '07/10/2025 16:30:00',
                        'TiempoTotalUnico' => 125,
                        'IdsGrabacion' => [10, '11'],
                    ],
                ],
            ],
        ];
        $out = \report_courseradar\conexiones_client::summarise_visionado(
            $data,
            \report_courseradar\conexiones_client::TIPO_DIFERIDO
        );
        $this->assertSame(1, $out['count']);
        $this->assertSame(125, $out['seconds']);
        $this->assertSame('2m', $out['label']);
        $this->assertSame('16:30', $out['rows'][0]['start']);
        $this->assertSame('', $out['rows'][0]['end']);
        $this->assertSame(125, $out['rows'][0]['seconds']);
        $this->assertSame(0, $out['rows'][0]['scheduled']);
        $this->assertSame(['10', '11'], $out['rows'][0]['recordings']);
        $this->assertSame('12', $out['rows'][0]['reunion']);
    }

    /**
     * Live and recording times for the same class share one row. Oldest class first.
     */
    public function test_visionado_merges_live_and_recording_by_reunion(): void {
        $live = \report_courseradar\conexiones_client::summarise_visionado([
            'Grabaciones' => [
                [
                    'IdReunion' => '10',
                    'Fecha' => '01/10/2026',
                    'FechaInicio' => '01/10/2026 18:00',
                    'FechaFin' => '01/10/2026 20:00',
                    'TiempoTotalUnico' => '00:45:00',
                ],
                [
                    'IdReunion' => '11',
                    'Fecha' => '08/10/2026',
                    'FechaInicio' => '08/10/2026 18:00',
                    'FechaFin' => '08/10/2026 19:00',
                    'TiempoTotalUnico' => '00:20:00',
                ],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIRECTO);
        $delayed = \report_courseradar\conexiones_client::summarise_visionado([
            'Grabaciones' => [
                [
                    'IdReunion' => 10,
                    'Fecha' => '01/10/2026',
                    'FechaInicio' => '01/10/2026 18:00',
                    'TiempoTotalUnico' => '01:10:00',
                    'IdsGrabacion' => [3],
                ],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIFERIDO);

        $rows = \report_courseradar\conexiones_client::merge_session_rows($live['rows'], $delayed['rows']);
        $this->assertCount(2, $rows);
        $this->assertSame('01/10/2026', $rows[0]['when']);
        $this->assertSame(45 * 60, $rows[0]['live']);
        $this->assertSame(70 * 60, $rows[0]['delayed']);
        $this->assertSame('1h 10m', $rows[0]['delayedlabel']);
        $this->assertSame(2 * 3600, $rows[0]['scheduled']);
        $this->assertSame('18:00', $rows[0]['start']);
        $this->assertSame('20:00', $rows[0]['end']);
        $this->assertSame('08/10/2026', $rows[1]['when']);
        $this->assertSame(20 * 60, $rows[1]['live']);
        $this->assertSame(0, $rows[1]['delayed']);
        $this->assertSame('—', $rows[1]['delayedlabel']);
        $this->assertSame(3600, $rows[1]['scheduled']);
    }

    /**
     * Without General.TiempoTotal the class times are added together.
     */
    public function test_visionado_sums_rows_when_general_is_missing(): void {
        $out = \report_courseradar\conexiones_client::summarise_visionado([
            'Grabaciones' => [
                ['Fecha' => '01/10/2026', 'FechaInicio' => '01/10/2026 09:00', 'TiempoTotalUnico' => '00:10:00'],
                ['Fecha' => '08/10/2026', 'FechaInicio' => '08/10/2026 09:00', 'TiempoTotalUnico' => '00:20:00'],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIFERIDO);
        $this->assertSame(30 * 60, $out['seconds']);
        $this->assertSame(2, $out['count']);
    }

    /**
     * Empty or unknown payload does not throw and reports zero.
     */
    public function test_conexiones_summarise_empty(): void {
        $out = \report_courseradar\conexiones_client::summarise(null);
        $this->assertTrue($out['ok']);
        $this->assertSame(0, $out['count']);
        $this->assertSame(0, $out['seconds']);
    }

    /**
     * API is not configured without Zoom or local OAuth settings.
     */
    public function test_conexiones_not_configured_by_default(): void {
        $this->resetAfterTest();
        set_config('reusezoomapi', 0, 'report_courseradar');
        $this->assertFalse(\report_courseradar\conexiones_client::is_configured());
    }

    /**
     * Queue rows are created and freshness follows TTL.
     */
    public function test_conexiones_store_ask_and_freshness(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();
        \report_courseradar\conexiones_store::ask_many((int)$course->id, [(int)$user->id]);
        $row = \report_courseradar\conexiones_store::get((int)$course->id, (int)$user->id);
        $this->assertNotNull($row);
        $this->assertFalse(\report_courseradar\conexiones_store::is_fresh($row));
        $row->timefetched = time();
        $row->livelabel = '1h';
        \report_courseradar\conexiones_store::save((int)$course->id, (int)$user->id, [
            'live'    => ['ok' => true, 'label' => '1h', 'seconds' => 3600],
            'delayed' => ['ok' => true, 'label' => '0', 'seconds' => 0],
        ]);
        $fresh = \report_courseradar\conexiones_store::get((int)$course->id, (int)$user->id);
        $this->assertTrue(\report_courseradar\conexiones_store::is_fresh($fresh));
        $this->assertSame('1h', $fresh->livelabel);
    }

    /**
     * GetInformeAsistenciaAlumno example: Clases, PorcentajeGrabacion and HorasGrabacion.
     */
    public function test_conexiones_summarise_asistencia_informe(): void {
        $data = [
            'correcto'  => true,
            'resultado' => 1,
            'datosInforme' => [
                'General' => [
                    'Alumno'              => 'Nombre Apellido Apellido',
                    'AlumnoId'            => 'nombre.apellido',
                    'Curso'               => 'Grado en Magisterio de Educación Primaria',
                    'CursoId'             => '-34',
                    'HorasClaseGrabacion' => "14h 36'",
                    'HorasGrabacion'      => "7h 52'",
                    'PorcentajeGrabacion' => '56%',
                ],
                'Clases' => [
                    [
                        'Dia'                 => '01/10/2026',
                        'Inicio'              => '13:30',
                        'Fin'                 => '15:00',
                        'Profesor'            => 'Nombre Del Profesor',
                        'Asignatura'          => 'Lengua Española',
                        'ValorClase'          => "1h 20'",
                        'PorcentajeGrabacion' => '94%',
                        'GrabacionValida'     => true,
                        'Futura'              => false,
                    ],
                    [
                        'Dia'                 => '17/12/2026',
                        'Inicio'              => '13:30',
                        'Fin'                 => '15:00',
                        'Profesor'            => 'Nombre Del Profesor',
                        'Asignatura'          => 'Lengua Española',
                        'ValorClase'          => "1h 30'",
                        'PorcentajeGrabacion' => '0%',
                        'Futura'              => true,
                    ],
                ],
            ],
        ];
        $out = \report_courseradar\conexiones_client::summarise(
            $data,
            \report_courseradar\conexiones_client::TIPO_DIFERIDO
        );

        $this->assertTrue($out['ok']);
        // The card total is HorasGrabacion, not HorasClaseGrabacion (the planned length).
        $this->assertSame(7 * 3600 + 52 * 60, $out['seconds']);
        $this->assertSame('7h 52m · 56%', $out['label']);
        $this->assertSame('56%', $out['percent']);
        $this->assertSame(2, $out['count']);

        $held = $out['rows'][0];
        $this->assertSame('01/10/2026', $held['when']);
        $this->assertSame('13:30', $held['start']);
        $this->assertSame('15:00', $held['end']);
        // 94 % of 1h 20' is 75 min 12 s.
        $this->assertSame(4512, $held['seconds']);
        $this->assertSame('1h 15m', $held['duration']);
        $this->assertSame('94%', $held['watchlabel']);
        $this->assertSame(4800, $held['classseconds']);
        $this->assertSame(4800, $held['planseconds']);
        $this->assertTrue($held['recordingvalid']);
        $this->assertFalse($held['future']);

        $future = $out['rows'][1];
        $this->assertSame('17/12/2026', $future['when']);
        $this->assertSame(0, $future['seconds']);
        $this->assertSame(5400, $future['classseconds']);
        $this->assertTrue($future['future']);
        $this->assertArrayNotHasKey('recordingvalid', $future);

        // The class list joins into the session rows like the old report.
        $sessions = \report_courseradar\conexiones_client::sessions_from_informe([], $out['rows']);
        $this->assertCount(2, $sessions);
        $this->assertSame('94%', $sessions[0]['delayedlabel']);
        $this->assertSame(4512, $sessions[0]['delayed']);
        $this->assertSame('0', $sessions[0]['livelabel']);
        $this->assertTrue($sessions[1]['future']);
        // The informe sends 0% for a class that has not been held: it is shown as written.
        $this->assertSame('0%', $sessions[1]['delayedlabel']);
        $this->assertSame(0, $sessions[1]['delayed']);
    }

    /**
     * HorasClaseGrabacion is the planned length. It is never the student's time.
     */
    public function test_conexiones_summarise_asistencia_planned_hours_are_not_student_time(): void {
        $out = \report_courseradar\conexiones_client::summarise([
            'datosInforme' => [
                'General' => [
                    'HorasClaseGrabacion' => "14h 36'",
                    'PorcentajeGrabacion' => '0%',
                ],
                'Clases' => [],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIFERIDO);
        $this->assertSame(0, $out['seconds']);
        $this->assertSame('0 · 0%', $out['label']);
    }

    /**
     * On tipo 1, PorcentajeGrabacion is the fallback when PorcentajeDirecto is missing.
     * The old PorcentajeDiferido and Asistencias keep priority over the new names.
     */
    public function test_conexiones_summarise_asistencia_keeps_old_names_first(): void {
        $general = ['HorasZoom' => "1h 0'", 'PorcentajeGrabacion' => '56%'];
        $live = \report_courseradar\conexiones_client::summarise(
            ['datosInforme' => ['General' => $general]],
            \report_courseradar\conexiones_client::TIPO_DIRECTO
        );
        $this->assertSame('56%', $live['percent']);
        $this->assertSame('1h · 56%', $live['label']);

        $both = \report_courseradar\conexiones_client::summarise([
            'datosInforme' => [
                'General' => [
                    'HorasVimeo'          => "2h 0'",
                    'PorcentajeDiferido'  => '12.29%',
                    'PorcentajeGrabacion' => '56%',
                ],
                'Asistencias' => [
                    ['Dia' => '30/09/2026', 'Inicio' => '16:30', 'ValorClase' => "1h 0'", 'PorcentajeVisionado' => '50%'],
                ],
                'Clases' => [
                    ['Dia' => '01/10/2026', 'Inicio' => '16:30', 'ValorClase' => "1h 0'", 'PorcentajeGrabacion' => '100%'],
                ],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIFERIDO);
        $this->assertSame('2h · 12.29%', $both['label']);
        $this->assertSame(1, $both['count']);
        $this->assertSame('30/09/2026', $both['rows'][0]['when']);
        $this->assertSame(1800, $both['rows'][0]['seconds']);
    }

    /**
     * The new endpoint body has neither Rol nor Tipo. The old one keeps both.
     */
    public function test_conexiones_request_body_rol_only_for_old_endpoints(): void {
        $this->resetAfterTest();
        set_config('reusezoomapi', 0, 'report_courseradar');
        set_config('campus', 'udima', 'report_courseradar');
        $course = $this->getDataGenerator()->create_course(['idnumber' => '2026-27_10069_29491_16694']);
        $user   = $this->getDataGenerator()->create_user(['username' => 'nombre.apellido']);
        $client = \report_courseradar\conexiones_client::class;

        $new = $client::request_body($course, $user, 2, $client::PATH_ASISTENCIA);
        $this->assertSame([
            'Origen'     => 'udima',
            'AlumnoId'   => 'nombre.apellido',
            'AulaMoodle' => '2026-27_10069_29491_16694',
        ], $new);
        $this->assertArrayNotHasKey('Tipo', $new);
        $this->assertArrayNotHasKey('Rol', $new);

        $old = $client::request_body($course, $user, 2, $client::PATH_INFORME);
        $this->assertSame('alumno', $old['Rol']);
        $this->assertSame('nombre.apellido', $old['AlumnoId']);
        $this->assertSame('2026-27_10069_29491_16694', $old['AulaMoodle']);
        $this->assertSame(2, $old['Tipo']);
    }

    /**
     * Live (tipo 1) on GetInformeAsistenciaAlumno with the same structure as tipo 2.
     */
    public function test_conexiones_summarise_asistencia_live_same_structure_as_recordings(): void {
        $out = \report_courseradar\conexiones_client::summarise([
            'correcto'  => true,
            'resultado' => 1,
            'datosInforme' => [
                'General' => [
                    'HorasClaseGrabacion' => "14h 36'",
                    'HorasGrabacion'      => "7h 52'",
                    'PorcentajeGrabacion' => '56%',
                ],
                'Clases' => [
                    [
                        'Dia'                 => '01/10/2026',
                        'Inicio'              => '13:30',
                        'Fin'                 => '15:00',
                        'ValorClase'          => "1h 20'",
                        'PorcentajeGrabacion' => '94%',
                        'GrabacionValida'     => true,
                        'Futura'              => false,
                    ],
                    [
                        'Dia'                 => '17/12/2026',
                        'Inicio'              => '13:30',
                        'Fin'                 => '15:00',
                        'ValorClase'          => "1h 30'",
                        'PorcentajeGrabacion' => '0%',
                        'Futura'              => true,
                    ],
                ],
            ],
        ], \report_courseradar\conexiones_client::TIPO_DIRECTO);

        $this->assertTrue($out['ok']);
        // HorasGrabacion is the student's time. HorasClaseGrabacion is the planned length.
        $this->assertSame(7 * 3600 + 52 * 60, $out['seconds']);
        $this->assertSame('7h 52m · 56%', $out['label']);
        $this->assertSame('56%', $out['percent']);
        $this->assertSame(2, $out['count']);
        $this->assertSame(4512, $out['rows'][0]['seconds']);
        $this->assertSame('94%', $out['rows'][0]['watchlabel']);
        $this->assertTrue($out['rows'][1]['future']);
    }

    /**
     * Live names still win on tipo 1 when the new endpoint keeps sending them.
     */
    public function test_conexiones_summarise_asistencia_live_keeps_live_names(): void {
        $client = \report_courseradar\conexiones_client::class;
        $out = $client::summarise([
            'datosInforme' => [
                'General' => [
                    'HorasTelepresencia'  => "18h 52'",
                    'HorasZoom'           => "9h 8'",
                    'PorcentajeDirecto'   => '49%',
                    'HorasGrabacion'      => "1h 0'",
                    'PorcentajeGrabacion' => '56%',
                ],
                'Asistencias' => [
                    [
                        'Dia'                 => '30/09/2026',
                        'Inicio'              => '16:30',
                        'ValorClase'          => "1h 0'",
                        'PorcentajeVisionado' => '50%',
                    ],
                ],
            ],
        ], $client::TIPO_DIRECTO);
        $this->assertSame('9h 8m · 49%', $out['label']);
        $this->assertSame(9 * 3600 + 8 * 60, $out['seconds']);
        $this->assertSame(1800, $out['rows'][0]['seconds']);
        $this->assertSame('50%', $out['rows'][0]['watchlabel']);

        // Planned hours alone are not the student's time, in either name.
        $planned = $client::summarise([
            'datosInforme' => [
                'General' => ['HorasClaseGrabacion' => "14h 36'", 'HorasTelepresencia' => "18h 52'"],
                'Clases'  => [],
            ],
        ], $client::TIPO_DIRECTO);
        $this->assertSame(0, $planned['seconds']);
        $this->assertSame('0', $planned['label']);
    }

    /**
     * Whatever tipo the caller passes, the attendance report body has no Tipo and no Rol.
     */
    public function test_conexiones_request_body_live_without_rol(): void {
        $this->resetAfterTest();
        set_config('reusezoomapi', 0, 'report_courseradar');
        set_config('campus', 'udima', 'report_courseradar');
        $course = $this->getDataGenerator()->create_course(['idnumber' => '2026-27_10069_29491_16694']);
        $user   = $this->getDataGenerator()->create_user(['username' => 'nombre.apellido']);
        $client = \report_courseradar\conexiones_client::class;

        $expected = [
            'Origen'     => 'udima',
            'AlumnoId'   => 'nombre.apellido',
            'AulaMoodle' => '2026-27_10069_29491_16694',
        ];
        $this->assertSame($expected, $client::request_body($course, $user, 1, $client::PATH_ASISTENCIA));
        $this->assertSame($expected, $client::request_body($course, $user, 0, $client::PATH_ASISTENCIA));
    }

    /**
     * The class list keeps Asignatura and Profesor and joins live and recording by day and start.
     */
    public function test_sessions_from_informe_keeps_subject_and_teacher(): void {
        $client = \report_courseradar\conexiones_client::class;
        $class = static function (string $pct): array {
            return [
                'Dia'                 => '01/10/2026',
                'Inicio'              => '13:30',
                'Fin'                 => '15:00',
                'Profesor'            => 'Nombre Del Profesor',
                'Asignatura'          => 'Lengua Española',
                'ValorClase'          => "1h 20'",
                'PorcentajeGrabacion' => $pct,
                'GrabacionValida'     => true,
                'Futura'              => false,
            ];
        };
        $live = $client::summarise(['datosInforme' => ['Clases' => [$class('50%')]]], $client::TIPO_DIRECTO);
        $delayed = $client::summarise(['datosInforme' => ['Clases' => [$class('94%')]]], $client::TIPO_DIFERIDO);
        $this->assertSame('Lengua Española', $live['rows'][0]['subject']);
        $this->assertSame('Nombre Del Profesor', $live['rows'][0]['teacher']);

        $sessions = $client::sessions_from_informe($live['rows'], $delayed['rows']);
        $this->assertCount(1, $sessions);
        $this->assertSame('Lengua Española', $sessions[0]['subject']);
        $this->assertSame('Nombre Del Profesor', $sessions[0]['teacher']);
        // Percentage of ValorClase (1h 20' = 4800 s).
        $this->assertSame(2400, $sessions[0]['live']);
        $this->assertSame(4512, $sessions[0]['delayed']);
        $this->assertSame('50%', $sessions[0]['livelabel']);
        $this->assertSame('94%', $sessions[0]['delayedlabel']);
        $this->assertSame(4800, $sessions[0]['planseconds']);
        $this->assertTrue($sessions[0]['recordingvalid']);
        $this->assertFalse($sessions[0]['future']);

        // A class sent only by one side keeps the subject and a zero on the other side.
        $onlylive = $client::sessions_from_informe($live['rows'], []);
        $this->assertSame('Lengua Española', $onlylive[0]['subject']);
        $this->assertSame(0, $onlylive[0]['delayed']);
    }

    /**
     * Student time is the percentage of ValorClase. Without ValorClase it is the
     * percentage of DuracionReal, and the old names still work.
     */
    public function test_conexiones_class_time_is_percentage_of_the_class(): void {
        $client = \report_courseradar\conexiones_client::class;
        $rows = $client::summarise(['datosInforme' => ['Clases' => [
            ['Dia' => '01/10/2026', 'Inicio' => '13:30', 'ValorClase' => "1h 20'", 'PorcentajeGrabacion' => '50%'],
            ['Dia' => '02/10/2026', 'Inicio' => '13:30', 'DuracionReal' => "1h 44'", 'PorcentajeGrabacion' => '50%'],
            ['Dia' => '03/10/2026', 'Inicio' => '13:30', 'ValorClase' => "1h 0'", 'PorcentajeVisionado' => '25%'],
            ['Dia' => '04/10/2026', 'Inicio' => '13:30', 'ValorClase' => "1h 0'", 'TiempoVimeo' => "0h 18'"],
        ]]], $client::TIPO_DIFERIDO)['rows'];
        $this->assertSame(2400, $rows[0]['seconds']);
        $this->assertSame(52 * 60, $rows[1]['seconds']);
        $this->assertSame(900, $rows[2]['seconds']);
        $this->assertSame(18 * 60, $rows[3]['seconds']);
        // A percentage over 100 does not go above the class.
        $capped = $client::summarise(['datosInforme' => ['Clases' => [
            ['Dia' => '01/10/2026', 'Inicio' => '13:30', 'ValorClase' => "1h 0'", 'PorcentajeGrabacion' => '130%'],
        ]]], $client::TIPO_DIFERIDO)['rows'];
        $this->assertSame(3600, $capped[0]['seconds']);
    }

    /**
     * No path used by the views reaches the old connection endpoints.
     */
    public function test_conexiones_views_only_reach_the_attendance_endpoint(): void {
        $client = \report_courseradar\conexiones_client::class;
        $this->assertSame('/Informes/GetInformeAsistenciaAlumno', $client::PATH_ASISTENCIA);

        // The fetch_tipo() method asks for the attendance report unless a caller names another path.
        $params = (new \ReflectionMethod($client, 'fetch_tipo'))->getParameters();
        $this->assertSame('path', $params[4]->getName());
        $this->assertSame($client::PATH_ASISTENCIA, $params[4]->getDefaultValue());

        // The methods behind the cards, the table, the task and the class detail.
        $old = ['PATH_INFORME', 'PATH_GENERAL', 'PATH_DETALLE', 'GetVisionado', 'GetInformeConexiones', 'fetch_visionado'];
        foreach (['fetch_user', 'fetch_cards', 'fetch_sessions'] as $method) {
            $ref = new \ReflectionMethod($client, $method);
            $lines = array_slice(
                file($ref->getFileName()),
                $ref->getStartLine() - 1,
                $ref->getEndLine() - $ref->getStartLine() + 1
            );
            $code = preg_replace('~/\*.*?\*/~s', '', implode('', $lines));
            foreach ($old as $needle) {
                $this->assertStringNotContainsString($needle, $code, "$method must not use $needle");
            }
            $via = strpos($code, 'fetch_asistencia') !== false || strpos($code, 'fetch_user') !== false;
            $this->assertTrue($via, "$method must go through fetch_asistencia()");
            $this->assertStringNotContainsString('fetch_tipo', $code, $method);
        }

        // The conexiones.php file, the only endpoint of the views, has no other report call.
        $source = file_get_contents(__DIR__ . '/../conexiones.php');
        $this->assertStringNotContainsString('fetch_visionado', $source);
        $this->assertStringNotContainsString('fetch_cards', $source);
        $this->assertStringContainsString('fetch_sessions', $source);
    }

    /**
     * The stored class rows come back as the session list with subject and teacher.
     */
    public function test_conexiones_store_export_has_the_session_list(): void {
        $this->resetAfterTest();
        $client = \report_courseradar\conexiones_client::class;
        $course = $this->getDataGenerator()->create_course();
        $user   = $this->getDataGenerator()->create_user();
        $general = ['HorasGrabacion' => "1h 15m", 'PorcentajeGrabacion' => '94%'];
        $classes = [
            [
                'Dia' => '01/10/2026', 'Inicio' => '13:30', 'Fin' => '15:00', 'Profesor' => 'Ana Pérez',
                'Asignatura' => 'Lengua', 'ValorClase' => "1h 20'", 'PorcentajeGrabacion' => '94%',
                'GrabacionValida' => false, 'Futura' => false,
            ],
            [
                'Dia' => '17/12/2026', 'Inicio' => '13:30', 'Fin' => '15:00', 'Profesor' => 'Ana Pérez',
                'Asignatura' => 'Lengua', 'ValorClase' => "1h 30'", 'PorcentajeGrabacion' => '0%', 'Futura' => true,
            ],
        ];
        $delayed = $client::summarise(['datosInforme' => ['General' => $general, 'Clases' => $classes]], $client::TIPO_DIFERIDO);
        $live = $client::summarise(
            ['datosInforme' => ['General' => ['PorcentajeDirecto' => '49%'], 'Clases' => $classes]],
            $client::TIPO_DIRECTO
        );
        $live['ok'] = true;
        $delayed['ok'] = true;
        \report_courseradar\conexiones_store::save((int)$course->id, (int)$user->id, ['live' => $live, 'delayed' => $delayed]);

        $export = \report_courseradar\conexiones_store::export(
            \report_courseradar\conexiones_store::get((int)$course->id, (int)$user->id)
        );
        $this->assertCount(2, $export['sessions']);
        $held = $export['sessions'][0];
        $this->assertSame('01/10/2026', $held['when']);
        $this->assertSame('Lengua', $held['subject']);
        $this->assertSame('Ana Pérez', $held['teacher']);
        $this->assertFalse($held['recordingvalid']);
        $this->assertFalse($held['future']);
        $this->assertTrue($export['sessions'][1]['future']);
    }

    /**
     * The shared list template renders with every string defined.
     */
    public function test_sessions_list_template_renders(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/report/courseradar/index.php');
        $html = $PAGE->get_renderer('core')->render_from_template('report_courseradar/sessions_list', []);
        $this->assertStringContainsString('window.crSessions', $html);
        $this->assertStringContainsString('cr-sessions-wrap', $html);
        $this->assertStringNotContainsString('[[', $html);
        $this->assertStringContainsString(get_string('visionadosubject', 'report_courseradar'), $html);
        $this->assertStringContainsString(get_string('visionadoteacher', 'report_courseradar'), $html);
    }

    /**
     * Summarise both sides of one attendance response called without Tipo.
     *
     * @param array $data Decoded response.
     * @return array{live: array, delayed: array}
     */
    private function summarise_both_sides(array $data): array {
        $client = \report_courseradar\conexiones_client::class;
        $sides = $client::split_asistencia($data);
        return [
            'live'    => $client::summarise($sides['live'], $client::TIPO_DIRECTO),
            'delayed' => $client::summarise($sides['delayed'], $client::TIPO_DIFERIDO),
        ];
    }

    /**
     * One response without Tipo, with both sides named in General and in each class.
     */
    public function test_conexiones_asistencia_without_tipo_fields_named_by_side(): void {
        $client = \report_courseradar\conexiones_client::class;
        $both = $this->summarise_both_sides([
            'correcto' => true,
            'datosInforme' => [
                'General' => [
                    'HorasTelepresencia'  => "18h 52'",
                    'HorasZoom'           => "9h 8'",
                    'PorcentajeDirecto'   => '49%',
                    'HorasClaseGrabacion' => "14h 36'",
                    'HorasGrabacion'      => "7h 52'",
                    'PorcentajeGrabacion' => '56%',
                ],
                'Clases' => [
                    [
                        'Dia' => '01/10/2026', 'Inicio' => '13:30', 'Fin' => '15:00',
                        'Profesor' => 'Nombre Del Profesor', 'Asignatura' => 'Lengua Española',
                        'ValorClase' => "1h 20'",
                        'PorcentajeDirecto' => '50%', 'PorcentajeGrabacion' => '94%',
                        'GrabacionValida' => true, 'Futura' => false,
                    ],
                    [
                        'Dia' => '17/12/2026', 'Inicio' => '13:30', 'Fin' => '15:00',
                        'ValorClase' => "1h 30'", 'Futura' => true,
                    ],
                ],
            ],
        ]);
        $this->assertSame('9h 8m · 49%', $both['live']['label']);
        $this->assertSame('7h 52m · 56%', $both['delayed']['label']);
        // 50 % of 1h 20' is 40 min. 94 % is 75 min 12 s.
        $this->assertSame(2400, $both['live']['rows'][0]['seconds']);
        $this->assertSame('50%', $both['live']['rows'][0]['watchlabel']);
        $this->assertSame(4512, $both['delayed']['rows'][0]['seconds']);
        $this->assertSame('94%', $both['delayed']['rows'][0]['watchlabel']);
        // GrabacionValida belongs to the recording side only.
        $this->assertArrayNotHasKey('recordingvalid', $both['live']['rows'][0]);
        $this->assertTrue($both['delayed']['rows'][0]['recordingvalid']);

        $sessions = $client::sessions_from_informe($both['live']['rows'], $both['delayed']['rows']);
        $this->assertCount(2, $sessions);
        $this->assertSame('50%', $sessions[0]['livelabel']);
        $this->assertSame('94%', $sessions[0]['delayedlabel']);
        $this->assertSame('Lengua Española', $sessions[0]['subject']);
        $this->assertSame('Nombre Del Profesor', $sessions[0]['teacher']);
        $this->assertTrue($sessions[1]['future']);
    }

    /**
     * One response without Tipo, with a block per side.
     */
    public function test_conexiones_asistencia_without_tipo_block_per_side(): void {
        $client = \report_courseradar\conexiones_client::class;
        $both = $this->summarise_both_sides([
            'datosInforme' => [
                'Directo' => [
                    'General' => ['HorasZoom' => "1h 0'", 'PorcentajeDirecto' => '25%'],
                    'Clases' => [
                        ['Dia' => '01/10/2026', 'Inicio' => '13:30', 'ValorClase' => "1h 0'", 'PorcentajeVisionado' => '25%'],
                    ],
                ],
                'Grabaciones' => [
                    'General' => ['HorasGrabacion' => "2h 0'", 'PorcentajeGrabacion' => '50%'],
                    'Clases' => [
                        ['Dia' => '01/10/2026', 'Inicio' => '13:30', 'ValorClase' => "1h 0'", 'PorcentajeGrabacion' => '75%'],
                        ['Dia' => '02/10/2026', 'Inicio' => '13:30', 'ValorClase' => "1h 0'", 'PorcentajeGrabacion' => '10%'],
                    ],
                ],
            ],
        ]);
        $this->assertSame('1h · 25%', $both['live']['label']);
        $this->assertSame('2h · 50%', $both['delayed']['label']);
        $this->assertCount(1, $both['live']['rows']);
        $this->assertCount(2, $both['delayed']['rows']);

        // The same with a list of two reports, each with its Tipo.
        $both = $this->summarise_both_sides([
            ['Tipo' => 2, 'datosInforme' => ['General' => ['PorcentajeGrabacion' => '50%'], 'Clases' => []]],
            ['Tipo' => 1, 'datosInforme' => ['General' => ['PorcentajeDirecto' => '25%'], 'Clases' => []]],
        ]);
        $this->assertSame('25%', $both['live']['percent']);
        $this->assertSame('50%', $both['delayed']['percent']);
        $this->assertSame($client::TIPO_DIRECTO, 1);
    }

    /**
     * One response without Tipo, with classes that say their side, or nest it.
     */
    public function test_conexiones_asistencia_without_tipo_classes_marked_or_nested(): void {
        $client = \report_courseradar\conexiones_client::class;
        $both = $this->summarise_both_sides([
            'datosInforme' => [
                'General' => ['PorcentajeDirecto' => '25%', 'PorcentajeGrabacion' => '50%'],
                'Clases' => [
                    ['Tipo' => 1, 'Dia' => '01/10/2026', 'Inicio' => '13:30', 'ValorClase' => "1h 0'",
                        'PorcentajeVisionado' => '25%'],
                    ['Tipo' => 2, 'Dia' => '01/10/2026', 'Inicio' => '13:30', 'ValorClase' => "1h 0'",
                        'PorcentajeVisionado' => '75%'],
                ],
            ],
        ]);
        $sessions = $client::sessions_from_informe($both['live']['rows'], $both['delayed']['rows']);
        $this->assertCount(1, $sessions);
        $this->assertSame('25%', $sessions[0]['livelabel']);
        $this->assertSame('75%', $sessions[0]['delayedlabel']);

        $both = $this->summarise_both_sides([
            'datosInforme' => [
                'General' => ['PorcentajeDirecto' => '25%', 'PorcentajeGrabacion' => '50%'],
                'Clases' => [
                    [
                        'Dia' => '01/10/2026', 'Inicio' => '13:30', 'ValorClase' => "1h 0'",
                        'Directo' => ['PorcentajeVisionado' => '40%'],
                        'Grabacion' => ['PorcentajeGrabacion' => '60%', 'GrabacionValida' => false],
                    ],
                ],
            ],
        ]);
        $sessions = $client::sessions_from_informe($both['live']['rows'], $both['delayed']['rows']);
        $this->assertCount(1, $sessions);
        $this->assertSame('40%', $sessions[0]['livelabel']);
        $this->assertSame(1440, $sessions[0]['live']);
        $this->assertSame('60%', $sessions[0]['delayedlabel']);
        $this->assertFalse($sessions[0]['recordingvalid']);
    }

    /**
     * A response without Tipo that still looks like the tipo 2 answer keeps the recordings
     * as before, and the live side falls back to the same names.
     */
    public function test_conexiones_asistencia_without_tipo_recordings_shape_still_parsed(): void {
        $both = $this->summarise_both_sides([
            'datosInforme' => [
                'General' => ['HorasGrabacion' => "7h 52'", 'PorcentajeGrabacion' => '56%'],
                'Clases' => [
                    ['Dia' => '01/10/2026', 'Inicio' => '13:30', 'ValorClase' => "1h 20'", 'PorcentajeGrabacion' => '94%'],
                ],
            ],
        ]);
        $this->assertSame('7h 52m · 56%', $both['delayed']['label']);
        $this->assertSame(4512, $both['delayed']['rows'][0]['seconds']);
        // The live card does not borrow the recording total.
        $this->assertSame('', $both['live']['percent']);
        $this->assertSame(0, $both['live']['seconds']);
        $this->assertCount(0, $both['live']['rows']);
    }

    /**
     * Only the live side is named: the recording side stays empty.
     */
    public function test_conexiones_asistencia_without_tipo_live_only_named(): void {
        $both = $this->summarise_both_sides([
            'datosInforme' => [
                'General' => ['HorasZoom' => "3h 0'", 'PorcentajeDirecto' => '30%'],
                'Clases' => [
                    ['Dia' => '01/10/2026', 'Inicio' => '13:30', 'ValorClase' => "1h 0'", 'PorcentajeDirecto' => '50%'],
                ],
            ],
        ]);
        $this->assertSame('3h · 30%', $both['live']['label']);
        $this->assertSame(1800, $both['live']['rows'][0]['seconds']);
        $this->assertSame('', $both['delayed']['percent']);
        $this->assertSame(0, $both['delayed']['seconds']);
        $this->assertCount(0, $both['delayed']['rows']);
    }

    /**
     * The views make one attendance call, without Tipo, cached under the v2 key.
     */
    public function test_conexiones_views_make_one_call_without_tipo(): void {
        $client = \report_courseradar\conexiones_client::class;
        $source = static function (string $method) use ($client): string {
            $ref = new \ReflectionMethod($client, $method);
            $lines = array_slice(
                file($ref->getFileName()),
                $ref->getStartLine() - 1,
                $ref->getEndLine() - $ref->getStartLine() + 1
            );
            return preg_replace('~/\*.*?\*/~s', '', implode('', $lines));
        };
        foreach (['fetch_user', 'fetch_cards', 'fetch_sessions'] as $method) {
            $code = $source($method);
            $this->assertStringNotContainsString('fetch_tipo', $code, $method);
            $this->assertStringNotContainsString('TIPO_', $code, $method);
            $via = strpos($code, 'fetch_asistencia') !== false || strpos($code, 'fetch_user') !== false;
            $this->assertTrue($via, $method);
        }
        $code = $source('fetch_asistencia');
        $this->assertSame(1, substr_count($code, 'self::post('));
        $this->assertStringContainsString('_asistencia_v2', $code);
        $this->assertStringNotContainsString('_asistencia_v1', $code);
    }

    /**
     * The real response of GetInformeAsistenciaAlumno called without Tipo (Dev, 15 Dec 2026).
     */
    public function test_conexiones_asistencia_without_tipo_real_response(): void {
        $client = \report_courseradar\conexiones_client::class;
        $class = static function (string $day, string $valor, bool $future, ?bool $available): array {
            $item = [
                'Dia' => $day, 'Inicio' => '13:30', 'Fin' => '15:00',
                'Profesor' => 'Nombre Del Profesor', 'Asignatura' => 'Lengua Española',
                'ValorClase' => $valor,
                'PorcentajeDirecto' => '0%', 'PorcentajeGrabacion' => '0%',
                'Futura' => $future,
            ];
            if ($available !== null) {
                $item['GrabacionDisponible'] = $available;
            }
            return $item;
        };
        $data = [
            'correcto' => true,
            'resultado' => 1,
            'datosInforme' => [
                'General' => [
                    'AlumnoId' => 'nombre.apellido',
                    'Curso' => 'Grado',
                    'CursoId' => '-34',
                    'FechaActualizacion' => '15/12/2026',
                    'HorasClaseDirecto' => "14h 36'",
                    'HorasDirecto' => "0h 0'",
                    'PorcentajeDirecto' => '0%',
                    'HorasClaseGrabacion' => "14h 36'",
                    'HorasGrabacion' => "0h 0'",
                    'PorcentajeGrabacion' => '0%',
                ],
                'Clases' => [
                    $class('01/10/2026', "1h 20'", false, true),
                    $class('02/10/2026', "1h 20'", false, false),
                    $class('17/12/2026', "1h 30'", true, null),
                ],
            ],
        ];
        $both = $this->summarise_both_sides($data);

        // Planned hours (HorasClaseDirecto, HorasClaseGrabacion) are not the student's time.
        $this->assertSame('0 · 0%', $both['live']['label']);
        $this->assertSame('0 · 0%', $both['delayed']['label']);
        $this->assertSame(0, $both['live']['seconds']);
        $this->assertSame(0, $both['delayed']['seconds']);
        $this->assertCount(3, $both['live']['rows']);
        $this->assertCount(3, $both['delayed']['rows']);

        // GrabacionDisponible is the recording notice, on the recording side only.
        $this->assertTrue($both['delayed']['rows'][0]['recordingvalid']);
        $this->assertFalse($both['delayed']['rows'][1]['recordingvalid']);
        $this->assertArrayNotHasKey('recordingvalid', $both['delayed']['rows'][2]);
        $this->assertArrayNotHasKey('recordingvalid', $both['live']['rows'][1]);

        $sessions = $client::sessions_from_informe($both['live']['rows'], $both['delayed']['rows']);
        $this->assertCount(3, $sessions);
        $this->assertSame('01/10/2026', $sessions[0]['when']);
        $this->assertSame('13:30', $sessions[0]['start']);
        $this->assertSame('Lengua Española', $sessions[0]['subject']);
        $this->assertSame('Nombre Del Profesor', $sessions[0]['teacher']);
        $this->assertSame('0%', $sessions[0]['livelabel']);
        $this->assertSame('0%', $sessions[0]['delayedlabel']);
        $this->assertSame(4800, $sessions[0]['planseconds']);
        $this->assertFalse($sessions[1]['recordingvalid']);
        $this->assertTrue($sessions[2]['future']);
    }

    /**
     * Planned live hours alone are not the student's time, and a live side known only
     * by them does not take the recording figures.
     */
    public function test_conexiones_asistencia_planned_live_hours_are_not_student_time(): void {
        $client = \report_courseradar\conexiones_client::class;
        $live = $client::summarise([
            'datosInforme' => ['General' => ['HorasClaseDirecto' => "14h 36'"], 'Clases' => []],
        ], $client::TIPO_DIRECTO);
        $this->assertSame(0, $live['seconds']);

        $both = $this->summarise_both_sides([
            'datosInforme' => [
                'General' => [
                    'HorasClaseDirecto' => "14h 36'",
                    'HorasGrabacion' => "7h 52'",
                    'PorcentajeGrabacion' => '56%',
                ],
                'Clases' => [],
            ],
        ]);
        $this->assertSame('7h 52m · 56%', $both['delayed']['label']);
        $this->assertSame('', $both['live']['percent']);
        $this->assertSame(0, $both['live']['seconds']);
    }

    /**
     * The teacher view renders the written session list without bars, with subject and
     * teacher. The student view keeps the bars and leaves subject and teacher out.
     */
    public function test_sessions_list_template_teacher_without_bars(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/report/courseradar/index.php');
        $renderer = $PAGE->get_renderer('core');
        $teacher = $renderer->render_from_template('report_courseradar/sessions_list', ['teacher' => true]);
        $student = $renderer->render_from_template('report_courseradar/sessions_list', []);
        $this->assertStringContainsString('var showBars = false;', $teacher);
        $this->assertStringContainsString('var showBars = true;', $student);
        $this->assertStringContainsString('var showMeta = true;', $teacher);
        $this->assertStringContainsString('var showMeta = false;', $student);
        $this->assertStringContainsString('if (showMeta && (row.subject || row.teacher)) {', $student);
        $this->assertStringContainsString('if (showBars) {', $teacher);
        $this->assertStringNotContainsString('{{', $teacher);

        $index = file_get_contents(__DIR__ . '/../index.php');
        $this->assertStringContainsString("'report_courseradar/sessions_list', ['teacher' => true]", $index);
        $studentview = file_get_contents(__DIR__ . '/../templates/student_view.mustache');
        $this->assertStringContainsString('{{> report_courseradar/sessions_list}}', $studentview);
    }

    /**
     * The per-session detail shows only the percentage, without the calculated time,
     * in both the student and the teacher view.
     */
    public function test_sessions_list_shows_only_the_percentage(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/report/courseradar/index.php');
        $renderer = $PAGE->get_renderer('core');
        foreach ([[], ['teacher' => true]] as $ctx) {
            $html = $renderer->render_from_template('report_courseradar/sessions_list', $ctx);
            $this->assertStringContainsString('var sideLabel = function(label) {', $html);
            $this->assertStringContainsString('sideLabel(row.livelabel)', $html);
            $this->assertStringContainsString('sideLabel(row.delayedlabel)', $html);
            $this->assertStringNotContainsString("clock + ' \\u00b7 '", $html);
        }
        foreach (['es', 'en'] as $lang) {
            require(__DIR__ . '/../lang/' . $lang . '/report_courseradar.php');
            $this->assertStringNotContainsString('total', $string['visionadoattended'], $lang);
            $this->assertStringNotContainsString('total', $string['visionadowatched'], $lang);
        }
        $this->assertSame('You attended', $string['visionadoattended']);
        $this->assertSame('You watched', $string['visionadowatched']);
        require(__DIR__ . '/../lang/es/report_courseradar.php');
        $this->assertSame('Has asistido un', $string['visionadoattended']);
        $this->assertSame('Has visto un', $string['visionadowatched']);
    }
}
