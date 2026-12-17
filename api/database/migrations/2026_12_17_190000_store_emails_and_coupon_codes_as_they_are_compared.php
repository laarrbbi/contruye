<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * An account's e-mail is now stored in lower case and a coupon's code in
 * capitals, the forms the application writes and looks them up in
 * (User::normalizeEmail, Coupon::normalizeCode). MySQL's collation already
 * compared them without case; SQLite, the preview's database, did not, so one
 * address could open two accounts there and a code typed in lower case was
 * refused. This brings the rows written before to that form, all or nothing.
 *
 * Two accounts, or two coupons, that would become one are not merged: which
 * one stays is the owner's call. The migration names them and changes
 * nothing. MySQL's unique indexes never let such a pair in.
 *
 * The forms are written out here, not called from the models, so that this
 * migration does on any day what it did on the day it was written.
 *
 * Nothing to undo: the form as typed was not kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $this->bringToForm('users', 'email', fn (string $email): string => Str::lower(trim($email)), 'accounts');
            $this->bringToForm('coupons', 'code', fn (string $code): string => Str::upper(trim($code)), 'coupons');
        });
    }

    public function down(): void {}

    /** Every value of $table.$column in its $form, refused whole when two rows would hold the same one. */
    private function bringToForm(string $table, string $column, Closure $form, string $what): void
    {
        $byForm = [];
        foreach (DB::table($table)->orderBy('id')->get(['id', $column]) as $row) {
            $byForm[$form((string) $row->{$column})][] = $row;
        }

        $clashes = array_filter($byForm, fn (array $rows): bool => count($rows) > 1);
        if ($clashes !== []) {
            $named = implode('; ', array_map(
                fn (array $rows): string => implode(' and ', array_map(fn ($row): string => "#{$row->id} «{$row->{$column}}»", $rows)),
                $clashes,
            ));

            throw new RuntimeException("These {$what} would become one ({$table}.{$column}): {$named}. Decide which one stays, then run the migrations again. Nothing was changed.");
        }

        foreach ($byForm as $value => [$row]) {
            if ($row->{$column} !== (string) $value) {
                DB::table($table)->where('id', $row->id)->update([$column => (string) $value]);
            }
        }
    }
};
