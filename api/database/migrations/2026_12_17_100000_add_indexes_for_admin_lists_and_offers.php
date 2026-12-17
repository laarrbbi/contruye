<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The indexes the admin's lists, its dashboard and the ten-minute offers run
 * read through. Without them each read the whole table and sorted it:
 *
 * - the order list, newest first, all or one status (`created_at`);
 * - this month's revenue and the students who paid lately (`paid_at`);
 * - the receipts to review, oldest first, and the overdue ones (`receipt_uploaded_at`);
 * - this month's enrolments;
 * - the students who finished a lesson or passed a quiz lately (offers:send);
 * - the dashboard's completion rate, which joins the progress by lesson:
 *   (lesson_id, completed_at, user_id) answers it from the index alone, and
 *   takes over from the foreign key's own index on lesson_id;
 * - the reviews to moderate, one status, newest first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index('created_at');
            $table->index(['status', 'created_at']);
            $table->index(['status', 'paid_at']);
            $table->index(['status', 'receipt_uploaded_at']);
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->index('created_at');
        });

        Schema::table('lesson_progress', function (Blueprint $table) {
            $table->index(['completed_at', 'user_id']);
            $table->index(['lesson_id', 'completed_at', 'user_id']);
        });

        // MySQL made an index for the foreign key; the one above begins with
        // the same column, so it serves the key, and the old one only costs
        // every write. MySQL drops an index it made itself once another can
        // serve the key; one restored from a dump is an index like any other,
        // and goes here. The other databases made none.
        if (Schema::hasIndex('lesson_progress', 'lesson_progress_lesson_id_foreign')) {
            Schema::table('lesson_progress', function (Blueprint $table) {
                $table->dropIndex('lesson_progress_lesson_id_foreign');
            });
        }

        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->index(['passed', 'submitted_at']);
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
        });

        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropIndex(['passed', 'submitted_at']);
        });

        // The foreign key needs an index that begins with its column.
        if (DB::getDriverName() === 'mysql') {
            Schema::table('lesson_progress', function (Blueprint $table) {
                $table->index('lesson_id', 'lesson_progress_lesson_id_foreign');
            });
        }

        Schema::table('lesson_progress', function (Blueprint $table) {
            $table->dropIndex(['lesson_id', 'completed_at', 'user_id']);
            $table->dropIndex(['completed_at', 'user_id']);
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'receipt_uploaded_at']);
            $table->dropIndex(['status', 'paid_at']);
            $table->dropIndex(['status', 'created_at']);
            $table->dropIndex(['created_at']);
        });
    }
};
