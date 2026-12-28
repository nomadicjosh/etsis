<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_etsis\local;
defined("MOODLE_INTERNAL") || die();
/**
 * Keeps one directory-restricted person's contact details out of view. The account and its course access stay
 * as they are, so the person remains in their participant lists. Their email is hidden from other participants and
 * their phone numbers and profile picture are removed. Nothing is restored later: the person may add them again.
 * The request carries only references and a version, never the restriction, its reason or any contact detail.
 */
final class contact_privacy
{
    public static function execute(string $instancehash, #[\SensitiveParameter] string $payload): array
    {
        global $DB;
        $context = \context_system::instance();
        \core_external\external_api::validate_context($context);
        require_capability("local/etsis:syncsections", $context);
        require_capability("moodle/user:update", $context);
        if (
            (int) get_config("local_etsis", "enabled") !== 1 ||
            (int) get_config("local_etsis", "rostersync") !== 1 ||
            !hash_equals(hash("sha256", instance_identity::read()), $instancehash)
        ) {
            throw new \moodle_exception("provisioningunavailable", "local_etsis");
        }
        if (strlen($payload) > 1024) {
            throw new \moodle_exception("provisioningconflict", "local_etsis");
        }
        $p = json_decode($payload, true, 3, JSON_THROW_ON_ERROR);
        if (
            !is_array($p) ||
            count($p) !== 3 ||
            !is_string($p["person"] ?? null) ||
            !preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $p["person"]) ||
            !is_string($p["user"] ?? null) ||
            !preg_match('/^[1-9][0-9]{0,18}$/D', $p["user"]) ||
            (string) (int) $p["user"] !== $p["user"] ||
            !is_int($p["version"] ?? null) ||
            $p["version"] < 1 ||
            $p["version"] > 2147483646
        ) {
            throw new \moodle_exception("provisioningconflict", "local_etsis");
        }
        $user = $DB->get_record(
            "user",
            ["id" => (int) $p["user"], "deleted" => 0],
            "id, maildisplay, phone1, phone2, picture",
        );
        if (!$user || is_siteadmin($user)) {
            throw new \moodle_exception("provisioningconflict", "local_etsis");
        }
        $changed = false;
        $transaction = $DB->start_delegated_transaction();
        try {
            $update = (object) ["id" => $user->id];
            foreach (["maildisplay" => 0, "phone1" => "", "phone2" => ""] as $field => $value) {
                if ((string) $user->$field !== (string) $value) {
                    $update->$field = $value;
                }
            }
            if ((int) $user->picture !== 0) {
                get_file_storage()->delete_area_files(\context_user::instance($user->id)->id, "user", "icon");
                $update->picture = 0;
            }
            if (count((array) $update) > 1) {
                $DB->update_record("user", $update);
                $changed = true;
            }
            $transaction->allow_commit();
        } catch (\Throwable $error) {
            $transaction->rollback($error);
        }
        if ($changed) {
            \core\event\user_updated::create_from_userid($user->id)->trigger();
        }
        return [
            "protocol" => 1,
            "instance_hash" => $instancehash,
            "version" => $p["version"],
            "status" => "hidden",
        ];
    }
}
