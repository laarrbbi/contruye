<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The connection now speaks UTC to MySQL ('timezone' => '+00:00' in
 * config/database.php), the zone Laravel writes every instant in. Before, it
 * spoke the server's own zone, which MySQL used to store each TIMESTAMP. On a
 * server set to UTC that is the same thing, and this migration changes
 * nothing. On a server set to another zone (Europe/Madrid), every instant was
 * stored shifted by that zone and would now read shifted: each TIMESTAMP of
 * the schema is brought back to the instant the application wrote, all or
 * nothing, so every row reads after as it read before.
 *
 * Nothing to undo: the rows are right for the connection as it is now. Going
 * back to a release before this one restores the copy of the database that
 * deploy.sh takes before the migrations (deploy/README.md, «Going back»).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        // What the connection spoke before: nothing set, so the server's default.
        $this->bringBack(DB::selectOne('select @@global.time_zone as zone')->zone);
    }

    public function down(): void {}

    /** Every TIMESTAMP, written while the connection spoke $previous, back to the instant it meant. */
    public function bringBack(string $previous): void
    {
        $same = true;
        foreach (range(1, 12) as $month) {
            $utc = sprintf('2026-%02d-15 12:00:00', $month);
            $there = DB::selectOne("select convert_tz(?, '+00:00', ?) as at", [$utc, $previous])->at;
            if ($there === null) {
                throw new RuntimeException("MySQL cannot convert to the time zone «{$previous}» its connections used: its time zone tables are empty. Load them (mysql_tzinfo_to_sql /usr/share/zoneinfo | sudo mysql mysql) and run the migrations again. Nothing was changed.");
            }
            $same = $same && $there === $utc;
        }
        if ($same) {
            return;
        }

        $columns = DB::select(<<<'SQL'
            select c.TABLE_NAME as name, c.COLUMN_NAME as col
            from information_schema.COLUMNS c
            join information_schema.TABLES t on t.TABLE_SCHEMA = c.TABLE_SCHEMA and t.TABLE_NAME = c.TABLE_NAME
            where c.TABLE_SCHEMA = database() and t.TABLE_TYPE = 'BASE TABLE' and c.DATA_TYPE = 'timestamp'
            order by c.TABLE_NAME, c.ORDINAL_POSITION
            SQL);

        $grammar = DB::getQueryGrammar();
        DB::transaction(function () use ($columns, $grammar, $previous) {
            foreach (collect($columns)->groupBy('name') as $table => $cols) {
                // Every column of a table in one statement: one set explicitly
                // is never also moved by an ON UPDATE CURRENT_TIMESTAMP.
                $sets = $cols->map(fn ($c) => $grammar->wrap($c->col)." = convert_tz({$grammar->wrap($c->col)}, '+00:00', ?)");
                DB::update('update '.$grammar->wrapTable($table).' set '.$sets->implode(', '), array_fill(0, $cols->count(), $previous));
            }
        });
    }
};
