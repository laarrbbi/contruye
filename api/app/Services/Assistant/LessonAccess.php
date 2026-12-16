<?php

namespace App\Services\Assistant;

use App\Models\Lesson;
use Illuminate\Support\Facades\DB;

/**
 * Who may read a lesson's pieces of the index, as the course is now. The
 * index labels each piece when it is built (`assistant:index`, at each
 * deploy), but the admin can make a lesson free or paid, or delete it, in
 * between, and the player follows at once. The search (Retriever) and the
 * frequent-question cache (AnswerCache) read the lessons here, so the
 * assistant follows at once too, without a new index: its version is what an
 * evaluation pass is tied to, and who may read a piece does not change how
 * well it is answered.
 */
final class LessonAccess
{
    /** The label of a lesson's pieces: anyone for the free sample, else its module's owners. */
    public static function rule(bool $freePreview, bool $financials): string
    {
        return $freePreview ? 'free' : ($financials ? 'financials' : 'module');
    }

    /**
     * The lessons that still exist, each with its label and module now.
     *
     * @param  list<int>  $lessonIds
     * @return array<int, array{access: string, module_id: int}>
     */
    public static function current(array $lessonIds): array
    {
        if ($lessonIds === []) {
            return [];
        }

        return Lesson::query()->with('module:id,kind')->whereIn('id', $lessonIds)->get(['id', 'module_id', 'is_free_preview'])
            ->mapWithKeys(fn (Lesson $lesson) => [(int) $lesson->id => [
                'access' => self::rule((bool) $lesson->is_free_preview, (bool) $lesson->module?->isFinancials()),
                'module_id' => (int) $lesson->module_id,
            ]])
            ->all();
    }

    /** The lessons as the search reads them: any change (made free or paid, deleted, added) is a new value. */
    public static function fingerprint(): string
    {
        $lessons = DB::table('lessons')->orderBy('id')->get(['id', 'module_id', 'is_free_preview'])
            ->map(fn ($lesson) => $lesson->id.':'.$lesson->module_id.':'.((int) $lesson->is_free_preview))
            ->implode(',');

        return substr(hash('sha256', $lessons), 0, 16);
    }
}
