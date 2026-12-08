<?php

namespace BisonDigital\VariflowBuilder\Craft\migrations;

use BisonDigital\VariflowBuilder\Craft\patterns\PatternTable;
use craft\db\Migration;

/** Saved patterns' table, for installs from before it (development builds of 1.0.0). */
class m261202_000000_patterns extends Migration
{
    public function safeUp(): bool
    {
        PatternTable::create($this);

        return true;
    }

    public function safeDown(): bool
    {
        return false;
    }
}
