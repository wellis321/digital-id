<?php
/** Make or complete the database. Safe to run again: it creates what is missing and drops nothing. */
class Schema
{
    public const ROLES = [1 => 'superadmin', 2 => 'organisation_admin', 3 => 'staff', 6 => 'admin'];

    /** @return int how many tables there are afterwards */
    public static function apply(): int
    {
        $db = getDbConnection();
        $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(dirname(__DIR__, 2) . '/sql/tables.sql'));
        try {
            foreach (preg_split('/;\s*$/m', $sql) as $statement) {
                if (trim($statement) !== '') $db->exec($statement);
            }
        } finally {
            $db->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
        $role = $db->prepare('INSERT IGNORE INTO roles (id, name, description) VALUES (?, ?, ?)');
        foreach (self::ROLES as $id => $name) $role->execute([$id, $name, ucfirst(str_replace('_', ' ', $name))]);
        CareCore::ensureSchema();
        TwoFactor::ensureSchema();
        return count($db->query('SHOW TABLES')->fetchAll());
    }
}
