<?php

namespace BisonDigital\VariflowBuilder\Craft\migrations;

use BisonDigital\VariflowBuilder\Craft\patterns\RevisionTable;
use craft\db\Migration;

/** Part revisions' table (Builder › Parts › Edit), for installs from before it. */
class m261202_100000_part_revisions extends Migration
{
    public function safeUp(): bool
    {
        RevisionTable::create($this);

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
