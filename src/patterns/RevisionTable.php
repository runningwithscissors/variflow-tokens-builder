<?php

namespace BisonDigital\VariflowBuilder\Craft\patterns;

use craft\db\Migration;

/**
 * Part revisions, kept as Builder › Parts › Edit saves and deletes sections and components
 * ({{%variflow_builder_part_revisions}}, EE's columns: Library\Edit\Revision). Times are Unix
 * seconds; people are user IDs.
 */
final class RevisionTable
{
    public const NAME = '{{%variflow_builder_part_revisions}}';

    public static function create(Migration $m): void
    {
        if ($m->db->tableExists(self::NAME)) {
            return;
        }
        $m->createTable(self::NAME, [
            'id' => $m->primaryKey(),
            'site_id' => $m->integer()->notNull(),
            'kind' => $m->string(16)->notNull(),
            'name' => $m->string(64)->notNull(),
            'schema' => $m->mediumText(),
            'partial' => $m->mediumText(),
            'note' => $m->string(16)->notNull()->defaultValue('saved'),
            'member_id' => $m->integer()->unsigned()->notNull()->defaultValue(0),
            'created_at' => $m->integer()->unsigned()->notNull()->defaultValue(0),
            'dateCreated' => $m->dateTime()->notNull(),
            'dateUpdated' => $m->dateTime()->notNull(),
            'uid' => $m->uid(),
        ]);
        $m->createIndex(null, self::NAME, ['site_id', 'kind', 'name', 'created_at']);
    }

    public static function drop(Migration $m): void
    {
        $m->dropTableIfExists(self::NAME);
    }
}
