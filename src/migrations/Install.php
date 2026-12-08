<?php

namespace BisonDigital\VariflowBuilder\Craft\migrations;

use BisonDigital\VariflowBuilder\Craft\patterns\PatternTable;
use BisonDigital\VariflowBuilder\Craft\patterns\RevisionTable;
use craft\db\Migration;

/** Builder's tables (saved patterns, part revisions), made on install and dropped on uninstall. */
class Install extends Migration
{
    public function safeUp(): bool
    {
        PatternTable::create($this);
        RevisionTable::create($this);

        return true;
    }

    public function safeDown(): bool
    {
        PatternTable::drop($this);
        RevisionTable::drop($this);

        return true;
    }
}
