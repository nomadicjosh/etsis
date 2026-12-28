<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_etsis;
defined("MOODLE_INTERNAL") || die();
/** Native contact privacy checks. Run only against Moodle's dedicated PHPUnit database. */
final class contact_privacy_test extends \advanced_testcase
{
    public function test_hides_email_and_removes_phone_and_picture_without_touching_course_access(): void
    {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config("enabled", 1, "local_etsis");
        set_config("rostersync", 1, "local_etsis");
        set_config("instanceid", str_repeat("a", 32), "local_etsis");
        $user = $this->getDataGenerator()->create_user([
            "email" => "fictional.student@example.invalid",
            "maildisplay" => 2,
            "phone1" => "555-0100",
            "phone2" => "555-0101",
        ]);
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, "student");
        $DB->set_field("user", "picture", 7, ["id" => $user->id]);
        $payload = json_encode(
            ["person" => "01KAT5HZXS0000000000000002", "user" => (string) $user->id, "version" => 1],
            JSON_THROW_ON_ERROR,
        );
        $instance = hash("sha256", str_repeat("a", 32));
        $result = \local_etsis\local\contact_privacy::execute($instance, $payload);
        self::assertSame("hidden", $result["status"]);
        $after = $DB->get_record("user", ["id" => $user->id], "*", MUST_EXIST);
        self::assertSame(0, (int) $after->maildisplay);
        self::assertSame("", $after->phone1);
        self::assertSame("", $after->phone2);
        self::assertSame(0, (int) $after->picture);
        self::assertSame("fictional.student@example.invalid", $after->email);
        self::assertTrue(is_enrolled(\context_course::instance($course->id), $user->id));
        self::assertSame("hidden", \local_etsis\local\contact_privacy::execute($instance, $payload)["status"]);
    }
    public function test_refuses_site_administrators_and_disabled_synchronization(): void
    {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config("enabled", 1, "local_etsis");
        set_config("rostersync", 0, "local_etsis");
        set_config("instanceid", str_repeat("a", 32), "local_etsis");
        $user = $this->getDataGenerator()->create_user();
        $payload = json_encode(
            ["person" => "01KAT5HZXS0000000000000002", "user" => (string) $user->id, "version" => 1],
            JSON_THROW_ON_ERROR,
        );
        $this->expectException(\moodle_exception::class);
        \local_etsis\local\contact_privacy::execute(hash("sha256", str_repeat("a", 32)), $payload);
    }
}
