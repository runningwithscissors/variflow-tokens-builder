<?php

namespace BisonDigital\VariflowBuilder\Craft\patterns;

use craft\db\Migration;

/**
 * Builder's one table: patterns saved from the editor, {{%variflow_builder_patterns}}. The columns
 * are EE's (Library\Patterns\SavedPattern::toRow()/fromRow() read and write them as they are),
 * times as Unix seconds and people as user IDs. Names are unique per site.
 */
final class PatternTable
{
    public const NAME = '{{%variflow_builder_patterns}}';

    public static function create(Migration $m): void
    {
        if ($m->db->tableExists(self::NAME)) {
            return;
        }
        $m->createTable(self::NAME, [
            'id' => $m->primaryKey(),
            'site_id' => $m->integer()->notNull(),
            'name' => $m->string(64)->notNull(),
            'label' => $m->string(100)->notNull(),
            'description' => $m->text(),
            'icon' => $m->string(64)->notNull()->defaultValue(''),
            'root' => $m->string(16)->notNull(),
            'lock' => $m->string(16)->notNull(),
            'editable' => $m->text(),
            'tree' => $m->mediumText()->notNull(),
            'version' => $m->integer()->unsigned()->notNull()->defaultValue(1),
            'created_by' => $m->integer()->unsigned()->notNull()->defaultValue(0),
            'created_at' => $m->integer()->unsigned()->notNull()->defaultValue(0),
            'updated_by' => $m->integer()->unsigned()->notNull()->defaultValue(0),
            'updated_at' => $m->integer()->unsigned()->notNull()->defaultValue(0),
            'thumbnail' => $m->string(500)->notNull()->defaultValue(''),
            'dateCreated' => $m->dateTime()->notNull(),
            'dateUpdated' => $m->dateTime()->notNull(),
            'uid' => $m->uid(),
        ]);
        $m->createIndex(null, self::NAME, ['site_id', 'name'], true);
        $m->addForeignKey(null, self::NAME, ['site_id'], '{{%sites}}', ['id'], 'CASCADE', null);
    }

    public static function drop(Migration $m): void
    {
        $m->dropTableIfExists(self::NAME);
    }
}
